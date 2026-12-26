<?php
/**
 * Plugin Name: Earnix Notifications
 * Description: Private in-site notifications and header inbox.
 */

defined('ABSPATH') || exit;

final class Earnix_Notifications {
    private const INSTALLED = 'earnix_notifications_installed';
    private const PAGE_SIZE = 12;

    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'earnix_notifications';
    }

    private static function install(): bool {
        global $wpdb;
        if (get_option(self::INSTALLED)) return true;
        $table = self::table();
        $result = $wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint unsigned NOT NULL,
            event_key char(64) NOT NULL,
            kind varchar(24) NOT NULL,
            title varchar(190) NOT NULL,
            body varchar(255) NOT NULL,
            url text NOT NULL,
            created_at datetime NOT NULL,
            is_read tinyint unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY recipient_event (user_id,event_key),
            KEY inbox (user_id,id),
            KEY unread (user_id,is_read,id)
        ) {$wpdb->get_charset_collate()}");
        if ($result === false) return false;
        update_option(self::INSTALLED, 1);
        return true;
    }

    public static function send(int $user, string $key, string $kind, string $title, string $body, string $url = ''): void {
        global $wpdb;
        if (!$user || $key === '' || !self::install()) return;
        $table = self::table();
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (user_id,event_key,kind,title,body,url,created_at)
             VALUES (%d,%s,%s,%s,%s,%s,%s) ON DUPLICATE KEY UPDATE id = id",
            $user,
            hash('sha256', $key),
            mb_substr(sanitize_key($kind), 0, 24),
            mb_substr(sanitize_text_field($title), 0, 190),
            mb_substr(sanitize_text_field($body), 0, 255),
            wp_validate_redirect(esc_url_raw($url, ['http', 'https']), ''),
            current_time('mysql', true)
        ));
    }

    public static function register(): void {
        $permissions = static fn(): bool => is_user_logged_in();
        $number = ['type' => 'integer', 'minimum' => 1];
        register_rest_route('earnix/v1', '/notifications', [
            'methods' => 'GET',
            'permission_callback' => $permissions,
            'callback' => [self::class, 'inbox'],
            'args' => ['before' => $number, 'summary' => ['type' => 'boolean']],
        ]);
        register_rest_route('earnix/v1', '/notifications/read', [
            'methods' => 'POST',
            'permission_callback' => $permissions,
            'callback' => [self::class, 'read'],
            'args' => ['id' => $number, 'through' => $number],
        ]);
    }

    private static function response(array $data): WP_REST_Response {
        return new WP_REST_Response($data, 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }

    private static function unread(int $user): int {
        global $wpdb;
        $table = self::table();
        return count($wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$table} WHERE user_id = %d AND is_read = 0 LIMIT 100",
            $user
        )));
    }

    public static function inbox(WP_REST_Request $request): WP_REST_Response {
        global $wpdb;
        if (!get_option(self::INSTALLED)) return self::response(['unread' => 0, 'items' => [], 'next' => null]);
        $user = get_current_user_id();
        $table = self::table();
        $unread = self::unread($user);
        if ($request['summary'] ?? false) return self::response(['unread' => $unread]);

        $before = (int) ($request['before'] ?? 0);
        $args = $before ? [$user, $before] : [$user];
        $cursor = $before ? ' AND id < %d' : '';
        $args[] = self::PAGE_SIZE + 1;
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT id,kind,title,body,url,created_at,is_read FROM {$table}
             WHERE user_id = %d{$cursor} ORDER BY id DESC LIMIT %d",
            $args
        ), ARRAY_A) ?: [];
        $has_next = count($items) > self::PAGE_SIZE;
        if ($has_next) array_pop($items);
        foreach ($items as &$item) {
            $item['id'] = (int) $item['id'];
            $item['is_read'] = (bool) $item['is_read'];
            $item['created_at'] = str_replace(' ', 'T', $item['created_at']) . 'Z';
        }
        unset($item);
        return self::response(['unread' => $unread, 'items' => $items, 'next' => $has_next ? end($items)['id'] : null]);
    }

    public static function read(WP_REST_Request $request): WP_REST_Response|WP_Error {
        global $wpdb;
        $id = (int) ($request['id'] ?? 0);
        $through = (int) ($request['through'] ?? 0);
        if (($id > 0) === ($through > 0)) {
            return new WP_Error('earnix_notification_selection', 'اعلان مورد نظر را مشخص کنید.', ['status' => 400]);
        }
        if (!get_option(self::INSTALLED)) return self::response(['unread' => 0]);
        $user = get_current_user_id();
        $table = self::table();
        $compare = $id ? '=' : '<=';
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET is_read = 1 WHERE user_id = %d AND is_read = 0 AND id {$compare} %d",
            $user,
            $id ?: $through
        ));
        if ($updated === false) return new WP_Error('earnix_notification_read', 'وضعیت اعلان ذخیره نشد.', ['status' => 503]);
        return self::response(['unread' => self::unread($user)]);
    }

    public static function delete_user(int $user): void {
        global $wpdb;
        if (get_option(self::INSTALLED)) $wpdb->delete(self::table(), ['user_id' => $user], ['%d']);
    }
}

add_action('rest_api_init', [Earnix_Notifications::class, 'register']);
add_action('deleted_user', [Earnix_Notifications::class, 'delete_user']);
add_action('earnix_notification', [Earnix_Notifications::class, 'send'], 10, 6);

require_once __DIR__ . '/earnix-notifications/events.php';
require_once __DIR__ . '/earnix-notifications/header.php';
