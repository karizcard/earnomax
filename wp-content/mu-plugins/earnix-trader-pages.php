<?php
/**
 * Plugin Name: Earnix Trader Pages
 * Description: Trader community, market radar and Traia pages.
 */

defined('ABSPATH') || exit;

function earnix_trader_page_slug(): ?string {
    if (!is_page() || is_preview() || isset($_GET['elementor-preview']) || post_password_required()) {
        return null;
    }

    $slug = get_queried_object()->post_name;
    return in_array($slug, ['trader-community', 'market-radar', 'traia'], true) ? $slug : null;
}

add_filter('template_include', static function (string $template): string {
    return earnix_trader_page_slug() ? __DIR__ . '/earnix-trader-pages/template.php' : $template;
}, 99);

add_action('wp_enqueue_scripts', static function (): void {
    $slug = earnix_trader_page_slug();
    if ($slug === null) {
        return;
    }

    $directory = __DIR__ . '/earnix-trader-pages/';
    $url = plugin_dir_url(__FILE__) . 'earnix-trader-pages/';
    wp_enqueue_style('earnix-trader-pages', $url . 'pages.css', ['dashicons'], (string) filemtime($directory . 'pages.css'));
    if ($slug !== 'trader-community') {
        wp_enqueue_script('earnix-trader-pages', $url . 'pages.js', [], (string) filemtime($directory . 'pages.js'), true);
    }
});
