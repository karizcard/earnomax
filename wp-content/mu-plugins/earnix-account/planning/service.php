<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/portfolio-sync.php';
require_once __DIR__ . '/markets.php';
require_once __DIR__ . '/result.php';

const EARNIX_PLAN_DRAFT = '_earnix_financial_planning_draft';
const EARNIX_PLAN_RESULT = '_earnix_financial_planning_result';
require_once __DIR__ . '/history-storage.php';

add_action('wp_enqueue_scripts', static function (): void {
    $screen = $_GET['earnix_account'] ?? '';
    if (!is_user_logged_in() || !in_array($screen, [Earnix_Account::FINANCIAL_PLANNING, Earnix_Account::ASSESSMENT_HISTORY], true)) {
        return;
    }
    $assets = plugin_dir_url(__FILE__);
    wp_enqueue_style('earnix-financial-planning', $assets . 'planning.css', ['earnix-account'], (string) filemtime(__DIR__ . '/planning.css'));
    $script = $screen === Earnix_Account::ASSESSMENT_HISTORY ? 'history.js' : 'planning.js';
    wp_enqueue_script('earnix-financial-planning', $assets . $script, [], (string) filemtime(__DIR__ . '/' . $script), true);
});

add_action('rest_api_init', static function (): void {
    $permissions = static fn() => is_user_logged_in();
    register_rest_route('earnix/v1', '/financial-planning', [
        ['methods' => WP_REST_Server::READABLE, 'permission_callback' => $permissions, 'callback' => 'earnix_plan_load'],
        ['methods' => WP_REST_Server::CREATABLE, 'permission_callback' => $permissions, 'callback' => 'earnix_plan_write'],
    ]);
});

function earnix_plan_response(array $data): WP_REST_Response {
    $response = new WP_REST_Response($data);
    $response->header('Cache-Control', 'private, no-store');
    return $response;
}

function earnix_plan_reply(?WP_Post $post, ?array $portfolio): WP_REST_Response {
    $state = $post ? earnix_plan_state($post) : [];
    $result = $state['result'] ?? null;
    $draft = $state['draft'] ?? null;
    if ($draft) {
        if ($portfolio === null && isset($draft['manual_portfolio'])) {
            $draft['profile'] = array_diff_key($draft['profile'], ['holdings' => true, 'portfolio' => true]) + $draft['manual_portfolio'];
        }
        unset($draft['manual_portfolio']);
    }
    return earnix_plan_response([
        'assessment' => $post ? (int) $post->ID : null,
        'draft' => $draft,
        'portfolio_sync' => $portfolio,
        'result' => $result['data'] ?? null,
        'profile' => $result['profile'] ?? null,
    ]);
}

function earnix_plan_not_found(): WP_Error {
    return new WP_Error('earnix_plan_assessment', 'این ارزیابی پیدا نشد.', ['status' => 404]);
}

add_action('template_redirect', static function (): void {
    if (!is_user_logged_in() || ($_GET['earnix_account'] ?? '') !== Earnix_Account::ASSESSMENT_HISTORY
        || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['earnix_plan_delete'])) {
        return;
    }
    $id = earnix_plan_id($_POST['earnix_plan_delete']);
    check_admin_referer('earnix_plan_delete_' . $id, '_earnix_plan_nonce');
    $user = get_current_user_id();
    $post = earnix_plan_owned($user, $id);
    $status = $post && wp_trash_post($id) ? 'deleted' : 'error';
    if ($status === 'deleted') {
        delete_user_meta($user, EARNIX_PLAN_ACTIVE, $id);
    }
    wp_safe_redirect(add_query_arg('assessment_status', $status, Earnix_Account::url(Earnix_Account::ASSESSMENT_HISTORY)), 303);
    exit;
}, 3);

function earnix_plan_load(WP_REST_Request $request): WP_REST_Response|WP_Error {
    $user = get_current_user_id();
    $migrated = earnix_plan_migrate($user);
    if (is_wp_error($migrated)) {
        return $migrated;
    }
    $params = $request->get_query_params();
    if (array_key_exists('assessment', $params)) {
        $post = earnix_plan_owned($user, earnix_plan_id($params['assessment']));
        return $post ? earnix_plan_reply($post, earnix_plan_portfolio_snapshot($user)) : earnix_plan_not_found();
    }
    return earnix_plan_reply(earnix_plan_current($user), earnix_plan_portfolio_snapshot($user));
}

function earnix_plan_write(WP_REST_Request $request): WP_REST_Response|WP_Error {
    $data = $request->get_json_params();
    $action = $data['action'] ?? null;
    if (strlen($request->get_body()) > 8192 || !in_array($action, ['new', 'save', 'analyze'], true)
        || ($action !== 'new' && (!is_array($data['profile'] ?? null)
            || !is_int($data['step'] ?? null) || $data['step'] < 0 || $data['step'] > 5))) {
        return new WP_Error('earnix_plan_request', 'درخواست فرم معتبر نیست.', ['status' => 400]);
    }
    $user = get_current_user_id();
    $migrated = earnix_plan_migrate($user);
    if (is_wp_error($migrated)) {
        return $migrated;
    }
    $portfolio = earnix_plan_portfolio_snapshot($user);
    if ($action === 'new') {
        $id = earnix_plan_insert($user, ['profile' => [], 'step' => 0], null);
        if (is_wp_error($id)) {
            return $id;
        }
        update_user_meta($user, EARNIX_PLAN_ACTIVE, $id);
        return earnix_plan_reply(earnix_plan_owned($user, $id), $portfolio);
    }

    $analyze = $action === 'analyze';
    if ($analyze && ($data['consent'] ?? null) !== true) {
        return new WP_Error('earnix_plan_consent', 'برای شروع تحلیل رضایت شما لازم است.', ['status' => 422]);
    }
    if ($analyze && array_key_exists('portfolio_revision', $data) && $data['portfolio_revision'] !== ($portfolio['revision'] ?? null)) {
        return new WP_Error('earnix_plan_portfolio_changed', 'پرتفوی تغییر کرده است. مبلغ‌های تازه را مرور و دوباره تأیید کنید.', ['status' => 409]);
    }
    if (array_key_exists('assessment', $data)) {
        $post = earnix_plan_owned($user, earnix_plan_id($data['assessment']));
        if (!$post) {
            return earnix_plan_not_found();
        }
    } else {
        $post = earnix_plan_current($user);
    }
    $state = $post ? earnix_plan_state($post) : ['result' => null];
    $previous = $state['draft'] ?? [];
    $input = $data['profile'];
    if ($portfolio !== null) {
        $input['holdings'] = 'yes';
        $input['portfolio'] = $portfolio['totals'];
    } elseif (is_string($data['portfolio_revision'] ?? null) && isset($previous['manual_portfolio'])) {
        $input = array_replace($input, $previous['manual_portfolio']);
    }
    $profile = earnix_plan_profile($input, $analyze, $portfolio !== null);
    if (is_wp_error($profile)) {
        return $profile;
    }
    $draft = ['profile' => $profile, 'step' => $data['step']];
    if ($portfolio !== null) {
        $draft['manual_portfolio'] = $previous['manual_portfolio']
            ?? array_intersect_key($previous['profile'] ?? [], ['holdings' => true, 'portfolio' => true]);
    }
    if (!$post) {
        $id = earnix_plan_insert($user, $draft, null);
        if (is_wp_error($id)) {
            return $id;
        }
        $post = earnix_plan_owned($user, $id);
        if (!$post) {
            return earnix_plan_not_found();
        }
    }
    $id = (int) $post->ID;
    $state['draft'] = $draft;
    if (!earnix_plan_store($post, $state)) {
        return new WP_Error('earnix_plan_storage', 'ذخیرهٔ پیش‌نویس انجام نشد. دوباره تلاش کنید.', ['status' => 409]);
    }
    update_user_meta($user, EARNIX_PLAN_ACTIVE, $id);
    if (!$analyze) {
        return earnix_plan_reply(earnix_plan_owned($user, $id), $portfolio);
    }

    $prior = $state['result'] ?? null;
    $created = $prior['data']['created'] ?? '';
    if (($prior['profile'] ?? null) === $profile && isset($prior['data']['monthly_applied'])
        && is_string($created) && strtotime($created) > time() - MINUTE_IN_SECONDS) {
        return new WP_Error('earnix_plan_recent', 'همین پاسخ‌ها به‌تازگی تحلیل شدند. برای تحلیل دوبارهٔ همین مبلغ‌ها کمی صبر کنید.', ['status' => 429]);
    }
    $lock_key = 'earnix_plan_running_' . $user;
    if (get_transient($lock_key)) {
        return new WP_Error('earnix_plan_wait', 'یک تحلیل هنوز در حال اجراست. پس از پایان آن دوباره تلاش کنید.', ['status' => 429]);
    }
    set_transient($lock_key, 1, 2 * MINUTE_IN_SECONDS);
    try {
        $result = earnix_plan_analyze($profile);
        if (is_wp_error($result)) {
            return $result;
        }
        $post = earnix_plan_owned($user, $id);
        if (!$post) {
            return earnix_plan_not_found();
        }
        $state = earnix_plan_state($post);
        if (($state['draft']['profile'] ?? null) !== $profile || ($state['result'] ?? null) !== $prior) {
            return new WP_Error('earnix_plan_changed', 'اطلاعات در زمان تحلیل تغییر کرد. دوباره تحلیل کنید.', ['status' => 409]);
        }
        $state['result'] = ['profile' => $profile, 'data' => $result];
        if (!earnix_plan_store($post, $state)) {
            return new WP_Error('earnix_plan_result_storage', 'ذخیرهٔ نتیجه انجام نشد. دوباره تلاش کنید.', ['status' => 409]);
        }
        return earnix_plan_reply(earnix_plan_owned($user, $id), $portfolio);
    } finally {
        delete_transient($lock_key);
    }
}

function earnix_plan_analyze(array $profile): array|WP_Error {
    $unavailable = static function (string $stage): WP_Error {
        error_log('Earnix financial planning: ' . $stage);
        return new WP_Error('earnix_plan_unavailable', 'سرویس تحلیل فعلاً در دسترس نیست. پیش‌نویس شما ذخیره شد.', ['status' => 503]);
    };
    $url = defined('EARNIX_PLAN_WEBHOOK_URL') ? EARNIX_PLAN_WEBHOOK_URL : getenv('EARNIX_PLAN_WEBHOOK_URL');
    $key_file = defined('EARNIX_PLAN_SIGNING_KEY_FILE') ? EARNIX_PLAN_SIGNING_KEY_FILE : getenv('EARNIX_PLAN_SIGNING_KEY_FILE');
    $scheme = is_string($url) ? wp_parse_url($url, PHP_URL_SCHEME) : '';
    $local = $scheme === 'http' && wp_get_environment_type() === 'local'
        && in_array(wp_parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)
        && wp_parse_url($url, PHP_URL_USER) === null && wp_parse_url($url, PHP_URL_PASS) === null;
    if ((!$local && $scheme !== 'https')
        || !is_string($key_file) || !is_readable($key_file) || !function_exists('openssl_sign')) {
        return $unavailable('Missing or invalid server configuration');
    }
    $key_contents = file_get_contents($key_file);
    $key = is_string($key_contents) ? openssl_pkey_get_private($key_contents) : false;
    $evidence = earnix_plan_market_evidence($profile['months']);
    $message = wp_json_encode(['version' => 1, 'issued' => time(), 'profile' => $profile, 'evidence' => $evidence]);
    if (!$key || !is_string($message) || !openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256)) {
        return $unavailable('Unable to sign the analysis request');
    }
    $args = [
        'timeout' => 55, 'redirection' => 0, 'limit_response_size' => 32768,
        'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
        'body' => wp_json_encode(['message' => base64_encode($message), 'signature' => base64_encode($signature)]),
    ];
    $response = $local && !function_exists('curl_init')
        ? earnix_plan_local_post($url, $args['body'])
        : ($local ? wp_remote_post($url, $args) : wp_safe_remote_post($url, $args));
    if (is_wp_error($response)) {
        return $unavailable('Webhook transport failed: ' . sanitize_text_field($response->get_error_message()));
    }
    if (wp_remote_retrieve_response_code($response) !== 200) {
        return $unavailable('Webhook returned HTTP ' . (int) wp_remote_retrieve_response_code($response));
    }
    $payload = json_decode(wp_remote_retrieve_body($response), true);
    $result = is_array($payload) ? earnix_plan_result($payload, $evidence) : null;
    $monthly_limit = max(0, min($profile['monthly'], $profile['income'] - $profile['expenses'] - $profile['payments']));
    if (($result['monthly_applied'] ?? 0) > $monthly_limit) {
        return $unavailable('Analysis exceeded monthly budget');
    }
    return $result ?? $unavailable('Invalid analysis response');
}

function earnix_plan_local_post(string $url, string $body): array|WP_Error {
    // The local Apache PHP build lacks cURL. The PHP HTTP wrapper handles response framing directly.
    $context = stream_context_create(['http' => [
        'method' => 'POST', 'protocol_version' => 1.1, 'timeout' => 65, 'ignore_errors' => true,
        'follow_location' => 0, 'max_redirects' => 0,
        'header' => ['Content-Type: application/json', 'Accept: application/json', 'Connection: close'],
        'content' => $body,
    ]]);
    $stream = @fopen($url, 'rb', false, $context);
    if (!$stream) {
        return new WP_Error('earnix_plan_socket', 'Could not open the local webhook response');
    }
    $payload = stream_get_contents($stream, 32769);
    $state = stream_get_meta_data($stream);
    fclose($stream);
    if (!is_string($payload) || strlen($payload) > 32768 || $state['timed_out']) {
        return new WP_Error('earnix_plan_socket', 'Could not read the complete local webhook response');
    }
    $headers = is_array($state['wrapper_data'] ?? null) ? $state['wrapper_data'] : [];
    preg_match('/^HTTP\/\S+ (\d{3})\b/', $headers[0] ?? '', $status);
    return ['body' => $payload, 'response' => ['code' => (int) ($status[1] ?? 0)]];
}
