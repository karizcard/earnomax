<?php

defined('ABSPATH') || exit;

function earnix_tools_ecb_rates(bool $refresh = false): array {
    $key = 'earnix_tools_ecb_daily';
    $cache = get_transient($key) ?: ['rates' => [], 'date' => '', 'retry_at' => 0];
    if (time() < $cache['retry_at']) {
        return $cache;
    }
    if (!$refresh && $cache['rates'] && earnix_queue_feed_refresh('earnix_refresh_ecb_rates')) {
        return $cache;
    }

    $response = wp_remote_get('https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml', [
        'timeout' => 5,
        'redirection' => 0,
        'limit_response_size' => 32000,
    ]);
    $cache['retry_at'] = time() + 5 * MINUTE_IN_SECONDS;
    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200 && function_exists('simplexml_load_string')) {
        $xml = @simplexml_load_string(wp_remote_retrieve_body($response), 'SimpleXMLElement', LIBXML_NONET);
        $days = $xml ? $xml->xpath('//*[local-name()="Cube" and @time]') : [];
        if (!empty($days[0])) {
            $date = (string) $days[0]['time'];
            $rates = ['EUR' => 1.0];
            foreach ($days[0]->children() as $node) {
                $currency = (string) $node['currency'];
                $rate = (float) $node['rate'];
                if (preg_match('/^[A-Z]{3}$/D', $currency) && is_finite($rate) && $rate > 0) {
                    $rates[$currency] = $rate;
                }
            }

            if (isset($rates['USD']) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) && $date >= $cache['date'] && $date <= gmdate('Y-m-d')) {
                $cache = ['rates' => $rates, 'date' => $date, 'retry_at' => time() + HOUR_IN_SECONDS];
            }
        }
    }

    set_transient($key, $cache, 10 * DAY_IN_SECONDS);
    return $cache;
}

add_action('earnix_refresh_ecb_rates', static fn() => earnix_tools_ecb_rates(true));

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/currency-rates', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static function () {
            $ecb = earnix_tools_ecb_rates();
            $board = rest_do_request('/earnix/v1/market-board')->get_data();
            $toman = $board['rows']['usd'] ?? null;
            if (empty($ecb['rates']) && !$toman) {
                return new WP_Error('earnix_currency_unavailable', 'نرخ‌ها فعلاً در دسترس نیستند.', ['status' => 503]);
            }

            return ['ecb' => ['rates' => $ecb['rates'], 'date' => $ecb['date']], 'toman' => $toman];
        },
    ]);
});
