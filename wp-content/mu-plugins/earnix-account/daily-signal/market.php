<?php
defined('ABSPATH') || exit;

function earnix_signal_key(string $value): string {
    return strtoupper(preg_replace('/[\s\p{M}\x{200C}\/_-]+/u', '', strtr($value, ['ي'=>'ی','ك'=>'ک','۱'=>'1','۸'=>'8','١'=>'1','٨'=>'8'])) ?? '');
}

function earnix_signal_instrument(array $holding): ?array {
    $market = $holding['market'];
    $name = earnix_signal_key($holding['name']);
    if ($market === 'stocks') {
        return ['key' => $name, 'symbol' => $holding['name'], 'label' => $holding['name'], 'region' => 'ir'];
    }
    if ($market === 'forex' && preg_match('/^([A-Z]{3})([A-Z]{3})$/D', $name, $match)
        && isset(earnix_forex_currencies()[$match[1]], earnix_forex_currencies()[$match[2]]) && $match[1] !== $match[2]) {
        $symbol = "$match[1]/$match[2]";
        return ['key' => $name, 'symbol' => $symbol, 'label' => $symbol, 'region' => 'global'];
    }
    $gold = [
        'gold-18k' => ['gram', 'طلا ۱۸ عیار', '۱۸ عیار'], 'coin-emami' => ['coin', 'تمام سکه امامی', 'سکه طرح جدید'],
        'coin-half' => ['coin', 'نیم سکه بهار آزادی'], 'coin-quarter' => ['coin', 'ربع سکه بهار آزادی'],
        'xau' => ['ounce', 'اونس طلا', 'طلای جهانی', 'XAU'],
    ];
    foreach (earnix_live_catalog() as $key => [$symbol, $label, $group]) {
        if ($market === 'crypto' && $group === 'crypto') {
            $aliases = [$label, $symbol, explode('/', $symbol)[0], $key === 'btc' ? 'XBT' : $symbol];
            $region = $key === 'usdt' ? 'ir' : 'global';
        } elseif ($market === 'gold' && isset($gold[$key]) && $gold[$key][0] === $holding['unit']) {
            $aliases = [$label, $symbol, ...array_slice($gold[$key], 1)];
            $region = $key === 'xau' ? 'global' : 'ir';
        } else {
            continue;
        }
        if (in_array($name, array_map('earnix_signal_key', $aliases), true)) {
            return compact('key', 'symbol', 'label', 'region');
        }
    }
    return null;
}

function earnix_signal_quote(array $asset, string $market): array {
    $now = time();
    if ($market === 'forex') {
        $pair = earnix_signal_fx_pair($asset['key']);
        if ($pair) {
            $cache = 'earnix_signal_fx_quote_' . $asset['key'];
            $spot = get_transient($cache);
            if ($spot === false) {
                $data = earnix_signal_kraken('Trades', $asset['key'], ['count'=>3]);
                $trades = $data[$pair] ?? [];
                $trade = $trades ? end($trades) : [];
                $spot = ['price'=>(float) ($trade[0] ?? 0), 'at'=>(int) ($trade[2] ?? 0)];
                set_transient($cache, $spot, 30);
            }
            if ($spot['price'] > 0 && $now - $spot['at'] <= 5 * MINUTE_IN_SECONDS && $spot['at'] <= $now + 30) {
                return $spot + [
                    'currency'=>substr($asset['key'], 3), 'fresh'=>true,
                    'source'=>['بازار نقدی Kraken','https://docs.kraken.com/api-reference/market-data/get-recent-trades'],
                ];
            }
        }
        $feed = earnix_forex_market_snapshot();
        $rates = is_array($feed) ? ($feed['rates'] ?? []) : [];
        $latest = $rates ? end($rates) : [];
        [$base, $currency] = explode('/', $asset['symbol']);
        if (empty($latest[$base]) || empty($latest[$currency])) return [];
        return [
            'price' => $latest[$currency] / $latest[$base], 'currency' => $currency,
            'at' => strtotime($feed['date'] . ' UTC'), 'fresh' => empty($feed['stale']), 'reference' => true,
            'source' => ['بانک مرکزی اروپا', 'https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html'],
        ];
    }
    if ($market === 'stocks') {
        $data = earnix_maps_snapshot('stocks');
        if (empty($data['quoted_at'])) {
            $html = earnix_maps_get('https://bourseeye.com/stocks/list', 3500000, [
                'Accept'=>'text/html','User-Agent'=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36',
            ]);
            $dated = earnix_maps_bourseeye($html);
            if ($dated) $data = $dated;
        }
        if (!is_array($data)) return [];
        foreach ($data['rows'] ?? [] as $row) {
            if (!in_array($asset['key'], array_map('earnix_signal_key', [$row['symbol'], $row['name']]), true)) continue;
            $at = (int) ($data['quoted_at'] ?? 0);
            return [
                'price' => (float) ($row['table']['last'] ?? $row['price']), 'currency' => 'IRR', 'at' => $at,
                'fresh' => $at && wp_date('Y-m-d', $at) === wp_date('Y-m-d', $now) && $now - $at <= 8 * HOUR_IN_SECONDS,
                'source' => ($data['source'] ?? '') === 'bourseeye' ? ['بورس‌آی', 'https://bourseeye.com/stocks/list'] : ['تابلوی معاملات', $row['link']],
                'board' => $row['link'], 'research_label' => $row['symbol'],
                'volume' => (float) ($row['table']['volume'] ?? 0),
            ];
        }
        return [];
    }
    $spec = earnix_live_catalog()[$asset['key']];
    [, , , $currency, $provider] = $spec;
    $quote = earnix_symbol_cached_quote($asset['key'], $provider);
    if (!$quote || !empty($quote['stale'])) {
        [$cache, $fetch, $interval] = $provider === 'local'
            ? ['earnix_live_local','earnix_live_local_rows',120] : ['earnix_live_orders','earnix_live_order_rows',30];
        earnix_live_refresh_feed($cache, $fetch, $interval);
        $quote = earnix_symbol_cached_quote($asset['key'], $provider);
    }
    if (empty($quote['price']) || empty($quote['timestamp'])) return [];
    $result = [
        'price' => (float) $quote['price'], 'currency' => $currency, 'at' => (int) $quote['timestamp'],
        'fresh' => empty($quote['stale']), 'source' => earnix_symbol_quote_source($spec),
    ];
    if ($provider === 'kraken') {
        [$pair] = earnix_live_kraken_pairs()[$asset['key']];
        $result['source'][1] = 'https://api.kraken.com/0/public/Ticker?pair=' . $pair;
        if (($quote['bid'] ?? 0) > 0 && ($quote['ask'] ?? 0) >= $quote['bid']) {
            $result['bid'] = (float) $quote['bid'];
            $result['ask'] = (float) $quote['ask'];
            $result['spread_bps'] = round(10000 * ($quote['ask'] - $quote['bid']) / (($quote['ask'] + $quote['bid']) / 2), 2);
        }
    }
    return $result;
}

function earnix_signal_fx_pair(string $instrument): ?string {
    return ['EURUSD'=>'ZEURZUSD','GBPUSD'=>'ZGBPZUSD','USDJPY'=>'ZUSDZJPY','USDCHF'=>'USDCHF',
        'USDCAD'=>'ZUSDZCAD','AUDUSD'=>'AUDUSD','EURGBP'=>'EURGBP'][$instrument] ?? null;
}

function earnix_signal_kraken(string $resource, string $symbol, array $query): array {
    $url = add_query_arg(['pair'=>$symbol] + $query, 'https://api.kraken.com/0/public/' . $resource);
    $response = wp_safe_remote_get($url, ['timeout'=>5,'redirection'=>0,'limit_response_size'=>600000]);
    $body = is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200
        ? [] : json_decode(wp_remote_retrieve_body($response), true);
    return empty($body['error']) && is_array($body['result'] ?? null) ? $body['result'] : [];
}

function earnix_signal_history(array $asset, string $market, array &$quote): array {
    if ($market === 'forex') {
        $cache = 'earnix_signal_fx_history_' . $asset['key'];
        $stored = get_transient($cache);
        if (is_array($stored)) return $stored;
        $data = earnix_signal_kraken('OHLC', $asset['key'], ['interval'=>1440]);
        $pair = earnix_signal_fx_pair($asset['key']);
        $points = array_slice(array_column(earnix_symbol_kraken_candles(['result'=>$data], [
            'pair'=>$asset['key'], 'result_key'=>$pair,
        ]), 4, 0), -20, null, true);
        set_transient($cache, $points, $points ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS);
        return $points;
    }
    if ($market === 'stocks') {
        $board = $quote['board'];
        $id = '';
        if (preg_match('~^https://www\.tsetmc\.com/InstInfo/(\d{1,20})/?$~i', $board, $match)) {
            $id = $match[1];
        } elseif (preg_match('~^https://bourseeye\.com/stocks/(\d{1,12})/~D', $board, $match)) {
            $id = earnix_maps_stock_board_id($match[1], $quote['research_label'], $board);
        }
        $url = $id !== '' ? "https://cdn.tsetmc.com/api/ClosingPrice/GetClosingPriceDailyList/$id/60" : '';
        $body = $url !== '' ? earnix_maps_get($url, 300000) : '';
        $rows = json_decode($body, true)['closingPriceDaily'] ?? [];
        $points = [];
        foreach (array_slice($rows, 0, 100) as $row) {
            $date = DateTimeImmutable::createFromFormat('!Ymd', (string) ($row['dEven'] ?? ''));
            if ($date && $date->format('Ymd') === (string) $row['dEven'] && $date->format('Y-m-d') < wp_date('Y-m-d')
                && ($row['pClosing'] ?? 0) > 0) $points[$date->format('Y-m-d')] = (float) $row['pClosing'];
        }
        if (count($points) < 20) {
            $url = 'https://tindex.app/stocks/' . rawurlencode($quote['research_label']) . '/history/';
            $points = earnix_signal_stock_history_table($url);
        }
        ksort($points);
        if ($points) $quote['history_source'] = $url;
        return array_slice($points, -20, null, true);
    }
    $history = earnix_symbol_history_snapshot($asset['key']);
    if (empty($history['points']) || !empty($history['stale'])) {
        $history = earnix_symbol_refresh_history($asset['key']);
    }
    return empty($history['stale']) ? array_slice(array_column($history['points'] ?? [], 1, 0), -20, null, true) : [];
}

function earnix_signal_stock_history_table(string $url): array {
    $cache = 'earnix_signal_stock_history_' . md5($url);
    $stored = get_transient($cache);
    if (is_array($stored)) return $stored;
    $months = array_flip(explode(' ', 'فروردین اردیبهشت خرداد تیر مرداد شهریور مهر آبان آذر دی بهمن اسفند'));
    $digits = array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), range(0, 9));
    $points = [];
    foreach ([$url, $url . '?page=2'] as $page) {
        $html = earnix_maps_get($page, 550000, ['Accept'=>'text/html']);
        if (!preg_match('~<tbody[^>]*>(.*?)</tbody>~s', $html, $table)) break;
        preg_match_all('~<tr[^>]*>(.*?)</tr>~s', $table[1], $rows);
        foreach ($rows[1] as $row) {
            preg_match_all('~<td[^>]*>(.*?)</td>~s', $row, $cells);
            if (count($cells[1]) !== 6) continue;
            $date = strtr(trim(wp_strip_all_tags($cells[1][0])), $digits);
            $price = str_replace(['٬',','], '', strtr(trim(wp_strip_all_tags($cells[1][4])), $digits));
            if (!preg_match('/^(\d{1,2})\s+(\p{L}+)\s+(\d{4})$/u', $date, $match)
                || !isset($months[$match[2]]) || !ctype_digit($price) || (int) $price <= 0) continue;
            $day = Earnix_Goal_Calendar::to_gregorian(sprintf('%s/%02d/%02d', $match[3], 1 + $months[$match[2]], $match[1]));
            if ($day !== '' && $day < wp_date('Y-m-d')) $points[$day] = (float) $price;
        }
        if (count($points) >= 20) break;
    }
    set_transient($cache, $points, count($points) >= 20 ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS);
    return $points;
}

function earnix_signal_levels(array $history, float $price, string $market): ?array {
    $closes = array_values($history);
    if (count($closes) < 20 || (float) min($closes) <= 0 || !is_finite($price) || $price <= 0) return null;
    $deltas = [];
    for ($i = 1; $i < count($closes); $i++) {
        $deltas[] = abs($closes[$i] - $closes[$i - 1]);
        if ($deltas[$i - 1] / $closes[$i - 1] > 0.30) return null;
    }
    $range = array_sum($deltas) / count($deltas);
    if ($range <= 0 || abs($price - end($closes)) > 2.5 * $range) return null;
    $low = min(array_slice($closes, -10));
    $high = max($closes);
    $stop = min($low - 0.25 * $range, $price - 0.75 * $range);
    $precision = $market === 'stocks' || $price > 10000 ? 0 : ($price < 1 ? 8 : 4);
    $round = static fn(float $value) => round($value, $precision);
    $levels = [
        'entry_low' => $round($price - 0.18 * $range), 'entry_high' => $round($price + 0.08 * $range),
        'stop' => $round($stop), 'target' => $round($high),
    ];
    $risk = $levels['entry_high'] - $levels['stop'];
    $reward = $levels['target'] - $levels['entry_high'];
    if ($levels['stop'] <= 0 || $levels['stop'] >= $levels['entry_low'] || $risk <= 0 || $reward / $risk < 1.8) return null;
    return $levels + ['reward_risk' => round($reward / $risk, 2)];
}

function earnix_signal_research(array $asset, string $market, array $quote): array {
    if ($market === 'crypto' && $asset['region'] === 'global') {
        $direct = earnix_signal_crypto_research($asset, $quote);
        if (count($direct) >= 2) return $direct;
    }
    $groups = $asset['region'] === 'ir'
        ? [['codal.ir','tsetmc.com','sena.ir','tse.ir','ifb.ir','tgju.org'], ['tasnimnews.com','isna.ir','irna.ir','donya-e-eqtesad.com','ecoiran.com']]
        : [['kraken.com','sec.gov','ecb.europa.eu','federalreserve.gov','gold.org'], ['reuters.com','coindesk.com','cointelegraph.com','cnbc.com','kitco.com']];
    $title = $quote['research_label'] ?? match (true) {
        $market === 'forex' => $asset['symbol'],
        $asset['key'] === 'xau' => 'gold',
        $asset['region'] === 'ir' => $asset['label'],
        default => explode('/', $asset['symbol'])[0],
    };
    $opinion = $asset['region'] === 'ir' ? ['bourseiness.com'] : ['tradingview.com'];
    $hosts = array_merge($groups[0], $groups[1], $opinion);
    $query = '"' . preg_replace('/[^\p{L}\p{N}\s._\/-]/u', '', $title) . '" when:3d (' .
        implode(' OR ', array_map(static fn($domain) => "site:$domain", $hosts)) . ')';
    $url = add_query_arg(['q'=>$query, 'hl'=>$asset['region'] === 'ir' ? 'fa' : 'en-US', 'gl'=>$asset['region'] === 'ir' ? 'IR' : 'US',
        'ceid'=>$asset['region'] === 'ir' ? 'IR:fa' : 'US:en'], 'https://news.google.com/rss/search');
    $response = wp_safe_remote_get($url, ['timeout'=>5,'redirection'=>0,'limit_response_size'=>160000]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 || !function_exists('simplexml_load_string')) return [];
    $xml = @simplexml_load_string(wp_remote_retrieve_body($response), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    if (!$xml || !isset($xml->channel->item)) return [];
    $items = [];
    foreach ($xml->channel->item as $item) {
        $host = strtolower((string) wp_parse_url((string) $item->source['url'], PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);
        $link = (string) $item->link;
        $at = strtotime((string) $item->pubDate);
        if (!in_array($host, $hosts, true) || !str_starts_with($link, 'https://news.google.com/rss/articles/')
            || !$at || abs(time() - $at) > 3 * DAY_IN_SECONDS || isset($items[$host])) continue;
        $items[$host] = [
            'id' => count($items) + 1, 'publisher' => $host, 'title' => mb_substr(sanitize_text_field((string) $item->title), 0, 220),
            'url' => $link, 'at' => $at, 'primary' => in_array($host, $groups[0], true),
            'opinion' => in_array($host, $opinion, true),
        ];
        if (count($items) >= 6) break;
    }
    return array_values($items);
}

function earnix_signal_crypto_research(array $asset, array $quote): array {
    $ticker = explode('/', $asset['symbol'])[0];
    $names = ['BTC'=>'Bitcoin','ETH'=>'Ethereum','SOL'=>'Solana','XRP'=>'XRP','BNB'=>'BNB',
        'ADA'=>'Cardano','DOT'=>'Polkadot','DOGE'=>'Dogecoin','SUI'=>'Sui'];
    $name = $names[$ticker] ?? $ticker;
    $feeds = ['coindesk.com'=>'https://www.coindesk.com/arc/outboundfeeds/rss/', 'cointelegraph.com'=>'https://cointelegraph.com/rss'];
    $items = [];
    foreach ($feeds as $domain => $url) {
        $raw = get_transient('earnix_signal_news_' . md5($url));
        if ($raw === false) {
            $response = wp_safe_remote_get($url, ['timeout'=>4,'redirection'=>0,'limit_response_size'=>160000]);
            $raw = !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200 ? wp_remote_retrieve_body($response) : '';
            set_transient('earnix_signal_news_' . md5($url), $raw, $raw !== '' ? 15 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS);
        }
        if ($raw === '' || !function_exists('simplexml_load_string')) continue;
        $xml = @simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        foreach ($xml->channel->item ?? [] as $item) {
            $title = sanitize_text_field((string) $item->title);
            $at = strtotime((string) $item->pubDate);
            $link = (string) $item->link;
            if (!$at || abs(time() - $at) > 3 * DAY_IN_SECONDS
                || !preg_match('~^https://(?:www\.)?' . preg_quote($domain, '~') . '/~i', $link)
                || !preg_match('/\b(?:' . preg_quote($ticker, '/') . '|' . preg_quote($name, '/') . ')\b/i', $title)) continue;
            $items[] = ['id'=>count($items)+1, 'publisher'=>$domain, 'title'=>mb_substr($title, 0, 220),
                'url'=>$link, 'at'=>$at, 'primary'=>false, 'opinion'=>false];
            break;
        }
    }
    if ($items && $quote['fresh'] && preg_match('~^https://api\.kraken\.com/0/public/Ticker\?pair=[A-Z0-9]+$~D', $quote['source'][1] ?? '')) {
        $items[] = ['id'=>count($items)+1, 'publisher'=>'kraken.com', 'title'=>'مظنهٔ مستقیم ' . $asset['symbol'] . ' از بازار نقدی Kraken',
            'url'=>$quote['source'][1], 'at'=>$quote['at'], 'primary'=>true, 'opinion'=>false, 'kind'=>'market'];
    }
    return $items;
}
