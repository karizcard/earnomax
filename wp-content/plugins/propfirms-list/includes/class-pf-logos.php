<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Logos {
    public static function local(string $source, string $post_slug = ''): string {
        static $images;
        if ($images === null) {
            $file = dirname(__DIR__) . '/data/directory-logos.json';
            $images = is_file($file) ? json_decode(file_get_contents($file), true) ?: [] : [];
        }

        $route = rtrim((string) wp_parse_url($source, PHP_URL_PATH), ':/') . '/';
        $entry = $images[$route] ?? $images['post:' . $post_slug] ?? [];
        if (!empty($entry['file'])) {
            return plugins_url('assets/images/directory-logos/' . $entry['file'], dirname(__DIR__) . '/propfirms-list.php');
        }
        return empty($entry['menu']) ? '' : self::menu($entry['menu']);
    }

    public static function menu(string $source): string {
        return class_exists('Earnix_Mega_Menu') ? Earnix_Mega_Menu::brand_logo(rtrim($source, ':/') . '/') : '';
    }

    public static function symbol(string $source, string $name): void {
        $logo = self::local($source) ?: self::menu($source);
        ?>
        <span class="pf-logo pf-card-symbol" aria-hidden="true">
            <?php if ($logo !== '') : ?>
                <?php Earnix_PF_Render::image(['logo' => $logo, 'title' => $name, 'en_name' => mb_substr($name, 0, 1)]); ?>
            <?php else : ?>
                <?php echo esc_html(mb_substr($name, 0, 1)); ?>
            <?php endif; ?>
        </span>
        <?php
    }
}
