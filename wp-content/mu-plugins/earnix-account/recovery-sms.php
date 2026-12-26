<?php
defined('ABSPATH') || exit;

final class Earnix_Recovery_SMS {
    public const TTL = 120;
    private const WINDOW = 900;
    private const META = '_earnix_verified_recovery_phone';
    private const TIMER_COOKIE = 'earnix_recovery_timer';

    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'earnix_sms_limits';
    }

    public static function install(): void {
        if (get_option('earnix_sms_schema') !== '1') {
            global $wpdb;
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $table = self::table();
            dbDelta("CREATE TABLE $table (
                bucket char(64) NOT NULL,
                expires bigint unsigned NOT NULL,
                attempts smallint unsigned NOT NULL DEFAULT 0,
                digest char(64) NOT NULL DEFAULT '',
                PRIMARY KEY  (bucket),
                KEY expires (expires)
            ) " . $wpdb->get_charset_collate() . ';');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
                update_option('earnix_sms_schema', '1', false);
            }
        }
        if (!wp_next_scheduled('earnix_cleanup_sms_limits')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'earnix_cleanup_sms_limits');
        }
    }

    public static function cleanup(): void {
        global $wpdb;
        $table = self::table();
        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE expires <= %d", time()));
    }

    private static function hash(string $value): string {
        return hash_hmac('sha256', $value, wp_salt('auth'));
    }

    private static function ip(): string {
        // Use the peer address; accept forwarded IPs only if the web server normalizes trusted proxies.
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) ? bin2hex(inet_pton($ip)) : 'unknown';
    }

    private static function take(string $name, int $max, int $window): bool {
        global $wpdb;
        $table = self::table();
        $key = self::hash($name);
        $now = time();
        // One database statement updates the counter and expiry together.
        $used = $wpdb->query($wpdb->prepare(
            "UPDATE $table
                SET attempts = IF(expires <= %d, 1, attempts + 1), expires = IF(expires <= %d, %d, expires)
                WHERE bucket = %s AND (expires <= %d OR attempts < %d)",
            $now, $now, $now + $window, $key, $now, $max
        ));
        if ($used === 1) {
            return true;
        }
        if ($used === false) {
            return false;
        }
        return $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $table (bucket, expires, attempts) VALUES (%s, %d, 1)",
            $key, $now + $window
        )) === 1;
    }

    private static function config(string $name): string {
        $value = defined($name) ? constant($name) : getenv($name);
        return is_string($value) ? trim($value) : '';
    }

    public static function configured(): bool {
        return self::config('EARNIX_KAVENEGAR_API_KEY') !== '' && self::config('EARNIX_KAVENEGAR_TEMPLATE') !== '';
    }

    private static function send(string $phone, string $code): bool {
        $key = self::config('EARNIX_KAVENEGAR_API_KEY');
        $template = self::config('EARNIX_KAVENEGAR_TEMPLATE');
        $response = wp_remote_post('https://api.kavenegar.com/v1/' . rawurlencode($key) . '/verify/lookup.json/', [
            'timeout' => 6,
            'redirection' => 0,
            'body' => ['receptor' => $phone, 'token' => $code, 'template' => $template, 'type' => 'sms'],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        return (int) ($data['return']['status'] ?? 0) === 200;
    }

    public static function digits(string $text): string {
        return strtr(trim($text), [
            '۰'=>'0', '۱'=>'1', '۲'=>'2', '۳'=>'3', '۴'=>'4', '۵'=>'5', '۶'=>'6', '۷'=>'7', '۸'=>'8', '۹'=>'9',
            '٠'=>'0', '١'=>'1', '٢'=>'2', '٣'=>'3', '٤'=>'4', '٥'=>'5', '٦'=>'6', '٧'=>'7', '٨'=>'8', '٩'=>'9',
        ]);
    }

    public static function normalize_phone(string $value): string {
        $phone = preg_replace('/[\s-]+/', '', self::digits($value));
        $phone = preg_replace('/\A(?:\+98|0098|98)(?=9)/', '0', $phone);
        return preg_match('/\A09[0-9]{9}\z/', $phone) ? $phone : '';
    }

    public static function phone(int $user_id): string {
        return self::normalize_phone((string) get_user_meta($user_id, self::META, true));
    }

    public static function masked_phone(int $user_id): string {
        $phone = self::phone($user_id);
        return $phone === '' ? '' : '•••••••' . substr($phone, -4);
    }

    private static function bucket(WP_User $user, string $purpose): string {
        return self::hash('challenge:' . $purpose . ':' . $user->ID);
    }

    private static function digest(WP_User $user, string $purpose, string $phone, string $code, int $expires): string {
        return self::hash(join(':', [$purpose, $user->ID, $user->user_pass, $phone, $code, $expires]));
    }

    public static function request(?WP_User $user, string $purpose, string $phone): string {
        if (!self::configured()) {
            return 'unavailable';
        }
        if (!self::take('send:ip:' . self::ip(), 12, self::WINDOW)) {
            return 'limited';
        }
        if (!$user || $phone === '') {
            return 'unavailable';
        }
        if (!self::take('cooldown:' . $purpose . ':' . $user->ID, 1, self::TTL)
            || !self::take('send:user:' . $user->ID, 3, self::WINDOW)
            || !self::take('send:phone:' . $phone, 5, self::WINDOW)) {
            return 'limited';
        }

        global $wpdb;
        $table = self::table();
        $key = self::bucket($user, $purpose);
        $code = sprintf('%06d', random_int(0, 999999));
        $expires = time() + self::TTL;
        $digest = self::digest($user, $purpose, $phone, $code, $expires);
        if (!$wpdb->replace($table, ['bucket' => $key, 'expires' => $expires, 'attempts' => 0, 'digest' => $digest], ['%s', '%d', '%d', '%s'])) {
            return 'unavailable';
        }
        if (!self::send($phone, $code)) {
            $wpdb->delete($table, ['bucket' => $key, 'digest' => $digest]);
            return 'unavailable';
        }
        return 'sent';
    }

    public static function redeem(?WP_User $user, string $purpose, string $phone, string $code): bool {
        $code = self::digits($code);
        if (!self::take('verify:ip:' . self::ip(), 30, self::WINDOW) || !$user || $phone === ''
            || !self::take('verify:user:' . $user->ID, 10, self::WINDOW)
            || !preg_match('/\A[0-9]{6}\z/', $code)) {
            return false;
        }
        global $wpdb;
        $table = self::table();
        $key = self::bucket($user, $purpose);
        $row = $wpdb->get_row($wpdb->prepare("SELECT expires, digest FROM $table WHERE bucket = %s", $key));
        if (!$row) {
            return false;
        }
        $used = $wpdb->query($wpdb->prepare(
            "UPDATE $table SET attempts = attempts + 1 WHERE bucket = %s AND digest = %s AND expires > %d AND attempts < 5",
            $key, $row->digest, time()
        ));
        if ($used !== 1 || !hash_equals($row->digest, self::digest($user, $purpose, $phone, $code, (int) $row->expires))) {
            return false;
        }
        return $wpdb->query($wpdb->prepare(
            "DELETE FROM $table WHERE bucket = %s AND digest = %s AND expires > %d",
            $key, $row->digest, time()
        )) === 1;
    }

    public static function timer(): int {
        $cookie = $_COOKIE[self::TIMER_COOKIE] ?? '';
        if (!is_string($cookie) || !preg_match('/\A([0-9]+)\.([a-f0-9]{64})\z/', $cookie, $parts)
            || !hash_equals(self::hash('timer:' . $parts[1]), $parts[2])) {
            return 0;
        }
        return max(0, min(self::TTL, (int) $parts[1] - time()));
    }

    public static function start_timer(int $start): void {
        $expiry = $start + self::TTL;
        $cookie = $expiry . '.' . self::hash('timer:' . $expiry);
        setcookie(self::TIMER_COOKIE, $cookie, [
            'expires' => $expiry, 'path' => wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/',
            'httponly' => true, 'secure' => is_ssl(), 'samesite' => 'Lax',
        ]);
        $_COOKIE[self::TIMER_COOKIE] = $cookie;
    }

    public static function save_phone(): void {
        check_admin_referer('earnix_recovery_phone', 'earnix_phone_nonce');
        $user = wp_get_current_user();
        if (!$user->exists() || Earnix_Local_OTP::is_test_user($user->ID)) {
            self::settings_redirect('error');
        }
        $current = $_POST['recovery_current'] ?? '';
        if (!self::take('phone:reauth:user:' . $user->ID, 10, self::WINDOW)
            || !is_string($current) || strlen($current) > 4096 || $current === ''
            || !wp_check_password(wp_unslash($current), $user->user_pass, $user->ID)) {
            self::settings_redirect('current');
        }
        $raw = $_POST['recovery_phone'] ?? '';
        $phone = is_string($raw) ? self::normalize_phone(wp_unslash($raw)) : '';
        if ($phone === '') {
            self::settings_redirect('phone');
        }
        $action = $_POST['earnix_recovery_phone'] ?? '';
        if ($action === 'request') {
            self::settings_redirect(self::request($user, 'enroll', $phone));
        }
        $code = $_POST['recovery_phone_code'] ?? '';
        if ($action !== 'verify' || !is_string($code) || !self::redeem($user, 'enroll', $phone, wp_unslash($code))) {
            self::settings_redirect('code');
        }
        if (self::phone($user->ID) !== $phone && !update_user_meta($user->ID, self::META, $phone)) {
            self::settings_redirect('error');
        }
        global $wpdb;
        $wpdb->delete(self::table(), ['bucket' => self::bucket($user, 'reset')]);
        self::settings_redirect('saved');
    }

    private static function settings_redirect(string $result): void {
        wp_safe_redirect(add_query_arg('recovery_phone_status', $result, Earnix_Account_Settings::url('security')) . '#earnix-recovery-phone', 303);
        exit;
    }
}

add_action('init', [Earnix_Recovery_SMS::class, 'install']);
add_action('earnix_cleanup_sms_limits', [Earnix_Recovery_SMS::class, 'cleanup']);
