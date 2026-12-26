<?php
/**
 * Plugin Name: Earnix Support
 * Description: گفت‌وگوی انسانی و تیکت در ارنومکس
 * Version: 1.2.1
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */
namespace Earnix\Support;

defined('ABSPATH') || exit;
define('EARNIX_SUPPORT_FILE', __FILE__);

require_once __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/identity.php';
require_once __DIR__ . '/includes/routing.php';
require_once __DIR__ . '/includes/customer.php';
require_once __DIR__ . '/includes/staff.php';
require_once __DIR__ . '/includes/ui.php';

register_activation_hook(__FILE__, [Store::class, 'install']);
register_deactivation_hook(__FILE__, [Store::class, 'deactivate']);
add_action('admin_init', [Store::class, 'maybe_upgrade'], 1);
add_action('earnix_support_cleanup', [Store::class, 'cleanup']);
Customer::hooks();
Staff::hooks();
Ui::hooks();
