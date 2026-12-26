<?php
defined('ABSPATH') || exit;

final class Earnix_Passwords {
    public const RECOVERY_MIN_LENGTH = 8;

    public static function recovery_url(): string {
        return add_query_arg('login_method', 'recovery', Earnix_Local_OTP::login_url());
    }

    private static function login_url(): string {
        return add_query_arg(['login_method' => 'password', 'password_updated' => '1'], Earnix_Local_OTP::login_url());
    }

    private static function input(string $key): string {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? wp_unslash($value) : '';
    }

    private static function password_error(string $password, string $confirmation, int $minimum = 15): string {
        if ($password !== $confirmation) {
            return 'mismatch';
        }
        if ($password !== trim($password) || str_contains($password, "\0") || !mb_check_encoding($password, 'UTF-8')) {
            return 'invalid';
        }
        $length = mb_strlen($password, 'UTF-8');
        return $length < $minimum || $length > 256 ? 'invalid' : '';
    }

    public static function message(string $code): string {
        return match ($code) {
            'mismatch' => 'رمز جدید و تکرار آن یکسان نیستند.',
            'invalid' => 'رمز باید ۱۵ تا ۲۵۶ نویسه باشد و ابتدا یا انتهای آن فاصله نداشته باشد.',
            'invalid_recovery' => 'رمز باید ۸ تا ۲۵۶ نویسه باشد و ابتدا یا انتهای آن فاصله نداشته باشد.',
            'current' => 'رمز فعلی درست نیست.',
            'same' => 'رمز جدید باید با رمز فعلی متفاوت باشد.',
            'code' => 'کد معتبر نیست یا اعتبار آن تمام شده است. در صورت نیاز کد تازه بگیرید.',
            'error' => 'تغییر رمز انجام نشد. دوباره تلاش کنید.',
            default => '',
        };
    }

    private static function account(string $login): ?WP_User {
        if ($login === '' || strlen($login) > 254) {
            return null;
        }
        $user = get_user_by('login', $login) ?: get_user_by('email', $login);
        return $user && !Earnix_Local_OTP::is_test_user($user->ID) ? $user : null;
    }

    private static function redeem(string $login, string $key, string $password): string {
        $user = self::account($login);
        $phone = $user ? Earnix_Recovery_SMS::phone($user->ID) : '';
        if (!Earnix_Recovery_SMS::redeem($user, 'reset', $phone, $key)) {
            return 'code';
        }
        if (wp_is_password_reset_allowed_for_user($user) !== true) {
            return 'code';
        }

        $errors = new WP_Error();
        do_action('validate_password_reset', $errors, $user);
        if ($errors->has_errors()) {
            return 'error';
        }

        reset_password($user, $password);
        WP_Session_Tokens::get_instance($user->ID)->destroy_all();
        if ($user->user_email) {
            wp_mail($user->user_email, 'رمز عبور حساب ارنومکس تغییر کرد',
                'رمز عبور حساب شما تغییر کرد. اگر شما این تغییر را انجام نداده‌اید، رمز را دوباره بازیابی کنید و با پشتیبانی تماس بگیرید.');
        }
        wp_safe_redirect(self::login_url(), 303);
        exit;
    }

    public static function prepare_recovery(): array {
        $state = ['login' => '', 'notice' => '', 'error' => '', 'remaining' => Earnix_Recovery_SMS::timer()];
        if (!Earnix_Recovery_SMS::configured() && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $state['notice'] = 'سرویس ارسال پیامک در حال حاضر در دسترس نیست.';
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return $state;
        }
        check_admin_referer('earnix_password_recovery');
        $login = trim(self::input('recovery_login'));
        $state['login'] = strlen($login) <= 254 ? $login : '';
        $action = self::input('recovery_action');
        if ($action === 'request') {
            if (!Earnix_Recovery_SMS::configured()) {
                $state['notice'] = 'سرویس ارسال پیامک در حال حاضر در دسترس نیست.';
                return $state;
            }
            if ($state['remaining'] === 0) {
                $start = time();
                $user = self::account($state['login']);
                if ($user && wp_is_password_reset_allowed_for_user($user) !== true) {
                    $user = null;
                }
                Earnix_Recovery_SMS::request($user, 'reset', $user ? Earnix_Recovery_SMS::phone($user->ID) : '');
                Earnix_Recovery_SMS::start_timer($start);
                $state['remaining'] = Earnix_Recovery_SMS::timer();
            }
            $state['notice'] = 'اگر برای این حساب شمارهٔ تأییدشده ثبت شده باشد و امکان ارسال وجود داشته باشد، کد پیامک می‌شود.';
        } elseif ($action === 'reset') {
            $password = self::input('new_password');
            $error = self::password_error($password, self::input('confirm_password'), self::RECOVERY_MIN_LENGTH);
            if ($error === 'invalid') {
                $error = 'invalid_recovery';
            }
            $state['error'] = self::message($error ?: self::redeem($state['login'], trim(self::input('recovery_code')), $password));
        }
        return $state;
    }

    public static function change(): void {
        check_admin_referer('earnix_change_password');
        $user = wp_get_current_user();
        if (!$user->exists() || Earnix_Local_OTP::is_test_user($user->ID)) {
            self::back('error');
        }
        $current = self::input('current_password');
        $password = self::input('new_password');
        $error = self::password_error($password, self::input('confirm_password'));
        if ($error !== '') {
            self::back($error);
        }
        if ($current === '' || strlen($current) > 4096 || !wp_check_password($current, $user->user_pass, $user->ID)) {
            self::back('current');
        }
        if ($password === $current) {
            self::back('same');
        }

        $result = wp_update_user(['ID' => $user->ID, 'user_pass' => $password]);
        if (is_wp_error($result)) {
            self::back('error');
        }
        WP_Session_Tokens::get_instance($user->ID)->destroy_all();
        wp_logout();
        wp_safe_redirect(self::login_url(), 303);
        exit;
    }

    private static function back(string $error): void {
        wp_safe_redirect(add_query_arg('password_error', $error, Earnix_Account_Settings::url('security')) . '#earnix-password-settings', 303);
        exit;
    }
}
