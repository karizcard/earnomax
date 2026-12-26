<?php
defined('ABSPATH') || exit;

function earnix_goal_tip_labels(): array {
    return [
        'next_goal' => 'می‌توانید پیش از تعیین هدف بعدی، مبلغ نهایی این هدف را مرور کنید.',
        'record' => 'اگر پس‌انداز ماه گذشته را هنوز وارد نکردید، وضعیت این ماه را ثبت کنید تا مسیر هدف از روی اطلاعات تازه محاسبه شود.',
        'adjust_amount' => 'سناریوی مبلغ بالاتر را بررسی کنید تا ببینید با بودجه‌تان سازگار است یا خیر.',
        'adjust_date' => 'یک مهلت دیرتر را با مبلغ ماهانهٔ فعلی مقایسه کنید.',
        'try_scenario' => 'یک مبلغ ماهانه در بخش سناریوها امتحان کنید تا زمان تقریبی رسیدن به هدف را ببینید.',
        'check_month' => 'مبلغ ثبت‌شدهٔ ماه گذشته را با مبلغی که برای هدف تعیین کرده‌اید مقایسه کنید.',
        'keep_cadence' => 'مبلغ این ماه را هم ثبت کنید تا بتوانید روند پیشرفت را ارزیابی کنید.',
    ];
}

function earnix_goals_ai_tip(array $facts): string {
    $base = defined('EARNIX_PLAN_WEBHOOK_URL') ? EARNIX_PLAN_WEBHOOK_URL : getenv('EARNIX_PLAN_WEBHOOK_URL');
    $url = defined('EARNIX_GOALS_WEBHOOK_URL') ? (string) EARNIX_GOALS_WEBHOOK_URL
        : preg_replace('~/earnix-financial-planning-v1/?$~D', '/earnix-goal-review-v1', (string) $base, 1, $matches);
    $key_file = defined('EARNIX_PLAN_SIGNING_KEY_FILE') ? EARNIX_PLAN_SIGNING_KEY_FILE : getenv('EARNIX_PLAN_SIGNING_KEY_FILE');
    $scheme = wp_parse_url($url, PHP_URL_SCHEME);
    $local = $scheme === 'http' && wp_get_environment_type() === 'local'
        && in_array(wp_parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true);
    if ((!defined('EARNIX_GOALS_WEBHOOK_URL') && !$matches) || (!$local && $scheme !== 'https')
        || wp_parse_url($url, PHP_URL_USER) !== null || wp_parse_url($url, PHP_URL_PASS) !== null
        || !is_string($key_file) || !is_readable($key_file) || !function_exists('openssl_sign')) return '';
    $contents = file_get_contents($key_file);
    $key = is_string($contents) ? openssl_pkey_get_private($contents) : false;
    $message = wp_json_encode(['purpose' => 'earnix-goal-review-v1', 'issued' => time(),
        'tracking' => $facts['tracking'], 'momentum' => $facts['momentum'], 'progress' => $facts['progress']]);
    if (!$key || !is_string($message) || !openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256)) return '';
    $args = [
        'timeout' => 17, 'redirection' => 0, 'limit_response_size' => 2000,
        'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
        'body' => wp_json_encode(['message' => base64_encode($message), 'signature' => base64_encode($signature)]),
    ];
    $result = $local && !function_exists('curl_init') && function_exists('earnix_plan_local_post')
        ? earnix_plan_local_post($url, $args['body'])
        : ($local ? wp_remote_post($url, $args) : wp_safe_remote_post($url, $args));
    if (is_wp_error($result) || wp_remote_retrieve_response_code($result) !== 200) return '';
    $reply = json_decode(wp_remote_retrieve_body($result), true);
    $tip = is_string($reply['tip'] ?? null) ? $reply['tip'] : '';
    $allowed = match (true) {
        $facts['tracking'] === 'done' => ['next_goal'],
        $facts['momentum'] === 'unrecorded' => ['record'],
        in_array($facts['tracking'], ['behind', 'late'], true) => ['adjust_amount', 'adjust_date'],
        $facts['tracking'] === 'unset' => ['try_scenario'],
        default => ['check_month', 'keep_cadence'],
    };
    return in_array($tip, $allowed, true) ? $tip : '';
}
