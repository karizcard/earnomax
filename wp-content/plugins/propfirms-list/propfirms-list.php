<?php
/**
 * Plugin Name: Earnix Prop Firms List
 * Description: RTL directory of prop firms via [propfirms_list].
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/class-pf-meta.php';
require_once __DIR__ . '/includes/class-pf-metabox.php';
require_once __DIR__ . '/includes/class-pf-schema.php';
require_once __DIR__ . '/includes/class-pf-logos.php';
require_once __DIR__ . '/includes/class-pf-render.php';
require_once __DIR__ . '/includes/class-pf-resources.php';
require_once __DIR__ . '/includes/class-pf-funds.php';
require_once __DIR__ . '/includes/class-pf-gold.php';
require_once __DIR__ . '/includes/class-pf-profiles.php';
require_once __DIR__ . '/includes/profile-hooks.php';

add_action('init', [Earnix_PF_Meta::class, 'register']);
add_action('add_meta_boxes_post', [Earnix_PF_Metabox::class, 'add']);
add_action('save_post_post', [Earnix_PF_Metabox::class, 'save']);
add_action('admin_init', [Earnix_PF_Meta::class, 'settings']);
add_action('admin_menu', [Earnix_PF_Meta::class, 'menu']);
add_shortcode('propfirms_list', [Earnix_PF_Render::class, 'render']);
add_shortcode('earnix_brokers', [Earnix_PF_Render::class, 'render']);
add_shortcode('earnix_exchanges', [Earnix_PF_Render::class, 'render']);
add_shortcode('earnix_stock_brokers', [Earnix_PF_Render::class, 'render']);
add_shortcode('earnix_investment_funds', [Earnix_PF_Funds::class, 'render']);
add_shortcode('earnix_gold_platforms', [Earnix_PF_Gold::class, 'render']);

add_action('wp_enqueue_scripts', static function () {
    wp_enqueue_style('earnix-pf', plugins_url('assets/css/propfirms.css', __FILE__), [], '1.9.8');
    wp_register_script('earnix-pf', plugins_url('assets/js/propfirms.js', __FILE__), [], (string) filemtime(__DIR__ . '/assets/js/propfirms.js'), true);
});
