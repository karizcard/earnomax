<?php

defined('ABSPATH') || exit;

function earnix_editorial_bulletin_title(array $item, bool $translate = false): string {
    $reviewed = [
        'ecb.sp261202_1~29936d0754.en.html' => 'فیلیپ لین دربارهٔ منحنی بازده یورو؛ مقایسهٔ بازه‌های ۱۴۰۴–۱۴۰۵ و ۱۳۹۷–۱۳۹۸',
        'monetary20261124a.htm' => 'صورت‌جلسه‌های هیئت‌مدیرهٔ فدرال رزرو دربارهٔ نرخ تنزیل در ۲۷ مهر و ۶ آبان ۱۴۰۵',
        'monetary20261118a.htm' => 'صورت‌جلسهٔ نشست ۵ و ۶ آبان ۱۴۰۵ کمیتهٔ بازار باز فدرال',
        'monetary20261112a.htm' => 'فدرال رزرو برنامهٔ موقتِ اصلاح‌شدهٔ نشست‌های کمیتهٔ بازار باز فدرال در بازهٔ ۱۴۰۵–۱۴۰۶ را اعلام کرد',
        'monetary20261028a.htm' => 'فدرال رزرو بیانیهٔ کمیتهٔ بازار باز فدرال را منتشر کرد',
        'monetary20261013a.htm' => 'صورت‌جلسه‌های هیئت‌مدیرهٔ فدرال رزرو دربارهٔ نرخ تنزیل در ۲۶ مرداد و ۱۸ و ۲۵ شهریور ۱۴۰۵',
    ];
    $filename = wp_basename((string) wp_parse_url($item['link'], PHP_URL_PATH));
    return $reviewed[$filename] ?? earnix_home_market_notice_title($item, $translate);
}

function earnix_editorial_official_source(string $key, bool $refresh = false): array {
    $sources = [
        'fed' => ['https://www.federalreserve.gov/feeds/press_monetary.xml', 'www.federalreserve.gov', 'فدرال رزرو'],
        'ecb' => ['https://www.ecb.europa.eu/rss/press.html', 'www.ecb.europa.eu', 'بانک مرکزی اروپا'],
    ];
    [$url, $host, $label] = $sources[$key];
    $cache_key = 'earnix_editorial_feed_' . $key;
    $cache = get_transient($cache_key) ?: ['items' => [], 'retry' => 0, 'stale' => false];
    if (time() < $cache['retry']) return $cache;
    if (!$refresh && $cache['items'] && earnix_queue_feed_refresh('earnix_refresh_editorial_source', [$key])) {
        return $cache;
    }

    $response = wp_remote_get($url, ['timeout' => 5, 'redirection' => 0, 'limit_response_size' => 120000]);
    $cache['retry'] = time() + 5 * MINUTE_IN_SECONDS;
    $cache['stale'] = true;
    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200 && function_exists('simplexml_load_string')) {
        $xml = @simplexml_load_string(wp_remote_retrieve_body($response), 'SimpleXMLElement', LIBXML_NONET);
        $nodes = $xml ? $xml->xpath('/*[local-name()="rss"]/*[local-name()="channel"]/*[local-name()="item"]') : [];
        $items = [];
        foreach ($nodes ?: [] as $node) {
            $link = trim((string) $node->link);
            $title = sanitize_text_field(html_entity_decode((string) $node->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $timestamp = strtotime((string) $node->pubDate);
            if ($title === '' || !$timestamp || $timestamp < 1 || $timestamp > time() + HOUR_IN_SECONDS
                || wp_parse_url($link, PHP_URL_HOST) !== $host || wp_parse_url($link, PHP_URL_SCHEME) !== 'https') {
                continue;
            }
            $items[$link] = ['source' => $label, 'id' => $key, 'title' => $title, 'link' => $link, 'date' => gmdate(DATE_ATOM, $timestamp)];
        }
        if ($items) {
            uasort($items, static fn(array $a, array $b): int => strcmp($b['date'], $a['date']));
            $cache = ['items' => array_slice(array_values($items), 0, 5), 'retry' => time() + 30 * MINUTE_IN_SECONDS, 'stale' => false];
        }
    }
    set_transient($cache_key, $cache, 3 * DAY_IN_SECONDS);
    if (!$cache['stale']) {
        earnix_queue_feed_refresh('earnix_translate_editorial_bulletins', [$key]);
    }
    return $cache;
}

add_action('earnix_refresh_editorial_source', static fn(string $key) => earnix_editorial_official_source($key, true));

add_action('earnix_translate_editorial_bulletins', static function (string $key): void {
    $cache = get_transient('earnix_editorial_feed_' . $key);
    foreach ($cache['items'] ?? [] as $item) {
        earnix_editorial_bulletin_title($item, true);
    }
});

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/market-bulletins', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static function () {
            $fed = earnix_editorial_official_source('fed');
            $ecb = earnix_editorial_official_source('ecb');
            $items = array_merge($fed['items'], $ecb['items']);
            usort($items, static fn(array $a, array $b): int => strcmp($b['date'], $a['date']));
            foreach ($items as $index => $item) {
                $items[$index]['title_fa'] = earnix_editorial_bulletin_title($item);
            }
            return ['items' => $items, 'partial' => $fed['stale'] || $ecb['stale']];
        },
    ]);
});
