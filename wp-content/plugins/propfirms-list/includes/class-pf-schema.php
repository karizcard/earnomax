<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Schema {
    public static function html(array $firms): string {
        $items = [];
        foreach ($firms as $firm) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => count($items) + 1,
                'name' => $firm['title'],
                'url' => esc_url_raw($firm['url']),
            ];
        }
        $json = wp_json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'numberOfItems' => count($items),
            'itemListElement' => $items,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return $json ? '<script type="application/ld+json">' . $json . '</script>' : '';
    }
}
