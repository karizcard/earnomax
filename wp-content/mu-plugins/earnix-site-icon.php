<?php
/**
 * Plugin Name: Earnix Site Icon
 * Description: Supplies the Earnix favicon when no WordPress Site Icon is set.
 */

defined('ABSPATH') || exit;

function earnix_site_icon_url(): string {
    return plugins_url('earnix-site-icon/earnix-favicon.png?ver=2', __FILE__);
}

add_action('wp_head', static function (): void {
    if (has_site_icon() || is_customize_preview()) {
        return;
    }

    printf('<link rel="icon" type="image/png" href="%s" sizes="32x32">' . "\n", esc_url(earnix_site_icon_url()));
}, 100);
