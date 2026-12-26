<?php
defined('ABSPATH') || exit;

const EARNIX_PLAN_MARKET_SERIES = [
    'gold' => 'طلای ۱۸ عیار در بازار داخلی',
    'currency' => 'دلار بازار آزاد تهران',
    'crypto' => 'بیت‌کوین بر حسب تومان، با تبدیل نرخ تتر',
    'stocks' => 'شاخص کل بورس تهران (TEDPIX)',
    'fixed_income' => 'صندوق‌های درآمد ثابت ایران',
    'deposit' => 'سپردهٔ ریالی مدت‌دار',
    'property' => 'آگهی‌های فروش آپارتمان در کل ایران',
];

require_once __DIR__ . '/market-sources.php';

function earnix_plan_history(string $series): array {
    $cache_key = 'earnix_plan_history_v1_' . $series;
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        return $cached;
    }
    $url = 'https://nerkhara.com/api/v1/history/' . $series . '.json';
    $response = wp_safe_remote_get($url, ['timeout' => 3, 'redirection' => 0, 'limit_response_size' => 750000]);
    $payload = !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200
        ? json_decode(wp_remote_retrieve_body($response), true) : null;
    $series_points = [];
    $today = gmdate('Y-m-d');
    if (($payload['api'] ?? '') === 'nerkhara/v1' && is_array($payload['points'] ?? null)) {
        foreach ($payload['points'] as $point) {
            if (!is_array($point) || !is_string($point[0] ?? null) || !is_numeric($point[1] ?? null)) {
                continue;
            }
            [$date, $price] = $point;
            $timestamp = strtotime($date . ' UTC');
            if ($timestamp && gmdate('Y-m-d', $timestamp) === $date && $date < $today
                && is_finite((float) $price) && $price > 0) {
                $series_points[$date] = (float) $price;
            }
        }
    }
    ksort($series_points);
    set_transient($cache_key, $series_points, $series_points ? HOUR_IN_SECONDS : 2 * MINUTE_IN_SECONDS);
    return $series_points;
}

function earnix_plan_market_evidence(int $months): array {
    $crypto = array_intersect_key(earnix_plan_history('btc'), $tether = earnix_plan_history('usdt'));
    foreach ($crypto as $date => &$price) {
        $price *= $tether[$date];
    }
    unset($price);
    $stocks = earnix_plan_stock_history();
    $observations = ['gold' => earnix_plan_history('gold-18k'), 'currency' => earnix_plan_history('usd'), 'crypto' => $crypto, 'stocks' => $stocks['points'] ?? []];
    $out = array_filter([
        'property' => earnix_plan_property_snapshot(),
        'fixed_income' => earnix_plan_fixed_income_snapshot(),
        'deposit' => earnix_plan_deposit_snapshot(),
    ]);
    foreach ($observations as $id => $daily) {
        $date = array_key_last($daily);
        if ($date === null || strtotime($date . ' UTC') < time() - 7 * DAY_IN_SECONDS || count($daily) < 90) {
            continue;
        }
        $as_of = new DateTimeImmutable($date . ' UTC');
        $recent = array_filter($daily, static fn($day) => $day >= $as_of->modify('-90 days')->format('Y-m-d'), ARRAY_FILTER_USE_KEY);
        if (count($recent) < 45) {
            continue;
        }
        $peak = $drawdown = 0;
        foreach ($recent as $price) {
            $peak = max($peak, $price);
            $drawdown = max($drawdown, (1 - $price / $peak) * 100);
        }
        $out[$id] = ['date' => $date, 'drawdown' => round($drawdown, 2), 'scenarios' => earnix_plan_scenarios($daily, $months)];
        if ($id === 'stocks') {
            $out[$id]['reference'] = ['source' => $stocks['source'], 'close' => (float) $daily[$date]];
        }
    }
    return $out;
}

function earnix_plan_scenarios(array $daily, int $months): ?array {
    $last = array_key_last($daily);
    $monthly = [];
    foreach ($daily as $date => $price) {
        if (substr($date, 0, 7) < substr($last, 0, 7) && (int) substr($date, 8, 2) >= 24) {
            $monthly[substr($date, 0, 7)] = $price;
        }
    }
    $returns = [];
    foreach ($monthly as $month => $start) {
        $end = (new DateTimeImmutable($month . '-01 UTC'))->modify('+' . $months . ' months')->format('Y-m');
        if (isset($monthly[$end])) {
            $returns[] = 100 * ($monthly[$end] / $start - 1);
        }
    }
    // At least 24 rolling observations, including the equivalent of six disjoint periods.
    if (count($returns) < max(24, 6 * $months)) {
        return null;
    }
    sort($returns, SORT_NUMERIC);
    $percentile = static fn(float $p) => round($returns[(int) round((count($returns) - 1) * $p)], 1);
    return ['months' => $months, 'low' => $percentile(.1), 'mid' => $percentile(.5), 'high' => $percentile(.9)];
}
