<?php
defined('ABSPATH') || exit;

final class Earnix_Portfolio_Valuation {
    public const MARKETS = ['gold', 'crypto', 'forex'];
    private const GOLD = [
        'gold-18k' => ['gram', ['طلای ۱۸ عیار', 'طلا ۱۸ عیار', '۱۸ عیار', '18K']],
        'coin-emami' => ['coin', ['سکه امامی', 'تمام سکه امامی', 'سکه طرح جدید', 'EMAMI']],
        'coin-half' => ['coin', ['نیم سکه', 'نیم سکه بهار آزادی', 'HALF']],
        'coin-quarter' => ['coin', ['ربع سکه', 'ربع سکه بهار آزادی', 'QUARTER']],
        'xau' => ['ounce', ['اونس جهانی طلا', 'اونس طلا', 'طلای جهانی', 'XAU', 'XAU/USD']],
    ];

    public static function suggestions(string $market): array {
        return match ($market) {
            'gold' => array_map(static fn(array $item) => $item[1][0], array_values(self::GOLD)),
            'crypto' => array_keys(self::crypto_assets()),
            'forex' => ['EUR/USD', 'GBP/USD', 'USD/JPY', 'USD/CHF', 'USD/CAD', 'AUD/USD', 'EUR/GBP'],
            default => [],
        };
    }

    private static function crypto_assets(): array {
        $assets = [];
        foreach (function_exists('earnix_live_catalog') ? earnix_live_catalog() : [] as $key => [$symbol, $label, $group]) {
            if ($group === 'crypto') {
                $assets[explode('/', $symbol, 2)[0]] = [$key, $label, $symbol];
            }
        }
        return $assets + (isset($assets['BTC']) ? ['XBT' => $assets['BTC']] : []);
    }

    private static function key(string $name): string {
        $name = strtr($name, ['۱' => '1', '۸' => '8', '١' => '1', '٨' => '8', 'ي' => 'ی', 'ك' => 'ک']);
        return strtoupper(preg_replace('/[\s\p{M}\x{200C}\x{200D}\/_-]+/u', '', $name) ?? '');
    }

    private static function local_asset(string $market, string $name, string $unit): string|WP_Error {
        $needle = self::key($name);
        if ($market === 'gold') {
            foreach (self::GOLD as $key => [$quoted_unit, $aliases]) {
                if (in_array($needle, array_map([self::class, 'key'], $aliases), true)) {
                    if ($unit === $quoted_unit) {
                        return $key;
                    }
                    return self::failure('واحد مناسب این دارایی «' . Earnix_Portfolio::MARKETS['gold']['units'][$quoted_unit] . '» است.', 'unit');
                }
            }
        } else {
            foreach (self::crypto_assets() as $code => [$key, $label, $symbol]) {
                if (in_array($needle, array_map([self::class, 'key'], [$code, $label, $symbol]), true)) {
                    return $key;
                }
            }
        }
        return self::failure('برای این نام یا نماد، قیمت خودکار پیدا نشد.', 'unlisted');
    }

    private static function asset_quote(string $market, string $name, string $unit): array|WP_Error {
        $key = self::local_asset($market, $name, $unit);
        if (is_wp_error($key)) {
            return $key;
        }
        if (!function_exists('earnix_symbol_cached_quote') || !function_exists('earnix_live_refresh_feed')) {
            return self::failure('قیمت بازار فعلاً در دسترس نیست.', 'unavailable');
        }
        [$symbol, , , $currency, $provider] = earnix_live_catalog()[$key];
        $quote = earnix_symbol_cached_quote($key, $provider);
        if (!$quote || !empty($quote['stale'])) {
            self::refresh_quote_feed($provider);
            $quote = earnix_symbol_cached_quote($key, $provider);
        }
        if (empty($quote['timestamp']) || !empty($quote['stale'])) {
            return self::failure('قیمت معتبر و به‌روز برای این دارایی در دسترس نیست.', 'unavailable');
        }
        return [
            'symbol' => $symbol, 'currency' => $currency, 'rate' => (float) ($quote['price'] ?? 0),
            'as_of' => wp_date('Y/m/d H:i', (int) $quote['timestamp'], new DateTimeZone('Asia/Tehran')),
        ];
    }

    private static function refresh_quote_feed(string $provider): void {
        [$cache, $fetch, $interval] = $provider === 'local'
            ? ['earnix_live_local', 'earnix_live_local_rows', 120]
            : ['earnix_live_orders', 'earnix_live_order_rows', 30];
        $current = get_transient($cache);
        $now = time();
        if (($current['retry_at'] ?? 0) > $now) {
            return;
        }
        $lock = $cache . '_portfolio_refresh_lock';
        $since = (int) get_option($lock, 0);
        if ($since && $since < $now - 30) {
            delete_option($lock);
        }
        if (add_option($lock, $now, '', false)) {
            try {
                earnix_live_refresh_feed($cache, $fetch, $interval);
            } finally {
                delete_option($lock);
            }
        }
    }

    private static function forex_quote(string $name): array|WP_Error {
        $pair = self::key($name);
        if (!preg_match('/\A([A-Z]{3})([A-Z]{3})\z/', $pair, $parts)
            || $parts[1] === $parts[2] || !function_exists('earnix_forex_currencies')
            || !isset(earnix_forex_currencies()[$parts[1]], earnix_forex_currencies()[$parts[2]], Earnix_Portfolio::CURRENCIES[$parts[2]])) {
            return self::failure('جفت‌ارز شناخته نشد. نماد را مانند EUR/USD وارد کنید.', 'unlisted');
        }
        [, $base, $currency] = $parts;
        $feed = earnix_forex_market_snapshot();
        $observations = is_array($feed) ? ($feed['rates'] ?? []) : [];
        $latest = $observations ? end($observations) : [];
        if (!$latest || !empty($feed['stale']) || empty($feed['date'])
            || ($latest[$base] ?? 0) <= 0 || ($latest[$currency] ?? 0) <= 0) {
            return self::failure('نرخ مرجع معتبر برای این جفت‌ارز در دسترس نیست.', 'unavailable');
        }
        return ['symbol' => "$base/$currency", 'currency' => $currency, 'rate' => $latest[$currency] / $latest[$base], 'as_of' => $feed['date']];
    }

    private static function failure(string $message, string $code): WP_Error {
        return new WP_Error('earnix_portfolio_' . $code, $message, ['status' => $code === 'unavailable' ? 503 : 422]);
    }

    public static function calculate(string $market, string $name, string $quantity, string $unit, string $contract): array|WP_Error {
        if (!in_array($market, self::MARKETS, true) || !isset(Earnix_Portfolio::MARKETS[$market]['units'][$unit]) || mb_strlen($name) > 80) {
            return self::failure('مشخصات دارایی را بررسی کنید.', 'invalid');
        }
        $quantity = Earnix_Portfolio::decimal($quantity, $unit === 'coin');
        if ($quantity === null || $quantity === '0' || $name === '') {
            return self::failure('نام دارایی و مقدار مثبت را وارد کنید. تعداد سکه باید عدد صحیح باشد.', 'invalid');
        }
        $contract = $unit === 'lot' ? Earnix_Portfolio::decimal($contract, true) : '1';
        if ($contract === null || $contract === '0') {
            return self::failure('تعداد واحد در هر لات را به‌صورت عدد صحیح و مثبت وارد کنید.', 'contract');
        }

        $quote = $market === 'forex' ? self::forex_quote($name) : self::asset_quote($market, $name, $unit);
        if (is_wp_error($quote)) {
            return $quote;
        }
        $total = (float) $quantity * (float) $contract * $quote['rate'];
        if (!is_finite($total) || $total <= 0 || $total >= 1e15) {
            return self::failure('ارزش محاسبه‌شده خارج از محدودهٔ قابل ثبت است.', 'range');
        }
        $precision = $total < 1 ? 12 : ($quote['currency'] === 'IRT' ? 0 : 8);
        $value = Earnix_Portfolio::decimal(number_format($total, $precision, '.', ''));
        if ($value === null || $value === '0') {
            return self::failure('ارزش محاسبه‌شده کوچک‌تر از دقت قابل ثبت است.', 'range');
        }
        return $quote + ['value' => $value] + ($unit === 'lot' ? ['contract_size' => $contract] : []);
    }

    public static function note(array $quote): string {
        return 'قیمت مرجع ' . $quote['symbol'] . '، ثبت‌شده در ' . $quote['as_of'];
    }

    public static function preview(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $data = $request->get_json_params();
        $input = [];
        foreach (['market', 'name', 'quantity', 'unit', 'contract_size'] as $key) {
            $input[] = is_string($data[$key] ?? null) ? trim($data[$key]) : '';
        }
        $quote = self::calculate(...$input);
        if (is_wp_error($quote)) {
            return $quote;
        }
        $response = rest_ensure_response(['value' => $quote['value'], 'currency' => $quote['currency'], 'note' => self::note($quote)]);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/portfolio-valuation', [
        'methods' => WP_REST_Server::CREATABLE,
        'permission_callback' => 'is_user_logged_in',
        'callback' => [Earnix_Portfolio_Valuation::class, 'preview'],
    ]);
});
