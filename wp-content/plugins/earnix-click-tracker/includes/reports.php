<?php
namespace Earnix\ClickTracker;

use InvalidArgumentException;

defined('ABSPATH') || exit;
require_once __DIR__ . '/query.php';

final class Reports {
    private const SLUG = 'earnix-click-tracker';
    private const NONCE = 'earnix_click_admin';
    private const CAPABILITY = 'manage_options';

    public static function hooks(): void {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_init', [self::class, 'settings']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('wp_ajax_earnix_click_report', [self::class, 'report']);
        add_action('wp_ajax_earnix_click_timeline', [self::class, 'timeline']);
        add_action('admin_post_earnix_click_export', [self::class, 'export']);
    }

    public static function menu(): void {
        add_menu_page('آمار کلیک‌ها', 'آمار کلیک‌ها', self::CAPABILITY, self::SLUG,
            [self::class, 'page'], 'dashicons-chart-area', 59);
    }

    public static function settings(): void {
        register_setting(self::SLUG, 'earnix_click_mode', [
            'type' => 'string',
            'default' => 'optional',
            'sanitize_callback' => [Frontend::class, 'mode'],
        ]);
    }

    public static function assets(string $hook): void {
        if ($hook !== 'toplevel_page_' . self::SLUG) {
            return;
        }
        $base = plugin_dir_url(EARNIX_CLICK_TRACKER_FILE);
        $directory = plugin_dir_path(EARNIX_CLICK_TRACKER_FILE);
        wp_enqueue_style('earnix-click-admin', $base . 'assets/admin.css', [], (string) filemtime($directory . 'assets/admin.css'));
        wp_enqueue_script('earnix-click-chart', $base . 'assets/chart.umd.min.js', [], '4.5.1', true);
        wp_enqueue_script('earnix-click-admin', $base . 'assets/admin.js', ['earnix-click-chart'], (string) filemtime($directory . 'assets/admin.js'), true);
        wp_add_inline_script('earnix-click-admin', 'window.earnixClickAdmin = ' . wp_json_encode([
            'ajax' => admin_url('admin-ajax.php', 'relative'),
            'post' => admin_url('admin-post.php', 'relative'),
            'nonce' => wp_create_nonce(self::NONCE),
            'categories' => Catalog::CATEGORIES,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
    }

    public static function page(): void {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die('دسترسی به گزارش کلیک‌ها مجاز نیست.', '', ['response' => 403]);
        }
        $mode = Frontend::mode(get_option('earnix_click_mode'));
        require __DIR__ . '/../views/admin.php';
    }

    private static function authorize(): void {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !current_user_can(self::CAPABILITY)
            || !check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(['message' => 'دسترسی نامعتبر است. صفحه را دوباره بارگذاری کنید.'], 403);
        }
    }

    public static function report(): void {
        self::authorize();
        try {
            $query = new Query($_POST);
            if (isset($_POST['section']) && $_POST['section'] === 'log') {
                wp_send_json_success(['log' => $query->log(self::positive('page', 1))]);
            }
            $periods = new Query($_POST, '', false);
            wp_send_json_success([
                'cards' => $periods->cards(),
                'summary' => $query->summary(),
                'top' => $query->top(),
                'trend' => $query->trend(),
                'log' => $query->log(1),
                'items' => Query::items(),
            ]);
        } catch (InvalidArgumentException $exception) {
            wp_send_json_error(['message' => $exception->getMessage()], 422);
        } catch (\Throwable $exception) {
            wp_send_json_error(['message' => 'خواندن داده‌های گزارش ناموفق بود.'], 503);
        }
    }

    public static function timeline(): void {
        self::authorize();
        $actor = self::actor();
        if ($actor === '') {
            wp_send_json_error(['message' => 'شناسهٔ کاربر وارد نشده است.'], 422);
        }
        try {
            $query = new Query($_POST, $actor);
            wp_send_json_success($query->timeline(self::positive('before', PHP_INT_MAX)));
        } catch (InvalidArgumentException $exception) {
            wp_send_json_error(['message' => $exception->getMessage()], 422);
        } catch (\Throwable $exception) {
            wp_send_json_error(['message' => 'خواندن خط زمانی ناموفق بود.'], 503);
        }
    }

    private static function actor(): string {
        $value = $_POST['actor'] ?? '';
        if (!is_string($value)) {
            return '';
        }
        return wp_unslash($value);
    }

    private static function positive(string $key, int $fallback): int {
        $value = $_POST[$key] ?? null;
        return is_string($value) && ctype_digit($value) ? max(1, (int) $value) : $fallback;
    }

    public static function export(): void {
        global $wpdb;
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !current_user_can(self::CAPABILITY)) {
            wp_die('دسترسی به خروجی مجاز نیست.', '', ['response' => 403]);
        }
        check_admin_referer(self::NONCE, 'nonce');
        if (function_exists('set_time_limit')) {
            set_time_limit(180);
        }

        $in_transaction = false;
        try {
            $query = new Query($_POST, self::actor());
            if ($wpdb->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false
                || $wpdb->query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY') === false) {
                throw new \RuntimeException('Snapshot unavailable.');
            }
            $in_transaction = true;
            $snapshot = Query::snapshot();
            $file = Xlsx::build($query, $snapshot, $query->summary($snapshot));
        } catch (InvalidArgumentException $exception) {
            wp_die(esc_html($exception->getMessage()), '', ['response' => 422]);
        } catch (\Throwable $exception) {
            if ($in_transaction) {
                $wpdb->query('ROLLBACK');
            }
            wp_die('تهیهٔ فایل اکسل ناموفق بود.', '', ['response' => 503]);
        }
        $wpdb->query('COMMIT');

        if (headers_sent()) {
            fclose($file);
            exit;
        }
        while (ob_get_level() && ob_end_clean()) {
            // Prevent buffered markup from being prepended to the workbook.
        }
        $name = 'earnix-clicks-' . str_replace('/', '-', Calendar::date(Calendar::now())) . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        fpassthru($file);
        fclose($file);
        exit;
    }
}
