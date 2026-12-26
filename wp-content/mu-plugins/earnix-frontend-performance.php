<?php
/**
 * Plugin Name: Earnix Frontend Performance
 * Description: Keeps the public frontend's first paint and document transfer lightweight.
 */

defined('ABSPATH') || exit;

// Use the actual loopback address for local AIOS checks and audit records.
if (wp_get_environment_type() === 'local'
    && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && !defined('AIOS_DISABLE_EXTERNAL_IP_ADDR')) {
    define('AIOS_DISABLE_EXTERNAL_IP_ADDR', true);
}

function earnix_queue_feed_refresh(string $hook, array $args = []): bool {
    $now = time();
    $scheduled = wp_next_scheduled($hook, $args);
    if ($scheduled !== false) {
        // A stalled cron job must not prevent a feed from ever refreshing.
        return $scheduled >= $now - 2 * MINUTE_IN_SECONDS;
    }

    $result = wp_schedule_single_event($now, $hook, $args, true);
    return $result === true || (is_wp_error($result) && $result->get_error_code() === 'duplicate_event');
}

add_action('template_redirect', static function (): void {
    if (is_feed() || is_embed() || is_robots() || is_trackback() || headers_sent()) {
        return;
    }

    // The page cache creates its own gzip representation from the uncompressed HTML.
    if (defined('WPO_ADVANCED_CACHE') && function_exists('wpo_can_serve_from_cache') && true === wpo_can_serve_from_cache()) {
        return;
    }

    // On hosts without server compression, let PHP negotiate gzip for the HTML response.
    if (extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
        ini_set('zlib.output_compression', 'On');
    }
}, 99);

// Load core block styles when their blocks render, rather than on every page.
add_filter('should_load_separate_core_block_assets', '__return_true');

function earnix_performance_directory_heroes(): array {
    return [
        'brokers' => 'brokers-skyline.webp',
        'crypto-exchanges' => 'exchanges-hero.webp',
        'prop-firms' => 'prop-firms-hero.webp',
        'stock-brokers' => 'stocks-tehran.webp',
        'investment-funds' => 'investment-funds-hero.webp',
        'gold-platforms' => 'gold-platforms-hero.webp',
    ];
}

function earnix_schedule_directory_cache_purge(): void {
    static $scheduled = false;
    if ($scheduled || !defined('WPO_CACHE_FILES_DIR') || !class_exists(WPO_Page_Cache::class)) {
        return;
    }

    $scheduled = true;
    add_action('shutdown', static function (): void {
        WPO_Page_Cache::delete_cache_by_url(home_url('/'));
        foreach (array_keys(earnix_performance_directory_heroes()) as $slug) {
            WPO_Page_Cache::delete_cache_by_url(home_url("/$slug/"));
        }
    });
}

add_action('clean_post_cache', static function (int $post_id, WP_Post $post): void {
    if ($post->post_type === 'post') {
        earnix_schedule_directory_cache_purge();
    }
}, 10, 2);

add_action('set_object_terms', static function (int $post_id, $terms, array $term_ids, string $taxonomy): void {
    if ($taxonomy === 'category' && get_post_type($post_id) === 'post') {
        earnix_schedule_directory_cache_purge();
    }
}, 10, 4);
add_action('deleted_term_relationships', static function (int $post_id, array $term_ids, string $taxonomy): void {
    if ($taxonomy === 'category' && get_post_type($post_id) === 'post') {
        earnix_schedule_directory_cache_purge();
    }
}, 10, 3);

$earnix_directory_post_meta_updated = static function ($meta_ids, int $post_id, string $key): void {
    if ((str_starts_with($key, '_earnix_pf_') || $key === '_thumbnail_id'
        || (class_exists(Earnix_PF_Meta::class, false) && isset(Earnix_PF_Meta::FIELDS[$key])))
        && get_post_type($post_id) === 'post') {
        earnix_schedule_directory_cache_purge();
    }
};
foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
    add_action($hook, $earnix_directory_post_meta_updated, 10, 3);
}
add_action('update_option_earnix_pf_chat', 'earnix_schedule_directory_cache_purge');

add_action('wp_enqueue_scripts', static function (): void {
    if (is_preview() || is_customize_preview() || isset($_GET['elementor-preview'])) {
        return;
    }

    // Keep the small header styles in their existing cascade order without extra requests.
    $theme_css = get_template_directory() . '/assets/css/';
    $theme_css_url = get_template_directory_uri() . '/assets/css/';
    $uploads = wp_get_upload_dir();
    $elementor_css = '/elementor/css/';
    $styles = wp_styles();
    foreach ([
        'hello-elementor' => [$theme_css . 'reset.css', $theme_css_url . 'reset.css'],
        'hello-elementor-theme-style' => [$theme_css . 'theme.css', $theme_css_url . 'theme.css'],
        'hello-elementor-header-footer' => [$theme_css . 'header-footer.css', $theme_css_url . 'header-footer.css'],
        'elementor-post-6' => [$uploads['basedir'] . $elementor_css . 'post-6.css', $uploads['baseurl'] . $elementor_css . 'post-6.css'],
        'elementor-post-51' => [$uploads['basedir'] . $elementor_css . 'post-51.css', $uploads['baseurl'] . $elementor_css . 'post-51.css'],
    ] as $handle => [$path, $url]) {
        if (wp_style_is($handle, 'enqueued') && is_readable($path)
            && strtok((string) $styles->registered[$handle]->src, '?') === $url) {
            wp_style_add_data($handle, 'path', $path);
        }
    }

    if (!is_front_page()) {
        return;
    }

    // Let WordPress inline small first-party styles in their existing cascade order.
    foreach ([
        'earnix-peak-chart' => 'earnix-peak-chart/chart.css',
        'earnix-home-sections' => 'earnix-peak-chart/home-sections.css',
        'earnix-footer-services' => 'earnix-footer-services/footer.css',
    ] as $handle => $relative_path) {
        $path = __DIR__ . '/' . $relative_path;
        if (wp_style_is($handle, 'enqueued') && is_readable($path)) {
            wp_style_add_data($handle, 'path', $path);
        }
    }
    add_filter('styles_inline_size_limit', static fn(int $limit): int => max($limit, 48 * KB_IN_BYTES));

    // The market sections appear below the homepage hero. Keep their styles out of the first paint.
    add_filter('style_loader_tag', static function (string $html, string $handle, string $href, string $media): string {
        if ($media !== 'all' || !in_array($handle, ['earnix-home-market', 'earnix-market-board'], true)) {
            return $html;
        }
        $link = new WP_HTML_Tag_Processor($html);
        if (!$link->next_tag('link') || $link->get_attribute('rel') !== 'stylesheet' || $link->get_attribute('onload') !== null) {
            return $html;
        }
        $fallback = clone $link;
        $fallback->remove_attribute('id');
        $link->set_attribute('media', 'print');
        $link->set_attribute('onload', "this.onload=null;this.media='all'");
        return $link->get_updated_html() . '<noscript>' . $fallback->get_updated_html() . '</noscript>' . "\n";
    }, 10, 4);

    // WordPress promotes these back into the head if an enqueued head script needs them.
    foreach (['jquery', 'jquery-core', 'jquery-migrate'] as $handle) {
        wp_script_add_data($handle, 'group', 1);
    }

    // Keep the dependency order and let WordPress opt out for handles with inline consumers.
    foreach ([
        'earnix-home-news', 'earnix-peak-chart', 'earnix-market-board', 'earnix-theme-mode',
        'chatics-frontend', 'hello-theme-frontend', 'earnix-mega-menu', 'smartmenus', 'e-sticky',
        'elementor-webpack-runtime', 'elementor-frontend-modules', 'elementor-frontend',
        'elementor-pro-webpack-runtime', 'elementor-pro-frontend', 'pro-elements-handlers',
    ] as $handle) {
        wp_script_add_data($handle, 'strategy', 'defer');
    }

    $page = get_queried_object();
    if ($page instanceof WP_Post) {
        $content = $page->post_content . (string) get_post_meta($page->ID, '_elementor_data', true);
        if (!preg_match('/\[(?:propfirms_list|earnix_brokers|earnix_exchanges|earnix_stock_brokers|earnix_investment_funds|earnix_gold_platforms)\b/', $content)) {
            wp_dequeue_style('earnix-pf');
        }
    }

    // Current browsers display the emoji used by the site's chat controls natively.
    remove_action('wp_head', 'print_emoji_detection_script', 7);
}, 99);

add_filter('hello_elementor_page_title', static function (bool $visible): bool {
    // The Elementor homepage hero already renders the visible primary heading.
    return $visible && !is_front_page();
});

add_filter('elementor/frontend/the_content', static function (string $content): string {
    if (!is_front_page() || !wp_parse_url(home_url(), PHP_URL_PATH)) {
        return $content;
    }

    // The saved homepage template used origin-relative links before WordPress moved into a subdirectory.
    $routes = [
        'brokers', 'crypto-exchanges', 'currency-converter', 'economic-calendar', 'financial-institutions',
        'financial-news', 'financial-tools', 'gold-platforms', 'investment-funds', 'leverage-calculator',
        'live-data', 'market-analysis', 'prop-firms', 'regulators', 'scam-alerts', 'spread-calculator', 'stock-brokers',
    ];
    $tags = new WP_HTML_Tag_Processor($content);
    while ($tags->next_tag('a')) {
        $href = $tags->get_attribute('href');
        if ($href === '/' || (is_string($href) && str_starts_with($href, '/') && str_ends_with($href, '/')
            && in_array(substr($href, 1, -1), $routes, true))) {
            $tags->set_attribute('href', home_url($href));
        }
    }
    return $tags->get_updated_html();
});

add_filter('elementor/frontend/the_content', static function (string $content): string {
    if (!is_front_page() || is_preview() || isset($_GET['elementor-preview'])) {
        return $content;
    }

    // Update the saved tool cards even when Elementor serves cached widget HTML.
    $content = str_replace('این ابزارها در حال توسعه هستند و هنوز محاسبه‌ای انجام نمی‌دهند.', 'هزینهٔ معامله و مارجین را محاسبه کنید، نرخ ارز را تبدیل کنید یا زمان انتشار گزارش‌ها را ببینید.', $content);
    return preg_replace_callback('~<a\b[^>]*\bdata-id="(27d32ba0|3217d03e|47168243|1a93a180)"[^>]*>.*?</a>~s', static function (array $card): string {
        return strtr($card[0], [
            '<span class="ex-badge ex-badge--soon">به‌زودی</span>' => '',
            'معرفی ابزار' => $card[1] === '1a93a180' ? 'مشاهدهٔ تقویم' : 'استفاده از ابزار',
            'تبدیل ارزها پس از اتصال به منبع نرخ معتبر' => 'تبدیل ارز با نرخ مرجع و نمایش تاریخ نرخ',
        ]);
    }, $content) ?? $content;
}, 12);

add_filter('elementor_pro/custom_fonts/font_display', static function (string $display, string $family): string {
    return $family === 'Vazirmatn' ? 'swap' : $display;
}, 10, 2);

add_filter('wp_preload_resources', static function (array $resources): array {
    if (is_front_page()) {
        $upload = wp_get_upload_dir();
        $font = '/2026/11/Vazirmatnwght.woff';
        if (is_file($upload['basedir'] . $font)) {
            $resources[] = [
                'href' => $upload['baseurl'] . $font,
                'as' => 'font',
                'type' => 'font/woff',
                'crossorigin' => 'anonymous',
            ];
        }
    }

    if (!is_preview() && !is_customize_preview() && !isset($_GET['elementor-preview'])) {
        foreach (earnix_performance_directory_heroes() as $slug => $name) {
            $asset = 'propfirms-list/assets/images/' . $name;
            if (is_page($slug) && is_file(WP_PLUGIN_DIR . '/' . $asset)) {
                $resources[] = ['href' => plugins_url($asset), 'as' => 'image', 'type' => 'image/webp', 'fetchpriority' => 'high'];
                break;
            }
        }
    }
    return $resources;
});

/** Prepare static gzip representations on Apache installations without mod_deflate. */
function earnix_frontend_compressed_asset(string $src, string $handle): string {
    static $eligible = [
        'jquery-core', 'jquery-migrate', 'jquery-ui-core', 'dashicons', 'admin-bar',
        'elementor-frontend', 'elementor-frontend-modules', 'elementor-pro-frontend',
        'pro-elements-handlers', 'smartmenus', 'widget-nav-menu', 'elementor-post-46',
        'earnix-peak-chart', 'earnix-mega-menu', 'chatics-frontend', 'earnix-market-board', 'earnix-home-market',
        'earnix-support-customer', 'earnix-pf', 'earnix-pf-profile', 'earnix-pf-experiences',
        'earnix-theme-mode', 'earnix-search', 'earnix-account',
        'earnix-live-data', 'earnix-symbol-detail', 'earnix-symbol-insights',
    ];

    if (is_admin() || is_preview() || is_customize_preview() || isset($_GET['elementor-preview'])
        || !in_array($handle, $eligible, true)) {
        return $src;
    }

    static $should_compress;
    $should_compress ??= function_exists('apache_get_modules') && function_exists('gzencode')
        && !in_array('mod_deflate', apache_get_modules(), true);
    if (!$should_compress) {
        return $src;
    }

    $site = trailingslashit(site_url());
    if (!str_starts_with($src, $site)) {
        return $src;
    }
    $asset = explode('?', substr($src, strlen($site)), 2)[0];
    if (!preg_match('~^(?:wp-includes|wp-content)/[\w./-]+\.(css|js)$~D', $asset, $parts)
        || str_contains($asset, '..')) {
        return $src;
    }

    $file = ABSPATH . $asset;
    if (!is_file($file) || filesize($file) < 10 * KB_IN_BYTES) {
        return $src;
    }
    $signature = hash_file('sha256', $file);
    if (!is_string($signature)) {
        return $src;
    }

    $token = substr($signature, 0, 24);
    $directory = WP_CONTENT_DIR . '/cache/earnix-gzip';
    $compressed = $directory . '/' . $token . '.' . $parts[1] . '.gz';
    if (!is_file($compressed)) {
        $contents = @file_get_contents($file);
        if (!is_string($contents) || hash('sha256', $contents) !== $signature || !wp_mkdir_p($directory)) {
            return $src;
        }
        $gzip = gzencode($contents, 6);
        if (!is_string($gzip)) {
            return $src;
        }
        $temporary = @tempnam($directory, 'earnix-');
        if ($temporary === false) {
            return $src;
        }
        if (@file_put_contents($temporary, $gzip) !== strlen($gzip) || !@rename($temporary, $compressed)) {
            unlink($temporary);
        }
    }

    return is_file($compressed) ? add_query_arg('earnix_gzip', $token, $src) : $src;
}

add_filter('style_loader_src', 'earnix_frontend_compressed_asset', 10, 2);
add_filter('script_loader_src', 'earnix_frontend_compressed_asset', 10, 2);
