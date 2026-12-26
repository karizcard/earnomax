<?php
/**
 * Plugin Name: Earnix Financial Tools
 * Description: Financial tools, calculators and market reference pages.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/earnix-financial-tools/rates.php';

function earnix_tools_pages(): array {
    static $pages;
    if ($pages === null) {
        $pages = require __DIR__ . '/earnix-financial-tools/content.php';
    }
    return $pages;
}

function earnix_tools_current(): ?array {
    if (!is_page() || is_preview() || isset($_GET['elementor-preview']) || post_password_required()) {
        return null;
    }

    $slug = get_queried_object()->post_name;
    if (function_exists('earnix_live_pages') && isset(earnix_live_pages()[$slug])) {
        return null;
    }
    $pages = earnix_tools_pages();
    return isset($pages[$slug]) ? ['slug' => $slug] + $pages[$slug] : null;
}

add_filter('template_include', static function (string $template): string {
    $page = earnix_tools_current();
    if (!$page) {
        return $template;
    }
    $file = match ($page['kind']) {
        'institution-hub' => 'institution-hub.php',
        'drawdown' => 'drawdown.php',
        default => 'template.php',
    };
    return __DIR__ . '/earnix-financial-tools/' . $file;
}, 99);

add_action('wp_enqueue_scripts', static function (): void {
    $page = earnix_tools_current();
    if (!$page) {
        return;
    }

    $directory = __DIR__ . '/earnix-financial-tools/';
    $url = plugin_dir_url(__FILE__) . 'earnix-financial-tools/';
    if ($page['kind'] === 'drawdown') {
        wp_enqueue_style('earnix-drawdown-lab', $url . 'drawdown.css', [], (string) filemtime($directory . 'drawdown.css'));
        wp_enqueue_script('earnix-drawdown-lab', $url . 'drawdown.js', [], (string) filemtime($directory . 'drawdown.js'), ['in_footer' => true, 'strategy' => 'defer']);
        return;
    }
    wp_enqueue_style('earnix-financial-tools', $url . 'tools.css', ['dashicons'], (string) filemtime($directory . 'tools.css'));
    if ($page['kind'] === 'institution-hub') {
        wp_enqueue_style('earnix-institution-hub', $url . 'institution-hub.css', ['earnix-financial-tools'], (string) filemtime($directory . 'institution-hub.css'));
    }
    if (in_array($page['kind'], ['spread', 'leverage', 'convert', 'trade', 'crypto', 'world', 'calendar', 'policy', 'exchange', 'bonus'], true)) {
        wp_enqueue_script('earnix-financial-tools', $url . 'tools.js', [], (string) filemtime($directory . 'tools.js'), true);
        if ($page['kind'] === 'calendar') earnix_solar_clock_script('earnix-financial-tools');
    }
});

add_filter('rank_math/frontend/title', static function (string $title): string {
    $page = earnix_tools_current();
    return $page ? $page['seo'] . ' | Earnomax' : $title;
});

add_filter('rank_math/frontend/description', static function ($description) {
    return earnix_tools_current()['intro'] ?? $description;
});
