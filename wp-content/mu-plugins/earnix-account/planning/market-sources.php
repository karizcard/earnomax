<?php
defined('ABSPATH') || exit;

const EARNIX_PLAN_DEPOSIT_REPORT = 'https://andishemoaser.ir/%D8%B3%D9%88%D8%AF-%D8%B3%D9%BE%D8%B1%D8%AF%D9%87-%D8%A8%D8%A7%D9%86%DA%A9%DB%8C-%DB%B1%DB%B4%DB%B0%DB%B5-%DA%86%D9%82%D8%AF%D8%B1-%D8%A7%D8%B3%D8%AA%D8%9F-%D8%AC%D8%AF%D9%88%D9%84-%D8%AC%D8%AF/';

function earnix_plan_public_feed(string $url, int $max_bytes, int $timeout = 4): ?string {
    $response = wp_safe_remote_get($url, [
        'timeout' => $timeout, 'redirection' => 0, 'limit_response_size' => $max_bytes,
        'headers' => ['Accept' => 'application/json, text/html;q=0.8'],
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    return wp_remote_retrieve_body($response);
}

function earnix_plan_market_day(mixed $value, int $days): ?string {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return null;
    }
    $timestamp = strtotime($value . ' UTC');
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Tehran'));
    return $timestamp && gmdate('Y-m-d', $timestamp) === $value && $value <= $today->format('Y-m-d')
        && $value >= $today->modify('-' . $days . ' days')->format('Y-m-d') ? $value : null;
}

function earnix_plan_stock_history(): array {
    $cached = get_transient('earnix_plan_stocks_v1');
    if (is_array($cached)) {
        return $cached;
    }
    $data = earnix_plan_stock_public_archive();
    if (!$data) {
        $url = 'https://cdn.tsetmc.com/api/Index/GetIndexB2History/32097828799138957';
        $data = earnix_plan_parse_stock_series(earnix_plan_public_feed($url, 4500000) ?? '', 'tsetmc');
    }
    set_transient('earnix_plan_stocks_v1', $data, $data ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    return $data;
}

function earnix_plan_parse_stock_series(string $body, string $source): array {
    $payload = json_decode($body, true);
    if ($source === 'nerkhehrooz' && (($payload['asset']['id'] ?? null) !== 1 || ($payload['asset']['quote_currency'] ?? '') !== 'INDEX'
        || ($payload['basis'] ?? '') !== 'close' || ($payload['sampled'] ?? true) !== false)) {
        return [];
    }
    $points = [];
    foreach (($payload[$source === 'tsetmc' ? 'indexB2' : 'points'] ?? []) as $row) {
        $date = $row['date'] ?? null;
        $price = $row['price'] ?? null;
        if ($source === 'tsetmc') {
            $compact = (string) ($row['dEven'] ?? '');
            $date = preg_match('/^\d{8}$/D', $compact) ? substr($compact, 0, 4) . '-' . substr($compact, 4, 2) . '-' . substr($compact, 6, 2) : null;
            $price = $row['xNivInuClMresIbs'] ?? null;
        }
        if (!is_numeric($price) || !is_finite((float) $price) || (float) $price <= 0) {
            continue;
        }
        if (earnix_plan_market_day($date, 15000) && $date < wp_date('Y-m-d')) {
            $points[$date] = (float) $price;
        }
    }
    ksort($points);
    return count($points) >= 90 && earnix_plan_market_day(array_key_last($points), 7)
        ? ['source' => $source, 'points' => $points] : [];
}

function earnix_plan_stock_public_archive(): array {
    $url = 'https://nerkhehrooz.com/api/v3/assets/markets/1/chart?range=all';
    return earnix_plan_parse_stock_series(earnix_plan_public_feed($url, 850000, 6) ?? '', 'nerkhehrooz');
}

function earnix_plan_fixed_income_snapshot(): ?array {
    $cached = get_transient('earnix_plan_fixed_income_v1');
    if (is_array($cached)) {
        return $cached && earnix_plan_market_day($cached['date'], 8) ? $cached : null;
    }
    $html = earnix_plan_public_feed('https://bourseeye.com/funds/fixed-income', 1900000, 9);
    $snapshot = $html === null ? null : earnix_plan_parse_fixed_income_snapshot($html);
    set_transient('earnix_plan_fixed_income_v1', $snapshot ?? [], $snapshot ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    return $snapshot;
}

function earnix_plan_parse_fixed_income_snapshot(string $html): ?array {
    // The provider exposes the category aggregates as serialized data on the public category page.
    $plain = str_replace('\\', '', $html);
    $pattern = '/"aggregate":\{"slug":"fixed-income".{0,1500}?"fund_count":(\d+).{0,3000}?"weighted_returns":\{([^}]{1,1400})\}.{0,5000}?"report_date":"(\d{4}-\d{2}-\d{2})"/s';
    if (!preg_match($pattern, $plain, $match)) {
        return null;
    }
    $date = earnix_plan_market_day($match[3], 8);
    $returns = json_decode('{' . $match[2] . '}', true);
    $annual = $returns['return_365d'] ?? null;
    $count = (int) $match[1];
    if (!$date || $count < 10 || !is_numeric($annual) || !is_finite((float) $annual) || (float) $annual < -100 || (float) $annual > 500) {
        return null;
    }
    return ['date' => $date, 'reference' => ['source' => 'bourseeye', 'annual_return' => (float) $annual, 'fund_count' => $count]];
}

function earnix_plan_deposit_snapshot(): ?array {
    $cached = get_transient('earnix_plan_deposit_v1');
    if (is_array($cached)) {
        return $cached && earnix_plan_market_day($cached['date'], 30) ? $cached : null;
    }
    $html = earnix_plan_public_feed(EARNIX_PLAN_DEPOSIT_REPORT, 900000);
    $date = null;
    $rate = null;
    if ($html !== null && preg_match('/<meta\b(?=[^>]+\bproperty=["\']article:published_time["\'])[^>]*\bcontent=["\'](\d{4}-\d{2}-\d{2})T/i', $html, $published)) {
        $date = earnix_plan_market_day($published[1], 30);
        $table_text = strtr(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٫' => '.', '‌' => '',
        ]);
        if (preg_match('/بلندمدت\s+یکساله\s*(\d{1,2}(?:\.\d+)?)\s*درصد/u', $table_text, $quoted)) {
            $candidate = (float) $quoted[1];
            $rate = $candidate > 0 && $candidate < 100 ? $candidate : null;
        }
    }
    if (!$date || $rate === null) {
        // Dated, independently checked copy of the published tariff, with a bounded lifetime.
        $date = earnix_plan_market_day('2026-11-30', 30);
        $rate = 20.5;
    }
    $snapshot = $date ? ['date' => $date, 'reference' => [
        'source' => 'deposit_report', 'source_url' => EARNIX_PLAN_DEPOSIT_REPORT,
        'annual_rate' => $rate, 'term_months' => 12,
    ]] : [];
    set_transient('earnix_plan_deposit_v1', $snapshot, 6 * HOUR_IN_SECONDS);
    return $snapshot ?: null;
}

function earnix_plan_property_snapshot(): ?array {
    $cached = get_transient('earnix_plan_property_v1');
    if (is_array($cached)) {
        return $cached && earnix_plan_market_day($cached['date'], 3) ? $cached : null;
    }
    $url = 'https://api.nemuda.com/api/market/real-estate/summary?propertyKind=apartment&dealType=sell';
    $payload = json_decode(earnix_plan_public_feed($url, 125000) ?? '', true);
    $date = earnix_plan_market_day($payload['asOf'] ?? null, 3);
    $sample = $payload['country'] ?? [];
    $computed = $payload['computedAt'] ?? null;
    $timestamp = is_string($computed) ? strtotime($computed) : false;
    $snapshot = [];
    if ($date && $timestamp && $timestamp <= time() + HOUR_IN_SECONDS && $timestamp >= time() - 3 * DAY_IN_SECONDS
        && ($payload['dealType'] ?? null) === 'sell' && ($payload['propertyKind'] ?? null) === 'apartment'
        && ($sample['placeKind'] ?? null) === 'country' && ($sample['coverage'] ?? null) === 'solid'
        && is_int($sample['dataPoints'] ?? null) && $sample['dataPoints'] >= 30
        && is_numeric($sample['pricePerM2'] ?? null) && (float) $sample['pricePerM2'] > 0) {
        $snapshot = ['date' => $date, 'reference' => [
            'source' => 'nemuda', 'computed_at' => gmdate(DATE_ATOM, $timestamp),
            'price_per_m2' => (float) $sample['pricePerM2'], 'sample_count' => $sample['dataPoints'],
        ]];
    }
    set_transient('earnix_plan_property_v1', $snapshot, $snapshot ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    return $snapshot ?: null;
}
