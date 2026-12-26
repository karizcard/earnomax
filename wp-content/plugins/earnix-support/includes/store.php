<?php
namespace Earnix\Support;

use RuntimeException;

defined('ABSPATH') || exit;

final class Store {
    private const VERSION = '2';
    public const ROLE = 'earnix_support_agent';
    public const CAPABILITY = 'earnix_support_manage';
    public const STATUSES = [
        'open' => 'باز', 'pending' => 'در انتظار', 'answered' => 'پاسخ داده‌شده', 'closed' => 'بسته‌شده',
    ];
    public const PRIORITIES = ['low' => 'کم', 'normal' => 'معمولی', 'high' => 'زیاد', 'urgent' => 'فوری'];

    public static function table(string $type): string {
        global $wpdb;
        return $wpdb->prefix . 'earnix_support_' . $type;
    }

    public static function now(): string {
        return gmdate('Y-m-d H:i:s');
    }

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $tables = [
            'tickets' => "
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                number varchar(21) DEFAULT NULL,
                owner_key char(64) NOT NULL,
                user_id bigint unsigned NOT NULL DEFAULT 0,
                draft_key char(64) DEFAULT NULL,
                ai_session char(32) NOT NULL,
                guest_name varchar(120) NOT NULL DEFAULT '',
                mobile varchar(11) NOT NULL DEFAULT '',
                topic_id bigint unsigned NOT NULL DEFAULT 0,
                active_topic_key char(64) DEFAULT NULL,
                subject varchar(180) NOT NULL DEFAULT '',
                summary text NOT NULL,
                handoff_reason varchar(32) NOT NULL DEFAULT '',
                status varchar(12) NOT NULL DEFAULT 'ai',
                channel varchar(8) NOT NULL DEFAULT '',
                priority varchar(8) NOT NULL DEFAULT 'normal',
                assignee bigint unsigned NOT NULL DEFAULT 0,
                failure_count tinyint unsigned NOT NULL DEFAULT 0,
                pending_ai char(32) DEFAULT NULL,
                pending_at datetime DEFAULT NULL,
                created_at datetime NOT NULL,
                opened_at datetime DEFAULT NULL,
                updated_at datetime NOT NULL,
                first_reply_at datetime DEFAULT NULL,
                revision bigint unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                UNIQUE KEY number (number),
                UNIQUE KEY draft_key (draft_key),
                UNIQUE KEY active_topic_key (active_topic_key),
                KEY owner_queue (owner_key,status,updated_at),
                KEY queue (status,updated_at,id),
                KEY assignee (assignee,status),
                KEY opened (opened_at,id)",
            'messages' => "
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                ticket_id bigint unsigned NOT NULL,
                request_key char(32) DEFAULT NULL,
                sender varchar(10) NOT NULL,
                author_id bigint unsigned NOT NULL DEFAULT 0,
                internal tinyint unsigned NOT NULL DEFAULT 0,
                unsuccessful tinyint unsigned NOT NULL DEFAULT 0,
                body text NOT NULL,
                sources text NOT NULL,
                file_name varchar(255) NOT NULL DEFAULT '',
                file_type varchar(50) NOT NULL DEFAULT '',
                file_blob mediumblob DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY request (ticket_id,request_key),
                KEY thread (ticket_id,internal,id),
                KEY unread (ticket_id,sender,internal,id)",
            'guest_sessions' => "
                token_hash char(64) NOT NULL,
                expires_at datetime NOT NULL,
                PRIMARY KEY  (token_hash),
                KEY expiry (expires_at)",
            'presence' => "
                user_id bigint unsigned NOT NULL,
                online tinyint unsigned NOT NULL DEFAULT 0,
                seen_at datetime NOT NULL,
                PRIMARY KEY  (user_id),
                KEY availability (online,seen_at)",
            'reads' => "
                ticket_id bigint unsigned NOT NULL,
                user_id bigint unsigned NOT NULL,
                message_id bigint unsigned NOT NULL,
                PRIMARY KEY  (ticket_id,user_id),
                KEY staff_reads (user_id,ticket_id)",
            'replies' => "
                id bigint unsigned NOT NULL AUTO_INCREMENT,
                title varchar(120) NOT NULL,
                body text NOT NULL,
                PRIMARY KEY  (id)",
        ];
        foreach ($tables as $type => $columns) {
            $table = self::table($type);
            dbDelta("CREATE TABLE $table ($columns
            ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';');
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
            if ($exists !== $table) {
                wp_die('ساخت جدول‌های پشتیبانی کامل نشد.', '', ['response' => 500]);
            }
        }
        $tickets = self::table('tickets');
        $topic_column = self::row("SHOW COLUMNS FROM $tickets WHERE Field='topic_id'");
        $topic_index = self::row("SHOW INDEX FROM $tickets WHERE Key_name='active_topic_key'");
        if (!$topic_column || !$topic_index || (int) $topic_index['Non_unique'] !== 0) {
            wp_die('ارتقای جدول تیکت‌های پشتیبانی کامل نشد.', '', ['response' => 500]);
        }
        add_role(self::ROLE, 'پشتیبان', ['read' => true, self::CAPABILITY => true]);
        get_role(self::ROLE)?->add_cap(self::CAPABILITY);
        update_option('earnix_support_schema', self::VERSION, false);
        if (!wp_next_scheduled('earnix_support_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'earnix_support_cleanup');
        }
    }

    public static function maybe_upgrade(): void {
        if (current_user_can('manage_options') && get_option('earnix_support_schema') !== self::VERSION) {
            self::install();
        }
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook('earnix_support_cleanup');
    }

    public static function cleanup(): void {
        $tickets = self::table('tickets');
        $messages = self::table('messages');
        $guests = self::table('guest_sessions');
        self::execute("DELETE FROM $guests WHERE expires_at <= UTC_TIMESTAMP()");
        $cutoff = gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS);
        self::execute("DELETE t,m FROM $tickets t LEFT JOIN $messages m ON m.ticket_id=t.id
            WHERE t.status='ai' AND t.updated_at < %s", [$cutoff]);
    }

    public static function execute(string $sql, array $args = []): int {
        global $wpdb;
        $result = $wpdb->query($args ? $wpdb->prepare($sql, $args) : $sql);
        if ($result === false) {
            throw new RuntimeException('Support database write failed.');
        }
        return (int) $result;
    }

    public static function rows(string $sql, array $args = []): array {
        global $wpdb;
        $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql, ARRAY_A);
        if ($wpdb->last_error !== '') {
            throw new RuntimeException('Support database read failed.');
        }
        return $rows ?: [];
    }

    public static function row(string $sql, array $args = []): ?array {
        return self::rows($sql, $args)[0] ?? null;
    }

    public static function transaction(callable $work): mixed {
        self::execute('START TRANSACTION');
        try {
            $result = $work();
            self::execute('COMMIT');
            return $result;
        } catch (\Throwable $error) {
            self::execute('ROLLBACK');
            throw $error;
        }
    }

    public static function draft(array $owner, array $history = []): array {
        $table = self::table('tickets');
        return self::transaction(static function () use ($table, $owner, $history): array {
            $now = self::now();
            self::execute("INSERT INTO $table (owner_key,user_id,draft_key,ai_session,summary,created_at,updated_at)
                VALUES (%s,%d,%s,%s,'',%s,%s) ON DUPLICATE KEY UPDATE id=id",
                [$owner['key'], $owner['user'], $owner['key'], bin2hex(random_bytes(16)), $now, $now]);
            $ticket = self::row("SELECT * FROM $table WHERE draft_key=%s FOR UPDATE", [$owner['key']]);
            if (!$ticket) {
                throw new RuntimeException('Missing draft after creation.');
            }
            $messages = self::table('messages');
            if ($history && !self::row("SELECT id FROM $messages WHERE ticket_id=%d LIMIT 1", [$ticket['id']])) {
                foreach ($history as $entry) {
                    self::message((int) $ticket['id'], $entry['sender'], $entry['text']);
                }
            }
            return $ticket;
        });
    }

    public static function ticket(int $id, bool $lock = false, string $owner = ''): array {
        $table = self::table('tickets');
        $condition = $owner !== '' ? ' AND owner_key=%s' : '';
        $args = $owner !== '' ? [$id, $owner] : [$id];
        $ticket = self::row("SELECT * FROM $table WHERE id=%d$condition" . ($lock ? ' FOR UPDATE' : ''), $args);
        if (!$ticket) {
            throw new Problem('گفتگو پیدا نشد.', 404);
        }
        return $ticket;
    }

    public static function patch_ticket(int $id, array $values): void {
        global $wpdb;
        if ($wpdb->update(self::table('tickets'), $values, ['id' => $id]) === false) {
            throw new RuntimeException('Ticket update failed.');
        }
    }

    // The caller holds the ticket row lock in a transaction.
    public static function transition(array $ticket, string $status, array $values): void {
        $id = (int) $ticket['id'];
        $topic = (int) ($values['topic_id'] ?? $ticket['topic_id']);
        $key = $topic && in_array($status, ['open', 'pending'], true)
            ? hash('sha256', $ticket['owner_key'] . ':' . $topic)
            : null;
        if ($key !== null && $key !== $ticket['active_topic_key']) {
            $table = self::table('tickets');
            // Claim the unique key before changing the ticket or notifying staff.
            $claimed = self::execute("UPDATE IGNORE $table SET active_topic_key=%s WHERE id=%d", [$key, $id]);
            if (!$claimed) {
                $existing = self::row("SELECT id,number FROM $table WHERE active_topic_key=%s FOR UPDATE", [$key]);
                if (!$existing) {
                    throw new RuntimeException('Active topic claim failed.');
                }
                throw new TopicConflict((int) $existing['id'], $existing['number']);
            }
        }
        self::patch_ticket($id, ['status' => $status, 'active_topic_key' => $key] + $values);
    }

    public static function message(int $ticket, string $sender, string $body, array $args = []): int {
        global $wpdb;
        $values = [
            'ticket_id' => $ticket,
            'sender' => $sender,
            'body' => $body,
            'author_id' => $args['author'] ?? 0,
            'request_key' => $args['key'] ?? null,
            'internal' => (int) ($args['internal'] ?? false),
            'unsuccessful' => (int) ($args['unsuccessful'] ?? false),
            'sources' => wp_json_encode($args['sources'] ?? []),
            'file_name' => $args['file']['name'] ?? '',
            'file_type' => $args['file']['type'] ?? '',
            'file_blob' => isset($args['file']['bytes']) ? base64_encode($args['file']['bytes']) : null,
            'created_at' => self::now(),
        ];
        if ($wpdb->insert(self::table('messages'), $values) !== 1) {
            throw new RuntimeException('Support message insert failed.');
        }
        return (int) $wpdb->insert_id;
    }

    public static function request_exists(int $ticket, string $key): bool {
        $table = self::table('messages');
        return (bool) self::row("SELECT id FROM $table WHERE ticket_id=%d AND request_key=%s", [$ticket, $key]);
    }

    public static function messages(int $ticket, bool $staff, int $after = 0, int $before = 0): array {
        $table = self::table('messages');
        $visibility = $staff ? '' : ' AND internal=0';
        $args = [$ticket, $after];
        $range = '';
        if ($before) {
            $range = ' AND id < %d';
            $args[] = $before;
        }
        $order = $after ? 'ASC' : 'DESC';
        $rows = self::rows("SELECT id,sender,author_id,internal,unsuccessful,body,sources,file_name,created_at
            FROM $table WHERE ticket_id=%d AND id>%d$visibility$range ORDER BY id $order LIMIT 100", $args);
        if (!$after) {
            $rows = array_reverse($rows);
        }
        return array_map(static function (array $row) use ($staff): array {
            $record = [
                'id' => (int) $row['id'], 'sender' => $row['sender'], 'body' => $row['body'],
                'sources' => json_decode($row['sources'], true) ?: [], 'file' => $row['file_name'],
                'created' => self::iso($row['created_at']),
                'unsuccessful' => (bool) $row['unsuccessful'],
            ];
            if ($staff) {
                $author = $row['author_id'] ? get_user_by('id', $row['author_id']) : false;
                $record['internal'] = (bool) $row['internal'];
                $record['author'] = $author ? $author->display_name : '';
            }
            return $record;
        }, $rows);
    }

    public static function format(array $ticket, bool $staff = false): array {
        $public = [
            'id' => (int) $ticket['id'], 'number' => $ticket['number'], 'subject' => $ticket['subject'],
            'topic' => Routing::topics()[(int) $ticket['topic_id']] ?? '',
            'status' => $ticket['status'], 'channel' => $ticket['channel'], 'updated' => self::iso($ticket['updated_at']),
            'created' => self::iso($ticket['opened_at']),
            'waitingForHandoff' => $ticket['status'] === 'ai' && $ticket['handoff_reason'] !== '',
        ];
        if (!$staff) {
            return $public;
        }
        $user = $ticket['user_id'] ? get_user_by('id', $ticket['user_id']) : null;
        $agent = $ticket['assignee'] ? get_user_by('id', $ticket['assignee']) : null;
        return $public + [
            'name' => $user ? $user->display_name : $ticket['guest_name'], 'mobile' => $ticket['mobile'],
            'member' => (bool) $ticket['user_id'], 'summary' => $ticket['summary'], 'reason' => $ticket['handoff_reason'],
            'priority' => $ticket['priority'], 'assignee' => (int) $ticket['assignee'],
            'assigneeName' => $agent ? $agent->display_name : '', 'firstReply' => self::iso($ticket['first_reply_at']),
            'revision' => (int) $ticket['revision'],
        ];
    }

    private static function iso(?string $date): ?string {
        return $date ? str_replace(' ', 'T', $date) . 'Z' : null;
    }
}

class Problem extends RuntimeException {
    public function __construct(string $message, public readonly int $status) {
        parent::__construct($message);
    }
}

final class TopicConflict extends Problem {
    public function __construct(public readonly int $ticket, string $number) {
        parent::__construct('تیکت ' . $number . ' در همین موضوع هنوز باز یا در انتظار پاسخ است.', 409);
    }
}
