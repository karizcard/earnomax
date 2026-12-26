<?php
defined('ABSPATH') || exit;

final class Earnix_Login {
    public static function registration_url(): string {
        if (Earnix_Local_OTP::screen() !== Earnix_Account::FINANCIAL_PLANNING) {
            return home_url('/register/');
        }

        $login_url = Earnix_Local_OTP::login_url(Earnix_Account::FINANCIAL_PLANNING);
        if (Earnix_Local_OTP::enabled()) {
            return $login_url;
        }

        return get_option('users_can_register')
            ? add_query_arg('redirect_to', $login_url, wp_registration_url())
            : '';
    }

    public static function method_links(string $login_url, bool $use_password): void {
        ?>
        <nav class="earnix-login-methods" aria-label="روش ورود">
            <a href="<?php echo esc_url(add_query_arg('login_method', 'otp', $login_url)); ?>"<?php if (!$use_password) echo ' aria-current="page"'; ?>>
                کد یک‌بارمصرف
                <?php if (!$use_password) : ?>
                    <span class="earnix-otp-spray" aria-hidden="true">
                        <?php for ($i = 0; $i < 34; ++$i) : ?>
                            <span style="--i:<?php echo $i; ?>"></span>
                        <?php endfor; ?>
                    </span>
                <?php endif; ?>
            </a>
            <a href="<?php echo esc_url(add_query_arg('login_method', 'password', $login_url)); ?>"<?php if ($use_password) echo ' aria-current="page"'; ?>>نام کاربری و رمز</a>
        </nav>
        <?php
    }

    public static function return_password_error(WP_Error $errors): WP_Error {
        $screen = $_POST['earnix_password_screen'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($screen)) {
            return $errors;
        }

        $credential_errors = ['invalid_username', 'invalid_email', 'incorrect_password', 'empty_username', 'empty_password'];
        if (!$errors->has_errors() || array_diff($errors->get_error_codes(), $credential_errors)) {
            return $errors;
        }

        $url = add_query_arg([
            'login_method' => 'password',
            'earnix_login_error' => 'credentials',
        ], Earnix_Local_OTP::login_url($screen));
        wp_safe_redirect($url, 303);
        exit;
    }

    public static function prepare(): void {
        if (!is_page(['login', 'register']) || isset($_GET['elementor-preview'])) {
            return;
        }

        add_filter('elementor/widget/render_content', [self::class, 'normalize_links'], 20);
        if (is_page('register')) {
            require __DIR__ . '/registration.php';
            Earnix_Registration::prepare();
            return;
        }

        nocache_headers();
        $screen = Earnix_Local_OTP::screen();
        $redirect = Earnix_Local_OTP::destination();
        $method = $_GET['login_method'] ?? '';
        $recovering = $method === 'recovery';
        if (is_user_logged_in()) {
            wp_safe_redirect($recovering ? Earnix_Account_Settings::url('security') : $redirect, 303);
            exit;
        }

        $login_url = Earnix_Local_OTP::login_url($screen);
        $otp_enabled = Earnix_Local_OTP::enabled();
        $use_password = $method === 'password' || (!$otp_enabled && $method !== 'otp');
        $recovery = $recovering ? Earnix_Passwords::prepare_recovery() : null;
        if (!$recovering && !$use_password && $otp_enabled) {
            Earnix_Local_OTP::submit();
        }

        // Elementor stores a preview form. Render the working form on the public login page.
        add_filter('pre_option_elementor_element_cache_ttl', static fn(): string => 'disable');
        add_filter('elementor/widget/render_content', static function (string $content, $widget) use ($login_url, $redirect, $otp_enabled, $use_password, $recovery): string {
            if ($widget->get_id() !== 'd031159' || !str_contains($content, 'earnix-otp-form')) {
                return $content;
            }

            ob_start();
            if ($recovery !== null) {
                require __DIR__ . '/recovery-form.php';
            } elseif ($use_password) {
                require __DIR__ . '/password-form.php';
            } else {
                Earnix_Local_OTP::render_form($login_url, $otp_enabled);
            }
            return ob_get_clean();
        }, 10, 2);
    }

    public static function normalize_links(string $content): string {
        if (!str_contains($content, 'ex-auth-')) {
            return $content;
        }

        // The Elementor markup predates installations in a subdirectory.
        $markup = new WP_HTML_Tag_Processor($content);
        while ($markup->next_tag('A')) {
            $url = $markup->get_attribute('href');
            if ($url === '/' && $markup->has_class('ex-logo')) {
                $markup->set_attribute('href', home_url('/'));
            } elseif ($markup->has_class('ex-link') && in_array($url, ['/login/', '/terms/', '/privacy-policy/'], true)) {
                $markup->set_attribute('href', home_url($url));
            }
        }
        return $markup->get_updated_html();
    }
}

add_action('template_redirect', [Earnix_Login::class, 'prepare'], 2);
add_filter('wp_login_errors', [Earnix_Login::class, 'return_password_error'], 99);
