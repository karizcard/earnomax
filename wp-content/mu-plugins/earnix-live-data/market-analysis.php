<?php

defined('ABSPATH') || exit;

function earnix_market_analysis_day(int $timestamp): string {
    return wp_date('Y-m-d', $timestamp, new DateTimeZone('Asia/Tehran'));
}

function earnix_market_analysis_facts(string $market, int $now, ?array $snapshot = null): array {
    if ($market === 'forex') {
        $day = earnix_market_analysis_day($now);
        return earnix_forex_analysis_facts(earnix_forex_market_snapshot(), $day);
    }
    $snapshot ??= earnix_maps_snapshot($market);
    $data = is_array($snapshot) ? $snapshot : [];
    $day = earnix_market_analysis_day($now);
    $source_at = (int) ($data['quoted_at'] ?? 0);
    if ($market === 'stocks' && (!$source_at || earnix_market_analysis_day($source_at) !== $day)) {
        // The TSETMC watch response does not always carry a verified session timestamp.
        $html = earnix_maps_get('https://bourseeye.com/stocks/list', 3500000, [
            'Accept' => 'text/html', 'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36',
        ]);
        $data = earnix_maps_bourseeye($html);
        $source_at = (int) ($data['quoted_at'] ?? 0);
    }
    if (!$source_at || $source_at > $now + MINUTE_IN_SECONDS || earnix_market_analysis_day($source_at) !== $day
        || ($market === 'crypto' && $now - $source_at > 90 * MINUTE_IN_SECONDS)) {
        return [];
    }

    $rows = array_filter($data['rows'] ?? [], static function (array $row) use ($market, $day, $now): bool {
        $row_time = (int) ($row['quoted_at'] ?? 0);
        return ($row['weight'] ?? 0) > 0 && earnix_maps_market_number($row['change'] ?? null) !== null
            && ($market === 'stocks' || ($row_time > 0 && $row_time <= $now + MINUTE_IN_SECONDS
                && $now - $row_time <= 90 * MINUTE_IN_SECONDS && earnix_market_analysis_day($row_time) === $day));
    });
    if (count($rows) < 3) {
        return [];
    }
    usort($rows, static fn(array $a, array $b): int => $b['weight'] <=> $a['weight']);
    $gain = 0;
    $loss = 0;
    $weight = 0;
    $weighted = 0;
    foreach ($rows as $row) {
        $change = (float) $row['change'];
        $gain += $change >= .005 ? 1 : 0;
        $loss += $change <= -.005 ? 1 : 0;
        $weight += $row['weight'];
        $weighted += $row['weight'] * $change;
    }
    $leaders = array_map(static fn(array $row): array => [
        'symbol' => sanitize_text_field($row['symbol']),
        'change' => round((float) $row['change'], 2),
    ], array_slice($rows, 0, 3));
    return [
        'market' => $market, 'day' => $day, 'source_at' => $source_at,
        'source' => $market === 'crypto' ? 'coingecko' : ($data['source'] ?? 'tsetmc'),
        'metrics' => [
            'total' => count($rows), 'gain' => $gain, 'loss' => $loss, 'flat' => count($rows) - $gain - $loss,
            'weighted_change' => round($weighted / $weight, 2), 'leaders' => $leaders,
        ],
    ];
}

function earnix_forex_analysis_facts(array|WP_Error $snapshot, string $day): array {
    if (is_wp_error($snapshot) || $snapshot['date'] !== $day
        || count($snapshot['rows']) < 3 || count($snapshot['strength']) < 2) {
        return [];
    }
    $rows = $snapshot['rows'];
    $changes = array_column($rows, 'change');
    $gain = count(array_filter($changes, static fn(float $value): bool => $value >= .005));
    $loss = count(array_filter($changes, static fn(float $value): bool => $value <= -.005));
    usort($rows, static fn(array $a, array $b): int => abs($b['change']) <=> abs($a['change']));
    $strength = $snapshot['strength'];
    return [
        'market' => 'forex', 'day' => $day, 'source' => 'ecb',
        // The feed publishes a date. Midnight anchors that date for the signed contract.
        'source_at' => (new DateTimeImmutable($day, new DateTimeZone('Asia/Tehran')))->getTimestamp(),
        'rate_date' => $snapshot['date'], 'previous_date' => $snapshot['previous_date'],
        'metrics' => [
            'total' => count($rows), 'gain' => $gain, 'loss' => $loss, 'flat' => count($rows) - $gain - $loss,
            'weighted_change' => round(array_sum($changes) / count($changes), 4),
            'leaders' => array_map(static fn(array $row): array => ['symbol' => $row['symbol'], 'change' => $row['change']], array_slice($rows, 0, 3)),
            'currency_extremes' => array_map(static fn(array $row): array => ['code' => $row['code'], 'change' => $row['change']], [$strength[0], end($strength)]),
        ],
    ];
}

function earnix_market_analysis_request(array $facts): array {
    $planning_url = defined('EARNIX_PLAN_WEBHOOK_URL') ? EARNIX_PLAN_WEBHOOK_URL : getenv('EARNIX_PLAN_WEBHOOK_URL');
    $url = defined('EARNIX_MARKET_BRIEF_WEBHOOK_URL') ? EARNIX_MARKET_BRIEF_WEBHOOK_URL
        : preg_replace('~/earnix-financial-planning-v1/?$~D', '/earnix-market-brief-v1', (string) $planning_url, 1, $replacements);
    $key_file = defined('EARNIX_PLAN_SIGNING_KEY_FILE') ? EARNIX_PLAN_SIGNING_KEY_FILE : getenv('EARNIX_PLAN_SIGNING_KEY_FILE');
    $scheme = wp_parse_url((string) $url, PHP_URL_SCHEME);
    $local = $scheme === 'http' && wp_get_environment_type() === 'local'
        && in_array(wp_parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)
        && wp_parse_url($url, PHP_URL_USER) === null && wp_parse_url($url, PHP_URL_PASS) === null;
    if ((!defined('EARNIX_MARKET_BRIEF_WEBHOOK_URL') && !$replacements) || (!$local && $scheme !== 'https')
        || !is_string($key_file) || !is_readable($key_file) || !function_exists('openssl_sign')) {
        return [];
    }
    $contents = file_get_contents($key_file);
    $key = is_string($contents) ? openssl_pkey_get_private($contents) : false;
    $message = wp_json_encode(['purpose' => 'earnix-market-brief-v1', 'issued' => time()] + $facts);
    if (!$key || !is_string($message) || !openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256)) {
        return [];
    }
    $args = [
        'timeout' => 65, 'redirection' => 0, 'limit_response_size' => 12000,
        'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
        'body' => wp_json_encode(['message' => base64_encode($message), 'signature' => base64_encode($signature)]),
    ];
    $response = $local && !function_exists('curl_init') && function_exists('earnix_plan_local_post')
        ? earnix_plan_local_post($url, $args['body'])
        : ($local ? wp_remote_post($url, $args) : wp_safe_remote_post($url, $args));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return [];
    }
    $reply = json_decode(wp_remote_retrieve_body($response), true);
    if (($reply['market'] ?? null) !== $facts['market'] || ($reply['day'] ?? null) !== $facts['day']
        || ($reply['source_at'] ?? null) !== $facts['source_at'] || !in_array($reply['kind'] ?? '', ['model', 'data'], true)
        || !is_array($reply['lines'] ?? null)
        || count($reply['lines']) < 2 || count($reply['lines']) > 3) {
        return [];
    }
    foreach ($reply['lines'] as $line) {
        if (!is_string($line) || mb_strlen($line) < 15 || mb_strlen($line) > 260 || preg_match('/[0-9۰-۹٠-٩<>\r\n]/u', $line)) {
            return [];
        }
    }
    return $facts + ['lines' => array_values($reply['lines']), 'kind' => $reply['kind'], 'generated_at' => time()];
}

function earnix_market_analysis_get(WP_REST_Request $request): array {
    $market = $request['map'];
    $cache_key = 'earnix_daily_market_analysis_' . $market;
    $now = time();
    $day = earnix_market_analysis_day($now);
    $cached = get_transient($cache_key) ?: [];
    if (!isset($cached['kind']) || ($cached['day'] ?? '') !== $day || ($market === 'crypto' && $now - $cached['source_at'] > 90 * MINUTE_IN_SECONDS)) {
        $cached = [];
    }
    $retry = get_transient($cache_key . '_retry');
    $facts = null;
    if ($market === 'crypto' && !$cached && $retry === 'no_data') {
        // The map can receive fresh quotes while a previous empty response is cached.
        $snapshot = earnix_maps_cached_rows('earnix_market_map_v1_crypto');
        $facts = earnix_market_analysis_facts($market, $now, $snapshot);
        if ($facts) $retry = false;
    }
    $age_limit = ($cached['kind'] ?? '') === 'data' ? 5 : 30;
    if (($cached && $now - $cached['generated_at'] < $age_limit * MINUTE_IN_SECONDS) || $retry) {
        return $cached ?: ['status' => is_string($retry) ? $retry : 'pending'];
    }
    $lock_key = $cache_key . '_lock';
    $lock = (int) get_option($lock_key, 0);
    if ($lock && $lock <= $now - 2 * MINUTE_IN_SECONDS) {
        delete_option($lock_key);
    }
    if (!add_option($lock_key, $now, '', false)) {
        return $cached ?: ['status' => 'pending'];
    }
    try {
        return earnix_market_analysis_refresh($cache_key, $market, $now, $day, $cached, $facts);
    } finally {
        if ((int) get_option($lock_key, 0) === $now) {
            delete_option($lock_key);
        }
    }
}

function earnix_market_analysis_refresh(string $cache_key, string $market, int $now, string $day, array $cached, ?array $facts = null): array {
    set_transient($cache_key . '_retry', 'pending', 2 * MINUTE_IN_SECONDS);
    $facts ??= earnix_market_analysis_facts($market, $now);
    if (!$facts) {
        set_transient($cache_key . '_retry', 'no_data', 5 * MINUTE_IN_SECONDS);
        return $cached ?: ['status' => 'no_data'];
    }
    if (($cached['kind'] ?? '') === 'model' && $cached['source_at'] === $facts['source_at'] && $cached['metrics'] === $facts['metrics']) {
        set_transient($cache_key . '_retry', 'pending', 15 * MINUTE_IN_SECONDS);
        return $cached;
    }
    $brief = earnix_market_analysis_request($facts);
    if (earnix_market_analysis_day(time()) !== $day) {
        delete_transient($cache_key . '_retry');
        return ['status' => 'no_data'];
    }
    if ($brief) {
        set_transient($cache_key, $brief, DAY_IN_SECONDS);
        delete_transient($cache_key . '_retry');
        return $brief;
    }
    set_transient($cache_key . '_retry', 'unavailable', 5 * MINUTE_IN_SECONDS);
    return $cached ?: ['status' => 'unavailable'];
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/market-map/(?P<map>stocks|crypto|forex)/analysis', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => static fn(): bool => is_user_logged_in(),
        'callback' => 'earnix_market_analysis_get',
    ]);
});
