<?php

defined('ABSPATH') || exit;

function earnix_search_catalog(): array {
    static $pages;
    if ($pages !== null) return $pages;

    $pages = [];
    foreach (['earnix_live_pages', 'earnix_editorial_pages', 'earnix_tools_pages', 'earnix_about_pages'] as $provider) {
        if (function_exists($provider)) $pages += $provider();
    }

    if (function_exists('earnix_live_catalog')) {
        $market_pages = [
            'gold' => 'gold-prices',
            'fx' => 'gold-prices',
            'world' => 'global-prices',
            'crypto' => 'crypto-prices',
        ];
        foreach (earnix_live_catalog() as [$code, $name, $group]) {
            $slug = $market_pages[$group] ?? '';
            if (isset($pages[$slug])) {
                $pages[$slug]['symbols'][] = $name . ' ' . $code . ' ' . str_replace('/', '', $code);
            }
        }
    }
    return $pages;
}

function earnix_search_normalize(string $value): string {
    $value = strtr($value, [
        'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', "\u{200C}" => ' ',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
    $value = preg_replace('/[\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', $value);
    return trim(preg_replace('/\s+/u', ' ', $value ?? '') ?? '');
}

add_filter('posts_search', static function (string $search, WP_Query $query): string {
    if (!$query->get('earnix_search_preview') && (!$query->is_main_query() || !$query->is_search() || is_admin())) {
        return $search;
    }
    $terms = (array) $query->get('search_terms');
    if (!$terms || $search === '' || $query->get('exact')) return $search;

    // Let WordPress handle searches with excluded terms.
    $exclusion = apply_filters('wp_query_search_exclusion_prefix', '-');
    foreach ($terms as &$term) {
        if ($exclusion && str_starts_with($term, $exclusion)) return $search;
        $term = earnix_search_normalize($term);
    }
    unset($term);
    $terms = array_values(array_filter($terms, static fn (string $term): bool => $term !== ''));
    if (!$terms) return $search;

    $contains_terms = static function (string $text) use ($terms): bool {
        $text = earnix_search_normalize($text);
        foreach ($terms as $term) {
            if (stripos($text, $term) === false) return false;
        }
        return true;
    };

    $matches = [];
    $name_matches = [];
    $title_matches = [];
    foreach (earnix_search_catalog() as $slug => $page) {
        $name = $page['name'] ?? $page['title'] ?? '';
        $title = $page['seo'] ?? $page['title'] ?? '';
        if ($contains_terms($name)) $name_matches[] = $slug;
        if ($contains_terms($title)) $title_matches[] = $slug;
        $text = implode(' ', [
            $name, $title, $page['headline'] ?? '', $page['intro'] ?? '', $page['description'] ?? '',
            str_replace('-', ' ', $slug), implode(' ', $page['symbols'] ?? []),
        ]);
        if ($contains_terms($text)) $matches[] = $slug;
    }
    if (!$matches) return $search;

    global $wpdb;
    $native = preg_replace('/^\s*AND\s+/i', '', $search);
    $catalog = earnix_search_catalog_clause($matches);
    $query->set('earnix_search_catalog_order', $name_matches ?: $title_matches ?: $matches);
    return " AND (($native) OR ($catalog AND {$wpdb->posts}.post_status = 'publish' AND {$wpdb->posts}.post_password = '')) ";
}, 10, 2);

function earnix_search_catalog_clause(array $slugs): string {
    global $wpdb;
    $placeholders = implode(', ', array_fill(0, count($slugs), '%s'));
    return $wpdb->prepare("{$wpdb->posts}.post_type = 'page' AND {$wpdb->posts}.post_name IN ($placeholders)", $slugs);
}

add_filter('posts_search_orderby', static function (string $orderby, WP_Query $query): string {
    $slugs = $query->get('earnix_search_catalog_order');
    if (!$slugs) return $orderby;

    $catalog = earnix_search_catalog_clause($slugs);
    return "CASE WHEN $catalog THEN 0 ELSE 1 END" . ($orderby !== '' ? ", $orderby" : '');
}, 10, 2);
