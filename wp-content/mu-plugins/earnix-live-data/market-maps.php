<?php

defined('ABSPATH') || exit;

function earnix_live_map_pages(): array {
    return array_filter(earnix_live_pages(), static fn(array $page): bool => isset($page['map']));
}

function earnix_live_map_post_ids(): array {
    static $ids;
    if ($ids === null) {
        $ids = [];
        foreach (array_keys(earnix_live_map_pages()) as $slug) {
            $page = get_page_by_path($slug, OBJECT, 'page');
            if ($page && $page->post_status === 'publish') {
                $ids[] = (int) $page->ID;
            }
        }
    }
    return $ids;
}

function earnix_live_install_maps(): bool {
    foreach (earnix_live_map_pages() as $slug => $page) {
        $existing = get_page_by_path($slug, OBJECT, 'page');
        if ($existing) {
            if ($existing->post_status !== 'publish') {
                return false;
            }
            if (!get_option('earnix_live_map_pages_v2') && $existing->comment_status !== 'open'
                && is_wp_error(wp_update_post(['ID' => $existing->ID, 'comment_status' => 'open'], true))) {
                return false;
            }
            continue;
        }
        $id = wp_insert_post([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_name' => $slug,
            'post_title' => $page['name'],
            'comment_status' => 'open',
            'ping_status' => 'closed',
        ], true);
        if (is_wp_error($id) || get_post_field('post_name', $id) !== $slug) {
            return false;
        }
    }
    update_option('earnix_live_map_pages_v2', true, false);
    return true;
}

add_action('admin_init', static function (): void {
    if (current_user_can('manage_options') && !get_option('earnix_live_map_pages_v2')) {
        earnix_live_install_maps();
    }
});

add_action('template_redirect', static function (): void {
    if (!is_page(array_keys(earnix_live_map_pages()))
        || (!is_user_logged_in() && !is_customize_preview() && isset(earnix_live_current()['map']))) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
}, 0);

add_action('pre_get_comments', static function (WP_Comment_Query $query): void {
    if (!is_user_logged_in()) {
        $query->query_vars['post__not_in'] = array_merge((array) $query->query_vars['post__not_in'], earnix_live_map_post_ids());
    }
});

add_filter('pre_comment_approved', static function ($approved, array $comment) {
    if (!is_user_logged_in() && in_array((int) $comment['comment_post_ID'], earnix_live_map_post_ids(), true)) {
        return new WP_Error('earnix_market_comment_members', 'دیدگاه‌های نقشه ویژهٔ اعضای ارنومکس است.', 403);
    }
    return $approved;
}, 10, 2);

add_filter('rest_request_before_callbacks', static function ($response, array $handler, WP_REST_Request $request) {
    if (!is_user_logged_in() && preg_match('~^/wp/v2/comments/(\d+)$~D', $request->get_route(), $match)) {
        $comment = get_comment((int) $match[1]);
        if ($comment && in_array((int) $comment->comment_post_ID, earnix_live_map_post_ids(), true)) {
            return new WP_Error('rest_comment_invalid_id', 'دیدگاه یافت نشد.', ['status' => 404]);
        }
    }
    return $response;
}, 10, 3);

add_action('pre_comment_on_post', static function (int $post_id): void {
    if (!in_array($post_id, earnix_live_map_post_ids(), true)) {
        return;
    }
    $nonce = $_POST['earnix_market_comment_nonce'] ?? '';
    if (!is_user_logged_in() || !is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'earnix_market_comment_' . $post_id)) {
        wp_die('برای ثبت دیدگاه، صفحهٔ نقشه را با حساب خود دوباره باز کنید.', '', ['response' => 403, 'back_link' => true]);
    }
});

function earnix_maps_get(string $url, int $limit, array $headers = []): string {
    $result = wp_safe_remote_get($url, [
        'timeout' => 5, 'redirection' => 0, 'limit_response_size' => $limit, 'headers' => $headers,
    ]);
    return wp_remote_retrieve_response_code($result) === 200 ? wp_remote_retrieve_body($result) : '';
}

function earnix_maps_cached_rows(string $key): array {
    $cached = get_transient($key);
    if (is_array($cached)) {
        return $cached;
    }
    $packed = is_string($cached) ? base64_decode($cached, true) : false;
    $json = $packed !== false ? @gzuncompress($packed, 12000000) : false;
    return $json !== false ? (json_decode($json, true) ?: []) : [];
}

function earnix_maps_cache_rows(string $key, array $data): bool {
    $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $packed = $json !== false ? gzcompress($json, 4) : false;
    return $packed !== false && set_transient($key, base64_encode($packed), 3 * DAY_IN_SECONDS);
}

function earnix_maps_coingecko(string $path, int $limit): array {
    $headers = defined('EARNIX_COINGECKO_DEMO_KEY') && EARNIX_COINGECKO_DEMO_KEY
        ? ['x-cg-demo-api-key' => EARNIX_COINGECKO_DEMO_KEY] : [];
    $payload = json_decode(earnix_maps_get('https://api.coingecko.com/api/v3/' . $path, $limit, $headers), true);
    return is_array($payload) && array_is_list($payload) ? $payload : [];
}

function earnix_maps_market_number($value): ?float {
    return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
}

function earnix_maps_summary_source(string $key, int $interval, callable $fetch): array {
    $cached = get_transient($key) ?: [];
    if (get_transient($key . '_retry')) {
        return $cached;
    }
    set_transient($key . '_retry', true, MINUTE_IN_SECONDS);
    $fresh = $fetch();
    if ($fresh) {
        set_transient($key, $fresh, DAY_IN_SECONDS);
        set_transient($key . '_retry', true, $interval);
        return $fresh;
    }
    return $cached;
}

function earnix_maps_summary_trend(string $key, ?float $value, int $timestamp): array {
    $since = time() - 7 * DAY_IN_SECONDS;
    $points = array_filter(get_transient($key) ?: [], static fn($point): bool => $point[0] >= $since);
    if ($value > 0 && $timestamp >= $since && $timestamp <= time() + MINUTE_IN_SECONDS) {
        $bucket = intdiv($timestamp, HOUR_IN_SECONDS);
        if ($timestamp > ($points[$bucket][0] ?? 0)) {
            $points[$bucket] = [$timestamp, $value];
            set_transient($key, $points, 7 * DAY_IN_SECONDS);
        }
    }
    ksort($points, SORT_NUMERIC);
    return array_values($points);
}

function earnix_maps_crypto_summary(): array {
    $global = earnix_maps_summary_source('earnix_map_global_v1', 10 * MINUTE_IN_SECONDS, static function (): array {
        $headers = defined('EARNIX_COINGECKO_DEMO_KEY') && EARNIX_COINGECKO_DEMO_KEY
            ? ['x-cg-demo-api-key' => EARNIX_COINGECKO_DEMO_KEY] : [];
        $data = json_decode(earnix_maps_get('https://api.coingecko.com/api/v3/global', 100000, $headers), true)['data'] ?? [];
        $cap = earnix_maps_market_number($data['total_market_cap']['usd'] ?? null);
        return $cap > 0 ? [
            'coins' => earnix_maps_market_number($data['active_cryptocurrencies'] ?? null),
            'exchanges' => earnix_maps_market_number($data['markets'] ?? null),
            'cap' => $cap,
            'btc_dominance' => earnix_maps_market_number($data['market_cap_percentage']['btc'] ?? null),
            'change' => earnix_maps_market_number($data['market_cap_change_percentage_24h_usd'] ?? null),
            'timestamp' => (int) ($data['updated_at'] ?? 0),
        ] : [];
    });
    $alt = earnix_maps_summary_source('earnix_map_altseason_v1', 15 * MINUTE_IN_SECONDS, static function (): array {
        $url = 'https://pro-api.coinmarketcap.com/public-api/v1/altcoin-season-index/latest';
        $data = json_decode(earnix_maps_get($url, 20000), true)['data'] ?? [];
        $score = earnix_maps_market_number($data['altcoin_index'] ?? null);
        return $score !== null && $score >= 0 && $score <= 100 ? ['score' => $score] : [];
    });
    $local = earnix_live_cached_feed('earnix_live_local', 'earnix_refresh_live_local', 'earnix_live_local_rows', 120, 30 * MINUTE_IN_SECONDS);
    $tether = is_array($local) ? ($local['rows']['usdt'] ?? []) : [];
    $tether_price = earnix_maps_market_number($tether['price'] ?? null);
    return [
        'global' => $global,
        'alt_score' => $alt['score'] ?? null,
        'tether' => $tether_price > 0 ? $tether : [],
        'cap_trend' => earnix_maps_summary_trend('earnix_map_cap_trend_v1', $global['cap'] ?? null, $global['timestamp'] ?? 0),
        'tether_trend' => earnix_maps_summary_trend('earnix_map_tether_trend_v1', $tether_price, (int) ($tether['timestamp'] ?? 0)),
    ];
}

function earnix_maps_crypto(array $ids = []): array {
    $path = 'coins/markets?vs_currency=usd&order=market_cap_desc&per_page=250&page=1&sparkline=true&price_change_percentage=7d%2C30d';
    if ($ids) {
        $path .= '&ids=' . rawurlencode(implode(',', $ids));
    }
    $rows = [];
    foreach (earnix_maps_coingecko($path, 2500000) as $item) {
        $id = $item['id'] ?? '';
        $market_cap = (float) ($item['market_cap'] ?? 0);
        $price = (float) ($item['current_price'] ?? 0);
        $change = $item['price_change_percentage_24h'] ?? null;
        $quoted_at = is_string($item['last_updated'] ?? null) ? strtotime($item['last_updated']) : false;
        if (!is_string($id) || !preg_match('/^[a-z0-9._-]+$/D', $id)) {
            continue;
        }
        $rank = filter_var($item['market_cap_rank'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $volume = earnix_maps_market_number($item['total_volume'] ?? null);
        $prices = $item['sparkline_in_7d']['price'] ?? [];
        $series = is_array($prices) ? array_map('earnix_maps_market_number', array_slice($prices, -168)) : [];
        $rows[$id] = [
            'id' => $id,
            'symbol' => strtoupper(sanitize_text_field($item['symbol'] ?? '')),
            'name' => sanitize_text_field($item['name'] ?? ''),
            'weight' => is_finite($market_cap) && $market_cap > 0 ? $market_cap : null,
            'price' => is_finite($price) && $price > 0 ? $price : null,
            'change' => is_numeric($change) && is_finite((float) $change) ? (float) $change : null,
            'quoted_at' => $quoted_at && $quoted_at <= time() + MINUTE_IN_SECONDS ? $quoted_at : null,
            'link' => 'https://www.coingecko.com/en/coins/' . $id,
            'table' => [
                'rank' => $rank ?: null,
                'volume' => $volume >= 0 ? $volume : null,
                'weekly' => earnix_maps_market_number($item['price_change_percentage_7d_in_currency'] ?? null),
                'monthly' => earnix_maps_market_number($item['price_change_percentage_30d_in_currency'] ?? null),
                'series' => $series,
            ],
        ];
        $image = $item['image'] ?? '';
        if (is_string($image) && preg_match('~^https://(?:coin-images|assets)\.coingecko\.com/coins/images/~', $image)) {
            $rows[$id]['image'] = esc_url_raw($image, ['https']);
        }
    }
    return $rows;
}

function earnix_maps_stock_table(array $prices, array $activity, $last_change = null): array {
    $table = [];
    foreach ($prices as $key => $raw) {
        $price = earnix_maps_market_number($raw);
        if ($price > 0) {
            $table[$key] = $price;
        }
    }
    foreach ($activity as $key => $raw) {
        $count = earnix_maps_market_number($raw);
        if ($count !== null && $count >= 0 && floor($count) === $count) {
            $table[$key] = $count;
        }
    }
    if (isset($table['last'])) {
        $change = earnix_maps_market_number($last_change);
        if ($change === null && isset($table['previous'])) {
            $change = earnix_maps_market_number(100 * ($table['last'] / $table['previous'] - 1));
        }
        if ($change !== null) {
            $table['last_change'] = $change;
        }
    }
    return $table;
}

function earnix_maps_stock_sector($code, array $source_names = []): ?string {
    // Industry codes used by the TSETMC market watch and the BourseEye market snapshot.
    static $names = [
        '01' => 'زراعت و خدمات وابسته', '10' => 'استخراج زغال‌سنگ', '11' => 'استخراج نفت و گاز',
        '13' => 'استخراج کانه‌های فلزی', '14' => 'استخراج سایر معادن', '17' => 'منسوجات',
        '19' => 'چرم و کفش', '20' => 'محصولات چوبی', '21' => 'محصولات کاغذی', '22' => 'انتشار و چاپ',
        '23' => 'فرآورده‌های نفتی', '25' => 'لاستیک و پلاستیک', '26' => 'محصولات رایانه‌ای و الکترونیکی',
        '27' => 'فلزات اساسی', '28' => 'محصولات فلزی', '29' => 'ماشین‌آلات و تجهیزات',
        '31' => 'دستگاه‌های برقی', '32' => 'دستگاه‌ها و وسایل ارتباطی', '34' => 'خودرو و ساخت قطعات',
        '38' => 'قند و شکر', '39' => 'شرکت‌های چندرشته‌ای صنعتی', '40' => 'برق، گاز و بخار',
        '41' => 'تصفیه و توزیع آب', '42' => 'غذایی و آشامیدنی به‌جز قند و شکر', '43' => 'مواد و محصولات دارویی',
        '44' => 'محصولات شیمیایی', '45' => 'پیمانکاری صنعتی', '46' => 'تجارت عمده‌فروشی',
        '47' => 'خرده‌فروشی', '49' => 'کاشی و سرامیک', '53' => 'سیمان، آهک و گچ',
        '54' => 'محصولات کانی غیرفلزی', '55' => 'هتل و رستوران', '56' => 'سرمایه‌گذاری‌ها',
        '57' => 'بانک‌ها و مؤسسات اعتباری', '58' => 'سایر واسطه‌گری‌های مالی',
        '60' => 'حمل‌ونقل، انبارداری و ارتباطات', '61' => 'حمل‌ونقل آبی', '64' => 'مخابرات',
        '66' => 'بیمه و صندوق‌های بازنشستگی', '67' => 'فعالیت‌های کمکی نهادهای مالی',
        '70' => 'انبوه‌سازی، املاک و مستغلات', '71' => 'خدمات مهندسی و آزمایش فنی',
        '72' => 'رایانه و فعالیت‌های وابسته', '73' => 'اطلاعات و ارتباطات', '74' => 'خدمات فنی و مهندسی',
        '84' => 'سلامت و مددکاری اجتماعی', '90' => 'فعالیت‌های هنری و سرگرمی', '93' => 'فعالیت‌های فرهنگی و ورزشی',
    ];
    $code = is_int($code) || is_string($code) ? trim((string) $code) : '';
    if (!preg_match('/^[0-9]{1,2}$/D', $code)) {
        return null;
    }
    $code = str_pad($code, 2, '0', STR_PAD_LEFT);
    $name = $names[$code] ?? $source_names[$code] ?? '';
    return is_string($name) && $name !== '' ? sanitize_text_field($name) : null;
}

function earnix_maps_stock(array $item): ?array {
    $markets = ['1' => 'بورس تهران', '2' => 'فرابورس ایران', '4' => 'بازار پایهٔ فرابورس', '18' => 'صندوق‌های سرمایه‌گذاری', '19' => 'بازار حرفه‌ای'];
    $market = $markets[$item['flow'] ?? ''] ?? '';
    $id = (string) ($item['insCode'] ?? '');
    $weight = $item['qTotCap'] ?? null;
    $price = (float) ($item['pClosing'] ?? 0);
    $previous = (float) ($item['priceYesterday'] ?? 0);
    $symbol = sanitize_text_field($item['lVal18A'] ?? '');
    if ($market === '' || $symbol === '' || !ctype_digit($id)) {
        return null;
    }
    $has_price = $price > 0 && is_finite($price);
    $shares = earnix_maps_market_number($item['ztd'] ?? null);
    $table = earnix_maps_stock_table([
        'last' => $item['pDrCotVal'] ?? $item['pl'] ?? null,
        'previous' => $item['priceYesterday'] ?? null,
        'open' => $item['priceFirst'] ?? $item['pf'] ?? null,
        'low' => $item['priceMin'] ?? $item['pmn'] ?? null,
        'high' => $item['priceMax'] ?? $item['pmx'] ?? null,
    ], [
        'volume' => $item['qTotTran5J'] ?? null,
        'trades' => $item['zTotTran'] ?? null,
    ]);
    if ($has_price && $shares > 0) {
        $table['market_cap'] = earnix_maps_market_number($price * $shares);
    }
    return [
        'symbol' => $symbol, 'name' => sanitize_text_field($item['lVal30'] ?? ''),
        'market' => $market, 'weight' => is_numeric($weight) && $weight >= 0 && is_finite((float) $weight) ? (float) $weight : null,
        'price' => $has_price ? $price : null,
        'change' => $has_price && $previous > 0 && is_finite($previous) ? 100 * ($price - $previous) / $previous : null,
        'link' => 'https://www.tsetmc.com/InstInfo/' . $id,
        'sector' => earnix_maps_stock_sector($item['csv'] ?? null),
        'table' => $table,
    ];
}

function earnix_maps_stocks(): array {
    $url = 'https://cdn.tsetmc.com/api/ClosingPrice/GetMarketWatch?market=0&industrialGroup=&showTraded=false&withBestLimits=false&hEven=0&RefID=0';
    $payload = json_decode(earnix_maps_get($url, 8000000), true, 512, JSON_BIGINT_AS_STRING);
    $rows = [];
    foreach ($payload['marketwatch'] ?? [] as $item) {
        $row = is_array($item) ? earnix_maps_stock($item) : null;
        if ($row) {
            $rows[$row['link']] = $row;
        }
    }
    return $rows;
}

function earnix_maps_stock_legacy(): array {
    $rows = [];
    $legacy = earnix_maps_get('https://old.tsetmc.com/tsev2/data/MarketWatchInit.aspx?h=0&r=0', 8000000);
    $parts = explode('@', $legacy, 5);
    foreach (explode(';', $parts[2] ?? '') as $line) {
        $fields = explode(',', $line);
        if (count($fields) < 18) {
            continue;
        }
        $row = earnix_maps_stock([
            'insCode' => $fields[0], 'lVal18A' => $fields[2], 'lVal30' => $fields[3],
            'pClosing' => $fields[6], 'qTotCap' => $fields[10], 'priceYesterday' => $fields[13],
            'pf' => $fields[5], 'pl' => $fields[7], 'zTotTran' => $fields[8], 'qTotTran5J' => $fields[9],
            'pmn' => $fields[11], 'pmx' => $fields[12],
            'csv' => $fields[18] ?? null,
            'ztd' => $fields[21] ?? null,
            'flow' => $fields[17],
        ]);
        if ($row) {
            $rows[$row['link']] = $row;
        }
    }
    return $rows;
}

function earnix_maps_bourseeye(string $html): array {
    $markets = [1 => 'بورس تهران', 2 => 'فرابورس ایران', 4 => 'بازار پایهٔ فرابورس'];
    preg_match_all('~<a\b[^>]*\bhref="(/stocks/([0-9]+)/[^"?#]+)"~i', $html, $stock_links, PREG_SET_ORDER);
    $paths = array_column($stock_links, 1, 2);
    $chunks = preg_split('~<script>self\.__next_f\.push\(|\)</script>~', $html);
    if (!$chunks) {
        return [];
    }
    foreach ($chunks as $chunk) {
        if (!str_contains($chunk, 'snapshot_date') || !str_contains($chunk, 'final_price_change_percent') || !str_starts_with($chunk, '[1,')) {
            continue;
        }
        $frame = json_decode($chunk, true);
        foreach (explode("\n", $frame[1] ?? '') as $line) {
            $start = strpos($line, ':');
            if ($start === false || !str_contains($line, '"snapshot_date"')) {
                continue;
            }
            $entry = json_decode(substr($line, $start + 1), true);
            $data = $entry[3]['initial'] ?? [];
            $stamp = ($data['snapshot_date'] ?? '') . ' ' . substr($data['snapshot_time'] ?? '', 0, 8);
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $stamp, new DateTimeZone('Asia/Tehran'));
            if (!$date || $date->format('Y-m-d H:i:s') !== $stamp || $date->getTimestamp() > time() + HOUR_IN_SECONDS) {
                continue;
            }
            $sector_rows = $data['sectors'] ?? [];
            $sectors = is_array($sector_rows)
                ? array_column(array_filter($sector_rows, static fn($sector): bool => is_array($sector) && empty($sector['sector_code'])), 'name', 'code')
                : [];
            $rows = [];
            foreach ($data['items'] ?? [] as $item) {
                $id = absint($item['tag_id'] ?? 0);
                $symbol = sanitize_text_field($item['symbol'] ?? '');
                $market = $markets[$item['market_flow'] ?? 0] ?? '';
                if (!$id || $symbol === '' || $market === '') {
                    continue;
                }
                $price = $item['final_price_rials'] ?? null;
                $weight = $item['value_of_trades_rials'] ?? null;
                $change = $item['final_price_change_percent'] ?? null;
                $table = earnix_maps_stock_table(['last' => $item['close_price_rials'] ?? null], [
                    'volume' => $item['volume_of_trades'] ?? null,
                    'trades' => $item['number_of_trades'] ?? null,
                ], $item['close_price_change_percent'] ?? null);
                $market_cap = earnix_maps_market_number($item['market_cap_rials'] ?? null);
                $table['market_cap'] = $market_cap > 0 ? $market_cap : null;
                $table['net_inflow'] = earnix_maps_market_number($item['individual_net_inflow_rials'] ?? null);
                $rows[$id] = [
                    'symbol' => $symbol, 'name' => sanitize_text_field($item['name'] ?? ''),
                    'market' => $market, 'weight' => is_numeric($weight) && $weight >= 0 ? (float) $weight : null,
                    'price' => is_numeric($price) && $price > 0 ? (float) $price : null,
                    'change' => is_numeric($change) ? (float) $change : null,
                    'link' => 'https://bourseeye.com' . ($paths[$id] ?? '/stocks/' . $id . '/' . rawurlencode($symbol)),
                    'sector' => earnix_maps_stock_sector($item['sector_code'] ?? null, $sectors),
                    'table' => $table,
                ];
            }
            if ($rows) {
                return ['rows' => $rows, 'quoted_at' => $date->getTimestamp(), 'source' => 'bourseeye'];
            }
        }
    }
    return [];
}

function earnix_maps_stock_feed(array $cached): array {
    if (($cached['source'] ?? '') !== 'bourseeye') {
        $rows = earnix_maps_stocks();
        if ($rows) {
            return ['rows' => $rows, 'source' => 'tsetmc'];
        }
    }
    $html = earnix_maps_get('https://bourseeye.com/stocks/list', 3500000, [
        'Accept' => 'text/html',
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36',
    ]);
    $snapshot = earnix_maps_bourseeye($html);
    if ($snapshot) {
        return $snapshot;
    }
    $rows = ($cached['source'] ?? '') === 'bourseeye' ? earnix_maps_stocks() : [];
    $rows = $rows ?: earnix_maps_stock_legacy();
    return $rows ? ['rows' => $rows, 'source' => 'tsetmc'] : [];
}

function earnix_maps_refresh_interval(string $map, ?int $now = null): int {
    if ($map === 'crypto') {
        return 5 * MINUTE_IN_SECONDS;
    }
    $local = (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone(new DateTimeZone('Asia/Tehran'));
    $day = (int) $local->format('N');
    if ($day !== 4 && $day !== 5) {
        $opening = $local->setTime(8, 55)->getTimestamp();
        $until_open = $opening - $local->getTimestamp();
        if ($until_open > 0) {
            return min(30 * MINUTE_IN_SECONDS, $until_open);
        }
        if ($local < $local->setTime(12, 45)) {
            return 2 * MINUTE_IN_SECONDS;
        }
    }
    return 30 * MINUTE_IN_SECONDS;
}

function earnix_maps_tehran_index(): ?float {
    $key = 'earnix_market_map_tehran_index';
    $cached = earnix_maps_market_number(get_transient($key));
    if (get_transient($key . '_retry')) {
        return $cached;
    }

    set_transient($key . '_retry', true, MINUTE_IN_SECONDS);
    $summary_url = 'https://webgw.tse.ir/InstrumentProvider/api/v1/Instrument/MarketSummary/fa';
    $summary = json_decode(earnix_maps_get($summary_url, 16000, [
        'Accept' => 'application/json',
        'Origin' => 'https://www.tse.ir',
    ]), true);
    $value = earnix_maps_market_number($summary['allShareIndex'] ?? null);
    $base = 'https://cdn.tsetmc.com/api/Index/';
    $code = '32097828799138957';
    if ($value <= 0) {
        $payload = json_decode(earnix_maps_get($base . 'GetIndexB1LastAll/SelectedIndexes/1', 500000), true, 512, JSON_BIGINT_AS_STRING);
        foreach ($payload['indexB1'] ?? [] as $row) {
            if ((string) ($row['insCode'] ?? '') === $code) {
                $value = earnix_maps_market_number($row['xDrNivJIdx004'] ?? null);
                break;
            }
        }
    }
    if ($value > 0) {
        set_transient($key, $value, 3 * DAY_IN_SECONDS);
        set_transient($key . '_retry', true, earnix_maps_refresh_interval('stocks'));
        return $value;
    }

    if ($cached !== null) {
        return $cached;
    }
    $history = json_decode(earnix_maps_get($base . 'GetIndexB2History/' . $code, 4500000), true);
    $latest_day = 0;
    $latest_value = null;
    foreach ($history['indexB2'] ?? [] as $row) {
        $day = (int) ($row['dEven'] ?? 0);
        $value = earnix_maps_market_number($row['xNivInuClMresIbs'] ?? null);
        if ($day > $latest_day && $value > 0) {
            $latest_day = $day;
            $latest_value = $value;
        }
    }
    if ($latest_value !== null) {
        set_transient($key, $latest_value, 3 * DAY_IN_SECONDS);
    }
    return $latest_value;
}

function earnix_maps_snapshot(string $map): array|WP_Error {
    $key = 'earnix_market_map_v1_' . $map;
    $retry_key = $key . ($map === 'stocks' ? '_retry_v8' : '_retry_v6');
    $snapshot = earnix_maps_cached_rows($key);
    if (!get_transient($retry_key)) {
        set_transient($retry_key, true, 30);
        $data = $map === 'stocks' ? earnix_maps_stock_feed($snapshot) : ['rows' => earnix_maps_crypto()];
        $rows = $data['rows'] ?? [];
        if ($rows) {
            usort($rows, static fn(array $a, array $b): int => $b['weight'] <=> $a['weight']);
            if ($map === 'crypto') {
                $data['quoted_at'] = max(array_column($rows, 'quoted_at') ?: [0]) ?: null;
            }
            $snapshot = ['rows' => $rows, 'fetched' => time(), 'complete' => $map === 'stocks'] + $data;
            if (earnix_maps_cache_rows($key, $snapshot)) {
                set_transient($retry_key, true, earnix_maps_refresh_interval($map));
            }
        }
    }
    if (!$snapshot) {
        return new WP_Error('earnix_market_map_unavailable', 'دادهٔ نقشه فعلاً از منبع دریافت نمی‌شود. کمی بعد دوباره تلاش کنید.', ['status' => 503]);
    }
    $interval = earnix_maps_refresh_interval($map);
    $age = max(0, time() - $snapshot['fetched']);
    $snapshot['stale'] = $age > $interval;
    $snapshot['refresh_after'] = $age >= $interval ? MINUTE_IN_SECONDS : max(15, $interval - $age);
    return $snapshot;
}

function earnix_maps_crypto_directory(): array {
    $key = 'earnix_market_map_crypto_directory_v2';
    $cached = earnix_maps_cached_rows($key);
    if (get_transient($key . '_retry')) {
        return $cached ?: [];
    }
    set_transient($key . '_retry', true, MINUTE_IN_SECONDS);
    $rows = [];
    foreach (earnix_maps_coingecko('coins/list?include_platform=false', 6000000) as $item) {
        $id = $item['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-z0-9._-]+$/D', $id)) {
            continue;
        }
        $rows[$id] = [
            'id' => $id,
            'symbol' => strtoupper(sanitize_text_field($item['symbol'] ?? '')),
            'name' => sanitize_text_field($item['name'] ?? ''),
            'link' => 'https://www.coingecko.com/en/coins/' . $id,
        ];
    }
    if (!$rows) {
        return $cached ?: [];
    }
    ksort($rows, SORT_STRING);
    $directory = ['rows' => array_values($rows), 'fetched' => time(), 'complete' => true];
    if (earnix_maps_cache_rows($key, $directory)) {
        set_transient($key . '_retry', true, 12 * HOUR_IN_SECONDS);
    }
    return $directory;
}

function earnix_maps_search_key(string $value): string {
    return mb_strtolower(strtr($value, ['ي' => 'ی', 'ك' => 'ک', '‌' => ' ', ' ' => ' ']), 'UTF-8');
}

function earnix_maps_stock_board_from_html(string $html): string {
    preg_match_all('~<a\b[^>]*\shref=["\']https?://(?:www\.)?tsetmc\.com/instinfo/([0-9]{1,20})/?["\']~i', $html, $links);
    $ids = array_values(array_unique($links[1]));
    return count($ids) === 1 ? $ids[0] : '';
}

function earnix_maps_stock_board_search(string $symbol): string {
    $url = 'https://cdn.tsetmc.com/api/Instrument/GetInstrumentSearch/' . rawurlencode($symbol);
    $result = json_decode(earnix_maps_get($url, 250000), true, 512, JSON_BIGINT_AS_STRING);
    $key = earnix_maps_search_key(trim($symbol));
    $matches = [];
    foreach ($result['instrumentSearch'] ?? [] as $instrument) {
        $name = $instrument['lVal18AFC'] ?? null;
        $id = (string) ($instrument['insCode'] ?? '');
        if (is_string($name) && earnix_maps_search_key(trim($name)) === $key && preg_match('/^[0-9]{1,20}$/D', $id)) {
            $matches[$id] = $id;
        }
    }
    return count($matches) === 1 ? reset($matches) : '';
}

function earnix_maps_stock_board_id(string $tag, string $symbol, string $source_url): string {
    $key = 'earnix_stock_board_' . $tag;
    $cached = get_transient($key);
    if (is_string($cached)) {
        return $cached;
    }
    // Search by ticker when the detail page does not identify a unique board.
    $id = earnix_maps_stock_board_from_html(earnix_maps_get($source_url, 800000, ['Accept' => 'text/html']));
    $id = $id !== '' ? $id : earnix_maps_stock_board_search($symbol);
    set_transient($key, $id, $id !== '' ? 7 * DAY_IN_SECONDS : MINUTE_IN_SECONDS);
    return $id;
}

add_action('admin_post_earnix_stock_board', static function (): void {
    nocache_headers();
    $tag = sanitize_text_field(wp_unslash($_GET['tag'] ?? ''));
    $symbol = sanitize_text_field(wp_unslash($_GET['symbol'] ?? ''));
    if (!preg_match('/^[0-9]{1,12}$/D', $tag) || $symbol === '' || strlen($symbol) > 160) {
        wp_die('نماد موردنظر معتبر نیست.', '', ['response' => 400, 'back_link' => true]);
    }
    $snapshot = earnix_maps_cached_rows('earnix_market_map_v1_stocks');
    $boards = [];
    $fallback = '';
    foreach ($snapshot['rows'] ?? [] as $row) {
        if (earnix_maps_search_key($row['symbol']) !== earnix_maps_search_key($symbol)) {
            continue;
        }
        if (str_starts_with($row['link'], 'https://bourseeye.com/stocks/' . $tag . '/')) {
            $fallback = $row['link'];
            break;
        }
        if (preg_match('~^https://www\.tsetmc\.com/InstInfo/([0-9]{1,20})$~D', $row['link'], $board)) {
            $boards[$board[1]] = $board[1];
        }
    }
    $id = $fallback !== '' ? earnix_maps_stock_board_id($tag, $symbol, $fallback) : (count($boards) === 1 ? reset($boards) : '');
    if ($id === '') {
        $message = 'لینک تابلوی رسمی این نماد فعلاً پیدا نشد.';
        if ($fallback !== '') {
            $message .= ' <a href="' . esc_url($fallback) . '">مشاهدهٔ همین نماد در چشم بورس</a>';
        }
        wp_die($message, '', ['response' => 503, 'back_link' => true]);
    }
    wp_redirect('https://www.tsetmc.com/InstInfo/' . $id);
    exit;
});

function earnix_maps_crypto_quotes(array $ids): array {
    sort($ids, SORT_STRING);
    $key = 'earnix_market_map_quotes_' . hash('sha256', implode(',', $ids));
    $retry_key = $key . '_retry_v2';
    $cached = get_transient($key);
    $quotes = is_array($cached) ? $cached : [];
    if (get_transient($retry_key)) {
        return $quotes;
    }

    set_transient($retry_key, true, MINUTE_IN_SECONDS);
    $fresh = earnix_maps_crypto($ids);
    if ($fresh) {
        $quotes = $fresh + $quotes;
        set_transient($key, $quotes, HOUR_IN_SECONDS);
        set_transient($retry_key, true, 5 * MINUTE_IN_SECONDS);
    }
    return $quotes;
}

function earnix_maps_symbols(WP_REST_Request $request): array|WP_Error {
    $map = $request['map'];
    $market = $map === 'crypto' ? earnix_maps_snapshot($map) : null;
    $directory = $map === 'crypto' ? earnix_maps_crypto_directory() : [];
    if (!$directory) {
        $directory = $market ?? earnix_maps_snapshot($map);
    }
    if (is_wp_error($directory)) {
        return $directory;
    }
    $rows = $directory['rows'];
    if (is_array($market) && !empty($directory['complete'])) {
        $ranked = array_column($market['rows'], null, 'id');
        $rows = array_values($ranked + array_column($rows, null, 'id'));
    }
    $query = is_string($request['search']) ? mb_substr(sanitize_text_field($request['search']), 0, 80) : '';
    if ($query !== '') {
        $query = earnix_maps_search_key($query);
        $rows = array_values(array_filter($rows, static function (array $row) use ($query): bool {
            $label = implode(' ', [$row['symbol'], $row['name'], $row['id'] ?? '']);
            return str_contains(earnix_maps_search_key($label), $query);
        }));
        if ($map === 'crypto') {
            $exact = array_filter($rows, static function (array $row) use ($query): bool {
                return in_array($query, array_map('earnix_maps_search_key', [$row['symbol'], $row['name'], $row['id']]), true);
            });
            $rows = array_values($exact + $rows);
        }
    }
    $total = count($rows);
    $page_size = 15;
    $page_count = max(1, (int) ceil($total / $page_size));
    $page = min($page_count, max(1, (int) $request['page']));
    $visible = array_slice($rows, ($page - 1) * $page_size, $page_size);

    if ($map === 'crypto') {
        $incomplete = array_filter($visible, static fn(array $row): bool => !isset($row['price'], $row['table']));
        if ($incomplete) {
            $quotes = earnix_maps_crypto_quotes(array_column($incomplete, 'id'));
            foreach ($visible as &$row) {
                $quote = $quotes[$row['id']] ?? [];
                if (isset($row['price'])) {
                    $quote = array_intersect_key($quote, ['table' => true, 'image' => true]);
                }
                $row = array_replace($row, $quote);
            }
            unset($row);
        }
        $local = $visible ? earnix_live_cached_feed('earnix_live_local', 'earnix_refresh_live_local', 'earnix_live_local_rows', 120, 30 * MINUTE_IN_SECONDS) : [];
        $usd = is_array($local) ? ($local['rows']['usd'] ?? []) : [];
        $rate = empty($usd['stale']) ? earnix_maps_market_number($usd['price'] ?? null) : null;
    }
    $result = [
        'rows' => $visible, 'total' => $total, 'page' => $page, 'pages' => $page_count,
        'complete' => !empty($directory['complete']),
        'stale' => $map === 'stocks' ? $directory['stale'] : time() - $directory['fetched'] > 12 * HOUR_IN_SECONDS,
        'quoted_at' => $map === 'crypto'
            ? (max(array_column($visible, 'quoted_at') ?: [0]) ?: null)
            : ($directory['quoted_at'] ?? null),
        'missing_prices' => $map === 'crypto' ? count(array_filter($visible, static fn(array $row): bool => !isset($row['price']))) : 0,
    ];
    if ($map === 'crypto') {
        $result['toman_per_dollar'] = $rate > 0 ? $rate : null;
    } else {
        $result['source'] = $directory['source'] ?? 'tsetmc';
    }
    return $result;
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/market-map/crypto/summary', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => static fn(): bool => is_user_logged_in(),
        'callback' => 'earnix_maps_crypto_summary',
    ]);
    register_rest_route('earnix/v1', '/market-map/(?P<map>stocks|crypto)', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => static fn(): bool => is_user_logged_in(),
        'callback' => static function (WP_REST_Request $request) {
            $snapshot = earnix_maps_snapshot($request['map']);
            if (is_wp_error($snapshot)) {
                return $snapshot;
            }
            if ($request['map'] === 'crypto') {
                $cap_fields = array_flip(['id', 'symbol', 'name', 'image', 'price', 'weight', 'link']);
                $snapshot['capitalization_leaders'] = [];
                foreach ($snapshot['rows'] as $row) {
                    if (($row['weight'] ?? 0) > 0) {
                        $snapshot['capitalization_leaders'][] = array_intersect_key($row, $cap_fields);
                        if (count($snapshot['capitalization_leaders']) === 10) {
                            break;
                        }
                    }
                }
            }
            $stocks = $request['map'] === 'stocks';
            $plottable = array_filter($snapshot['rows'], static fn(array $row): bool => ($row['weight'] ?? 0) > 0
                && ($stocks ? ($row['table']['last'] ?? 0) > 0 : is_numeric($row['change'] ?? null)));
            $snapshot['rows'] = $stocks ? array_values($plottable) : array_slice($plottable, 0, 250);
            if ($stocks) {
                $snapshot['tehran_index'] = earnix_maps_tehran_index();
            }
            foreach ($snapshot['rows'] as &$row) {
                if ($stocks) {
                    $row['last_trade'] = $row['table']['last'] ?? null;
                    $row['last_trade_change'] = $row['table']['last_change'] ?? null;
                }
                unset($row['image'], $row['table']);
            }
            unset($row);
            return $snapshot;
        },
    ]);
    register_rest_route('earnix/v1', '/market-map/(?P<map>stocks|crypto)/symbols', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => static fn(): bool => is_user_logged_in(),
        'callback' => 'earnix_maps_symbols',
        'args' => [
            'page' => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
            'search' => ['type' => 'string', 'default' => '', 'maxLength' => 80],
        ],
    ]);
});

add_filter('rest_post_dispatch', static function ($response, $server, WP_REST_Request $request) {
    if (str_starts_with($request->get_route(), '/earnix/v1/market-map/')) {
        $response->header('Cache-Control', 'private, no-store, max-age=0');
    }
    return $response;
}, 10, 3);
