<?php
/**
 * Plugin Name: Earnix Account
 * Description: Adds account navigation and profile settings for signed-in visitors.
 */

defined('ABSPATH') || exit;

final class Earnix_Account {
    // Button widgets in the existing Elementor header.
    private const LOGIN_WIDGET = '6c33cb19';
    private const REGISTER_WIDGET = '468c5c28';
    private const ROUTE = 'earnix_account';
    public const FINANCIAL_PLANNING = 'financial-planning';
    public const ASSESSMENT_HISTORY = 'assessment-history';
    public const GOALS = 'goal-tracker';
    public const PORTFOLIO = 'portfolio';
    public const DAILY_SIGNAL = 'daily-signal';

    public static function url(string $screen = 'panel'): string {
        return add_query_arg(self::ROUTE, $screen, home_url('/'));
    }

    private static function screen(): string {
        $screen = $_GET[self::ROUTE] ?? '';
        $screens = ['panel', 'settings', self::FINANCIAL_PLANNING, self::ASSESSMENT_HISTORY, self::GOALS, self::PORTFOLIO, self::DAILY_SIGNAL];
        if (class_exists(\Earnix\Support\Ui::class)) {
            $screens[] = 'support';
        }
        return in_array($screen, $screens, true) ? $screen : '';
    }

    public static function add_planning_button(string $content): string {
        if (!is_front_page() || isset($_GET['elementor-preview'])
            || !str_contains($content, 'data-id="5952c67a"')
            || str_contains($content, 'earnix-hero-planning')) {
            return $content;
        }

        ob_start();
        ?>
        <div class="elementor-element elementor-widget elementor-widget-button ex-btn-ghost-light earnix-hero-planning">
            <a class="elementor-button elementor-button-link elementor-size-md" href="<?php echo esc_url(self::url(self::FINANCIAL_PLANNING)); ?>">
                <span class="elementor-button-content-wrapper">
                    <span class="elementor-button-text">برنامه‌ریزی مالی</span>
                </span>
            </a>
        </div>
        <?php
        $button = ob_get_clean();

        // Insert beside the other hero buttons even when Elementor reuses cached widget markup.
        return preg_replace_callback(
            '~<div\b[^>]*\sdata-id="6bb68339"[^>]*>~',
            static fn(array $widget): string => $button . $widget[0],
            $content,
            1
        ) ?? $content;
    }

    public static function before_header(): void {
        if (!is_user_logged_in() || \Elementor\Plugin::$instance->preview->is_preview_mode()) {
            return;
        }

        // Elementor may already have cached the header with the guest buttons.
        add_filter('pre_option_elementor_element_cache_ttl', [self::class, 'disable_header_cache']);
        add_filter('elementor/widget/render_content', [self::class, 'replace_login'], 10, 2);
        add_filter('elementor/frontend/widget/should_render', [self::class, 'hide_register'], 10, 2);
    }

    public static function after_header(): void {
        remove_filter('pre_option_elementor_element_cache_ttl', [self::class, 'disable_header_cache']);
        remove_filter('elementor/widget/render_content', [self::class, 'replace_login'], 10);
        remove_filter('elementor/frontend/widget/should_render', [self::class, 'hide_register'], 10);
    }

    public static function disable_header_cache(): string {
        return 'disable';
    }

    public static function hide_register(bool $visible, $widget): bool {
        return $visible && $widget->get_id() !== self::REGISTER_WIDGET;
    }

    public static function replace_login(string $content, $widget): string {
        if ($widget->get_id() !== self::LOGIN_WIDGET) {
            return $content;
        }

        $user = wp_get_current_user();
        ob_start();
        ?>
        <details class="earnix-account-menu" dir="rtl">
            <summary aria-label="منوی حساب کاربری">
                <?php Earnix_Account_Avatar::render($user); ?>
                <span class="earnix-account-chevron" aria-hidden="true"></span>
            </summary>
            <nav class="earnix-account-links" aria-label="حساب کاربری">
                <a href="<?php echo esc_url(self::url()); ?>">
                    <span class="dashicons dashicons-dashboard" aria-hidden="true"></span>
                    پنل کاربری
                </a>
                <a href="<?php echo esc_url(self::url(self::FINANCIAL_PLANNING)); ?>">
                    <span class="dashicons dashicons-chart-pie" aria-hidden="true"></span>
                    برنامه‌ریزی مالی من
                </a>
                <a href="<?php echo esc_url(self::url('settings')); ?>">
                    <span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
                    تنظیمات
                </a>
                <?php if (class_exists(\Earnix\Support\Ui::class)) : ?>
                    <a href="<?php echo esc_url(self::url('support')); ?>">
                        <span class="dashicons dashicons-sos" aria-hidden="true"></span> پشتیبانی
                    </a>
                <?php endif; ?>
                <a class="earnix-account-logout" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">
                    <span class="dashicons dashicons-exit" aria-hidden="true"></span>
                    خروج از حساب
                </a>
            </nav>
        </details>
        <?php
        return ob_get_clean();
    }

    public static function enqueue(): void {
        $auth_page = is_page(['login', 'register']);
        if (!is_user_logged_in() && !$auth_page) {
            return;
        }

        $assets = 'earnix-account/';
        $url = plugin_dir_url(__FILE__) . $assets;
        wp_enqueue_style('earnix-account', $url . 'account.css', ['dashicons'], (string) filemtime(__DIR__ . '/' . $assets . 'account.css'));
        if (self::screen() === self::PORTFOLIO) {
            Earnix_Portfolio::enqueue($url);
        }
        if (self::screen() === self::DAILY_SIGNAL) {
            $signal = __DIR__ . '/earnix-account/daily-signal/';
            wp_enqueue_style('earnix-daily-signal', $url . 'daily-signal/signal.css', ['earnix-account'], (string) filemtime($signal . 'signal.css'));
            wp_enqueue_script('earnix-daily-signal', $url . 'daily-signal/signal.js', [], (string) filemtime($signal . 'signal.js'), true);
        }
        if ($auth_page) {
            wp_enqueue_style('earnix-auth', $url . 'auth.css', ['earnix-account'], (string) filemtime(__DIR__ . '/' . $assets . 'auth.css'));
        }
        if (is_page('login') && ($_GET['login_method'] ?? '') === 'recovery') {
            wp_enqueue_script('earnix-recovery-timer', $url . 'recovery-timer.js', [], (string) filemtime(__DIR__ . '/' . $assets . 'recovery-timer.js'), true);
        }
        if (is_user_logged_in()) {
            wp_enqueue_script('earnix-account', $url . 'account.js', [], (string) filemtime(__DIR__ . '/' . $assets . 'account.js'), true);
        }
    }

    public static function prepare(): void {
        if (is_user_logged_in()) {
            // The header includes a logout nonce tied to this session.
            nocache_headers();
        }

        $screen = self::screen();
        if ($screen === '') {
            return;
        }

        nocache_headers();
        if (!is_user_logged_in()) {
            wp_safe_redirect(Earnix_Local_OTP::login_url($screen));
            exit;
        }

        if ($screen === self::PORTFOLIO && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            Earnix_Portfolio::handle();
        }

        if ($screen === self::GOALS && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            Earnix_Goals::handle();
        }

        if ($screen === 'settings' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (isset($_POST['earnix_photo_action'])) {
                Earnix_Account_Avatar::handle_request();
            }
            if (Earnix_Account_Settings::section() === 'display') {
                Earnix_Account_Settings::save_calendar();
            }
            if (Earnix_Account_Settings::section() === 'security') {
                if (isset($_POST['earnix_recovery_phone'])) {
                    Earnix_Recovery_SMS::save_phone();
                }
                if (isset($_POST['earnix_change_password'])) {
                    Earnix_Passwords::change();
                }
                Earnix_Account_Settings::close_other_sessions();
            }
            self::save_settings();
        }
    }

    private static function save_settings(): void {
        check_admin_referer('earnix_account_settings');
        $input = $_POST['display_name'] ?? '';
        $name = is_string($input) ? sanitize_text_field(wp_unslash($input)) : '';
        $profile = ['ID' => get_current_user_id(), 'display_name' => $name];
        $valid = $name !== '' && mb_strlen($name, 'UTF-8') <= 100;
        foreach (['first_name', 'last_name'] as $field) {
            if (isset($_POST[$field])) {
                $value = $_POST[$field];
                $profile[$field] = is_string($value) ? sanitize_text_field(wp_unslash($value)) : '';
                $valid = $valid && is_string($value) && mb_strlen($profile[$field], 'UTF-8') <= 100;
            }
        }
        $result = !$valid ? 'invalid' : (is_wp_error(wp_update_user($profile)) ? 'error' : 'saved');

        wp_safe_redirect(add_query_arg('account_status', $result, self::url('settings')), 303);
        exit;
    }

    public static function template(string $template): string {
        return self::screen() === '' ? $template : __DIR__ . '/earnix-account/template.php';
    }

    public static function title(array $parts): array {
        $screen = self::screen();
        if ($screen !== '') {
            unset($parts['tagline']);
            $parts['title'] = match ($screen) {
                'settings' => 'تنظیمات حساب',
                'support' => 'پشتیبانی حساب',
                self::FINANCIAL_PLANNING => 'برنامه‌ریزی مالی من',
                self::ASSESSMENT_HISTORY => 'تاریخچهٔ ارزیابی من',
                self::GOALS => 'همراه مالی من',
                self::PORTFOLIO => 'پرتفوی من',
                self::DAILY_SIGNAL => 'سیگنال روز',
                default => 'پنل کاربری',
            };
        }
        return $parts;
    }
}

add_action('elementor/theme/before_do_header', [Earnix_Account::class, 'before_header']);
add_filter('elementor/frontend/the_content', [Earnix_Account::class, 'add_planning_button']);
add_action('elementor/theme/after_do_header', [Earnix_Account::class, 'after_header']);
add_action('wp_enqueue_scripts', [Earnix_Account::class, 'enqueue']);
add_action('template_redirect', [Earnix_Account::class, 'prepare'], 1);
add_filter('template_include', [Earnix_Account::class, 'template']);
add_filter('document_title_parts', [Earnix_Account::class, 'title']);

require_once __DIR__ . '/earnix-account/local-otp.php';
require_once __DIR__ . '/earnix-account/recovery-sms.php';
require_once __DIR__ . '/earnix-account/passwords.php';
require_once __DIR__ . '/earnix-account/login.php';
require_once __DIR__ . '/earnix-account/avatar.php';
require_once __DIR__ . '/earnix-account/settings.php';
require_once __DIR__ . '/earnix-account/planning/service.php';
require_once __DIR__ . '/earnix-account/portfolio/service.php';
require_once __DIR__ . '/earnix-account/daily-signal/service.php';
