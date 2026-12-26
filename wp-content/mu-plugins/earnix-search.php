<?php
/**
 * Plugin Name: Earnix Search
 * Description: Search previews and directory-style result cards.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/earnix-search/catalog.php';

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/search-preview', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => 'earnix_search_preview',
        'args' => [
            'q' => [
                'type' => 'string',
                'required' => true,
                'validate_callback' => static fn ($value): bool => is_string($value) && strlen($value) <= 400,
                'sanitize_callback' => static function (string $value): string {
                    $value = strtr(sanitize_text_field($value), ['ي' => 'ی', 'ك' => 'ک', "\u{200C}" => ' ']);
                    return trim(preg_replace('/\s+/u', ' ', $value));
                },
            ],
        ],
    ]);
});

function earnix_search_preview(WP_REST_Request $request): WP_REST_Response {
    $term = $request->get_param('q');
    if (!preg_match('/\A.{1,100}\z/u', $term) || !preg_match('/[\p{L}\p{N}]/u', $term)) {
        return rest_ensure_response([]);
    }

    $types = array_values(array_filter(get_post_types(['exclude_from_search' => false]), 'is_post_type_viewable'));
    $query = new WP_Query([
        's' => $term,
        'earnix_search_preview' => true,
        'post_type' => $types,
        'post_status' => 'publish',
        'has_password' => false,
        'posts_per_page' => 6,
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
        'update_post_term_cache' => false,
    ]);

    update_post_thumbnail_cache($query);
    $results = [];
    foreach ($query->posts as $post) {
        $title = wp_strip_all_tags(get_the_title($post));
        $url = get_permalink($post);
        if ($title === '' || !$url) continue;

        $type = get_post_type_object($post->post_type);
        $source = (string) get_post_meta($post->ID, '_earnix_pf_source_url', true);
        $image = earnix_search_logo($post, $source) ?: get_the_post_thumbnail_url($post, 'thumbnail');
        $results[] = [
            'title' => html_entity_decode($title, ENT_QUOTES, 'UTF-8'),
            'url' => esc_url_raw($url, ['http', 'https']),
            'type' => ['page' => 'برگه', 'post' => 'نوشته'][$post->post_type] ?? $type->labels->singular_name,
            'summary' => earnix_search_summary($post, 18),
            'image' => $image ? esc_url_raw($image, ['http', 'https']) : '',
        ];
    }
    return rest_ensure_response($results);
}

function earnix_search_logo(WP_Post $post, string $source): string {
    if (!class_exists('Earnix_PF_Logos')) return '';
    $logo = Earnix_PF_Logos::local($source, $post->post_name) ?: ($source !== '' ? Earnix_PF_Logos::menu($source) : '');
    if ($logo || !class_exists('Earnix_PF_Meta')) return $logo;

    $stored = (string) Earnix_PF_Meta::read($post->ID, 'logo_url');
    $host = wp_parse_url($stored, PHP_URL_HOST);
    if ($stored !== '' && (!$host || $host === wp_parse_url(home_url(), PHP_URL_HOST))) {
        return esc_url_raw($stored, ['http', 'https']);
    }
    return '';
}

function earnix_search_summary(WP_Post $post, int $words): string {
    if (post_password_required($post)) return '';
    $source = $post->post_excerpt ?: $post->post_content;
    $source = preg_replace('~</(?:p|div|li|td|th|h[1-6])\s*>|<br\s*/?>~i', ' ', $source);
    $text = trim(wp_strip_all_tags(strip_shortcodes($source)));
    if ($text === '' && $post->post_type === 'page') {
        $text = earnix_search_catalog()[$post->post_name]['intro'] ?? '';
    }
    return html_entity_decode(wp_trim_words($text, $words, '…'), ENT_QUOTES, 'UTF-8');
}

add_filter('template_include', static function (string $template): string {
    return is_search() ? __DIR__ . '/earnix-search/results.php' : $template;
}, 99);

add_action('wp_enqueue_scripts', static function (): void {
    $directory = __DIR__ . '/earnix-search/';
    $url = plugin_dir_url(__FILE__) . 'earnix-search/';
    wp_enqueue_style('earnix-search', $url . 'search.css', [], (string) filemtime($directory . 'search.css'));
    if (is_search()) {
        wp_enqueue_style('earnix-search-results', $url . 'results.css', ['dashicons'], (string) filemtime($directory . 'results.css'));
    }
    wp_enqueue_script('earnix-search', $url . 'search.js', [], (string) filemtime($directory . 'search.js'), ['strategy' => 'defer', 'in_footer' => true]);
    wp_localize_script('earnix-search', 'earnixSearch', ['endpoint' => rest_url('earnix/v1/search-preview')]);
});
