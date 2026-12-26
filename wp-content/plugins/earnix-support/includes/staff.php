<?php
namespace Earnix\Support;

defined('ABSPATH') || exit;

final class Staff {
    public const PAGE = 'earnix-support';
    private const PAGE_SIZE = 6;

    public static function hooks(): void {
        add_action('wp_ajax_earnix_support_staff', [self::class, 'dispatch']);
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_menu', [self::class, 'limit_menu'], PHP_INT_MAX);
        add_action('admin_init', [self::class, 'limit_admin'], 5);
        add_action('admin_bar_menu', [self::class, 'limit_toolbar'], PHP_INT_MAX);
        add_filter('login_redirect', [self::class, 'login_redirect'], 10, 3);
    }

    public static function url(): string {
        return admin_url('admin.php?page=' . self::PAGE);
    }

    public static function menu(): void {
        if (!Identity::staff()) {
            return;
        }
        $cap = current_user_can('manage_options') ? 'manage_options' : Store::CAPABILITY;
        add_menu_page('پشتیبانی و تیکت‌ها', 'پشتیبانی و تیکت‌ها', $cap, self::PAGE,
            [self::class, 'view'], 'dashicons-sos', 60);
    }

    private static function restricted(): bool {
        return current_user_can(Store::CAPABILITY) && !current_user_can('manage_options');
    }

    public static function limit_menu(): void {
        global $menu;
        if (!self::restricted()) {
            return;
        }
        foreach ((array) $menu as $item) {
            if (isset($item[2]) && $item[2] !== self::PAGE) {
                remove_menu_page($item[2]);
            }
        }
    }

    public static function limit_admin(): void {
        global $pagenow;
        if (!self::restricted() || wp_doing_ajax()) {
            return;
        }
        if ($pagenow !== 'admin.php' || ($_GET['page'] ?? '') !== self::PAGE) {
            wp_safe_redirect(self::url());
            exit;
        }
    }

    public static function limit_toolbar(\WP_Admin_Bar $bar): void {
        if (!is_admin() || !self::restricted()) {
            return;
        }
        foreach ($bar->get_nodes() ?: [] as $node) {
            if (!in_array($node->id, ['top-secondary', 'my-account', 'user-actions', 'logout'], true)) {
                $bar->remove_node($node->id);
            }
        }
    }

    public static function login_redirect($redirect, $requested, $user) {
        return $user instanceof \WP_User && $user->has_cap(Store::CAPABILITY) && !$user->has_cap('manage_options')
            ? self::url() : $redirect;
    }

    public static function view(): void {
        if (!Identity::staff()) {
            wp_die('دسترسی به پشتیبانی مجاز نیست.', '', ['response' => 403]);
        }
        require __DIR__ . '/../views/admin.php';
    }

    public static function dispatch(): void {
        try {
            $data = Input::post();
            if (!Identity::staff() || !wp_verify_nonce(Input::text($data, 'nonce', 24), 'earnix_support_staff')) {
                throw new Problem('دسترسی به پنل پشتیبانی مجاز نیست.', 403);
            }

            $operation = Input::text($data, 'op', 25);
            $id = Input::id($data, 'ticket');
            $staff = get_current_user_id();
            $result = match ($operation) {
                'queue' => self::queue($data, $staff),
                'badge' => self::badge($staff),
                'presence' => self::presence($staff, !empty($data['online'])),
                'thread' => self::thread(self::public_ticket($id), $staff, Input::id($data, 'before')),
                'update' => self::update($id, $staff, $data),
                'reply' => self::reply($id, $staff, $data),
                'deleteTicket' => self::delete_ticket($id, Input::id($data, 'revision')),
                'saveTemplate' => self::save_template($data),
                'deleteTemplate' => self::delete_template(Input::id($data, 'template')),
                'file' => self::file($id, Input::id($data, 'message')),
                default => throw new Problem('درخواست پشتیبانی شناخته نشد.', 400),
            };
            wp_send_json_success($result);
        } catch (Problem $error) {
            wp_send_json_error(['message' => $error->getMessage()], $error->status);
        } catch (\Throwable $error) {
            wp_send_json_error(['message' => 'خواندن یا ذخیرهٔ داده‌های پشتیبانی ناموفق بود.'], 503);
        }
    }

    private static function public_ticket(int $id, bool $lock = false): array {
        $ticket = Store::ticket($id, $lock);
        if ($ticket['status'] === 'ai') {
            throw new Problem('تیکت پیدا نشد.', 404);
        }
        return $ticket;
    }

    private static function badge(int $staff): array {
        $tickets = Store::table('tickets');
        $messages = Store::table('messages');
        $reads = Store::table('reads');
        $row = Store::row("SELECT COUNT(DISTINCT t.id) unread FROM $tickets t
            INNER JOIN $messages m ON m.ticket_id=t.id AND m.internal=0 AND m.sender IN ('user','system')
            LEFT JOIN $reads r ON r.ticket_id=t.id AND r.user_id=%d
            WHERE t.status<>'ai' AND m.id>COALESCE(r.message_id,0)", [$staff]);
        $last = Store::row("SELECT MAX(id) latest FROM $messages WHERE sender='system' AND internal=0");
        return ['unread' => (int) $row['unread'], 'latest' => (int) $last['latest']];
    }

    private static function agents(): array {
        $users = get_users(['role__in' => ['administrator', Store::ROLE], 'fields' => ['ID', 'display_name'],
            'orderby' => 'display_name']);
        return array_map(static fn($user): array => ['id' => (int) $user->ID, 'name' => $user->display_name], $users);
    }

    private static function presence(int $id, bool $online): array {
        $table = Store::table('presence');
        Store::execute("INSERT INTO $table (user_id,online,seen_at) VALUES (%d,%d,%s)
            ON DUPLICATE KEY UPDATE online=VALUES(online),seen_at=VALUES(seen_at)", [$id, (int) $online, Store::now()]);
        return ['online' => $online];
    }

    private static function queue(array $data, int $staff): array {
        global $wpdb;
        $tickets = Store::table('tickets');
        $messages = Store::table('messages');
        $reads = Store::table('reads');
        $args = [];
        $where = ["t.status<>'ai'"];
        foreach (['status' => Store::STATUSES, 'priority' => Store::PRIORITIES, 'channel' => ['live' => 1, 'ticket' => 1]] as $key => $choices) {
            $value = Input::text($data, $key, 16);
            if (isset($choices[$value])) {
                $where[] = "t.$key=%s";
                $args[] = $value;
            }
        }
        $assignee = Input::text($data, 'assignee', 20);
        if ($assignee === 'unassigned' || ctype_digit($assignee)) {
            $where[] = 't.assignee=%d';
            $args[] = (int) $assignee;
        }
        $search = Input::text($data, 'search', 120);
        if ($search !== '') {
            $where[] = '(t.number LIKE %s OR t.subject LIKE %s OR t.guest_name LIKE %s OR t.mobile LIKE %s OR u.display_name LIKE %s)';
            $literal = '%' . $wpdb->esc_like($search) . '%';
            $phone = Identity::phone($search);
            array_push($args, $literal, $literal, $literal, $phone ? '%' . $phone . '%' : $literal, $literal);
        }
        $condition = implode(' AND ', $where);
        $page = max(1, min(10000, Input::id($data, 'page')));
        $total = (int) Store::row("SELECT COUNT(*) total FROM $tickets t LEFT JOIN {$wpdb->users} u ON u.ID=t.user_id WHERE $condition", $args)['total'];
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($page, $pages);
        $rows = Store::rows("SELECT t.*, (SELECT latest.created_at FROM $messages latest
                WHERE latest.ticket_id=t.id AND latest.internal=0 ORDER BY latest.id DESC LIMIT 1) last_message_at,
            EXISTS(SELECT 1 FROM $messages m
                LEFT JOIN $reads r ON r.ticket_id=m.ticket_id AND r.user_id=%d
                WHERE m.ticket_id=t.id AND m.sender IN ('user','system') AND m.internal=0 AND m.id>COALESCE(r.message_id,0)) unread
            FROM $tickets t LEFT JOIN {$wpdb->users} u ON u.ID=t.user_id WHERE $condition
            ORDER BY t.updated_at DESC,t.id DESC LIMIT %d OFFSET %d",
            [$staff, ...$args, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE]);
        $counts = array_fill_keys(array_keys(Store::STATUSES), 0);
        foreach (Store::rows("SELECT t.status,COUNT(*) total FROM $tickets t LEFT JOIN {$wpdb->users} u ON u.ID=t.user_id
            WHERE $condition GROUP BY t.status", $args) as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }
        $average = Store::row("SELECT AVG(TIMESTAMPDIFF(SECOND,t.opened_at,t.first_reply_at)) seconds
            FROM $tickets t LEFT JOIN {$wpdb->users} u ON u.ID=t.user_id WHERE $condition AND t.first_reply_at IS NOT NULL", $args);
        return [
            'tickets' => array_map(static fn(array $ticket): array => Store::format($ticket, true)
                + ['unread' => (bool) $ticket['unread'],
                    'lastMessage' => $ticket['last_message_at'] ? str_replace(' ', 'T', $ticket['last_message_at']) . 'Z' : null], $rows),
            'counts' => $counts, 'average' => $average['seconds'] === null ? null : (int) round($average['seconds']),
            'page' => $page, 'pages' => $pages, 'total' => $total, 'badge' => self::badge($staff),
            'agents' => self::agents(), 'templates' => self::templates(),
        ];
    }

    private static function thread(array $ticket, int $staff, int $before = 0): array {
        $id = (int) $ticket['id'];
        $messages = Store::messages($id, true, 0, $before);
        if (!$before && $messages) {
            $reads = Store::table('reads');
            $last = end($messages);
            Store::transaction(static function () use ($reads, $id, $staff, $last): void {
                self::public_ticket($id, true);
                Store::execute("INSERT INTO $reads (ticket_id,user_id,message_id) VALUES (%d,%d,%d)
                    ON DUPLICATE KEY UPDATE message_id=GREATEST(message_id,VALUES(message_id))", [$id, $staff, $last['id']]);
            });
        }
        return ['ticket' => Store::format($ticket, true), 'messages' => $messages,
            'before' => count($messages) === 100 ? $messages[0]['id'] : null, 'badge' => self::badge($staff)];
    }

    private static function update(int $id, int $staff, array $data): array {
        $status = Input::text($data, 'status', 12);
        $priority = Input::text($data, 'priority', 8);
        $assign = Input::id($data, 'assignee');
        if (!isset(Store::STATUSES[$status], Store::PRIORITIES[$priority]) || ($assign && !Identity::staff($assign))) {
            throw new Problem('وضعیت، اولویت یا مسئول انتخاب‌شده معتبر نیست.', 422);
        }
        $status_changed = false;
        $ticket = Store::transaction(static function () use ($id, $status, $priority, $assign, $data, $staff, &$status_changed): array {
            $current = self::public_ticket($id, true);
            if ((int) $current['revision'] !== Input::id($data, 'revision')) {
                throw new Problem('گفتگو تغییر کرده است. اطلاعات تازه را بازبینی کنید.', 409);
            }
            $labels = [];
            if ($status !== $current['status']) {
                $labels[] = 'وضعیت ' . Store::STATUSES[$status];
                $status_changed = true;
            }
            if ($priority !== $current['priority']) {
                $labels[] = 'اولویت ' . Store::PRIORITIES[$priority];
            }
            if ($assign !== (int) $current['assignee']) {
                $agent = $assign ? get_user_by('id', $assign) : null;
                $labels[] = 'مسئول ' . ($agent ? $agent->display_name : 'تعیین‌نشده');
            }
            if ($labels) {
                Store::transition($current, $status, ['priority' => $priority, 'assignee' => $assign,
                    'updated_at' => Store::now(), 'revision' => (int) $current['revision'] + 1]);
                Store::message($id, 'system', implode(' · ', $labels), ['author' => $staff, 'internal' => true]);
            }
            return self::public_ticket($id);
        });
        if ($status_changed) do_action('earnix_support_notification', $ticket, 'status', (int) $ticket['revision']);
        return self::thread($ticket, $staff);
    }

    private static function delete_ticket(int $id, int $revision): array {
        Store::transaction(static function () use ($id, $revision): void {
            $ticket = self::public_ticket($id, true);
            if ((int) $ticket['revision'] !== $revision) {
                throw new Problem('تیکت تغییر کرده است. پیش از حذف، آن را دوباره بررسی کنید.', 409);
            }
            $tickets = Store::table('tickets');
            $messages = Store::table('messages');
            $reads = Store::table('reads');
            Store::execute("DELETE FROM $reads WHERE ticket_id=%d", [$id]);
            Store::execute("DELETE FROM $messages WHERE ticket_id=%d", [$id]);
            Store::execute("DELETE FROM $tickets WHERE id=%d", [$id]);
        });
        return ['deleted' => $id];
    }

    private static function reply(int $id, int $staff, array $data): array {
        $message = Input::text($data, 'message', 8000, true);
        $key = Input::key($data);
        $internal = !empty($data['internal']);
        $files = Input::files();
        if ($message === '' && !$files) {
            throw new Problem('متن پاسخ یا فایل پیوست را وارد کنید.', 422);
        }
        $reply_id = 0;
        $ticket = Store::transaction(static function () use ($id, $staff, $message, $files, $key, $internal, &$reply_id): array {
            $ticket = self::public_ticket($id, true);
            if (Store::request_exists($id, $key)) {
                return $ticket;
            }
            if (!$internal && $ticket['status'] === 'closed') {
                throw new Problem('پیش از پاسخ، تیکت را باز کنید.', 409);
            }
            $reply_id = Store::message($id, 'agent', $message, ['author' => $staff, 'key' => $key, 'internal' => $internal]);
            foreach ($files as $file) {
                Store::message($id, 'agent', '', ['author' => $staff, 'file' => $file, 'internal' => $internal]);
            }
            $changed = ['updated_at' => Store::now(), 'revision' => (int) $ticket['revision'] + 1];
            if ($internal) {
                Store::patch_ticket($id, $changed);
            } else {
                Store::transition($ticket, 'answered', $changed + ['assignee' => (int) $ticket['assignee'] ?: $staff,
                    'first_reply_at' => $ticket['first_reply_at'] ?: Store::now()]);
            }
            return self::public_ticket($id);
        });
        if (!$internal && $reply_id) do_action('earnix_support_notification', $ticket, 'reply', $reply_id);
        return self::thread($ticket, $staff);
    }

    private static function templates(): array {
        $table = Store::table('replies');
        return Store::rows("SELECT id,title,body FROM $table ORDER BY title,id LIMIT 200");
    }

    private static function save_template(array $data): array {
        $id = Input::id($data, 'template');
        $title = Input::text($data, 'title', 120);
        $body = Input::text($data, 'message', 8000, true);
        if (!$title || !$body) {
            throw new Problem('عنوان و متن پاسخ آماده را وارد کنید.', 422);
        }
        $table = Store::table('replies');
        if ($id) {
            Store::execute("UPDATE $table SET title=%s,body=%s WHERE id=%d", [$title, $body, $id]);
        } else {
            Store::execute("INSERT INTO $table (title,body) VALUES (%s,%s)", [$title, $body]);
        }
        return ['templates' => self::templates()];
    }

    private static function delete_template(int $id): array {
        $table = Store::table('replies');
        Store::execute("DELETE FROM $table WHERE id=%d", [$id]);
        return ['templates' => self::templates()];
    }

    private static function file(int $id, int $message): never {
        self::public_ticket($id);
        Input::download($id, $message, true);
        exit;
    }
}
