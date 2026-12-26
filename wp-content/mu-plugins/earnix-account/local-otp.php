<?php
defined('ABSPATH') || exit;

final class Earnix_Local_OTP {
    private const COOKIE = 'earnix_local_otp_flow';
    private const TEST_ACCOUNT = '_earnix_local_test_account';
    private const PHONE_SUFFIX = '_earnix_local_phone_suffix';
    private const LIFETIME = 600;
    private const MARKET_MAP_SCREENS = ['iran-stock-market-map', 'crypto-market-map', 'forex-market-map'];
    private static string $error = '';

    public static function login_url(string $screen = 'panel'): string {
        $page = get_page_by_path('login');
        $url = $page && $page->post_status === 'publish' ? get_permalink($page) : home_url('/login/');

        return self::is_continuation($screen) ? add_query_arg('continue_to', $screen, $url) : $url;
    }

    public static function enabled(): bool {
        $loopback = ['localhost', '127.0.0.1', '[::1]'];
        $host = wp_parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);

        return wp_get_environment_type() === 'local'
            && !is_multisite()
            && in_array(wp_parse_url(home_url('/'), PHP_URL_HOST), $loopback, true)
            && in_array($host, $loopback, true)
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            && !isset($_SERVER['HTTP_X_FORWARDED_FOR'])
            && !isset($_SERVER['HTTP_FORWARDED'])
            && !isset($_SERVER['HTTP_X_FORWARDED_HOST']);
    }

    public static function screen(): string {
        $screen = $_GET['continue_to'] ?? '';
        return self::is_continuation($screen) ? $screen : 'panel';
    }

    public static function destination(): string {
        $screen = self::screen();
        return in_array($screen, self::MARKET_MAP_SCREENS, true)
            ? home_url('/' . $screen . '/')
            : Earnix_Account::url($screen);
    }

    private static function is_continuation($screen): bool {
        return in_array($screen, [
            'settings',
            Earnix_Account::FINANCIAL_PLANNING,
            Earnix_Account::ASSESSMENT_HISTORY,
            Earnix_Account::GOALS,
            Earnix_Account::PORTFOLIO,
            Earnix_Account::DAILY_SIGNAL,
            ...self::MARKET_MAP_SCREENS,
        ], true);
    }

    private static function digits($value): string {
        if (!is_string($value)) {
            return '';
        }

        return strtr(trim(wp_unslash($value)), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private static function token(): string {
        $token = $_COOKIE[self::COOKIE] ?? '';
        return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) ? $token : '';
    }

    private static function phone(): string {
        $token = self::token();
        return $token === '' ? '' : (string) get_transient(self::COOKIE . '_' . $token);
    }

    private static function set_cookie(string $token, int $expires): void {
        setcookie(self::COOKIE, $token, [
            'expires' => $expires,
            'path' => wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    private static function clear_flow(): void {
        $token = self::token();
        if ($token !== '') {
            delete_transient(self::COOKIE . '_' . $token);
        }
        unset($_COOKIE[self::COOKIE]);
        self::set_cookie('', time() - HOUR_IN_SECONDS);
    }

    private static function redirect(string $url): void {
        wp_safe_redirect($url, 303);
        exit;
    }

    public static function submit(): void {
        if (!self::enabled() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }

        check_admin_referer('earnix_local_otp');
        $step = $_POST['earnix_otp_step'] ?? '';
        if ($step === 'edit') {
            self::clear_flow();
            self::redirect(self::login_url(self::screen()));
        }
        if ($step === 'phone') {
            self::start();
        } elseif ($step === 'code') {
            self::complete();
        }
    }

    private static function start(): void {
        $phone = preg_replace('/[\s-]+/u', '', self::digits($_POST['phone'] ?? ''));
        $phone = preg_replace('/\A(?:\+98|0098|98)(?=9)/', '0', $phone ?? '');
        if (!preg_match('/\A09[0-9]{9}\z/', $phone)) {
            self::$error = 'شماره موبایل معتبر وارد کنید. نمونه: ۰۹۱۲۳۴۵۶۷۸۹';
            return;
        }

        self::clear_flow();
        $token = bin2hex(random_bytes(32));
        if (!set_transient(self::COOKIE . '_' . $token, $phone, self::LIFETIME)) {
            self::$error = 'شروع ورود آزمایشی ممکن نشد. دوباره تلاش کنید.';
            return;
        }
        self::set_cookie($token, time() + self::LIFETIME);
        self::redirect(self::login_url(self::screen()));
    }

    private static function complete(): void {
        $phone = self::phone();
        if ($phone === '') {
            self::$error = 'زمان وارد کردن کد تمام شده است. شماره موبایل را دوباره وارد کنید.';
            return;
        }
        if (!preg_match('/\A[0-9]{6}\z/', self::digits($_POST['code'] ?? ''))) {
            self::$error = 'کد را به صورت دقیقاً ۶ رقم وارد کنید.';
            return;
        }

        $user = self::test_user($phone);
        if (!$user) {
            self::$error = 'ورود به حساب آزمایشی ممکن نشد. دوباره تلاش کنید.';
            return;
        }

        self::clear_flow();
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID);
        do_action('wp_login', $user->user_login, $user);
        self::redirect(self::destination());
    }

    private static function test_user(string $phone): ?WP_User {
        $login = 'earnix_test_' . substr(hash_hmac('sha256', $phone, wp_salt('auth')), 0, 40);
        $user = get_user_by('login', $login);
        if (!$user) {
            wp_insert_user([
                'user_login' => $login,
                'user_pass' => wp_generate_password(48),
                'display_name' => 'کاربر ارنومکس',
                'role' => 'subscriber',
                'meta_input' => [self::TEST_ACCOUNT => '1', self::PHONE_SUFFIX => substr($phone, -4)],
            ]);
            $user = get_user_by('login', $login);
        }

        return $user && self::is_test_user($user->ID) && $user->caps === ['subscriber' => true] ? $user : null;
    }

    public static function is_test_user(int $user_id): bool {
        return get_user_meta($user_id, self::TEST_ACCOUNT, true) === '1';
    }

    public static function masked_phone(int $user_id): string {
        $suffix = get_user_meta($user_id, self::PHONE_SUFFIX, true);
        return is_string($suffix) && preg_match('/\A[0-9]{4}\z/', $suffix) ? '•••••••' . $suffix : '';
    }

    public static function restrict_session($user_id) {
        if (!$user_id || !self::is_test_user((int) $user_id)) {
            return $user_id;
        }

        $user = get_userdata($user_id);
        return self::enabled() && $user && $user->caps === ['subscriber' => true] ? $user_id : false;
    }

    public static function render_form(string $action, bool $otp_enabled): void {
        $phone = $otp_enabled ? self::phone() : '';
        $error = self::$error;
        require __DIR__ . '/otp-form.php';
    }
}

add_filter('determine_current_user', [Earnix_Local_OTP::class, 'restrict_session'], 99);
