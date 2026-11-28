<?php
namespace Earnix\ClickTracker;

defined('ABSPATH') || exit;

final class Storage {
    private const VERSION = '1';
    private const OPTION = 'earnix_click_schema';

    public static function table(string $name): string {
        global $wpdb;
        return $wpdb->prefix . 'earnix_click_' . $name;
    }

    public static function events(): string {
        global $wpdb;
        return $wpdb->prefix . 'earnix_clicks';
    }

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $collation = $wpdb->get_charset_collate();
        $events = self::events();
        $sessions = self::table('sessions');
        $rate = self::table('rate');
        dbDelta("CREATE TABLE $events (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            event_key char(32) NOT NULL,
            occurred_utc datetime NOT NULL,
            actor_type varchar(16) NOT NULL,
            actor_key char(64) NOT NULL,
            member_id bigint unsigned DEFAULT NULL,
            session_key char(64) DEFAULT NULL,
            person_name varchar(120) NOT NULL DEFAULT '',
            mobile varchar(11) NOT NULL DEFAULT '',
            category varchar(32) NOT NULL,
            item_key varchar(120) NOT NULL,
            item_name varchar(255) NOT NULL,
            destination text NOT NULL,
            source_page text NOT NULL,
            device varchar(12) NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY event_key (event_key),
            KEY occurred (occurred_utc,id),
            KEY category_item (category,item_key,occurred_utc),
            KEY actor_type (actor_type,occurred_utc),
            KEY actor_timeline (actor_key,occurred_utc,id)
        ) ENGINE=InnoDB $collation;");
        dbDelta("CREATE TABLE $sessions (
            session_key char(64) NOT NULL,
            person_name varchar(120) NOT NULL,
            mobile varchar(11) NOT NULL,
            consent_utc datetime NOT NULL,
            expires_utc datetime NOT NULL,
            PRIMARY KEY  (session_key),
            KEY expires (expires_utc)
        ) ENGINE=InnoDB $collation;");
        dbDelta("CREATE TABLE $rate (
            gate_key char(64) NOT NULL,
            bucket_count int unsigned NOT NULL,
            expires_at bigint unsigned NOT NULL,
            PRIMARY KEY  (gate_key),
            KEY expires (expires_at)
        ) ENGINE=InnoDB $collation;");

        foreach ([$events, $sessions, $rate] as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                wp_die('ساخت جدول‌های افزونه کامل نشد. دسترسی دیتابیس را بررسی کنید.');
            }
        }
        add_option('earnix_click_mode', 'optional', '', false);
        update_option(self::OPTION, self::VERSION, false);
        if (!wp_next_scheduled('earnix_click_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'earnix_click_cleanup');
        }
    }

    public static function maybe_upgrade(): void {
        if (current_user_can('manage_options') && get_option(self::OPTION) !== self::VERSION) {
            self::install();
        }
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook('earnix_click_cleanup');
    }

    public static function cleanup(): void {
        global $wpdb;
        $sessions = self::table('sessions');
        $rate = self::table('rate');
        $wpdb->query("DELETE FROM $sessions WHERE expires_utc <= UTC_TIMESTAMP()");
        $wpdb->query($wpdb->prepare("DELETE FROM $rate WHERE expires_at <= %d", time()));
    }

    public static function allowed(string $key, int $seconds, int $maximum): bool {
        global $wpdb;
        $table = self::table('rate');
        $now = time();

        // InnoDB serializes changes to the same key, including from separate PHP processes.
        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO $table (gate_key, bucket_count, expires_at) VALUES (%s, 1, %d)
             ON DUPLICATE KEY UPDATE
                bucket_count = IF(expires_at <= %d, 1, IF(bucket_count < %d, bucket_count + 1, bucket_count)),
                expires_at = IF(expires_at <= %d, %d, expires_at)",
            $key, $now + $seconds, $now, $maximum, $now, $now + $seconds
        ));
        return $result === 1 || $result === 2;
    }

    public static function remembered(string $session): ?array {
        global $wpdb;
        if ($session === '') {
            return null;
        }
        $table = self::table('sessions');
        return $wpdb->get_row($wpdb->prepare(
            "SELECT person_name, mobile FROM $table WHERE session_key = %s AND expires_utc > UTC_TIMESTAMP()",
            $session
        ), ARRAY_A) ?: null;
    }

    public static function has_event(string $key, string $actor): bool {
        global $wpdb;
        $table = self::events();
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE event_key = %s AND actor_key = %s", $key, $actor
        ));
    }

    public static function record(array $event, ?array $remember): bool {
        global $wpdb;
        $table = self::table('sessions');
        $transaction = $remember !== null;
        if ($transaction && $wpdb->query('START TRANSACTION') === false) {
            return false;
        }
        try {
            if ($transaction) {
                $result = $wpdb->query($wpdb->prepare(
                    "INSERT INTO $table (session_key, person_name, mobile, consent_utc, expires_utc)
                     VALUES (%s, %s, %s, %s, %s)
                     ON DUPLICATE KEY UPDATE person_name = VALUES(person_name), mobile = VALUES(mobile),
                        consent_utc = VALUES(consent_utc), expires_utc = VALUES(expires_utc)",
                    $event['session_key'], $event['person_name'], $event['mobile'],
                    $event['occurred_utc'], $remember['expires']
                ));
                if ($result === false) {
                    return false;
                }
            }
            $saved = $wpdb->insert(self::events(), $event, [
                '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s',
                '%s', '%s', '%s', '%s', '%s', '%s',
            ]);
            if ($saved !== 1) {
                return false;
            }
            if ($transaction && $wpdb->query('COMMIT') === false) {
                return false;
            }
            $transaction = false;
            return true;
        } finally {
            if ($transaction) {
                $wpdb->query('ROLLBACK');
            }
        }
    }
}
