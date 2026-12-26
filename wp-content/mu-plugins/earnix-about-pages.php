<?php
/**
 * Plugin Name: Earnix About Pages
 * Description: Public templates for pages in the Earnix about menu.
 */

defined('ABSPATH') || exit;

function earnix_about_support_phone(): array {
    return ['tel:+982191303154', '۰۲۱–۹۱۳۰۳۱۵۴'];
}

function earnix_about_pages(): array {
    static $pages;
    if ($pages === null) {
        $pages = require __DIR__ . '/earnix-about-pages/content.php';
    }
    return $pages;
}

function earnix_about_current_page(): ?string {
    if (!is_page() || is_preview() || isset($_GET['elementor-preview'])) {
        return null;
    }

    $slug = get_queried_object()->post_name;
    return isset(earnix_about_pages()[$slug]) ? $slug : null;
}

add_filter('template_include', static function (string $template): string {
    return earnix_about_current_page() !== null && !post_password_required()
        ? __DIR__ . '/earnix-about-pages/template.php'
        : $template;
}, 99);

add_action('wp_enqueue_scripts', static function (): void {
    if (earnix_about_current_page() === null || post_password_required()) {
        return;
    }

    $path = 'earnix-about-pages/pages.css';
    wp_enqueue_style('earnix-about-pages', plugin_dir_url(__FILE__) . $path, [], (string) filemtime(__DIR__ . '/' . $path));
});
