<?php
defined('ABSPATH') || exit;

final class Earnix_Crypto_Coverage {
    private const STATE = 'earnix_crypto_coverage_v1';
    private const LOCK = 'earnix_crypto_coverage_lock';
    private const EVENT = 'earnix_crypto_coverage_collect';
    private const PAGE_SIZE = 250;
    private const GROUP_SIZE = 2;
    private const RESPONSE_PAGES = 10;
    private const REFRESH = 6 * HOUR_IN_SECONDS;

    private static function key(string $generation, int $page): string {
        return self::STATE . '_' . $generation . '_' . $page;
    }

    private static function state(): array {
        $state = get_option(self::STATE, []);
        return is_array($state) ? $state : [];
    }

    private static function queue(int $when): void {
        if (!wp_next_scheduled(self::EVENT)) wp_schedule_single_event($when, self::EVENT);
    }

    private static function request_page(int $page): array {
        $url = 'https://api.coingecko.com/api/v3/coins/markets'
            . '?vs_currency=usd&order=market_cap_desc&per_page=' . self::PAGE_SIZE . '&page=' . $page . '&sparkline=false';
        $headers = ['Accept' => 'application/json'];
        if (defined('EARNIX_COINGECKO_DEMO_KEY') && EARNIX_COINGECKO_DEMO_KEY) {
            $headers['x-cg-demo-api-key'] = EARNIX_COINGECKO_DEMO_KEY;
        }
        $reply = wp_safe_remote_get($url, ['timeout' => 5, 'redirection' => 0, 'limit_response_size' => 750000, 'headers' => $headers]);
        if (wp_remote_retrieve_response_code($reply) !== 200) {
            $retry = wp_remote_retrieve_header($reply, 'retry-after');
            return ['wait' => max(60, min(900, (int) $retry))];
        }
        $raw = json_decode(wp_remote_retrieve_body($reply), true);
        if (!is_array($raw) || !array_is_list($raw)) return ['wait' => 60];
        $rows = [];
        foreach ($raw as $coin) {
            $id = $coin['id'] ?? null;
            $weight = earnix_maps_market_number($coin['market_cap'] ?? null);
            $change = earnix_maps_market_number($coin['price_change_percentage_24h'] ?? null);
            if (!is_string($id) || !preg_match('/\A[a-z0-9._-]{1,190}\z/', $id) || !$weight || $weight < 0 || $change === null) {
                continue;
            }
            $price = earnix_maps_market_number($coin['current_price'] ?? null);
            $time = is_string($coin['last_updated'] ?? null) ? strtotime($coin['last_updated']) : false;
            $rows[] = [
                'id' => $id,
                'symbol' => strtoupper(sanitize_text_field($coin['symbol'] ?? '')),
                'name' => sanitize_text_field($coin['name'] ?? ''),
                'weight' => $weight, 'change' => $change, 'price' => $price > 0 ? $price : null,
                'quoted_at' => $time && $time <= time() + MINUTE_IN_SECONDS ? $time : null,
                'link' => 'https://www.coingecko.com/en/coins/' . $id,
            ];
        }
        return ['rows' => $rows, 'done' => count($raw) < self::PAGE_SIZE];
    }

    public static function collect(): void {
        $now = time();
        $state = self::state();
        if (($state['retry_at'] ?? 0) > $now) {
            self::queue($state['retry_at']);
            return;
        }
        if (empty($state['scan']) && ($state['complete']['finished'] ?? 0) > $now - self::REFRESH) return;
        $lock = (int) get_option(self::LOCK, 0);
        if ($lock && $lock <= $now - 45) delete_option(self::LOCK);
        if (!add_option(self::LOCK, $now, '', false)) return;
        try {
            $state = self::state();
            if (($state['retry_at'] ?? 0) > $now
                || (empty($state['scan']) && ($state['complete']['finished'] ?? 0) > $now - self::REFRESH)) return;
            $scan = $state['scan'] ?? null;
            if (!$scan || $scan['started'] < $now - DAY_IN_SECONDS) {
                $scan = ['id' => bin2hex(random_bytes(6)), 'started' => $now, 'pages' => 0, 'latest' => 0];
            }
            $state['retry_at'] = $now + 10;
            for ($i = 0; $i < self::GROUP_SIZE; $i++) {
                $page = $scan['pages'] + 1;
                $result = self::request_page($page);
                if (isset($result['wait'])) {
                    $state['retry_at'] = time() + $result['wait'];
                    break;
                }
                $chunk = ['rows' => $result['rows']];
                $chunk_key = self::key($scan['id'], $page);
                if (!earnix_maps_cache_rows($chunk_key, $chunk) && !array_key_exists('rows', earnix_maps_cached_rows($chunk_key))) {
                    $state['retry_at'] = time() + 60;
                    break;
                }
                $scan['pages'] = $page;
                $scan['latest'] = time();
                if ($result['done']) {
                    $scan['finished'] = time();
                    $state['complete'] = $scan;
                    break;
                }
            }
            $state['scan'] = isset($scan['finished']) ? null : $scan;
            update_option(self::STATE, $state, false);
            if ($state['scan']) self::queue(max(time() + 5, $state['retry_at']));
        } finally {
            if ((int) get_option(self::LOCK, 0) === $now) delete_option(self::LOCK);
        }
    }

    public static function response(WP_REST_Request $request): array {
        self::collect();
        $state = self::state();
        $complete = $state['complete'] ?? null;
        if ($complete && $complete['finished'] < time() - 2 * DAY_IN_SECONDS) $complete = null;
        $view = $complete ?: ($state['scan'] ?? null);
        $generation = $view['id'] ?? '';
        $available = (int) ($view['pages'] ?? 0);
        $after = $request['generation'] === $generation ? min($available, (int) $request['after']) : 0;
        $end = min($available, $after + self::RESPONSE_PAGES);
        $rows = [];
        for ($page = $after + 1; $page <= $end; $page++) {
            $chunk = earnix_maps_cached_rows(self::key($generation, $page));
            foreach ($chunk['rows'] ?? [] as $row) $rows[$row['id']] = $row;
        }
        return [
            'generation' => $generation, 'cursor' => $end, 'available_pages' => $available,
            'complete' => (bool) $complete, 'updating' => !empty($state['scan']),
            'fetched' => $view['latest'] ?? null,
            'retry_after' => max(10, (int) ($state['retry_at'] ?? 0) - time()),
            'rows' => array_values($rows),
        ];
    }

    public static function register(): void {
        register_rest_route('earnix/v1', '/market-map/crypto/coverage', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static fn(): bool => is_user_logged_in(),
            'callback' => [self::class, 'response'],
            'args' => [
                'generation' => ['type' => 'string', 'default' => '', 'pattern' => '^(?:[a-f0-9]{12})?$'],
                'after' => ['type' => 'integer', 'default' => 0, 'minimum' => 0],
            ],
        ]);
    }
}

add_action('rest_api_init', [Earnix_Crypto_Coverage::class, 'register']);
add_action('earnix_crypto_coverage_collect', [Earnix_Crypto_Coverage::class, 'collect']);
