<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/valuation.php';

final class Earnix_Portfolio {
    private const META = '_earnix_portfolio_holding';
    private static array $invalid_fields = [];
    private static string $error = '';

    public const MARKETS = [
        'gold' => [
            'label' => 'طلا و سکه', 'icon' => 'money-alt', 'tone' => 'gold',
            'name' => 'نام دارایی', 'example' => 'مثلاً سکه امامی', 'amount' => 'مقدار دارایی',
            'units' => ['coin' => 'عدد', 'gram' => 'گرم', 'ounce' => 'اونس'],
            'currency' => 'IRT',
        ],
        'stocks' => [
            'label' => 'بورس', 'icon' => 'chart-bar', 'tone' => 'stocks',
            'name' => 'نام یا نماد سهم', 'example' => 'مثلاً فولاد', 'amount' => 'تعداد سهام',
            'units' => ['share' => 'سهم'], 'currency' => 'IRT',
        ],
        'crypto' => [
            'label' => 'ارز دیجیتال', 'icon' => 'chart-area', 'tone' => 'crypto',
            'name' => 'نام یا نماد ارز دیجیتال', 'example' => 'مثلاً BTC', 'amount' => 'تعداد',
            'units' => ['token' => 'واحد'], 'currency' => 'USDT',
        ],
        'forex' => [
            'label' => 'فارکس', 'icon' => 'translation', 'tone' => 'currency',
            'name' => 'جفت‌ارز یا نماد', 'example' => 'مثلاً EUR/USD', 'amount' => 'حجم معامله',
            'units' => ['lot' => 'لات', 'unit' => 'واحد'], 'currency' => 'USD',
        ],
    ];

    public const CURRENCIES = [
        'IRT' => 'تومان', 'IRR' => 'ریال', 'USD' => 'دلار آمریکا', 'EUR' => 'یورو',
        'USDT' => 'تتر', 'USDC' => 'یو‌اس‌دی کوین', 'GBP' => 'پوند بریتانیا', 'AED' => 'درهم امارات',
        'JPY' => 'ین ژاپن', 'CHF' => 'فرانک سوئیس', 'CAD' => 'دلار کانادا', 'AUD' => 'دلار استرالیا',
        'TRY' => 'لیر ترکیه', 'CNY' => 'یوان چین',
    ];

    public static function enqueue(string $account_url): void {
        wp_enqueue_style('earnix-financial-planning', $account_url . 'planning/planning.css', ['earnix-account'], (string) filemtime(dirname(__DIR__) . '/planning/planning.css'));
        wp_enqueue_style('earnix-portfolio', $account_url . 'portfolio/portfolio.css', ['earnix-financial-planning'], (string) filemtime(__DIR__ . '/portfolio.css'));
        wp_enqueue_script('earnix-portfolio-valuation', $account_url . 'portfolio/valuation.js', [], (string) filemtime(__DIR__ . '/valuation.js'), ['in_footer' => true, 'strategy' => 'defer']);
    }

    public static function url(array $query = [], string $section = ''): string {
        $url = Earnix_Account::url(Earnix_Account::PORTFOLIO);
        $url = $query ? add_query_arg($query, $url) : $url;
        return $section === '' ? $url : $url . '#' . $section;
    }

    public static function text(array $input, string $key): string {
        $value = $input[$key] ?? '';
        return is_string($value) ? trim(wp_unslash($value)) : '';
    }

    public static function rows(int $user_id): array {
        global $wpdb;
        $records = $wpdb->get_results($wpdb->prepare(
            "SELECT umeta_id, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s ORDER BY umeta_id DESC",
            $user_id,
            self::META
        ));
        $rows = [];
        foreach ($records as $record) {
            $value = maybe_unserialize($record->meta_value);
            if (is_array($value) && isset(self::MARKETS[$value['market'] ?? ''])) {
                $rows[(int) $record->umeta_id] = $value;
            }
        }
        return $rows;
    }

    public static function failure(): array {
        return [self::$invalid_fields, self::$error];
    }

    public static function id(string $input): int {
        return filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }

    private static function owned(int $user_id, int $id): ?array {
        $row = $id ? get_metadata_by_mid('user', $id) : false;
        if (!$row || (int) $row->user_id !== $user_id || $row->meta_key !== self::META) {
            return null;
        }
        return is_array($row->meta_value) ? $row->meta_value : null;
    }

    public static function decimal(string $input, bool $whole = false): ?string {
        $input = strtr($input, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '٬' => ',',
        ]);
        if (strlen($input) > 40 || !preg_match('/\A(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.[0-9]{1,12})?\z/', $input)) {
            return null;
        }
        [$integer, $fraction] = array_pad(explode('.', str_replace(',', '', $input), 2), 2, '');
        $integer = ltrim($integer, '0') ?: '0';
        $fraction = rtrim($fraction, '0');
        if (strlen($integer) > 18 || ($whole && $fraction !== '')) {
            return null;
        }
        return $fraction === '' ? $integer : $integer . '.' . $fraction;
    }

    public static function number(string $value): string {
        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $grouped = preg_replace('/\B(?=(?:[0-9]{3})+\b)/', '٬', $integer);
        return strtr($grouped . ($fraction === '' ? '' : '٫' . $fraction), [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }

    private static function redirect(string $status, string $market = '', string $filter = ''): void {
        $query = ['portfolio_status' => $status];
        if (isset(self::MARKETS[$market])) {
            $query['market'] = $market;
        }
        if (isset(self::MARKETS[$filter])) {
            $query['portfolio_filter'] = $filter;
        }
        wp_safe_redirect(self::url($query, 'portfolio-holdings'), 303);
        exit;
    }

    private static function invalid(array $fields, string $message, int $status = 422): void {
        self::$invalid_fields = $fields;
        self::$error = $message;
        status_header($status);
    }

    public static function handle(): void {
        $user_id = get_current_user_id();
        $action = self::text($_POST, 'portfolio_action');
        $id_input = self::text($_POST, 'holding_id');
        $id = self::id($id_input);
        if (!$user_id || !in_array($action, ['save', 'delete'], true) || (!$id && ($id_input !== '' || $action === 'delete'))) {
            wp_die('درخواست نامعتبر است.', '', ['response' => 400]);
        }
        check_admin_referer('earnix_portfolio_' . $action . '_' . $id, '_earnix_portfolio_nonce');
        $current = $id ? self::owned($user_id, $id) : null;
        if ($id && !$current) {
            self::redirect('missing');
        }

        $filter = self::text($_POST, 'portfolio_filter');
        if ($action === 'delete') {
            self::redirect(delete_metadata_by_mid('user', $id) ? 'deleted' : 'error', $current['market'], $filter);
        }

        $fields = [];
        foreach (['market', 'name', 'quantity', 'unit', 'value', 'currency'] as $key) {
            $fields[$key] = self::text($_POST, $key);
        }
        $fields['market'] = $current['market'] ?? $fields['market'];
        $fields['name'] = sanitize_text_field($fields['name']);
        $rules = self::MARKETS[$fields['market']] ?? null;
        if (!$rules) {
            self::invalid($fields, 'یک بازار معتبر انتخاب کنید.');
            return;
        }

        $quantity = self::decimal($fields['quantity'], in_array($fields['unit'], ['share', 'coin'], true));
        $message = match (true) {
            $fields['name'] === '' || mb_strlen($fields['name']) > 80 => 'نام دارایی را وارد کنید. نام می‌تواند حداکثر ۸۰ نویسه داشته باشد.',
            !isset($rules['units'][$fields['unit']]) => 'واحد مقدار را از فهرست انتخاب کنید.',
            $quantity === null || $quantity === '0' => 'مقدار را به‌صورت عدد مثبت وارد کنید. تعداد سهام و سکه باید عدد صحیح باشد.',
            default => '',
        };
        if ($message !== '') {
            self::invalid($fields, $message);
            return;
        }

        $pricing = self::text($_POST, 'pricing_mode');
        $quote = null;
        if (in_array($fields['market'], Earnix_Portfolio_Valuation::MARKETS, true) && in_array($pricing, ['auto', 'keep'], true)) {
            $contract = self::text($_POST, 'contract_size');
            $saved_quote = $current['valuation'] ?? null;
            $unchanged = $pricing === 'keep' && $saved_quote
                && $fields['name'] === $current['name'] && $fields['unit'] === $current['unit']
                && $quantity === $current['quantity']
                && ($fields['unit'] !== 'lot' || self::decimal($contract, true) === ($saved_quote['contract_size'] ?? null));
            $quote = $unchanged
                ? $saved_quote + ['value' => $current['value'], 'currency' => $current['currency']]
                : Earnix_Portfolio_Valuation::calculate($fields['market'], $fields['name'], $quantity, $fields['unit'], $contract);
            if (is_wp_error($quote)) {
                $fields['value'] = '';
                $fields['contract_size'] = $contract;
                self::invalid($fields, $quote->get_error_message() . ' می‌توانید ارزش را دستی وارد کنید.');
                return;
            }
            $fields['value'] = $quote['value'];
            $fields['currency'] = $quote['currency'];
        }

        $value = self::decimal($fields['value']);
        if ($value === null || !isset(self::CURRENCIES[$fields['currency']])) {
            self::invalid($fields, $value === null ? 'ارزش کل را به‌صورت عدد صفر یا بیشتر وارد کنید.' : 'ارز ارزش‌گذاری را از فهرست انتخاب کنید.');
            return;
        }
        $holding = array_replace($fields, ['quantity' => $quantity, 'value' => $value]);
        if ($quote !== null) {
            $holding['valuation'] = array_diff_key($quote, ['value' => true, 'currency' => true]);
        }
        // The metadata APIs take slashed values on insert and plain values on update by ID.
        $saved = $id
            ? ($current === $holding || update_metadata_by_mid('user', $id, $holding))
            : add_user_meta($user_id, self::META, wp_slash($holding));
        if (!$saved) {
            self::invalid($fields, 'ذخیره انجام نشد. دوباره تلاش کنید.', 500);
            return;
        }
        $visible_filter = $filter === $fields['market'] ? $filter : '';
        self::redirect($id ? 'updated' : 'added', $fields['market'], $visible_filter);
    }
}
