<?php
defined('ABSPATH') || exit;

final class Earnix_Registration {
    private const NONCE_ACTION = 'earnix_register_account';
    private const PHONE_META = '_earnix_registration_phone';

    public static function prepare(): void {
        nocache_headers();
        $state = self::submit();
        add_filter('pre_option_elementor_element_cache_ttl', static fn(): string => 'disable');
        add_filter('elementor/widget/render_content', static function (string $content, $widget) use ($state): string {
            if ($widget->get_id() !== '5ff3b94b' || !str_contains($content, 'data-ex-auth="register"')) {
                return $content;
            }

            ob_start();
            require __DIR__ . '/registration-form.php';
            return ob_get_clean();
        }, 10, 2);

        add_action('wp_enqueue_scripts', static function (): void {
            wp_enqueue_script(
                'earnix-registration',
                plugin_dir_url(__FILE__) . 'registration.js',
                [],
                (string) filemtime(__DIR__ . '/registration.js'),
                ['in_footer' => true, 'strategy' => 'defer']
            );
        });
    }

    private static function input(string $key): string {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? wp_unslash($value) : '';
    }

    private static function submit(): array {
        $state = [
            'values' => ['reg-first' => '', 'reg-last' => '', 'reg-username' => '', 'reg-mobile' => '', 'reg-email' => ''],
            'errors' => [],
            'message' => '',
            'terms' => false,
            'available' => !is_user_logged_in() && !is_multisite()
                && (get_option('users_can_register') || wp_get_environment_type() === 'local'),
        ];
        if (!$state['available'] || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return $state;
        }

        if (!wp_verify_nonce(self::input('_earnix_register_nonce'), self::NONCE_ACTION)) {
            $state['message'] = 'اعتبار فرم تمام شده است. دوباره فرم را پر و ارسال کنید.';
            return $state;
        }

        $values = &$state['values'];
        $errors = &$state['errors'];
        foreach (['reg-first', 'reg-last'] as $field) {
            $values[$field] = mb_substr(sanitize_text_field(self::input($field)), 0, 81, 'UTF-8');
            $length = mb_strlen($values[$field], 'UTF-8');
            if ($length < 2 || $length > 80 || !preg_match('/\p{L}/u', $values[$field])) {
                $errors[$field] = 'نام باید بین ۲ تا ۸۰ نویسه باشد و شامل حرف باشد.';
            }
        }

        $login = self::input('reg-username');
        $values['reg-username'] = mb_substr(sanitize_text_field($login), 0, 60, 'UTF-8');
        if (!preg_match('/\A[A-Za-z0-9._-]{3,60}\z/', $login) || !validate_username($login)) {
            $errors['reg-username'] = 'نام کاربری باید ۳ تا ۶۰ نویسه باشد و فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.';
        }

        $values['reg-mobile'] = mb_substr(sanitize_text_field(self::input('reg-mobile')), 0, 35, 'UTF-8');
        $phone = preg_replace('/[\s-]+/u', '', Earnix_Recovery_SMS::digits($values['reg-mobile']));
        if (preg_match('/\A9[0-9]{9}\z/', $phone)) {
            $phone = '0' . $phone;
        }
        $phone = Earnix_Recovery_SMS::normalize_phone($phone);
        if ($phone === '') {
            $errors['reg-mobile'] = 'شماره موبایل معتبر وارد کنید. نمونه: ۰۹۱۲۳۴۵۶۷۸۹';
        }

        $email = strtolower(trim(self::input('reg-email')));
        $values['reg-email'] = mb_substr(sanitize_text_field($email), 0, 101, 'UTF-8');
        if (strlen($email) > 100 || !is_email($email)) {
            $errors['reg-email'] = 'یک نشانی ایمیل معتبر وارد کنید.';
        }

        $password = self::input('reg-password');
        if (strlen($password) > 1024 || !mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 8
            || mb_strlen($password, 'UTF-8') > 256 || $password !== trim($password) || str_contains($password, "\0")
            || !preg_match('/\p{L}/u', $password) || !preg_match('/[0-9۰-۹٠-٩]/u', $password)) {
            $errors['reg-password'] = 'رمز باید ۸ تا ۲۵۶ نویسه، شامل حرف و عدد و بدون فاصله در ابتدا یا انتها باشد.';
        }
        if ($password !== self::input('reg-password2')) {
            $errors['reg-password2'] = 'رمز عبور و تکرار آن یکسان نیستند.';
        }
        $state['terms'] = self::input('reg-terms') === '1';
        if (!$state['terms']) {
            $errors['reg-terms'] = 'برای ثبت‌نام، پذیرش شرایط استفاده و سیاست حریم خصوصی الزامی است.';
        }
        if ($errors !== []) {
            $state['message'] = 'لطفاً موارد مشخص‌شده را اصلاح کنید.';
            return $state;
        }

        $user_id = self::create_user($login, $email, $password, $phone, $values);
        if (is_wp_error($user_id)) {
            if ($user_id->get_error_code() === 'earnix_username_unavailable') {
                $errors['reg-username'] = $user_id->get_error_message();
                $state['message'] = 'لطفاً موارد مشخص‌شده را اصلاح کنید.';
                return $state;
            }
            $state['message'] = $user_id->get_error_message();
            return $state;
        }

        wp_safe_redirect(add_query_arg(['login_method' => 'password', 'registered' => '1'], home_url('/login/')), 303);
        exit;
    }

    private static function create_user(string $login, string $email, string $password, string $phone, array $values): int|WP_Error {
        global $wpdb;

        $failure = new WP_Error('earnix_registration_failed', 'ایجاد حساب با این اطلاعات انجام نشد. اگر حساب دارید، وارد شوید یا رمز عبور را بازیابی کنید.');
        $unavailable = new WP_Error('earnix_username_unavailable', 'این نام کاربری در دسترس نیست. نام دیگری انتخاب کنید.');
        $held_locks = [];
        try {
            // Serialize signups sharing either identifier using a consistent lock order.
            foreach (['email:' . $email, 'login:' . strtolower($login)] as $key) {
                $lock = 'earnix_registration_' . substr(hash('sha256', $wpdb->users . ':' . $key), 0, 40);
                if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) {
                    return $failure;
                }
                $held_locks[] = $lock;
            }
            if (email_exists($email)) {
                return $failure;
            }
            if (username_exists($login)) {
                return $unavailable;
            }
            $errors = new WP_Error();
            do_action('register_post', $login, $email, $errors);
            $errors = apply_filters('registration_errors', $errors, $login, $email);
            if ($errors->has_errors()) {
                return $failure;
            }

            $user_id = wp_insert_user([
                'user_login' => $login,
                'user_pass' => $password,
                'user_email' => $email,
                'first_name' => $values['reg-first'],
                'last_name' => $values['reg-last'],
                'display_name' => $values['reg-first'] . ' ' . $values['reg-last'],
                'role' => 'subscriber',
                // This number has not been verified and must not enable SMS recovery.
                'meta_input' => [self::PHONE_META => $phone],
            ]);
            if (!is_wp_error($user_id)) {
                return $user_id;
            }
            return in_array($user_id->get_error_code(), ['existing_user_login', 'invalid_username'], true) ? $unavailable : $failure;
        } finally {
            foreach (array_reverse($held_locks) as $lock) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }
    }

    public static function nonce(): void {
        wp_nonce_field(self::NONCE_ACTION, '_earnix_register_nonce', false);
    }
}
