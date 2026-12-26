<?php
namespace Earnix\Support;

defined('ABSPATH') || exit;

final class Ui {
    public static function hooks(): void {
        add_action('wp', [self::class, 'bridge_chatics']);
        add_action('wp_enqueue_scripts', [self::class, 'customer_assets']);
        add_action('wp_footer', [self::class, 'widget'], 15);
        add_action('admin_enqueue_scripts', [self::class, 'staff_assets']);
    }

    public static function bridge_chatics(): void {
        if (remove_action('wp_footer', 'chatics_render_widget')) {
            add_action('wp_footer', [self::class, 'render_chatics']);
        }
    }

    public static function render_chatics(): void {
        ob_start();
        \chatics_render_widget();
        $html = new \WP_HTML_Tag_Processor(ob_get_clean());
        if (!$html->next_tag(['class_name' => 'chatics-content'])) {
            return;
        }
        // Only the authenticated WordPress proxy may contact the chat webhook.
        $html->remove_attribute('data-endpoint');
        $html->remove_attribute('data-knowledge-endpoint');
        if ($html->next_tag('FORM')) {
            $html->set_attribute('hidden', true);
        }
        if ($html->next_tag('IFRAME')) {
            $html->remove_attribute('data-src');
        }
        echo $html->get_updated_html();
    }

    private static function asset(string $name): string {
        return plugin_dir_url(EARNIX_SUPPORT_FILE) . 'assets/' . $name;
    }

    private static function version(string $name): string {
        return (string) filemtime(plugin_dir_path(EARNIX_SUPPORT_FILE) . 'assets/' . $name);
    }

    public static function customer_assets(): void {
        if (is_preview()) {
            return;
        }
        wp_enqueue_style('earnix-support-customer', self::asset('customer.css'), [], self::version('customer.css'));
        wp_enqueue_script('earnix-support-common', self::asset('common.js'), [], self::version('common.js'), true);
        wp_enqueue_script('earnix-support-customer', self::asset('customer.js'), ['earnix-support-common'], self::version('customer.js'), true);
        wp_add_inline_script('earnix-support-common', 'window.earnixSupport = ' . self::json([
            'endpoint' => admin_url('admin-ajax.php', 'relative'),
            'statuses' => Store::STATUSES,
            'priorities' => Store::PRIORITIES,
        ]) . ';', 'before');
    }

    public static function widget(): void {
        if (!wp_script_is('earnix-support-customer', 'enqueued')) {
            return;
        }
        ?>
        <div class="earnix-support-shell" dir="rtl" lang="fa">
            <button type="button" class="es-launch" data-es-launch hidden aria-haspopup="dialog">گفتگو با پشتیبان</button>
            <dialog class="es-dialog es-customer" data-es-widget aria-labelledby="es-widget-title">
                <header class="es-panel-head">
                    <h2 id="es-widget-title">پشتیبانی ارنومکس</h2>
                    <button type="button" data-es-close aria-label="بستن">×</button>
                </header>
                <?php self::customer_view(false); ?>
            </dialog>
        </div>
        <?php
    }

    public static function account(): void {
        ?>
        <section class="earnix-account-card es-customer" data-es-account dir="rtl" lang="fa" aria-labelledby="es-account-title">
            <header class="es-panel-head"><h1 id="es-account-title">پشتیبانی حساب</h1></header>
            <?php self::customer_view(true); ?>
        </section>
        <?php
    }

    private static function customer_view(bool $account): void {
        $login_page = get_page_by_path('login');
        $register_page = get_page_by_path('register');
        $login_url = $login_page && $login_page->post_status === 'publish' ? get_permalink($login_page) : wp_login_url();
        $register_url = $register_page && $register_page->post_status === 'publish' ? get_permalink($register_page) : wp_registration_url();
        if (wp_get_environment_type() === 'local' && class_exists(\Earnix_Local_OTP::class)) {
            $login_url = $register_url = \Earnix_Local_OTP::login_url();
        }
        require __DIR__ . '/../views/customer.php';
    }

    public static function staff_assets(string $hook): void {
        if (!Identity::staff()) {
            return;
        }
        wp_enqueue_script('earnix-support-common', self::asset('common.js'), [], self::version('common.js'), true);
        $config = [
            'endpoint' => admin_url('admin-ajax.php', 'relative'),
            'staffNonce' => wp_create_nonce('earnix_support_staff'), 'queueUrl' => Staff::url(),
            'statuses' => Store::STATUSES, 'priorities' => Store::PRIORITIES, 'reasons' => Routing::REASONS,
        ];
        wp_add_inline_script('earnix-support-common', 'window.earnixSupport = ' . self::json($config) . ';', 'before');
        wp_enqueue_script('earnix-support-badge', self::asset('badge.js'), ['earnix-support-common'], self::version('badge.js'), true);
        if ($hook === 'toplevel_page_' . Staff::PAGE) {
            wp_enqueue_style('earnix-support-admin', self::asset('admin.css'), [], self::version('admin.css'));
            wp_enqueue_script('earnix-support-admin', self::asset('admin.js'), ['earnix-support-badge'], self::version('admin.js'), true);
        }
    }

    private static function json(array $data): string {
        return wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
