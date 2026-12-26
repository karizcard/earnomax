<?php
namespace Earnix\ClickTracker;

defined('ABSPATH') || exit;

final class Frontend {
    private const COOKIE = 'earnix_click_browser_session';
    private const LEGACY_COOKIE = 'earnix_click_session';
    private const TOKEN_MAX_AGE = 30 * DAY_IN_SECONDS;

    public static function hooks(): void {
        foreach (['wp_ajax_', 'wp_ajax_nopriv_'] as $prefix) {
            add_action($prefix . 'earnix_click_context', [self::class, 'context']);
            add_action($prefix . 'earnix_click_record', [self::class, 'record']);
        }
        add_action('wp_enqueue_scripts', [self::class, 'assets']);
        add_action('wp_footer', [self::class, 'dialog']);
        add_action('wp_logout', [self::class, 'clear_browser_session']);
    }

    public static function mode($value): string {
        return is_string($value) && in_array($value, ['optional', 'required', 'off'], true) ? $value : 'optional';
    }

    public static function assets(): void {
        if (!is_page(array_keys(Catalog::CATEGORIES)) || is_preview() || post_password_required()) {
            return;
        }
        $base = plugin_dir_url(EARNIX_CLICK_TRACKER_FILE);
        $directory = plugin_dir_path(EARNIX_CLICK_TRACKER_FILE);
        wp_enqueue_style('earnix-click-front', $base . 'assets/frontend.css', [], (string) filemtime($directory . 'assets/frontend.css'));
        wp_enqueue_script('earnix-click-front', $base . 'assets/frontend.js', [], (string) filemtime($directory . 'assets/frontend.js'), true);

        // The same configuration can be served to every visitor by a page cache.
        wp_add_inline_script('earnix-click-front', 'window.earnixClickConfig = ' . wp_json_encode([
            'ajax' => admin_url('admin-ajax.php', 'relative'),
            'category' => get_post_field('post_name', get_queried_object_id()),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
    }

    public static function dialog(): void {
        if (!wp_script_is('earnix-click-front', 'enqueued')) {
            return;
        }
        $privacy_page = get_page_by_path('privacy-policy', OBJECT, 'page');
        $privacy_url = $privacy_page && $privacy_page->post_status === 'publish'
            ? get_permalink($privacy_page) : get_privacy_policy_url();
        require __DIR__ . '/../views/guest.php';
    }

    public static function digits(string $value): string {
        $digits = preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY);
        return strtr($value, array_combine($digits, str_split('01234567890123456789')));
    }

    public static function mobile(string $value): string {
        $digits = preg_replace('/[\s\p{Cf}\p{Pd}]+/u', '', self::digits($value));
        $digits = preg_replace('/\A(?:\+98|0098|98)(?=9)/', '0', $digits ?? '');
        return preg_match('/\A09[0-9]{9}\z/', $digits) ? $digits : '';
    }

    private static function request(string $field, int $maximum): string {
        $value = $_POST[$field] ?? '';
        return is_string($value) && strlen($value) <= $maximum ? wp_unslash($value) : '';
    }

    private static function hash(string $value): string {
        return hash_hmac('sha256', $value, wp_salt('auth'));
    }

    private static function same_origin(): void {
        nocache_headers();
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $home = wp_parse_url(home_url('/'));
        $expected = $home['scheme'] . '://' . $home['host'] . (isset($home['port']) ? ':' . $home['port'] : '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site'
            || ($origin !== '' && strcasecmp($origin, $expected) !== 0)) {
            wp_send_json_error(['code' => 'origin'], 403);
        }
    }

    private static function signed_token(string $token): bool {
        if (!preg_match('/\A([0-9a-f]{32})\.([0-9]{10})\.([0-9a-f]{64})\z/', $token, $parts)) {
            return false;
        }
        return (int) $parts[2] > time() && hash_equals(self::hash('browser-token:' . $parts[1] . '.' . $parts[2]), $parts[3]);
    }

    private static function cookie_options(int $expires): array {
        return [
            'expires' => $expires,
            'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    private static function set_token(string $id): string {
        $payload = $id . '.' . (time() + self::TOKEN_MAX_AGE);
        $token = $payload . '.' . self::hash('browser-token:' . $payload);
        // The server reaps abandoned sessions even though browsers get a session-only cookie.
        setcookie(self::COOKIE, $token, self::cookie_options(0));
        return $token;
    }

    public static function clear_browser_session(): void {
        foreach ([self::COOKIE, self::LEGACY_COOKIE] as $cookie) {
            if (isset($_COOKIE[$cookie])) {
                setcookie($cookie, '', self::cookie_options(time() - HOUR_IN_SECONDS));
                unset($_COOKIE[$cookie]);
            }
        }
    }

    private static function token(): string {
        $cookie = $_COOKIE[self::COOKIE] ?? '';
        return is_string($cookie) && self::signed_token($cookie) ? $cookie : '';
    }

    private static function tab_scope(): string {
        $tab = self::request('tab', 32);
        return preg_match('/\A[0-9a-f]{32}\z/', $tab) ? $tab : '';
    }

    private static function session_key(string $token, string $tab): string {
        return self::hash('tab-session:' . substr($token, 0, 32) . ':' . $tab);
    }

    public static function context(): void {
        self::same_origin();
        if (is_user_logged_in()) {
            wp_send_json_success(['showForm' => false, 'nonce' => wp_create_nonce('earnix_click:member')]);
        }

        $tab = self::tab_scope();
        if (!$tab) {
            wp_send_json_error(['code' => 'session'], 403);
        }
        if (isset($_COOKIE[self::LEGACY_COOKIE])) {
            setcookie(self::LEGACY_COOKIE, '', self::cookie_options(time() - HOUR_IN_SECONDS));
        }
        $token = self::token();
        if (!$token) {
            $token = self::set_token(bin2hex(random_bytes(16)));
        }
        $session = self::session_key($token, $tab);
        $mode = self::mode(get_option('earnix_click_mode'));
        wp_send_json_success([
            'showForm' => $mode !== 'off' && !Storage::remembered($session),
            'allowSkip' => $mode === 'optional',
            'nonce' => wp_create_nonce('earnix_click:' . $session),
        ]);
    }

    public static function record(): void {
        self::same_origin();
        $user = wp_get_current_user();
        $session = '';
        if (!$user->exists()) {
            $token = self::token();
            $tab = self::tab_scope();
            if (!$tab || !$token) {
                wp_send_json_error(['code' => 'session'], 403);
            }
            $session = self::session_key($token, $tab);
        }
        $nonce_action = 'earnix_click:' . ($user->exists() ? 'member' : $session);
        if (!wp_verify_nonce(self::request('nonce', 20), $nonce_action)) {
            wp_send_json_error(['code' => 'nonce'], 403);
        }

        $category = self::request('category', 32);
        $item_key = self::request('item', 120);
        $event_key = self::request('event', 32);
        if (!isset(Catalog::CATEGORIES[$category]) || !preg_match('/\A[a-z0-9][a-z0-9_-]*\z/', $item_key)
            || !preg_match('/\A[0-9a-f]{32}\z/', $event_key)) {
            wp_send_json_error(['code' => 'item'], 400);
        }

        $agent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 512);
        if ($agent === '' || preg_match('/bot\b|crawl|spider|slurp|preview|headless|wget|curl/i', $agent)) {
            wp_send_json_success(['recorded' => false]);
        }
        $address = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!Storage::allowed(self::hash('rate:' . $address), 60, 120)) {
            wp_send_json_error(['code' => 'rate'], 429);
        }

        $source = Catalog::source($category);
        $item = Catalog::item($category, $item_key);
        if (!$source || !$item) {
            wp_send_json_error(['code' => 'item'], 400);
        }

        $remember = null;
        $name = '';
        $mobile = '';
        $kind = 'anonymous';
        $actor = self::hash('anonymous:' . $session);
        if ($user->exists()) {
            $kind = 'member';
            $actor = self::hash('member:' . $user->ID);
            $name = trim($user->first_name . ' ' . $user->last_name) ?: $user->display_name;
        } else {
            $state = self::mode(get_option('earnix_click_mode'));
            $saved = Storage::remembered($session);
            $submitted = self::request('intent', 12) === 'submit';
            if ($saved || ($submitted && $state !== 'off')) {
                $kind = 'guest';
                $actor = self::hash('guest:' . $session);
                $name = $submitted && $state !== 'off'
                    ? sanitize_text_field(self::request('name', 480)) : $saved['person_name'];
                $mobile = $submitted && $state !== 'off'
                    ? self::mobile(self::request('mobile', 96)) : $saved['mobile'];
                if ($name === '' || mb_strlen($name) > 120 || $mobile === '') {
                    wp_send_json_error(['code' => 'form'], 422);
                }
                if ($submitted && $state !== 'off') {
                    $remember = ['expires' => gmdate('Y-m-d H:i:s', (int) substr($token, 33, 10))];
                }
            } elseif ($state === 'required') {
                wp_send_json_error(['code' => 'form'], 422);
            }
        }

        if (Storage::has_event($event_key, $actor) || !Storage::allowed(self::hash("repeat:$actor:$category:$item_key"), 5, 1)) {
            wp_send_json_success(['recorded' => false]);
        }

        $device = preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $agent)
            ? 'tablet' : (preg_match('/Mobile|iPhone|Android/i', $agent) ? 'mobile' : 'desktop');
        $recorded = Storage::record([
            'event_key' => $event_key,
            'occurred_utc' => gmdate('Y-m-d H:i:s'),
            'actor_type' => $kind,
            'actor_key' => $actor,
            'member_id' => $user->exists() ? $user->ID : null,
            'session_key' => $session ?: null,
            'person_name' => mb_substr(sanitize_text_field($name), 0, 120),
            'mobile' => $mobile,
            'category' => $category,
            'item_key' => $item_key,
            'item_name' => $item['name'],
            'destination' => $item['url'],
            'source_page' => $source,
            'device' => $device,
        ], $remember);
        if (!$recorded) {
            wp_send_json_error(['code' => 'storage'], 503);
        }
        wp_send_json_success(['recorded' => true]);
    }
}
