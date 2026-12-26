<?php

defined('ABSPATH') || exit;

function earnix_live_local_rows(): array {
    $config = [];
    foreach (earnix_live_catalog() as $key => [$symbol, $label, , $unit, $feed]) {
        if ($feed === 'local') {
            $config[$key] = [$symbol, $label, '', $unit];
        }
    }
    return earnix_market_board_read_feed($config, true);
}

function earnix_live_order_rows(): array {
    $pairs = earnix_live_kraken_pairs();
    $url = add_query_arg('pair', implode(',', array_column($pairs, 0)), 'https://api.kraken.com/0/public/Ticker');
    $response = wp_remote_get($url, ['timeout' => 6, 'redirection' => 0, 'limit_response_size' => 40000]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return [];
    }
    $payload = json_decode(wp_remote_retrieve_body($response), true);
    if (!empty($payload['error']) || !is_array($payload['result'] ?? null)) {
        return [];
    }

    $now = time();
    $rows = [];
    foreach ($pairs as $id => [$query, $key]) {
        $item = $payload['result'][$key] ?? $payload['result'][$query] ?? [];
        $bid = (float) ($item['b'][0] ?? 0);
        $ask = (float) ($item['a'][0] ?? 0);
        $last = (float) ($item['c'][0] ?? 0);
        if (!is_finite($bid) || !is_finite($ask) || !is_finite($last) || $last <= 0 || $bid <= 0 || $ask < $bid) {
            continue;
        }
        $rows[$id] = ['price' => $last, 'bid' => $bid, 'ask' => $ask, 'timestamp' => $now, 'stale' => false];
    }
    return $rows;
}

function earnix_live_refresh_feed(string $key, callable $fetch, int $interval): array {
    $cache = get_transient($key) ?: ['rows' => [], 'retry_at' => 0];
    if (time() >= $cache['retry_at']) {
        $fresh = $fetch();
        $retry = $fresh ? $interval : min($interval, 60);
        foreach ($cache['rows'] as $id => $old) {
            if (!isset($fresh[$id]) || $fresh[$id]['timestamp'] < $old['timestamp']) {
                $fresh[$id] = $old;
                $fresh[$id]['stale'] = true;
            }
        }
        $cache = ['rows' => $fresh, 'retry_at' => time() + $retry];
        set_transient($key, $cache, 2 * DAY_IN_SECONDS);
    }
    return $cache;
}

add_action('earnix_refresh_live_local', static fn() => earnix_live_refresh_feed('earnix_live_local', 'earnix_live_local_rows', 120));
add_action('earnix_refresh_live_orders', static fn() => earnix_live_refresh_feed('earnix_live_orders', 'earnix_live_order_rows', 30));

function earnix_live_cached_feed(string $key, string $hook, callable $fetch, int $interval, int $max_age) {
    $cache = get_transient($key) ?: ['rows' => [], 'retry_at' => 0];
    $now = time();
    if ($now >= $cache['retry_at'] && (!$cache['rows'] || !earnix_queue_feed_refresh($hook))) {
        $cache = earnix_live_refresh_feed($key, $fetch, $interval);
    }
    $rows = $cache['rows'];
    foreach ($rows as &$row) {
        $row['stale'] = $row['stale'] || $row['timestamp'] < $now - $max_age;
    }
    unset($row);
    return $rows ? ['rows' => $rows] : new WP_Error('earnix_live_unavailable', 'دادهٔ بازار فعلاً در دسترس نیست.', ['status' => 503]);
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/live-local', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static fn() => earnix_live_cached_feed('earnix_live_local', 'earnix_refresh_live_local', 'earnix_live_local_rows', 120, 30 * MINUTE_IN_SECONDS),
    ]);
    register_rest_route('earnix/v1', '/live-orderbook', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static fn() => earnix_live_cached_feed('earnix_live_orders', 'earnix_refresh_live_orders', 'earnix_live_order_rows', 30, 2 * MINUTE_IN_SECONDS),
    ]);
});
