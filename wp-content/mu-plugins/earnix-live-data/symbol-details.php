<?php

defined('ABSPATH') || exit;

function earnix_symbol_requested(): string {
    return isset($_GET['symbol']) && is_string($_GET['symbol']) ? sanitize_key(wp_unslash($_GET['symbol'])) : '';
}

function earnix_symbol_current(): ?array {
    if ((earnix_live_current()['view'] ?? null) !== 'symbols') {
        return null;
    }
    $key = earnix_symbol_requested();
    $asset = earnix_live_catalog()[$key] ?? null;
    return $asset ? ['key' => $key, 'asset' => $asset] : null;
}

function earnix_symbol_quote_source(array $asset): array {
    return match ($asset[4]) {
        'local' => ['نرخ‌آرا', 'https://nerkhara.com/en/api/'],
        'kraken' => ['بازار نقدی Kraken', 'https://docs.kraken.com/api-reference/market-data/get-ticker-information'],
        'reference' => ['بانک مرکزی اروپا', 'https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html'],
        'history' => ['BOLD Report', 'https://bold.report/data-api'],
        'official' => ['صفحهٔ ناشر شاخص', $asset[6]],
    };
}

function earnix_symbol_history_source(string $key, array $asset): ?array {
    [$name, $credit] = earnix_symbol_quote_source($asset);
    switch ($asset[4]) {
        case 'local':
            return ['name' => $name, 'credit' => $credit, 'measure' => 'میانگین روزانه', 'url' => "https://nerkhara.com/api/v1/history/{$key}.json"];
        case 'kraken':
            [$pair, $result_key] = earnix_live_kraken_pairs()[$key];
            return [
                'name' => 'Kraken', 'credit' => 'https://docs.kraken.com/api-reference/market-data/get-ohlc-data',
                'measure' => 'قیمت پایانی روزانه', 'url' => "https://api.kraken.com/0/public/OHLC?pair={$pair}&interval=1440", 'result_key' => $result_key, 'pair' => $pair,
            ];
        case 'reference':
            return ['name' => $name, 'credit' => $credit, 'measure' => 'نرخ مرجع روزانه',
                'url' => 'https://data-api.ecb.europa.eu/service/data/EXR/D.USD+GBP+JPY.EUR.SP00.A?format=csvdata&lastNObservations=270'];
        case 'history':
            return earnix_peak_market_sources()['stocks'] + ['name' => $name, 'measure' => 'مقدار روزانهٔ شاخص'];
        default:
            return null;
    }
}

function earnix_symbol_cached_quote(string $key, string $feed): array {
    $cache_key = match ($feed) {
        'local' => 'earnix_live_local',
        'kraken' => 'earnix_live_orders',
        default => null,
    };
    if (!$cache_key) {
        return [];
    }
    $quote = get_transient($cache_key)['rows'][$key] ?? [];
    if (!$quote) {
        return [];
    }
    $max_age = $feed === 'local' ? 30 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS;
    $quote['stale'] = !empty($quote['stale']) || $quote['timestamp'] < time() - $max_age;
    return $quote;
}

function earnix_symbol_ecb_points(string $body, string $key): array {
    $lines = preg_split('/\r\n|\n|\r/', trim($body));
    $header = str_getcsv(array_shift($lines), ',', '"', '');
    $day = array_search('TIME_PERIOD', $header, true);
    $currency = array_search('CURRENCY', $header, true);
    $value = array_search('OBS_VALUE', $header, true);
    if ($day === false || $currency === false || $value === false) {
        return [];
    }
    $rates = [];
    foreach ($lines as $line) {
        $row = str_getcsv($line, ',', '"', '');
        if (isset($row[$day], $row[$currency], $row[$value]) && is_numeric($row[$value]) && $row[$value] > 0) {
            $rates[$row[$day]][$row[$currency]] = (float) $row[$value];
        }
    }
    $points = [];
    foreach ($rates as $date => $rate) {
        $price = match ($key) {
            'eurusd' => $rate['USD'] ?? null,
            'gbpusd' => isset($rate['GBP'], $rate['USD']) ? $rate['USD'] / $rate['GBP'] : null,
            'usdjpy' => isset($rate['JPY'], $rate['USD']) ? $rate['JPY'] / $rate['USD'] : null,
        };
        if ($price !== null) {
            $points[$date] = $price;
        }
    }
    return $points;
}

function earnix_symbol_history_points(string $body, string $key, array $asset, array $source): array {
    if ($asset[4] === 'reference') {
        return earnix_symbol_ecb_points($body, $key);
    }
    if ($asset[4] === 'history') {
        return earnix_peak_daily_observations($body, $source);
    }
    $payload = json_decode($body, true);
    $points = [];
    if ($asset[4] === 'local') {
        $unit = ['IRT' => 'toman', 'USD' => 'US dollar', 'USDT' => 'Tether (USDT)'][$asset[3]] ?? null;
        if (($payload['api'] ?? null) !== 'nerkhara/v1' || ($payload['id'] ?? null) !== $key
            || ($payload['unit'] ?? null) !== $unit || !is_array($payload['points'] ?? null)) {
            return [];
        }
        foreach ($payload['points'] as $point) {
            if (is_string($point[0] ?? null) && isset($point[1])) {
                $points[$point[0]] = $point[1];
            }
        }
    } else {
        foreach (earnix_symbol_kraken_candles($payload, $source) as [$date, , , , $close]) {
            $points[$date] = $close;
        }
    }
    return $points;
}

function earnix_symbol_kraken_candles(mixed $payload, array $source): array {
    if (!is_array($payload)) return [];
    $rows = $payload['result'][$source['result_key']] ?? $payload['result'][$source['pair']] ?? null;
    if (!empty($payload['error']) || !is_array($rows)) {
        return [];
    }
    $candles = [];
    foreach (array_slice($rows, 0, -1) as $row) {
        if (!is_int($row[0] ?? null) || count($row) < 5) continue;
        $values = array_slice($row, 1, 4);
        if (count(array_filter($values, static fn($value) => is_numeric($value) && is_finite((float) $value) && $value > 0)) !== 4) continue;
        [$open, $high, $low, $close] = array_map('floatval', $values);
        if ($low > min($open, $close) || $high < max($open, $close)) continue;
        $candles[] = [gmdate('Y-m-d', $row[0]), $open, $high, $low, $close];
    }
    return $candles;
}

function earnix_symbol_refresh_history(string $key): array {
    // The local BTC benchmark is denominated in USDT, separate from the catalog's BTC/USD.
    $provider_key = $key === 'btc-usdt' ? 'btc' : $key;
    $asset = $key === 'btc-usdt' ? ['BTC/USDT', 'بیت‌کوین', 'crypto', 'USDT', 'local'] : (earnix_live_catalog()[$key] ?? null);
    $source = $asset ? earnix_symbol_history_source($provider_key, $asset) : null;
    if (!$source) {
        return [];
    }
    $cache_key = 'earnix_symbol_history_v2_' . $key;
    $snapshot = get_transient($cache_key) ?: [];
    $now = time();
    if (($snapshot['retry_at'] ?? 0) > $now) {
        return $snapshot;
    }
    $response = wp_safe_remote_get($source['url'], ['timeout' => 6, 'redirection' => 0, 'limit_response_size' => 750000]);
    $body = !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200 ? wp_remote_retrieve_body($response) : '';
    $candles = $asset[4] === 'kraken' ? earnix_symbol_kraken_candles(json_decode($body, true), $source) : [];
    $series = $asset[4] === 'kraken' ? array_column($candles, 4, 0) : earnix_symbol_history_points($body, $provider_key, $asset, $source);
    $today = gmdate('Y-m-d', $now);
    $start = gmdate('Y-m-d', $now - 1103 * DAY_IN_SECONDS);
    $points = [];
    ksort($series);
    foreach ($series as $day => $price) {
        if (is_string($day) && $day >= $start && $day <= $today
            && !($asset[4] === 'local' && $day === $today)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) && gmdate('Y-m-d', strtotime($day . ' UTC')) === $day
            && is_numeric($price) && is_finite((float) $price) && $price > 0) {
            $points[] = [$day, (float) $price];
        }
    }
    $latest = $points ? end($points)[0] : '';
    if (count($points) >= 2 && $latest >= ($snapshot['latest'] ?? '')) {
        $snapshot = ['points' => $points, 'candles' => $candles, 'latest' => $latest, 'stale' => false, 'retry_at' => $now + HOUR_IN_SECONDS];
    } else {
        $snapshot['stale'] = true;
        $snapshot['retry_at'] = $now + 5 * MINUTE_IN_SECONDS;
    }
    set_transient($cache_key, $snapshot, 14 * DAY_IN_SECONDS);
    return $snapshot;
}

add_action('earnix_refresh_symbol_history', 'earnix_symbol_refresh_history');

function earnix_symbol_history_snapshot(string $key): array {
    $snapshot = get_transient('earnix_symbol_history_v2_' . $key) ?: [];
    $now = time();
    if (($snapshot['retry_at'] ?? 0) <= $now) {
        if (!empty($snapshot['points']) && earnix_queue_feed_refresh('earnix_refresh_symbol_history', [$key])) {
            $snapshot['stale'] = true;
        } else {
            $snapshot = earnix_symbol_refresh_history($key);
        }
    }
    if (!empty($snapshot['points']) && $snapshot['latest'] < gmdate('Y-m-d', $now - 5 * DAY_IN_SECONDS)) {
        $snapshot['stale'] = true;
    }
    return $snapshot;
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/symbol-history', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'args' => ['symbol' => ['type' => 'string', 'enum' => array_keys(earnix_live_catalog()), 'required' => true]],
        'callback' => static function (WP_REST_Request $request) {
            $key = $request['symbol'];
            if (!earnix_symbol_history_source($key, earnix_live_catalog()[$key])) {
                return new WP_Error('earnix_symbol_history_unsupported', 'برای این نماد تاریخچه‌ای متصل نیست.', ['status' => 404]);
            }
            $snapshot = earnix_symbol_history_snapshot($key);
            if (empty($snapshot['points'])) {
                return new WP_Error('earnix_symbol_history_unavailable', 'تاریخچهٔ این نماد فعلاً در دسترس نیست.', ['status' => 503]);
            }
            $year_ago = gmdate('Y-m-d', time() - 365 * DAY_IN_SECONDS);
            $response = rest_ensure_response([
                'points' => array_values(array_filter($snapshot['points'], static fn($point) => $point[0] >= $year_ago)),
                'stale' => $snapshot['stale'],
            ]);
            $response->header('Cache-Control', 'public, max-age=300');
            return $response;
        },
    ]);
});
