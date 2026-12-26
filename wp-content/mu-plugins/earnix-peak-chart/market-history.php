<?php

defined('ABSPATH') || exit;

function earnix_peak_market_sources(): array {
    return [
        'forex' => [
            'button' => 'فارکس', 'title' => 'یورو به دلار (EUR/USD)', 'unit' => 'دلار به‌ازای هر یورو', 'decimals' => 4,
            'source' => 'بانک مرکزی اروپا', 'credit' => 'https://data.ecb.europa.eu/data/datasets/EXR/EXR.D.USD.EUR.SP00.A',
            'url' => 'https://data-api.ecb.europa.eu/service/data/EXR/D.USD.EUR.SP00.A?format=csvdata&lastNObservations=270',
            'date_column' => 'TIME_PERIOD', 'value_column' => 'OBS_VALUE',
        ],
        'stocks' => [
            'button' => 'بورس', 'title' => 'شاخص بورس آمریکا (S&P 500)', 'unit' => 'واحد شاخص', 'decimals' => 2,
            'source' => 'BOLD Report', 'credit' => 'https://bold.report/data-api',
            'url' => 'https://bold.report/api/v1/performance/bold-macro.csv', 'date_column' => 'date', 'value_column' => 'sp500',
        ],
        'gold' => [
            'button' => 'طلا', 'title' => 'طلای جهانی (XAU/USD)', 'unit' => 'دلار به‌ازای هر اونس تروا', 'decimals' => 2,
            'source' => 'BOLD Report', 'credit' => 'https://bold.report/data-api',
            'url' => 'https://bold.report/api/v1/combined/all-gold.csv', 'date_column' => 'date', 'value_column' => 'price',
        ],
        'crypto' => [
            'button' => 'صرافی', 'title' => 'بیت‌کوین به دلار (BTC/USD)', 'unit' => 'دلار به‌ازای هر بیت‌کوین', 'decimals' => 2,
            'source' => 'Kraken', 'credit' => 'https://docs.kraken.com/api-reference/market-data/get-ohlc-data',
            'url' => 'https://api.kraken.com/0/public/OHLC?pair=XBTUSD&interval=1440',
        ],
        'tehran-dollar' => [
            'button' => 'دلار آزاد', 'title' => 'دلار بازار آزاد تهران', 'unit' => 'تومان', 'decimals' => 0,
            'url' => 'https://nerkhara.com/api/v1/history/usd.json', 'local_id' => 'usd',
        ],
        'tehran-stocks' => [
            'button' => 'بورس', 'title' => 'شاخص کل بورس تهران', 'unit' => 'واحد شاخص', 'decimals' => 0,
        ],
        'tehran-gold' => [
            'button' => 'طلا', 'title' => 'طلای ۱۸ عیار بازار تهران', 'unit' => 'تومان به‌ازای هر گرم', 'decimals' => 0,
            'url' => 'https://nerkhara.com/api/v1/history/gold-18k.json', 'local_id' => 'gold-18k',
        ],
        'tehran-coin' => [
            'button' => 'سکه تمام', 'title' => 'سکه تمام امامی بازار تهران', 'unit' => 'تومان به‌ازای هر سکه', 'decimals' => 0,
            'url' => 'https://nerkhara.com/api/v1/history/coin-emami.json', 'local_id' => 'coin-emami',
        ],
    ];
}

function earnix_peak_daily_observations(string $body, array $source): array {
    $observations = [];
    $today = gmdate('Y-m-d');
    if (isset($source['date_column'])) {
        $lines = preg_split('/\r\n|\n|\r/', trim($body));
        $header = str_getcsv(array_shift($lines), ',', '"', '');
        $date = array_search($source['date_column'], $header, true);
        $value = array_search($source['value_column'], $header, true);
        if ($date === false || $value === false) {
            return [];
        }
        foreach ($lines as $line) {
            $row = str_getcsv($line, ',', '"', '');
            if (isset($row[$date], $row[$value]) && is_numeric($row[$value])) {
                $observations[$row[$date]] = (float) $row[$value];
            }
        }
    } elseif (isset($source['local_id'])) {
        $id = $source['local_id'];
        $points = earnix_symbol_history_points($body, $id, earnix_live_catalog()[$id], $source);
        $start = gmdate('Y-m-d', time() - 365 * DAY_IN_SECONDS);
        foreach ($points as $date => $price) {
            if ($date >= $start && is_numeric($price)) {
                $observations[$date] = (float) $price;
            }
        }
    } else {
        $payload = json_decode($body, true);
        // The last candle is still forming; only use completed daily closes.
        $candles = $payload['result']['XXBTZUSD'] ?? [];
        if (!empty($payload['error']) || !is_array($candles)) {
            return [];
        }
        foreach (array_slice($candles, 0, -1) as $row) {
            if (isset($row[0], $row[4]) && is_int($row[0]) && is_numeric($row[4])) {
                $observations[gmdate('Y-m-d', $row[0])] = (float) $row[4];
            }
        }
    }

    $observations = array_filter($observations, static function (float $value, $date) use ($today): bool {
        return is_finite($value) && $value > 0 && is_string($date) && $date <= $today
            && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            && gmdate('Y-m-d', strtotime($date . ' UTC')) === $date;
    }, ARRAY_FILTER_USE_BOTH);
    ksort($observations);
    return $observations;
}

function earnix_peak_market_periods(array $observations): array {
    if (!$observations) {
        return [];
    }

    $last_day = strtotime(array_key_last($observations) . ' UTC');
    $periods = ['week' => [], 'month' => [], 'year' => []];
    $year_start = gmdate('Y-m-d', $last_day - 364 * DAY_IN_SECONDS);
    $month_start = gmdate('Y-m-d', $last_day - 29 * DAY_IN_SECONDS);
    $week_start = gmdate('Y-m-d', $last_day - 6 * DAY_IN_SECONDS);
    foreach ($observations as $date => $value) {
        if ($date < $year_start) {
            continue;
        }
        $point = [$date, $value];
        // Use the most recent observation of each ISO week on the yearly chart.
        $periods['year'][gmdate('o-W', strtotime($date . ' UTC'))] = $point;
        if ($date >= $month_start) {
            $periods['month'][] = $point;
        }
        if ($date >= $week_start) {
            $periods['week'][] = $point;
        }
    }
    $periods['year'] = array_values($periods['year']);
    return $periods;
}

function earnix_peak_refresh_market_history(string $market): array {
    $source = earnix_peak_market_sources()[$market];
    $cache_key = 'earnix_peak_history_' . $market;
    $snapshot = get_transient($cache_key) ?: [];
    $cache_duration = !empty($snapshot['stale']) || empty($snapshot['periods']) ? MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS;
    if (($snapshot['checkedAt'] ?? 0) + $cache_duration <= time()) {
        $observations = [];
        if ($market === 'tehran-stocks') {
            $observations = earnix_plan_stock_history()['points'] ?? [];
        } else {
            $response = wp_remote_get($source['url'], ['timeout' => 6, 'redirection' => 0, 'limit_response_size' => 750000]);
            if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                $observations = earnix_peak_daily_observations(wp_remote_retrieve_body($response), $source);
            }
        }
        $periods = earnix_peak_market_periods($observations);

        // Tehran's trading calendar may leave several weeks without a published close.
        $minimum_weeks = $market === 'tehran-stocks' ? 26 : 50;
        $minimum_week_observations = $market === 'tehran-stocks' ? 1 : 2;
        if (count($periods['year'] ?? []) >= $minimum_weeks && count($periods['month']) >= 2
            && count($periods['week']) >= $minimum_week_observations) {
            $latest = array_key_last($observations);
            if (empty($snapshot['latest']) || $latest >= $snapshot['latest']) {
                $snapshot = ['periods' => $periods, 'latest' => $latest, 'stale' => false];
            } else {
                $snapshot['stale'] = true;
            }
        } elseif (!empty($snapshot['periods'])) {
            $snapshot['stale'] = true;
        }
        $snapshot['checkedAt'] = time();
        set_transient($cache_key, $snapshot, 14 * DAY_IN_SECONDS);
    }
    return $snapshot;
}

add_action('earnix_refresh_market_history', 'earnix_peak_refresh_market_history');

function earnix_peak_local_quote(string $id, int $now): ?array {
    $board = get_transient('earnix_market_board') ?: [];
    $quote = $board['rows'][$id] ?? [];
    $local_cache = get_transient('earnix_live_local') ?: [];
    $local = $local_cache['rows'][$id] ?? [];
    if (($local['timestamp'] ?? 0) > ($quote['timestamp'] ?? 0)) {
        $quote = $local;
    }

    $time = $quote['timestamp'] ?? 0;
    if ($time < $now - 10 * MINUTE_IN_SECONDS || !empty($quote['stale'])) {
        $quote_cache = $id === 'gold-18k' ? $local_cache : $board;
        if (($quote_cache['retry_at'] ?? 0) <= $now) {
            earnix_queue_feed_refresh($id === 'gold-18k' ? 'earnix_refresh_live_local' : 'earnix_refresh_market_board');
        }
    }
    if ($time < $now - DAY_IN_SECONDS || $time > $now + MINUTE_IN_SECONDS || empty($quote['price'])) {
        return null;
    }
    return [
        'price' => $quote['price'], 'timestamp' => $time,
        'stale' => !empty($quote['stale']) || $time < $now - 30 * MINUTE_IN_SECONDS,
    ];
}

function earnix_peak_market_history(WP_REST_Request $request) {
    $market = $request->get_param('market');
    $snapshot = get_transient('earnix_peak_history_' . $market) ?: [];
    $now = time();
    $local_id = earnix_peak_market_sources()[$market]['local_id'] ?? null;
    $quote = $local_id !== null ? earnix_peak_local_quote($local_id, $now) : null;
    $cache_duration = !empty($snapshot['stale']) || empty($snapshot['periods']) ? MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS;
    if (($snapshot['checkedAt'] ?? 0) + $cache_duration <= $now) {
        if (!empty($snapshot['periods']) && earnix_queue_feed_refresh('earnix_refresh_market_history', [$market])) {
            $snapshot['stale'] = true;
        } else {
            $snapshot = earnix_peak_refresh_market_history($market);
        }
    }

    if (empty($snapshot['periods'])) {
        if ($quote !== null) {
            return rest_ensure_response(['periods' => ['week' => [], 'month' => [], 'year' => []], 'quote' => $quote, 'stale' => true]);
        }
        return new WP_Error('earnix_history_unavailable', 'تاریخچهٔ این بازار در دسترس نیست.', ['status' => 503]);
    }

    $snapshot['stale'] = $snapshot['stale'] || $snapshot['latest'] < gmdate('Y-m-d', $now - 5 * DAY_IN_SECONDS);
    if ($quote !== null && gmdate('Y-m-d', $quote['timestamp']) >= $snapshot['latest']) {
        $snapshot['quote'] = $quote;
    }
    return rest_ensure_response($snapshot);
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/market-history', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'earnix_peak_market_history',
        'permission_callback' => '__return_true',
        'args' => [
            'market' => ['type' => 'string', 'enum' => array_keys(earnix_peak_market_sources()), 'required' => true],
        ],
    ]);
});
