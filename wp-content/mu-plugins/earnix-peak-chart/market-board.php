<?php

defined('ABSPATH') || exit;

function earnix_market_board_rows(): array {
    return [
        'btc' => ['BTC/USDT', 'بیت‌کوین', '₿', 'USDT', 'تتر', 2],
        'eth' => ['ETH/USDT', 'اتریوم', 'Ξ', 'USDT', 'تتر', 2],
        'forex' => ['EUR/USD', 'نرخ مرجع یورو', '€', 'USD', 'دلار', 4],
        'xau' => ['XAU/USD', 'اونس جهانی طلا', 'Au', 'USD', 'دلار', 2],
        'usd' => ['USD/IRT', 'دلار آزاد تهران', '$', 'IRT', 'تومان', 0],
        'coin-emami' => ['سکه امامی', 'طلای داخلی', 'س', 'IRT', 'تومان', 0],
    ];
}

function earnix_market_board_icon(string $id, string $fallback): string {
    $art = match ($id) {
        'btc' => '<circle cx="12" cy="12" r="10" fill="#b65c12"/>'
            . '<path d="M9 6.8h4.2a2.5 2.5 0 0 1 0 5H9h4.8a2.7 2.7 0 0 1 0 5.4H9m1-10.4v10.4M11 5v1.8m3-1.6v1.7M11 17.2V19m3-1.8V19" transform="rotate(12 12 12)" fill="none" stroke="#fff" stroke-width="1.45" stroke-linecap="round" stroke-linejoin="round"/>',
        'eth' => '<path d="M12 2.5 5.3 12.2 12 16l6.7-3.8L12 2.5Z" fill="currentColor" opacity=".8"/>'
            . '<path d="M12 2.5v13.6l6.7-3.9L12 2.5Z" fill="currentColor"/>'
            . '<path d="m5.3 12.2 6.7-3 6.7 3L12 16l-6.7-3.8Z" fill="currentColor" opacity=".55"/>'
            . '<path d="M5.3 13.9 12 21.5l6.7-7.6-6.7 3.9-6.7-3.9Z" fill="currentColor"/>',
        'forex' => '<circle cx="16.5" cy="15.5" r="6.1" fill="currentColor" opacity=".2"/>'
            . '<path d="M19 13.2h-2.7a1.2 1.2 0 0 0 0 2.4h1.1a1.2 1.2 0 0 1 0 2.4h-2.5m2-6v7.1" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/>'
            . '<circle cx="9.5" cy="9.5" r="7" fill="#2f5c99"/>'
            . '<path d="M12.1 6.4a3.1 3.1 0 1 0 0 6.2m-5.7-4h4.1m-4.1 1.8h3.5" fill="none" stroke="#fff" stroke-width="1.25" stroke-linecap="round"/>',
        'xau' => '<path d="M9 4.5h8l2.2 2.8v4.5H6.8V7.3L9 4.5Z" fill="currentColor" opacity=".35"/>'
            . '<path d="M6.1 10.1h11.8l3.2 4.1v4.9H2.9v-4.9l3.2-4.1Z" fill="#a76b23"/>'
            . '<path d="M6.1 10.1h11.8l3.2 4.1H2.9l3.2-4.1Z" fill="#efbf63"/>'
            . '<path d="M8.2 16.7h7.6" fill="none" stroke="#fff1ce" stroke-width="1.25" stroke-linecap="round"/>',
        'usd' => '<rect x="2.2" y="5.6" width="19.6" height="12.8" rx="2.6" fill="#137768"/>'
            . '<path d="M4.6 9.5A1.5 1.5 0 0 0 6.1 8m11.8 0a1.5 1.5 0 0 0 1.5 1.5m0 5a1.5 1.5 0 0 0-1.5 1.5m-11.8 0a1.5 1.5 0 0 0-1.5-1.5" fill="none" stroke="#a9e3ce" stroke-width="1.1" stroke-linecap="round"/>'
            . '<path d="M14.2 9.6h-3a1.2 1.2 0 0 0 0 2.4h1.5a1.2 1.2 0 0 1 0 2.4H9.8M12 8.5v7" fill="none" stroke="#fff" stroke-width="1.25" stroke-linecap="round"/>',
        'coin-emami' => '<circle cx="13.8" cy="12.8" r="8" fill="#a06a26" opacity=".58"/>'
            . '<circle cx="10.6" cy="10.7" r="8.1" fill="#b27c33"/>'
            . '<circle cx="10.6" cy="10.7" r="6.4" fill="none" stroke="#f8d991" stroke-width="1"/>'
            . '<path d="m10.6 7.1 3.4 3.6-3.4 3.6-3.4-3.6 3.4-3.6Z" fill="#f3cf80"/>'
            . '<circle cx="10.6" cy="10.7" r="1.1" fill="#956223"/>',
        default => '',
    };

    return $art === '' ? esc_html($fallback) : '<svg viewBox="0 0 24 24" width="26" height="26" focusable="false">' . $art . '</svg>';
}

function earnix_market_board_read_feed(?array $config = null, bool $include_daily_range = false): array {
    $result = wp_remote_get('https://nerkhara.com/api/v1/latest.json', [
        'timeout' => 6, 'redirection' => 0, 'limit_response_size' => 250000,
    ]);
    if (is_wp_error($result) || wp_remote_retrieve_response_code($result) !== 200) {
        return [];
    }

    $payload = json_decode(wp_remote_retrieve_body($result), true);
    if (($payload['api'] ?? null) !== 'nerkhara/v1' || !is_array($payload['items'] ?? null)) {
        return [];
    }

    $config = $config ?? earnix_market_board_rows();
    $rows = [];
    foreach ($payload['items'] as $item) {
        $id = $item['id'] ?? null;
        $price = $item['price'] ?? null;
        $date = $item['updated_utc'] ?? null;
        if (!is_string($id) || $id === 'forex' || !isset($config[$id]) || ($item['unit'] ?? null) !== $config[$id][3]
            || !is_numeric($price) || !is_finite((float) $price) || $price <= 0 || !is_string($date)
            || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|\+00:00)?$/D', $date)) {
            continue;
        }

        $timestamp = strtotime(substr($date, 0, 19) . 'Z');
        if (!$timestamp || $timestamp > time() + 60 || gmdate('Y-m-d\TH:i:s', $timestamp) !== substr($date, 0, 19)) {
            continue;
        }

        $change = $item['change_pct'] ?? null;
        $rows[$id] = [
            'price' => (float) $price,
            'change' => is_numeric($change) && is_finite((float) $change) ? (float) $change : null,
            'timestamp' => $timestamp,
            'stale' => !empty($item['stale']),
        ];
        if ($include_daily_range) {
            $low = $item['low_24h'] ?? null;
            $high = $item['high_24h'] ?? null;
            if (is_numeric($low) && is_numeric($high) && is_finite((float) $high) && $low > 0 && $high >= $low) {
                $rows[$id]['low_24h'] = (float) $low;
                $rows[$id]['high_24h'] = (float) $high;
            }
        }
    }

    return $rows;
}

function earnix_refresh_market_board_rows(): array {
    $key = 'earnix_market_board';
    $cache = get_transient($key) ?: ['rows' => [], 'retry_at' => 0];
    if (time() >= $cache['retry_at']) {
        $fresh = earnix_market_board_read_feed();
        foreach ($cache['rows'] as $id => $old) {
            if (!isset($fresh[$id]) || $fresh[$id]['timestamp'] < $old['timestamp']) {
                $fresh[$id] = $old;
                $fresh[$id]['stale'] = true;
            }
        }
        $interval = count(array_filter($fresh, static fn($row) => !$row['stale'])) === 5 ? 300 : 60;
        $cache = ['rows' => $fresh, 'retry_at' => time() + $interval];
        set_transient($key, $cache, 2 * DAY_IN_SECONDS);
    }
    return $cache;
}

add_action('earnix_refresh_market_board', 'earnix_refresh_market_board_rows');

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/market-board', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static function () {
            $cache = get_transient('earnix_market_board') ?: ['rows' => [], 'retry_at' => 0];
            $now = time();
            if ($now >= $cache['retry_at']
                && (!$cache['rows'] || !earnix_queue_feed_refresh('earnix_refresh_market_board'))) {
                $cache = earnix_refresh_market_board_rows();
            }
            $rows = $cache['rows'];
            foreach ($rows as &$row) {
                $row['stale'] = $row['stale'] || $row['timestamp'] < $now - 30 * MINUTE_IN_SECONDS;
            }
            unset($row);

            return $rows ? rest_ensure_response(['rows' => $rows]) : new WP_Error(
                'earnix_market_board_unavailable', 'داده‌های بازار در دسترس نیستند.', ['status' => 503]
            );
        },
    ]);
});

add_action('wp_enqueue_scripts', static function (): void {
    if (!is_front_page()) {
        return;
    }
    $dir = __DIR__ . '/';
    $url = plugin_dir_url(__FILE__);
    wp_enqueue_style('earnix-market-board', $url . 'market-board.css', ['earnix-home-sections'], (string) filemtime($dir . 'market-board.css'));
    wp_enqueue_script('earnix-market-board', $url . 'market-board.js', [], (string) filemtime($dir . 'market-board.js'), true);
}, 20);

add_action('wp_footer', static function (): void {
    if (!is_front_page()) {
        return;
    }
    ?>
    <template id="earnix-market-board-template">
        <div class="earnix-market-board" data-market-board="<?php echo esc_url(rest_url('earnix/v1/market-board')); ?>"
            data-forex="<?php echo esc_url(add_query_arg('market', 'forex', rest_url('earnix/v1/market-history'))); ?>">
            <div class="earnix-market-board__panel">
                <div class="earnix-market-board__bar">
                    <p class="earnix-market-board__status" data-board-status data-state="loading" role="status">در حال دریافت نرخ‌ها</p>
                    <a class="earnix-market-board__directory" href="<?php echo esc_url(home_url('/live-data/')); ?>">
                        همه داده‌ها <span aria-hidden="true">←</span>
                    </a>
                </div>
                <table class="earnix-market-board__table" role="table" aria-label="آخرین نرخ‌های بازار" aria-describedby="earnix-market-board-note">
                    <thead role="rowgroup"><tr role="row">
                        <th scope="col" role="columnheader">نماد</th>
                        <th scope="col" role="columnheader">آخرین قیمت</th>
                        <th scope="col" role="columnheader">تغییر</th>
                        <th scope="col" role="columnheader">قیمت مبنا</th>
                        <th scope="col" role="columnheader">تغییر مبلغی</th>
                        <th scope="col" role="columnheader">آخرین ثبت</th>
                    </tr></thead>
                    <tbody role="rowgroup">
                    <?php foreach (earnix_market_board_rows() as $id => [$symbol, $name, $icon, , $unit, $digits]) : ?>
                        <tr role="row" data-board-symbol="<?php echo esc_attr($id); ?>" data-digits="<?php echo (int) $digits; ?>">
                            <th scope="row" role="rowheader">
                                <span class="earnix-market-board__identity">
                                    <span class="earnix-market-board__icon" aria-hidden="true"><?php echo earnix_market_board_icon($id, $icon); ?></span>
                                    <span><bdi><?php echo esc_html($symbol); ?></bdi><small><?php echo esc_html($name); ?></small></span>
                                </span>
                            </th>
                            <td role="cell" class="earnix-market-board__quote"><bdi data-board-price>—</bdi> <small><?php echo esc_html($unit); ?></small></td>
                            <td role="cell" class="earnix-market-board__movement"><bdi class="earnix-market-board__change" data-board-change>—</bdi></td>
                            <td role="cell" class="earnix-market-board__comparison earnix-market-board__comparison--base"><small aria-hidden="true">قیمت مبنا</small> <bdi dir="ltr" data-board-base>—</bdi></td>
                            <td role="cell" class="earnix-market-board__comparison earnix-market-board__comparison--difference"><small aria-hidden="true">تغییر مبلغی</small> <bdi dir="ltr" data-board-difference>—</bdi></td>
                            <td role="cell" class="earnix-market-board__date"><time data-board-time>—</time><small data-board-stale hidden>آخرین نرخ موجود</small></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p id="earnix-market-board-note" class="earnix-market-board__note">تغییرها ۲۴ ساعته‌اند. تغییر نرخ مرجع یورو نسبت به آخرین روز کاری محاسبه می‌شود. علامت ≈ یعنی مقدار از درصد تغییر محاسبه شده است. زمان‌ها به وقت تهران‌اند.</p>
        </div>
    </template>
    <?php
});
