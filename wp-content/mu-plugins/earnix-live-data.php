<?php
/**
 * Plugin Name: Earnix Live Data
 * Description: Market desks, quote boards and the Earnix symbol directory.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/earnix-live-data/catalog.php';
require_once __DIR__ . '/earnix-live-data/feeds.php';
require_once __DIR__ . '/earnix-live-data/symbol-details.php';
require_once __DIR__ . '/earnix-live-data/symbol-insights.php';
require_once __DIR__ . '/earnix-live-data/market-maps.php';
require_once __DIR__ . '/earnix-live-data/crypto-coverage.php';
require_once __DIR__ . '/earnix-live-data/forex-map-feed.php';
require_once __DIR__ . '/earnix-live-data/market-analysis.php';

function earnix_live_current(): ?array {
    if (!is_page() || is_preview() || isset($_GET['elementor-preview']) || post_password_required()) {
        return null;
    }
    $slug = get_queried_object()->post_name;
    $pages = earnix_live_pages();
    return isset($pages[$slug]) ? ['slug' => $slug] + $pages[$slug] : null;
}

add_filter('template_include', static function (string $template): string {
    return earnix_live_current() ? __DIR__ . '/earnix-live-data/template.php' : $template;
}, 99);

add_action('wp_enqueue_scripts', static function (): void {
    $desk = earnix_live_current();
    if (!$desk) {
        return;
    }
    $directory = __DIR__ . '/earnix-live-data/';
    $url = plugin_dir_url(__FILE__) . 'earnix-live-data/';
    wp_enqueue_style('earnix-live-data', $url . 'market.css', ['dashicons'], (string) filemtime($directory . 'market.css'));
    if (isset($desk['map'])) {
        wp_enqueue_style('earnix-market-map-page', $url . 'market-map-page.css', ['earnix-live-data'], (string) filemtime($directory . 'market-map-page.css'));
        $forex = $desk['map'] === 'forex';
        if ($forex) {
            wp_enqueue_style('earnix-forex-map', $url . 'forex-map.css', ['earnix-market-map-page'], (string) filemtime($directory . 'forex-map.css'));
        }
        if (is_user_logged_in()) {
            $styles = [$forex ? 'earnix-forex-map' : 'earnix-market-map-page'];
            if (function_exists('earnix_pf_enqueue_experience_styles')) {
                earnix_pf_enqueue_experience_styles();
                $styles[] = 'earnix-pf-experiences';
            }
            if ($forex) {
                wp_enqueue_script('earnix-forex-map', $url . 'forex-map.js', [], (string) filemtime($directory . 'forex-map.js'), ['in_footer' => true, 'strategy' => 'defer']);
            } else {
                wp_enqueue_style('earnix-market-maps', $url . 'market-map.css', $styles, (string) filemtime($directory . 'market-map.css'));
                $map_scripts = [];
                if ($desk['map'] === 'crypto') {
                    wp_enqueue_script('earnix-crypto-coverage', $url . 'crypto-coverage.js', [], (string) filemtime($directory . 'crypto-coverage.js'), ['in_footer' => true, 'strategy' => 'defer']);
                    $map_scripts[] = 'earnix-crypto-coverage';
                }
                wp_enqueue_script('earnix-market-maps', $url . 'market-map.js', $map_scripts, (string) filemtime($directory . 'market-map.js'), ['in_footer' => true, 'strategy' => 'defer']);
                $styles = ['earnix-market-maps'];
            }
            wp_enqueue_style('earnix-market-map-community', $url . 'market-map-community.css', $styles, (string) filemtime($directory . 'market-map-community.css'));
        } elseif (!$forex) {
            wp_style_add_data('earnix-market-map-page', 'path', $directory . 'market-map-page.css');
        }
        return;
    }
    wp_enqueue_script('earnix-live-data', $url . 'market.js', [], (string) filemtime($directory . 'market.js'), true);
    if ($desk['view'] === 'calendar') earnix_solar_clock_script('earnix-live-data');
    $symbol = $desk['view'] === 'symbols' ? earnix_symbol_current() : null;
    if ($symbol) {
        wp_enqueue_style('earnix-symbol-detail', $url . 'symbol-detail.css', ['earnix-live-data'], (string) filemtime($directory . 'symbol-detail.css'));
        if (earnix_symbol_history_source($symbol['key'], $symbol['asset'])) {
            wp_enqueue_script('earnix-symbol-detail', $url . 'symbol-detail.js', [], (string) filemtime($directory . 'symbol-detail.js'), ['in_footer' => true, 'strategy' => 'defer']);
            wp_enqueue_script('earnix-symbol-insights', $url . 'symbol-insights.js', [], (string) filemtime($directory . 'symbol-insights.js'), ['in_footer' => true, 'strategy' => 'defer']);
        }
    }
});

add_action('wp_enqueue_scripts', static function (): void {
    if (!isset(earnix_live_current()['map']) || is_user_logged_in() || is_customize_preview()) {
        return;
    }

    // The guest template has no financial directory or member components.
    wp_dequeue_style('earnix-pf');
    remove_action('wp_head', 'print_emoji_detection_script', 7);

    // Use WordPress's dependency checks to keep scripts that need the head in place.
    foreach (['jquery', 'jquery-core', 'jquery-migrate'] as $handle) {
        wp_script_add_data($handle, 'group', 1);
    }
    foreach ([
        'earnix-mega-menu', 'earnix-theme-mode', 'chatics-frontend', 'hello-theme-frontend',
        'elementor-webpack-runtime', 'elementor-frontend-modules', 'elementor-frontend',
        'smartmenus', 'e-sticky', 'elementor-pro-webpack-runtime', 'elementor-pro-frontend',
        'pro-elements-handlers',
    ] as $handle) {
        wp_script_add_data($handle, 'strategy', 'defer');
    }
}, 99);

add_filter('rank_math/frontend/title', static function ($title) {
    if ($symbol = earnix_symbol_current()) {
        [, $label, , , $feed] = $symbol['asset'];
        return ($feed === 'official' ? "معرفی {$label}" : "قیمت {$label} و نمودار تاریخچه") . ' | Earnomax';
    }
    $page = earnix_live_current();
    return $page ? $page['title'] . ' | Earnomax' : $title;
});

add_filter('rank_math/frontend/description', static function ($description) {
    if ($symbol = earnix_symbol_current()) {
        [, $label, , , $feed, $context] = $symbol['asset'];
        return ($feed === 'official' ? "مشخصات {$label} و پیوند ناشر شاخص. " : "آخرین نرخ {$label}، نمودار تاریخچه و تغییر قیمت در بازه‌های مختلف. ") . $context;
    }
    $page = earnix_live_current();
    return $page['description'] ?? $page['intro'] ?? $description;
});

add_filter('rank_math/frontend/canonical', static function ($canonical) {
    $symbol = earnix_symbol_current();
    return $symbol ? earnix_live_symbol_url($symbol['key']) : $canonical;
});

add_filter('get_canonical_url', static function ($canonical, WP_Post $post) {
    $symbol = earnix_symbol_current();
    return $symbol && $post->ID === get_queried_object_id() ? earnix_live_symbol_url($symbol['key']) : $canonical;
}, 10, 2);
