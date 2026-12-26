<?php
/**
 * Plugin Name: Earnix Homepage Market Overview
 * Description: Market watch, indicators and headlines on the public homepage.
 */

defined('ABSPATH') || exit;

const EARNIX_HOME_MARKET_CACHE = 'earnix_home_market_v1';
const EARNIX_HOME_MARKET_EVENT = 'earnix_refresh_home_market';

require_once __DIR__ . '/earnix-home-market/view.php';

function earnix_home_market_enabled(): bool {
    return is_front_page() && !is_preview() && !is_customize_preview() && !isset($_GET['elementor-preview']);
}

function earnix_home_market_payload(string $url, int $limit, array $headers = []): array {
    $result = wp_safe_remote_get($url, ['timeout' => 4, 'redirection' => 0, 'limit_response_size' => $limit, 'headers' => $headers]);
    $value = wp_remote_retrieve_response_code($result) === 200 ? json_decode(wp_remote_retrieve_body($result), true) : null;
    return is_array($value) ? $value : [];
}

function earnix_home_market_coingecko(string $path, int $limit): array {
    $headers = defined('EARNIX_COINGECKO_DEMO_KEY') && EARNIX_COINGECKO_DEMO_KEY
        ? ['x-cg-demo-api-key' => EARNIX_COINGECKO_DEMO_KEY] : [];
    return earnix_home_market_payload('https://api.coingecko.com/api/v3/' . $path, $limit, $headers);
}

function earnix_home_market_notice_title(array $notice, bool $translate = false): string {
    $reviewed = [
        'ecb.sp261204_1~02a5cfc894.en.pdf' => 'فیلیپ لین دربارهٔ دههٔ آیندهٔ حکمرانی اقتصادی اتحادیهٔ اروپا و نقش نهادهای مالی مستقل',
        'ecb.sp261204~b7cc128979.en.html' => 'بوریس ووچیچ دربارهٔ فرصت‌های هوش مصنوعی برای منطقهٔ یورو و بانک مرکزی اروپا',
        'ecb.sp261202_2~0eb24b6429.en.html' => 'بوریس ووچیچ دربارهٔ سیاست احتیاطی کلانِ مؤثر در جهانی پرابهام',
        'ecb.in261202~515cd68caf.en.html' => 'گفت‌وگوی فیلیپ لین با هفته‌نامهٔ دی‌تسایت',
    ];
    $filename = wp_basename((string) wp_parse_url($notice['link'], PHP_URL_PATH));
    if (isset($reviewed[$filename])) {
        return $reviewed[$filename];
    }

    $title = $notice['title'];
    if (preg_match('/\p{Arabic}/u', $title)) {
        return $title;
    }
    if (!empty($notice['title_fa'])) {
        return $notice['title_fa'];
    }
    if ($title === '' || strlen($title) > 500) {
        return '';
    }

    $key = 'earnix_emw_notice_fa_' . hash('sha256', $title);
    $cached = get_transient($key);
    if (is_string($cached)) {
        return $cached;
    }
    if (!$translate) {
        return '';
    }
    $query = http_build_query(['q' => $title, 'langpair' => 'en|fa'], '', '&', PHP_QUERY_RFC3986);
    $response = earnix_home_market_payload('https://api.mymemory.translated.net/get?' . $query, 28000);
    $result = $response['responseData']['translatedText'] ?? '';
    $persian = (int) ($response['responseStatus'] ?? 0) === 200 && is_string($result)
        ? sanitize_text_field(html_entity_decode($result, ENT_QUOTES | ENT_HTML5, 'UTF-8'))
        : '';
    if (!preg_match('/\p{Arabic}/u', $persian)) {
        $persian = '';
    }
    set_transient($key, $persian, $persian !== '' ? 30 * DAY_IN_SECONDS : 3 * HOUR_IN_SECONDS);
    return $persian;
}

function earnix_home_market_number($value): ?float {
    return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
}

function earnix_home_market_timestamp($value): int {
    $time = filter_var($value, FILTER_VALIDATE_INT);
    return $time && $time > 0 && $time <= time() + MINUTE_IN_SECONDS ? $time : 0;
}

function earnix_home_market_ids(): array {
    return [
        'bitcoin' => ['BTC', 'بیت‌کوین', '₿', 'btc'],
        'ethereum' => ['ETH', 'اتریوم', 'Ξ', 'eth'],
        'solana' => ['SOL', 'سولانا', '◎', 'sol'],
        'binancecoin' => ['BNB', 'بی‌ان‌بی', 'BNB', 'bnb'],
        'ripple' => ['XRP', 'ریپل', 'XRP', 'xrp'],
    ];
}

function earnix_home_market_assets(): array {
    $watch = earnix_home_market_ids();
    $trending = earnix_home_market_coingecko('search/trending', 130000)['coins'] ?? [];
    $order = [];
    foreach (is_array($trending) ? $trending : [] as $entry) {
        $item = $entry['item'] ?? [];
        $id = $item['id'] ?? '';
        if (is_string($id) && preg_match('/^[a-z0-9._-]{1,100}$/D', $id)) {
            $order[$id] = $item;
        }
    }
    $order = array_slice($order, 0, 5, true);
    $ids = array_unique(array_merge(array_keys($order), array_keys($watch)));
    $path = 'coins/markets?vs_currency=usd&sparkline=true&per_page=10&ids=' . rawurlencode(implode(',', $ids));
    $market_rows = earnix_home_market_coingecko($path, 350000);
    $by_id = [];
    foreach (array_is_list($market_rows) ? $market_rows : [] as $item) {
        $id = $item['id'] ?? '';
        if (is_string($id) && in_array($id, $ids, true)) {
            $by_id[$id] = $item;
        }
    }
    if (count($by_id) < count($ids)) {
        $cached = earnix_maps_cached_rows('earnix_market_map_v1_crypto');
        foreach ($cached['rows'] ?? [] as $row) {
            $id = $row['id'];
            if (in_array($id, $ids, true) && !isset($by_id[$id])) {
                $by_id[$id] = [
                    'symbol' => $row['symbol'], 'name' => $row['name'], 'current_price' => $row['price'],
                    'image' => $row['image'] ?? '',
                    'price_change_percentage_24h' => $row['change'],
                    'last_updated' => !empty($row['quoted_at']) ? gmdate(DATE_ATOM, $row['quoted_at']) : '',
                    'sparkline_in_7d' => ['price' => $row['table']['series'] ?? []],
                ];
            }
        }
    }

    $assets = [];
    foreach ($ids as $id) {
        $item = $by_id[$id] ?? [];
        $hit = $order[$id] ?? [];
        $price = earnix_home_market_number($item['current_price'] ?? $hit['data']['price'] ?? null);
        $date = is_string($item['last_updated'] ?? null) ? strtotime($item['last_updated']) : ($hit ? time() : 0);
        $time = earnix_home_market_timestamp($date);
        if ($price <= 0 || !$time) {
            continue;
        }
        [$symbol, $name, $icon, $local] = $watch[$id] ?? ['', '', '', ''];
        $symbol = $symbol ?: strtoupper(sanitize_text_field($item['symbol'] ?? $hit['symbol'] ?? ''));
        $name = $name ?: sanitize_text_field($item['name'] ?? $hit['name'] ?? '');
        if ($symbol === '' || $name === '') {
            continue;
        }
        $raw_series = $item['sparkline_in_7d']['price'] ?? [];
        $series = [];
        if (is_array($raw_series)) {
            foreach (array_slice($raw_series, -168) as $index => $value) {
                if ($index % 6 === 0 && ($number = earnix_home_market_number($value)) > 0) {
                    $series[] = $number;
                }
            }
        }
        $change = earnix_home_market_number($item['price_change_percentage_24h'] ?? $hit['data']['price_change_percentage_24h']['usd'] ?? null);
        $assets[$id] = [
            'symbol' => $symbol, 'name' => $name, 'icon' => $icon ?: mb_substr($symbol, 0, 3),
            'url' => $local ? earnix_live_symbol_url($local) : 'https://www.coingecko.com/en/coins/' . $id,
            'price' => $price, 'unit' => 'دلار', 'change' => $change, 'series' => $series, 'time' => $time,
        ];
        foreach ([$hit['small'] ?? null, $item['image'] ?? null, $hit['thumb'] ?? null] as $logo) {
            if (is_string($logo) && preg_match('~^https://(?:coin-images|assets)\.coingecko\.com/coins/images/~', $logo)) {
                $assets[$id]['logo'] = esc_url_raw($logo, ['https']);
                break;
            }
        }
    }
    return [
        'trending' => array_values(array_filter(array_map(static fn(string $id): ?array => $assets[$id] ?? null, array_keys($order)))),
        'popular' => array_values(array_intersect_key($assets, $watch)),
    ];
}

function earnix_home_market_local(array $local): array {
    $catalog = earnix_live_catalog();
    $gold = [];
    foreach (['gold-18k' => '۱۸', 'gold-mesghal' => 'Au', 'coin-emami' => 'س', 'coin-half' => '½', 'coin-quarter' => '¼'] as $id => $icon) {
        [$symbol, $name] = $catalog[$id];
        $row = $local[$id] ?? [];
        $price = earnix_home_market_number($row['price'] ?? null);
        $time = earnix_home_market_timestamp($row['timestamp'] ?? null);
        if ($price > 0 && $time) {
            $gold[] = [
                'symbol' => $symbol, 'name' => $name, 'icon' => $icon, 'url' => earnix_live_symbol_url($id),
                'price' => $price, 'unit' => 'تومان', 'change' => earnix_home_market_number($row['change'] ?? null),
                'series' => [], 'time' => $time, 'stale' => !empty($row['stale']),
            ];
        }
    }
    return $gold;
}

function earnix_home_market_snapshot(): array {
    $snapshot = get_transient(EARNIX_HOME_MARKET_CACHE);
    return is_array($snapshot) ? $snapshot : [];
}

function earnix_home_market_history(string $key, string $shared, ?float $value, int $timestamp): array {
    if (get_transient($key) === false) {
        $history = get_transient($shared);
        if (is_array($history)) {
            set_transient($key, $history, 7 * DAY_IN_SECONDS);
        }
    }
    return array_column(earnix_maps_summary_trend($key, $value, $timestamp), 1);
}

function earnix_home_market_refresh(): void {
    $old = earnix_home_market_snapshot();
    if (($old['retry'] ?? 0) > time()) {
        return;
    }
    $market = earnix_home_market_assets();
    $global = earnix_home_market_coingecko('global', 100000)['data'] ?? [];
    $cap = earnix_home_market_number($global['total_market_cap']['usd'] ?? null);
    $global_time = earnix_home_market_timestamp($global['updated_at'] ?? null);
    $sentiment = earnix_home_market_payload('https://api.alternative.me/fng/?limit=1', 14000)['data'][0] ?? [];
    $score = filter_var($sentiment['value'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    $score_time = earnix_home_market_timestamp($sentiment['timestamp'] ?? null);
    $result = earnix_live_cached_feed('earnix_live_local', 'earnix_refresh_live_local', 'earnix_live_local_rows', 120, 30 * MINUTE_IN_SECONDS);
    $local = is_array($result) ? ($result['rows'] ?? []) : [];
    $tether = $local['usdt'] ?? [];
    $gold = earnix_home_market_local($local);
    $tether_price = earnix_home_market_number($tether['price'] ?? null);
    $tether_time = earnix_home_market_timestamp($tether['timestamp'] ?? null);
    $now = time();
    $official = array_merge(earnix_editorial_official_source('fed')['items'], earnix_editorial_official_source('ecb')['items']);
    usort($official, static fn(array $a, array $b): int => strcmp($b['date'], $a['date']));
    $official = array_slice($official, 0, 4);
    foreach ($official as &$notice) {
        $notice['title_fa'] = earnix_home_market_notice_title($notice, true);
    }
    unset($notice);
    $summary = [
        'cap' => $cap, 'timestamp' => $global_time,
        'change' => earnix_home_market_number($global['market_cap_change_percentage_24h_usd'] ?? null),
        'btc' => earnix_home_market_number($global['market_cap_percentage']['btc'] ?? null),
        'eth' => earnix_home_market_number($global['market_cap_percentage']['eth'] ?? null),
    ];
    if ($tether_price > 0 && $tether_time) {
        $old['tether'] = ['price' => $tether_price, 'change' => earnix_home_market_number($tether['change'] ?? null), 'time' => $tether_time, 'stale' => !empty($tether['stale'])];
    }
    if ($cap > 0 && $global_time) {
        $old['global'] = $summary;
    }
    if ($score !== false && $score_time) {
        $old['sentiment'] = ['value' => $score, 'time' => $score_time];
    }
    $trending = $market['trending'];
    foreach (['trending' => $trending, 'popular' => $market['popular'], 'gold' => $gold, 'official' => $official] as $key => $rows) {
        if ($rows) {
            $old[$key] = $rows;
        }
    }
    $old['cap_trend'] = earnix_home_market_history('earnix_home_cap_trend_v1', 'earnix_map_cap_trend_v1', $cap, $global_time);
    $old['tether_trend'] = earnix_home_market_history('earnix_home_tether_trend_v1', 'earnix_map_tether_trend_v1', $tether_price, $tether_time);
    $complete = $trending && $market['popular'] && $gold && $cap > 0 && $score !== false && $tether_price > 0;
    $old['version'] = $now;
    $old['retry'] = $now + ($complete ? 5 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS);
    set_transient(EARNIX_HOME_MARKET_CACHE, $old, 3 * DAY_IN_SECONDS);
}

add_action(EARNIX_HOME_MARKET_EVENT, 'earnix_home_market_refresh');

add_action('wp_enqueue_scripts', static function (): void {
    if (!earnix_home_market_enabled()) {
        return;
    }
    $dir = __DIR__ . '/earnix-home-market/';
    $url = plugin_dir_url(__FILE__) . 'earnix-home-market/';
    wp_enqueue_style('earnix-home-market', $url . 'market.css', [], (string) filemtime($dir . 'market.css'));
    wp_enqueue_script('earnix-home-market', $url . 'market.js', [], (string) filemtime($dir . 'market.js'), ['in_footer' => true, 'strategy' => 'defer']);
});

add_filter('elementor/frontend/the_content', static function (string $content): string {
    if (!earnix_home_market_enabled() || str_contains($content, 'id="earnix-home-market"')) {
        return $content;
    }
    // Insert before the institution categories, after the homepage principles strip.
    return preg_replace_callback(
        '~<section\b[^>]*\bdata-id="2b683b58"[^>]*>~',
        static fn(array $match): string => earnix_home_market_render(earnix_home_market_snapshot()) . $match[0],
        $content,
        1
    ) ?? $content;
}, 13);

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/homepage-market', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'args' => ['version' => ['type' => 'integer', 'minimum' => 0, 'default' => 0]],
        'callback' => static function (WP_REST_Request $request): WP_REST_Response {
            $snapshot = earnix_home_market_snapshot();
            $pending = ($snapshot['retry'] ?? 0) <= time();
            if ($pending) {
                earnix_queue_feed_refresh(EARNIX_HOME_MARKET_EVENT);
            }
            $version = $snapshot['version'] ?? 0;
            return rest_ensure_response([
                'version' => $version,
                'html' => $version > (int) $request['version'] ? earnix_home_market_grid($snapshot) : '',
                'pending' => $pending,
            ]);
        },
    ]);
});
