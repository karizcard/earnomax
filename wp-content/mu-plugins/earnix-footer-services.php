<?php
/**
 * Plugin Name: Earnix Footer Services
 * Description: Adds support links and an optional official eNamad seal to the Elementor footer.
 */

defined('ABSPATH') || exit;

final class Earnix_Footer_Services {
    private const OPTION = 'earnix_enamad_url';
    private const SETTINGS = 'earnix-footer';
    private const SEAL_HOST = 'https://trustseal.enamad.ir';

    public static function register(): void {
        register_setting(self::SETTINGS, self::OPTION, [
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => [self::class, 'sanitize_seal'],
        ]);
    }

    public static function admin_menu(): void {
        add_options_page('فوتر ارنومکس', 'فوتر ارنومکس', 'manage_options', self::SETTINGS, [self::class, 'settings_page']);
    }

    private static function seal_args(string $value): array {
        $parts = wp_parse_url(html_entity_decode(trim($value), ENT_QUOTES, 'UTF-8'));
        if (strtolower($parts['scheme'] ?? '') !== 'https'
            || strtolower($parts['host'] ?? '') !== 'trustseal.enamad.ir'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || !in_array($parts['path'] ?? '/', ['/', '/logo.aspx', '/Logo.aspx'], true)) {
            return [];
        }

        parse_str($parts['query'] ?? '', $query);
        $id = $query['id'] ?? '';
        $code = $query['Code'] ?? $query['code'] ?? '';
        if (!is_string($id) || !preg_match('/\A[0-9]{1,16}\z/', $id)
            || !is_string($code) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $code)) {
            return [];
        }

        return ['id' => $id, 'Code' => $code];
    }

    public static function sanitize_seal($value): string {
        if (is_string($value) && trim($value) === '') return '';
        $args = is_string($value) ? self::seal_args($value) : [];
        if (!$args) {
            add_settings_error(self::OPTION, 'earnix_enamad_invalid', 'نشانی تصویر یا استعلام اینماد را با دامنهٔ trustseal.enamad.ir و پارامترهای id و Code وارد کنید.');
            return (string) get_option(self::OPTION, '');
        }

        return add_query_arg($args, self::SEAL_HOST . '/');
    }

    public static function settings_page(): void {
        if (!current_user_can('manage_options')) return;
        ?>
        <div class="wrap">
            <h1>فوتر ارنومکس</h1>
            <?php settings_errors(); ?>
            <form method="post" action="options.php">
                <?php settings_fields(self::SETTINGS); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="earnix-enamad-url">نشانی رسمی اینماد</label></th>
                        <td>
                            <input class="large-text ltr" type="url" dir="ltr" id="earnix-enamad-url" name="<?php echo esc_attr(self::OPTION); ?>"
                                value="<?php echo esc_attr(get_option(self::OPTION, '')); ?>" aria-describedby="earnix-enamad-help">
                            <p class="description" id="earnix-enamad-help">از کد اینمادِ صادرشده برای دامنهٔ ارنومکس، نشانی تصویر (<code>src</code>) یا پیوند کامل استعلام دارای <code>id</code> و <code>Code</code> را کپی کنید. برای حذف نشان، این فیلد را خالی بگذارید.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public static function enqueue(): void {
        $file = 'earnix-footer-services/footer.css';
        wp_enqueue_style('earnix-footer-services', plugin_dir_url(__FILE__) . $file, ['dashicons'], (string) filemtime(__DIR__ . '/' . $file));
    }

    public static function start_footer(): void {
        add_filter('elementor/frontend/the_content', [self::class, 'insert'], 20);
    }

    public static function end_footer(): void {
        remove_filter('elementor/frontend/the_content', [self::class, 'insert'], 20);
    }

    public static function insert(string $html): string {
        if (str_contains($html, 'earnix-footer-services')
            || !preg_match('/<div\b[^>]*\bclass="[^"]*\bex-footer-bottom\b[^"]*"/i', $html, $marker, PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        ob_start();
        self::render();
        $services = ob_get_clean();
        $html = substr_replace($html, $services, $marker[0][1], 0);

        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag('a')) {
            if ($tags->get_attribute('aria-label') === 'Earnomax — صفحه اصلی') {
                $tags->set_attribute('href', home_url('/'));
            }
        }
        $html = $tags->get_updated_html();

        if (function_exists('earnix_about_support_phone')) {
            [$phone, $label] = earnix_about_support_phone();
            $link = '<a class="earnix-footer-phone" href="' . esc_url($phone) . '"><bdi dir="ltr">' . esc_html($label) . '</bdi></a>';
            $html = str_replace('<span>شماره تماس: به‌زودی</span>', '<span>شماره تماس: ' . $link . '</span>', $html);
        }
        return $html;
    }

    private static function render(): void {
        $seal = self::seal_args((string) get_option(self::OPTION, ''));
        ?>
        <section class="earnix-footer-services" dir="rtl" aria-label="پشتیبانی و اینماد">
            <div class="earnix-footer-support">
                <h2>راهنما و پشتیبانی</h2>
                <nav aria-label="دسترسی‌های پشتیبانی">
                    <a href="<?php echo esc_url(home_url('/contact/#faq')); ?>">
                        <span class="dashicons dashicons-editor-help" aria-hidden="true"></span> پرسش‌های متداول
                    </a>
                    <a href="<?php echo esc_url(home_url('/contact/#topics')); ?>">
                        <span class="dashicons dashicons-flag" aria-hidden="true"></span> گزارش خطا
                    </a>
                </nav>
            </div>
            <div class="earnix-footer-seal">
                <?php if ($seal) : ?>
                    <a class="earnix-footer-seal-link"
                        href="<?php echo esc_url(add_query_arg($seal, self::SEAL_HOST . '/')); ?>"
                        target="_blank" rel="noopener" referrerpolicy="origin">
                        <img src="<?php echo esc_url(add_query_arg($seal, self::SEAL_HOST . '/logo.aspx')); ?>"
                            alt="" width="68" height="68" loading="lazy" decoding="async" referrerpolicy="origin">
                        <span>استعلام اینماد ارنومکس</span>
                    </a>
                <?php else : ?>
                    <span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
                    <div><strong>اینماد</strong><small>کد نماد در سایت ثبت نشده است.</small></div>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }
}

add_action('admin_init', [Earnix_Footer_Services::class, 'register']);
add_action('admin_menu', [Earnix_Footer_Services::class, 'admin_menu']);
add_action('wp_enqueue_scripts', [Earnix_Footer_Services::class, 'enqueue']);
add_action('elementor/theme/before_do_footer', [Earnix_Footer_Services::class, 'start_footer']);
add_action('elementor/theme/after_do_footer', [Earnix_Footer_Services::class, 'end_footer']);
