<?php

defined('ABSPATH') || exit;

function earnix_symbol_relative_returns(array $points): array {
    $result = ['week' => null, 'month' => null, 'quarter' => null, 'year' => null, 'ytd' => null];
    if (count($points) < 2) return $result;
    [$latest, $price] = end($points);
    $anchor = new DateTimeImmutable($latest, new DateTimeZone('UTC'));
    $start_dates = [
        'week' => $anchor->modify('-7 days'), 'month' => $anchor->modify('-30 days'),
        'quarter' => $anchor->modify('-90 days'), 'year' => $anchor->modify('-365 days'),
        'ytd' => $anchor->setDate((int) $anchor->format('Y'), 1, 1)->modify('-1 day'),
    ];
    $descending = array_reverse($points);
    foreach ($start_dates as $key => $date) {
        $day = $date->format('Y-m-d');
        $minimum = $date->modify('-5 days')->format('Y-m-d');
        foreach ($descending as [$observed, $start]) {
            if ($observed > $day) continue;
            if ($observed >= $minimum) $result[$key] = $price / $start - 1;
            break;
        }
    }
    return $result;
}

function earnix_symbol_comparison(string $key, string $unit, array $points): array {
    if (!in_array($unit, ['IRT', 'USD'], true)) return [];
    $dollar = earnix_symbol_history_snapshot('usd');
    $usd = array_column($dollar['points'] ?? [], 1, 0);
    if (!$usd) return [];
    $btc = earnix_symbol_history_snapshot('btc-usdt');
    $tether = earnix_symbol_history_snapshot('usdt');
    $tokens = array_column($btc['points'] ?? [], 1, 0);
    $toman_tether = array_column($tether['points'] ?? [], 1, 0);
    $rows = [];
    foreach ($points as [$date, $price]) {
        if (!isset($usd[$date])) continue;
        $rate = $usd[$date];
        $asset_toman = $unit === 'IRT' ? $price : $price * $rate;
        $asset_dollar = $unit === 'USD' ? $price : $price / $rate;
        $bitcoin = isset($tokens[$date], $toman_tether[$date]) ? $tokens[$date] * $toman_tether[$date] : null;
        $rows[] = [$date, $asset_toman, $key === 'usd' ? null : $rate, $key === 'btc' ? null : $bitcoin, $asset_dollar];
    }
    if (count($rows) < 2) return [];

    // Keep daily points for recent ranges and weekly points for older history, plus exact comparison anchors.
    $last = new DateTimeImmutable(end($rows)[0], new DateTimeZone('UTC'));
    $recent = $last->modify('-370 days')->format('Y-m-d');
    $anchor = $last->modify('-1095 days')->format('Y-m-d');
    $weekly = [];
    $kept = [];
    $baseline = null;
    foreach ($rows as $row) {
        if ($row[0] >= $recent) {
            $kept[] = $row;
        } else {
            $weekly[gmdate('o-W', strtotime($row[0] . ' UTC'))] = $row;
            if ($row[0] <= $anchor) $baseline = $row;
        }
    }
    $sample = array_column(array_merge(array_values($weekly), $baseline ? [$baseline] : [], $kept), null, 0);
    ksort($sample);
    return ['rows' => array_values($sample), 'stale' => !empty($dollar['stale']) || !empty($btc['stale']) || !empty($tether['stale'])];
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/symbol-insights', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'args' => ['symbol' => ['type' => 'string', 'enum' => array_keys(earnix_live_catalog()), 'required' => true]],
        'callback' => static function (WP_REST_Request $request) {
            $key = $request['symbol'];
            $asset = earnix_live_catalog()[$key];
            if (!earnix_symbol_history_source($key, $asset)) {
                return new WP_Error('earnix_symbol_insights_unsupported', 'برای این نماد تاریخچه‌ای متصل نیست.', ['status' => 404]);
            }
            $snapshot = earnix_symbol_history_snapshot($key);
            $points = $snapshot['points'] ?? [];
            if (!$points) return new WP_Error('earnix_symbol_insights_unavailable', 'تاریخچهٔ نماد فعلاً در دسترس نیست.', ['status' => 503]);
            $data = [
                'as_of' => $snapshot['latest'], 'stale' => $snapshot['stale'],
                'returns' => earnix_symbol_relative_returns($points),
                'technical' => array_slice($points, -150),
                'candles' => array_slice($snapshot['candles'] ?? [], -150),
                'comparison' => earnix_symbol_comparison($key, $asset[3], $points),
            ];
            $response = rest_ensure_response($data);
            $response->header('Cache-Control', 'public, max-age=300');
            return $response;
        },
    ]);
});
