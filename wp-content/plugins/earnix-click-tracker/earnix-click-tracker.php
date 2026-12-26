<?php
/**
 * Plugin Name: Earnix Click Tracker
 * Description: گزارش بازدید از سایت مؤسسات مالی ارنومکس
 * Version: 1.0.3
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */
namespace Earnix\ClickTracker;

defined('ABSPATH') || exit;
define('EARNIX_CLICK_TRACKER_FILE', __FILE__);

require_once __DIR__ . '/includes/catalog.php';
require_once __DIR__ . '/includes/calendar.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/frontend.php';
require_once __DIR__ . '/includes/reports.php';
require_once __DIR__ . '/includes/xlsx.php';

register_activation_hook(__FILE__, [Storage::class, 'install']);
register_deactivation_hook(__FILE__, [Storage::class, 'deactivate']);
add_action('admin_init', [Storage::class, 'maybe_upgrade']);
add_action('earnix_click_cleanup', [Storage::class, 'cleanup']);
Frontend::hooks();
Reports::hooks();
