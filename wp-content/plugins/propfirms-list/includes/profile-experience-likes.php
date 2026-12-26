<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Experience_Likes {
    private const INSTALLED = 'earnix_pf_experience_likes_installed';

    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'earnix_experience_likes';
    }

    private static function install(): bool {
        global $wpdb;
        if (get_option(self::INSTALLED)) return true;
        $table = self::table();
        $created = $wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
            comment_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (comment_id,user_id),
            KEY user_id (user_id)
        ) {$wpdb->get_charset_collate()};");
        if ($created === false) return false;
        update_option(self::INSTALLED, 1);
        return true;
    }

    public static function set(int $comment_id, int $user_id, bool $liked): bool {
        global $wpdb;
        if (!$liked && !get_option(self::INSTALLED)) return true;
        if (!self::install()) return false;
        $table = self::table();
        $changed = $liked ? $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (comment_id, user_id) VALUES (%d, %d) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)",
            $comment_id,
            $user_id
        )) : $wpdb->delete($table, ['comment_id' => $comment_id, 'user_id' => $user_id], ['%d', '%d']);
        if ($changed > 0) wp_cache_set_comments_last_changed();
        return $changed !== false;
    }

    public static function order_helpful(array $clauses, WP_Comment_Query $query): array {
        $order = $query->query_vars['orderby'] ?? [];
        if (!is_array($order) || !isset($order['earnix_helpful']) || !get_option(self::INSTALLED)) return $clauses;

        global $wpdb;
        $likes = self::table();
        $clauses['orderby'] = "(SELECT COUNT(*) FROM {$likes} WHERE comment_id = {$wpdb->comments}.comment_ID) DESC, " . $clauses['orderby'];
        return $clauses;
    }

    public static function for_comments(array $ids, int $viewer): array {
        global $wpdb;
        if (!$ids || !get_option(self::INSTALLED)) return [];
        $table = self::table();
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return $wpdb->get_results($wpdb->prepare(
            "SELECT comment_id, COUNT(*) AS total, MAX(user_id = %d) AS liked
             FROM {$table} WHERE comment_id IN ({$placeholders}) GROUP BY comment_id",
            $viewer,
            ...$ids
        ), OBJECT_K) ?: [];
    }

    public static function remove_comment(int $comment_id): void {
        global $wpdb;
        if (get_option(self::INSTALLED)) $wpdb->delete(self::table(), ['comment_id' => $comment_id], ['%d']);
    }

    public static function remove_user(int $user_id): void {
        global $wpdb;
        if (get_option(self::INSTALLED) && $wpdb->delete(self::table(), ['user_id' => $user_id], ['%d']) > 0) {
            wp_cache_set_comments_last_changed();
        }
    }
}

add_action('deleted_comment', [Earnix_PF_Experience_Likes::class, 'remove_comment']);
add_action('deleted_user', [Earnix_PF_Experience_Likes::class, 'remove_user']);
add_filter('comments_clauses', [Earnix_PF_Experience_Likes::class, 'order_helpful'], 10, 2);
