<?php

defined('ABSPATH') || exit;

const EARNIX_FOREX_PAGE = 'forex-market-map';
const EARNIX_FOREX_ECB_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';
const EARNIX_FOREX_ECB_INFO = 'https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html';
const EARNIX_FOREX_MAJOR = ['EUR', 'GBP', 'AUD', 'NZD', 'USD', 'CAD', 'CHF', 'JPY'];

function earnix_forex_install_page(): bool {
    $existing = get_page_by_path(EARNIX_FOREX_PAGE, OBJECT, 'page');
    if ($existing) return $existing->post_status === 'publish';
    $now = time();
    $installing = (int) get_option('earnix_forex_page_installing', 0);
    if ($installing && $installing < $now - 5 * MINUTE_IN_SECONDS) delete_option('earnix_forex_page_installing');
    if (!add_option('earnix_forex_page_installing', $now, '', false)) return false;
    try {
        $existing = get_page_by_path(EARNIX_FOREX_PAGE, OBJECT, 'page');
        if ($existing) return $existing->post_status === 'publish';
        if (wp_unique_post_slug(EARNIX_FOREX_PAGE, 0, 'publish', 'page', 0) !== EARNIX_FOREX_PAGE) return false;
        $id = wp_insert_post([
            'post_type' => 'page', 'post_status' => 'publish', 'post_name' => EARNIX_FOREX_PAGE,
            'post_title' => earnix_live_pages()[EARNIX_FOREX_PAGE]['name'], 'comment_status' => 'open', 'ping_status' => 'closed',
        ], true);
        return !is_wp_error($id) && $id > 0 && get_post_field('post_name', $id) === EARNIX_FOREX_PAGE;
    } finally {
        delete_option('earnix_forex_page_installing');
    }
}

add_action('admin_init', static function (): void {
    if (!get_option('earnix_forex_page_installed_v1') && current_user_can('manage_options') && earnix_forex_install_page()) {
        update_option('earnix_forex_page_installed_v1', true, false);
    }
});

function earnix_forex_currencies(): array {
    // Ordering keeps familiar quote conventions, such as EUR/USD, USD/CAD and USD/JPY.
    return ['EUR' => 'یورو', 'GBP' => 'پوند انگلیس', 'AUD' => 'دلار استرالیا', 'NZD' => 'دلار نیوزیلند',
        'USD' => 'دلار آمریکا', 'CAD' => 'دلار کانادا', 'CHF' => 'فرانک سوئیس', 'JPY' => 'ین ژاپن',
        'BRL' => 'رئال برزیل', 'CNY' => 'یوان چین', 'CZK' => 'کرون چک', 'DKK' => 'کرون دانمارک',
        'HKD' => 'دلار هنگ‌کنگ', 'HUF' => 'فورینت مجارستان', 'IDR' => 'روپیه اندونزی', 'ILS' => 'شِکِل اسرائیل',
        'INR' => 'روپیه هند', 'ISK' => 'کرون ایسلند', 'KRW' => 'وون کره جنوبی', 'MXN' => 'پزو مکزیک',
        'MYR' => 'رینگیت مالزی', 'NOK' => 'کرون نروژ', 'PHP' => 'پزو فیلیپین', 'PLN' => 'زلوتی لهستان',
        'RON' => 'لئو رومانی', 'SEK' => 'کرون سوئد', 'SGD' => 'دلار سنگاپور', 'THB' => 'بات تایلند',
        'TRY' => 'لیر ترکیه', 'ZAR' => 'رَند آفریقای جنوبی'];
}

function earnix_forex_observations(string $body): array {
    if ($body === '' || !function_exists('simplexml_load_string')) return [];
    $xml = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET);
    if ($xml === false) return [];
    $xml->registerXPathNamespace('gesmes', 'http://www.gesmes.org/xml/2002-08-01');
    $xml->registerXPathNamespace('fx', 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref');
    $currencies = earnix_forex_currencies();
    $required = array_flip(EARNIX_FOREX_MAJOR);
    $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $observations = [];
    foreach ($xml->xpath('/gesmes:Envelope/fx:Cube/fx:Cube[@time]') ?: [] as $node) {
        $date = (string) $node['time'];
        if ($date > $today || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            || gmdate('Y-m-d', strtotime($date . ' UTC')) !== $date) continue;
        $rates = ['EUR' => 1.0];
        foreach ($node->children('http://www.ecb.int/vocabulary/2002-08-01/eurofxref') as $entry) {
            $attributes = $entry->attributes();
            $code = (string) $attributes['currency'];
            $rate = (string) $attributes['rate'];
            if ($code !== 'EUR' && isset($currencies[$code]) && is_numeric($rate) && is_finite((float) $rate) && $rate > 0) {
                $rates[$code] = (float) $rate;
            }
        }
        if (!array_diff_key($required, $rates)) $observations[$date] = $rates;
    }
    ksort($observations);
    return array_slice($observations, -30, null, true);
}

function earnix_forex_build_snapshot(array $observations): array {
    if (count($observations) < 2) return [];
    $dates = array_keys($observations);
    $recent = $observations[$dates[count($dates) - 1]];
    $previous = $observations[$dates[count($dates) - 2]];
    $names = earnix_forex_currencies();
    $codes = array_keys(array_intersect_key($names, $recent, $previous));
    $rows = [];
    foreach ($codes as $index => $base) {
        foreach (array_slice($codes, $index + 1) as $quote) {
            $last = $recent[$quote] / $recent[$base];
            $before = $previous[$quote] / $previous[$base];
            $rows[] = [
                'symbol' => $base . '/' . $quote, 'base' => $base, 'quote' => $quote,
                'group' => in_array('USD', [$base, $quote], true) ? 'major' : 'cross',
                'price' => round($last, 8), 'previous' => round($before, 8), 'change' => round(100 * ($last / $before - 1), 4),
            ];
        }
    }
    $strength = [];
    foreach ($codes as $base) {
        $moves = [];
        foreach ($codes as $quote) {
            if ($quote !== $base) $moves[] = log(($recent[$quote] / $recent[$base]) / ($previous[$quote] / $previous[$base]));
        }
        $strength[] = ['code' => $base, 'name' => $names[$base], 'change' => round(100 * expm1(array_sum($moves) / count($moves)), 4)];
    }
    usort($strength, static fn(array $a, array $b): int => $b['change'] <=> $a['change']);
    return ['date' => end($dates), 'previous_date' => $dates[count($dates) - 2], 'dates' => $dates, 'rates' => array_values($observations),
        'names' => array_intersect_key($names, $recent, $previous), 'rows' => $rows, 'strength' => $strength];
}

function earnix_forex_market_snapshot(): array|WP_Error {
    $key = 'earnix_forex_map_ecb_v2';
    $cached = get_transient($key) ?: [];
    $now = time();
    if (($cached['retry_at'] ?? 0) <= $now) {
        $lock = $key . '_lock';
        $held = (int) get_option($lock, 0);
        if ($held && $held < $now - MINUTE_IN_SECONDS) delete_option($lock);
        if (add_option($lock, $now, '', false)) {
            try {
                $cached = get_transient($key) ?: [];
                if (($cached['retry_at'] ?? 0) <= $now) {
                    $response = wp_safe_remote_get(EARNIX_FOREX_ECB_URL, [
                        'timeout' => 9, 'redirection' => 1, 'limit_response_size' => 220000, 'headers' => ['Accept' => 'application/xml, text/xml'],
                    ]);
                    $body = !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200 ? wp_remote_retrieve_body($response) : '';
                    $snapshot = earnix_forex_build_snapshot(earnix_forex_observations($body));
                    if ($snapshot && $snapshot['date'] >= ($cached['date'] ?? '')) {
                        $cached = $snapshot + ['stale' => false, 'retry_at' => $now + 30 * MINUTE_IN_SECONDS];
                    } else {
                        $cached['stale'] = true;
                        $cached['retry_at'] = $now + 5 * MINUTE_IN_SECONDS;
                    }
                    set_transient($key, $cached, 14 * DAY_IN_SECONDS);
                }
            } finally {
                delete_option($lock);
            }
        }
    }
    if (empty($cached['rows'])) {
        return new WP_Error('earnix_forex_unavailable', 'نرخ مرجع فارکس فعلاً در دسترس نیست.', ['status' => 503]);
    }
    $cached['stale'] = $cached['stale'] || $cached['date'] < gmdate('Y-m-d', $now - 5 * DAY_IN_SECONDS);
    unset($cached['retry_at']);
    $catalog = ['EUR/USD' => 'eurusd', 'GBP/USD' => 'gbpusd', 'USD/JPY' => 'usdjpy'];
    foreach ($cached['rows'] as &$row) {
        if (isset($catalog[$row['symbol']])) $row['detail_url'] = earnix_live_symbol_url($catalog[$row['symbol']]);
    }
    unset($row);
    return $cached;
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/market-map/forex', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => static fn(): bool => is_user_logged_in(),
        'callback' => 'earnix_forex_market_snapshot',
    ]);
});
