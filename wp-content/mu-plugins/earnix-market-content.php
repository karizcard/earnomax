<?php
/**
 * Plugin Name: Earnix Market Editorial
 * Description: Market newsroom, magazine, scenario desk and investor protection guides.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/earnix-market-content/content.php';
require_once __DIR__ . '/earnix-market-content/feed.php';

function earnix_editorial_current(): ?array {
    if (!is_page() || is_preview() || isset($_GET['elementor-preview']) || post_password_required()) {
        return null;
    }
    $slug = get_queried_object()->post_name;
    $pages = earnix_editorial_pages();
    return isset($pages[$slug]) ? ['slug' => $slug] + $pages[$slug] : null;
}

add_filter('template_include', static function (string $template): string {
    return earnix_editorial_current() ? __DIR__ . '/earnix-market-content/template.php' : $template;
}, 99);

add_action('wp_enqueue_scripts', static function (): void {
    if (!earnix_editorial_current()) return;
    $dir = __DIR__ . '/earnix-market-content/';
    $url = plugin_dir_url(__FILE__) . 'earnix-market-content/';
    wp_enqueue_style('earnix-market-content', $url . 'editorial.css', ['dashicons'], (string) filemtime($dir . 'editorial.css'));
    wp_enqueue_script('earnix-market-content', $url . 'editorial.js', [], (string) filemtime($dir . 'editorial.js'), true);
});

add_filter('rank_math/frontend/title', static function ($title) {
    $page = earnix_editorial_current();
    return $page ? $page['seo'] . ' | Earnomax' : $title;
});

add_filter('rank_math/frontend/description', static function ($description) {
    return earnix_editorial_current()['intro'] ?? $description;
});
