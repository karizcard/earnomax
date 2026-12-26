<?php
/**
 * Plugin Name: Earnomax Smart Features
 * Description: Private savings goals, monthly reviews and comparisons using existing Earnomax records.
 */
defined('ABSPATH') || exit;

require_once __DIR__ . '/earnix-smart/goal-ai.php';
require_once __DIR__ . '/earnix-smart/goals.php';
require_once __DIR__ . '/earnix-smart/compare-market.php';

add_action('wp_enqueue_scripts', static function (): void {
    $goal = is_user_logged_in() && ($_GET['earnix_account'] ?? '') === Earnix_Goals::SCREEN;
    $compare = is_page('compare-financial-institutions');
    $market = is_page(['iran-stock-market-map', 'crypto-market-map', 'forex-market-map']);
    if (!$goal && !$compare && !$market) return;
    $url = plugin_dir_url(__FILE__) . 'earnix-smart/';
    $directory = __DIR__ . '/earnix-smart/';
    wp_enqueue_style('earnix-smart', $url . 'smart.css', [], (string) filemtime($directory . 'smart.css'));
    if ($goal) wp_enqueue_script('earnix-goal-scenario', $url . 'goals.js', [], (string) filemtime($directory . 'goals.js'), true);
}, 20);

add_action('template_redirect', static function (): void {
    // Different selections should never share a cached HTML response.
    if (is_page('compare-financial-institutions') && isset($_GET['smart_type'])) nocache_headers();
});
