<?php
defined('ABSPATH') || exit;
require_once __DIR__ . '/market.php';

function earnix_signal_request(array $facts): array {
    $planning = defined('EARNIX_PLAN_WEBHOOK_URL') ? EARNIX_PLAN_WEBHOOK_URL : getenv('EARNIX_PLAN_WEBHOOK_URL');
    $url = defined('EARNIX_DAILY_SIGNAL_WEBHOOK_URL') ? EARNIX_DAILY_SIGNAL_WEBHOOK_URL
        : preg_replace('~/earnix-financial-planning-v1/?$~D', '/earnix-daily-signal-v1', (string) $planning, 1, $changed);
    if (!defined('EARNIX_DAILY_SIGNAL_WEBHOOK_URL') && !$changed) return [];
    $parts = wp_parse_url($url);
    $local = ($parts['scheme'] ?? '') === 'http' && wp_get_environment_type() === 'local'
        && in_array($parts['host'] ?? '', ['localhost','127.0.0.1'], true);
    if ((!$local && ($parts['scheme'] ?? '') !== 'https') || isset($parts['user']) || isset($parts['pass'])) return [];
    $path = defined('EARNIX_PLAN_SIGNING_KEY_FILE') ? EARNIX_PLAN_SIGNING_KEY_FILE : getenv('EARNIX_PLAN_SIGNING_KEY_FILE');
    if (!is_string($path) || !is_readable($path) || !function_exists('openssl_sign')) return [];
    $key = openssl_pkey_get_private(file_get_contents($path));
    $message = wp_json_encode(['purpose'=>'earnix-daily-signal-v1','issued'=>time()] + $facts);
    if (!$key || !$message || !openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256)) return [];
    $args = ['timeout'=>50,'redirection'=>0,'limit_response_size'=>6000,
        'headers'=>['Content-Type'=>'application/json','Accept'=>'application/json'],
        'body'=>wp_json_encode(['message'=>base64_encode($message),'signature'=>base64_encode($signature)])];
    $response = $local && !function_exists('curl_init')
        ? earnix_plan_local_post($url, $args['body'])
        : ($local ? wp_remote_post($url, $args) : wp_safe_remote_post($url, $args));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return [];
    $data = json_decode(wp_remote_retrieve_body($response), true);
    return is_array($data) ? $data : [];
}

function earnix_signal_valid_decision(array $reply, array $facts): array {
    if (($reply['symbol'] ?? null) !== $facts['symbol'] || ($reply['quote_at'] ?? null) !== $facts['quote']['at']) return [];
    $summary = earnix_plan_text($reply['summary'] ?? null);
    if (!$summary || ($reply['status'] ?? '') === 'no_signal') return $summary ? ['status'=>'no_signal','summary'=>$summary] : [];
    $ids = $reply['source_ids'] ?? [];
    $risk = earnix_plan_text($reply['risk'] ?? null);
    if (($reply['status'] ?? '') !== 'scenario' || !$risk || !is_array($ids) || count($ids) < 2 || count($ids) > 6) return [];
    $sources = array_values(array_filter($facts['research'], static fn($item) => in_array($item['id'], $ids, true)));
    $reporting = array_filter($sources, static fn($item) => empty($item['opinion']));
    if (count($sources) !== count($ids) || count($reporting) < 2 || !in_array(true, array_column($reporting,'primary'), true)) return [];
    return ['status'=>'scenario','summary'=>$summary,'risk'=>$risk,'levels'=>$facts['levels'],'sources'=>$sources];
}

function earnix_signal_analyze(array $asset, string $market): array {
    $quote = earnix_signal_quote($asset, $market);
    $deadlines = ['gold'=>30 * MINUTE_IN_SECONDS, 'crypto'=>$asset['key'] === 'usdt' ? 30 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS,
        'stocks'=>8 * HOUR_IN_SECONDS, 'forex'=>5 * MINUTE_IN_SECONDS];
    $base = ['symbol'=>$asset['symbol'],'quote'=>$quote,'status'=>'no_signal'];
    if (empty($quote['price']) || empty($quote['fresh'])) return $base + ['summary'=>'قیمت به‌روز و قابل استناد برای این نماد در دسترس نبود.'];
    if (!empty($quote['reference'])) return $base + ['summary'=>'نرخ مرجع روزانه نمایش داده شده است. برای محدودهٔ ورود و خروج به مظنهٔ معاملاتی به‌روز نیاز است.'];
    if ($quote['at'] > time() + 60 || time() - $quote['at'] >= $deadlines[$market]
        || ($market === 'stocks' && empty($quote['volume']))) return $base + ['summary'=>'زمان مظنه یا حجم ثبت‌شده برای انتشار سیگنال کافی نیست.'];
    $history = earnix_signal_history($asset, $market, $quote);
    if (count($history) < 20 || array_key_last($history) < wp_date('Y-m-d', time() - 5 * DAY_IN_SECONDS)) return $base + ['label'=>'دادهٔ ناکافی','summary'=>'برای این نماد دست‌کم ۲۰ قیمت پایانی معتبر از جلسات اخیر لازم است.'];
    $levels = earnix_signal_levels($history, $quote['price'], $market);
    if (!$levels) return $base + ['label'=>'زیر نظر','summary'=>'قیمت و تاریخچه بررسی شد. شرایط ورود در این بررسی تأیید نشد.',
        'observed'=>['low'=>min($history),'high'=>max($history)]];
    $research = earnix_signal_research($asset, $market, $quote);
    $reporting = array_filter($research, static fn($item) => empty($item['opinion']));
    if (count($reporting) < 2 || !in_array(true, array_column($reporting,'primary'), true)) {
        return $base + ['label'=>'در انتظار شواهد','summary'=>'قیمت بررسی شد، اما شواهد تازه و مستقل برای انتشار سیگنال کافی نبود.','sources'=>$research];
    }
    $facts = ['symbol'=>$asset['symbol'],'market'=>$market,'quote'=>$quote,'levels'=>$levels,'history'=>$history,'research'=>$research];
    if (isset($quote['history_source'])) $facts['history_source'] = $quote['history_source'];
    if (isset(earnix_live_catalog()[$asset['key']]) && $market !== 'stocks') {
        $source = earnix_symbol_history_source($asset['key'], earnix_live_catalog()[$asset['key']]);
        if ($source) $facts['history_source'] = $source['url'];
    }
    $decision = earnix_signal_valid_decision(earnix_signal_request($facts), $facts);
    if (!$decision) return $base + ['summary'=>'بازبینی تحلیل فعلاً پاسخ قابل‌اعتبارسنجی نداد. کمی بعد دوباره بررسی کنید.','retryable'=>true];
    $expires = min(time() + 15 * MINUTE_IN_SECONDS, $quote['at'] + $deadlines[$market],
        (new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Tehran')))->getTimestamp());
    if ($decision['status'] === 'scenario' && $expires <= time()) return $base + ['summary'=>'مظنه در زمان تحلیل منقضی شد. قیمت تازه لازم است.','retryable'=>true];
    return $decision + $base + ['expires'=>$expires];
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/daily-signal', [
        'methods'=>WP_REST_Server::CREATABLE,
        'permission_callback'=>'is_user_logged_in',
        'callback'=>static function (WP_REST_Request $request): WP_REST_Response|WP_Error {
            $id = earnix_plan_id($request->get_param('holding'));
            $row = Earnix_Portfolio::rows(get_current_user_id())[$id] ?? null;
            if (!$row) return new WP_Error('earnix_signal_holding','این دارایی در پرتفوی شما پیدا نشد.',['status'=>404]);
            $asset = earnix_signal_instrument($row);
            if (!$asset) return earnix_plan_response(['status'=>'no_signal','summary'=>'این نماد در منابع قیمت ارنومکس به‌صورت یکتا شناسایی نشد.']);
            $key = 'earnix_signal_v3_' . md5($row['market'] . ':' . $asset['key']);
            $cached = get_transient($key);
            if (is_array($cached)) return earnix_plan_response($cached);
            $lock = $key . '_running';
            $now = time();
            if ((int) get_option($lock, $now) < $now - 95) delete_option($lock);
            if (!add_option($lock, $now, '', false)) {
                return new WP_Error('earnix_signal_running','بررسی این نماد در حال انجام است. کمی بعد دوباره تلاش کنید.',['status'=>409]);
            }
            try {
                $cached = get_transient($key);
                if (is_array($cached)) return earnix_plan_response($cached);
                $result = earnix_signal_analyze($asset, $row['market']);
                $ttl = $result['status'] === 'scenario' ? max(1, $result['expires'] - time()) : (!empty($result['retryable']) ? 25 : 120);
                set_transient($key, $result, $ttl);
                return earnix_plan_response($result);
            } finally {
                delete_option($lock);
            }
        },
    ]);
});
