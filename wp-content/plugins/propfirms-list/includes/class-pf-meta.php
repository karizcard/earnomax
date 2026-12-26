<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Meta {
    public const FIELDS = [
        'en_name'         => ['string', 'نام انگلیسی'],
        'rating'          => ['number', 'امتیاز از ۵'],
        'reviews_count'   => ['integer', 'تعداد نظرات'],
        'founded_year'    => ['integer', 'سال تأسیس'],
        'max_drawdown'    => ['number', 'دراودان مجاز (درصد)'],
        'max_balance'     => ['integer', 'حداکثر بالانس حساب (دلار)'],
        'daily_drawdown'  => ['number', 'دراودان روزانه (درصد)'],
        'trading_tools'   => ['string', 'ابزارهای معاملاتی (جداشده با ویرگول)'],
        'min_deposit'     => ['integer', 'حداقل واریز بروکر (دلار)'],
        'payment_methods' => ['string', 'روش‌های واریز و برداشت بروکر'],
        'broker_platforms'=> ['string', 'پلتفرم‌های معاملاتی بروکر'],
        'broker_ecn'      => ['boolean', 'حساب ECN گزارش‌شده'],
        'exchange_region' => ['string', 'صرافی ایرانی یا خارجی'],
        'exchange_markets' => ['string', 'بازارهای معاملاتی صرافی'],
        'exchange_maker_fee' => ['number', 'کارمزد میکر (درصد)'],
        'exchange_features' => ['string', 'امکانات صرافی'],
        'exchange_type' => ['string', 'نوع صرافی'],
        'exchange_networks' => ['string', 'شبکه‌های صرافی'],
        'exchange_security' => ['string', 'امکانات امنیتی گزارش‌شده'],
        'exchange_kyc' => ['string', 'شرایط احراز هویت صرافی'],
        'exchange_base' => ['string', 'ارزهای پایه صرافی'],
        'stock_founded_date' => ['string', 'تاریخ تأسیس کارگزاری'],
        'stock_branches' => ['integer', 'تعداد شعب کارگزاری'],
        'stock_platform' => ['string', 'سامانه اختصاصی کارگزاری'],
        'stock_platforms' => ['string', 'سامانه‌های معاملاتی کارگزاری'],
        'stock_opening' => ['string', 'زمان افتتاح حساب'],
        'stock_features' => ['string', 'خدمات و امکانات کارگزاری'],
        'stock_licenses' => ['string', 'مجوزهای گزارش‌شده کارگزاری'],
        'stock_portfolio' => ['string', 'خدمات سرمایه‌گذاری و سبدگردانی'],
        'eval_steps'      => ['string', 'مراحل ارزیابی'],
        'is_popular'      => ['boolean', 'پرطرفدار'],
        'serves_iran'     => ['boolean', 'ارائه خدمات به معامله‌گران ایرانی'],
        'persian_support' => ['boolean', 'پشتیبانی فارسی'],
        'website_url'     => ['string', 'نشانی سایت پراپ'],
        'logo_url'        => ['string', 'نشانی لوگو'],
        'featured_order'  => ['integer', 'ترتیب پیشنهاد (از ۱)'],
        'is_sponsored'    => ['boolean', 'لوگوی ویژه'],
    ];

    public static function register(): void {
        foreach (self::FIELDS as $key => [$type]) {
            register_post_meta('post', $key, [
                'single' => true,
                'type' => $type,
                'show_in_rest' => true,
                'sanitize_callback' => static function ($value) use ($key) {
                    return self::sanitize($key, $value);
                },
                'auth_callback' => static function ($allowed, $key, $post_id, $user_id) {
                    return user_can($user_id, 'edit_post', $post_id);
                },
            ]);
        }
    }

    public static function sanitize(string $key, $value) {
        if (substr($key, -4) === '_url') {
            return esc_url_raw((string) $value, ['https', 'http']);
        }
        switch (self::FIELDS[$key][0]) {
            case 'boolean':
                return rest_sanitize_boolean($value);
            case 'integer':
                return max(0, (int) $value);
            case 'number':
                return max(0, min($key === 'rating' ? 5 : 100, (float) $value));
            default:
                return sanitize_text_field($value);
        }
    }

    public static function read(int $id, string $key) {
        if (function_exists('get_field')) {
            $value = get_field($key, $id, false);
            if ($value !== null && $value !== false && $value !== '' && is_scalar($value)) {
                return self::sanitize($key, $value);
            }
        }
        if (!metadata_exists('post', $id, $key)) {
            return null;
        }
        return self::sanitize($key, get_post_meta($id, $key, true));
    }

    public static function category(): string {
        return get_option('earnix_pf_category', 'prop') ?: 'prop';
    }

    public static function settings(): void {
        register_setting('earnix_pf', 'earnix_pf_category', ['sanitize_callback' => 'sanitize_title']);
        register_setting('earnix_pf', 'earnix_pf_chat', [
            'sanitize_callback' => static function ($value) {
                return esc_url_raw($value, ['http', 'https']);
            },
        ]);
    }

    public static function menu(): void {
        add_options_page('فهرست پراپ‌ها', 'فهرست پراپ‌ها', 'manage_options', 'earnix-pf', [self::class, 'settings_page']);
    }

    public static function settings_page(): void {
        ?>
        <div class="wrap">
            <h1>تنظیمات فهرست پراپ‌ها</h1>
            <form action="options.php" method="post">
                <?php settings_fields('earnix_pf'); ?>
                <p><label>نامک دسته <input name="earnix_pf_category" value="<?php echo esc_attr(self::category()); ?>" required></label></p>
                <p><label>لینک چت <input type="url" name="earnix_pf_chat" value="<?php echo esc_attr(get_option('earnix_pf_chat', '')); ?>"></label></p>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}
