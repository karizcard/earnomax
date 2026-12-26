<?php
defined('ABSPATH') || exit;

function earnix_plan_portfolio_snapshot(int $user): ?array {
    $rows = Earnix_Portfolio::rows($user);
    if (!$rows) {
        return null;
    }

    $market_map = ['gold' => 'gold', 'stocks' => 'stocks', 'crypto' => 'crypto', 'forex' => 'currency'];
    $rates = ['IRT' => 1.0, 'IRR' => 0.1];
    $local_quotes = [
        'USD' => 'usd', 'EUR' => 'eur', 'GBP' => 'gbp', 'AED' => 'aed', 'TRY' => 'try', 'USDT' => 'usdt',
    ];
    $groups = [];
    $sums = [];
    $excluded = 0;
    $estimated = false;
    foreach ($rows as $row) {
        $market = $market_map[$row['market']];
        $currency = $row['currency'];
        $value = (float) $row['value'];
        $groups[$market][] = [
            'name' => $row['name'],
            'amount' => Earnix_Portfolio::number($row['value']),
            'currency' => Earnix_Portfolio::CURRENCIES[$currency] ?? $currency,
        ];

        if (!array_key_exists($currency, $rates)) {
            $symbol = $local_quotes[$currency] ?? null;
            $quote = $symbol && function_exists('earnix_symbol_cached_quote') ? earnix_symbol_cached_quote($symbol, 'local') : [];
            $price = (float) ($quote['price'] ?? 0);
            $rates[$currency] = $price > 0 && is_finite($price) && empty($quote['stale']) ? $price : null;
        }
        $rate = $rates[$currency];
        $total = ($sums[$market] ?? 0) + $value * ($rate ?? 0);
        if (($rate === null && $value > 0) || !is_finite($total) || $total > EARNIX_PLAN_MAX_AMOUNT) {
            ++$excluded;
            continue;
        }
        $sums[$market] = $total;
        $estimated = $estimated || ($value > 0 && !in_array($currency, ['IRT', 'IRR'], true));
    }

    $totals = array_map(static fn(float $sum): int => (int) round($sum), $sums);
    // Keep comparisons with the finance profile stable regardless of holding insertion order.
    $totals = array_replace(array_intersect_key(EARNIX_PLAN_MARKETS, $totals), $totals);
    return [
        'groups' => $groups,
        'totals' => $totals,
        'excluded' => $excluded,
        'estimated' => $estimated,
        'revision' => hash('sha256', wp_json_encode([$groups, $totals, $excluded, $estimated])),
    ];
}
