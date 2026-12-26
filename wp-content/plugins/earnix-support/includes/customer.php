<?php
namespace Earnix\Support;

defined('ABSPATH') || exit;

final class Customer {
    public static function hooks(): void {
        add_action('wp_ajax_earnix_support_customer', [self::class, 'dispatch']);
        add_action('wp_ajax_nopriv_earnix_support_customer', [self::class, 'dispatch']);
        add_filter('rest_request_before_callbacks', [self::class, 'require_chat_login'], 10, 3);
    }

    public static function require_chat_login($response, array $handler, \WP_REST_Request $request) {
        if (!is_user_logged_in() && in_array($request->get_route(), ['/earnix/v1/support-chat', '/earnix/v1/chat-knowledge'], true)) {
            return new \WP_Error('earnix_support_login_required', Identity::LOGIN_REQUIRED, ['status' => 401]);
        }
        return $response;
    }

    public static function dispatch(): void {
        try {
            $data = Input::post();
            $op = Input::text($data, 'op', 25);
            if (!is_user_logged_in() && !in_array($op, ['boot', 'list', 'thread', 'file'], true)) {
                throw new Problem(Identity::LOGIN_REQUIRED, 401);
            }
            $owner = Identity::owner();
            if ($op === 'boot') {
                Identity::limit('boot:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 100);
                wp_send_json_success(self::boot($owner));
            }

            if (!$owner) {
                throw new Problem(Identity::LOGIN_REQUIRED, 401);
            }
            Identity::verify($owner, Input::text($data, 'nonce', 24));
            $ticket = Input::id($data, 'ticket');
            $result = match ($op) {
                'list' => self::listing($owner, Input::id($data, 'page')),
                'thread' => self::details(self::owned_ticket($ticket, $owner), Input::id($data, 'before')),
                'send' => self::send($data, $owner),
                'handoff' => self::handoff($data, $owner),
                'feedback' => self::feedback($data, $owner),
                'file' => self::file($ticket, $owner, Input::id($data, 'message')),
                default => throw new Problem('درخواست گفتگو شناخته نشد.', 400),
            };
            wp_send_json_success($result);
        } catch (TopicConflict $error) {
            wp_send_json_error(['message' => $error->getMessage(), 'existingTicket' => $error->ticket], $error->status);
        } catch (Problem $error) {
            wp_send_json_error(['message' => $error->getMessage()], $error->status);
        } catch (\Throwable $error) {
            wp_send_json_error(['message' => 'سرویس پشتیبانی موقتاً در دسترس نیست.'], 503);
        }
    }

    private static function boot(?array $owner): array {
        if (!$owner) {
            return ['member' => false, 'history' => false, 'active' => null];
        }
        $table = Store::table('tickets');
        $status = $owner['user'] ? "status<>'closed'" : "status<>'ai'";
        $ticket = Store::row("SELECT * FROM $table WHERE owner_key=%s AND $status
            ORDER BY updated_at DESC,id DESC LIMIT 1", [$owner['key']]);
        $avatar_url = $owner['user'] && class_exists(\Earnix_Account_Avatar::class, false)
            ? esc_url_raw(\Earnix_Account_Avatar::photo_url($owner['user'])) : '';
        return ['nonce' => Identity::nonce($owner), 'member' => (bool) $owner['user'],
            'history' => (bool) $owner['user'] || $ticket !== null,
            'avatarUrl' => $avatar_url,
            'active' => $ticket ? self::details($ticket) : null];
    }

    private static function owned_ticket(int $id, array $owner): array {
        $ticket = Store::ticket($id, false, $owner['key']);
        if (!$owner['user'] && $ticket['status'] === 'ai') {
            throw new Problem('گفتگو پیدا نشد.', 404);
        }
        return $ticket;
    }

    private static function listing(array $owner, int $page): array {
        $table = Store::table('tickets');
        $page = max(1, min(10000, $page));
        $rows = Store::rows("SELECT * FROM $table WHERE owner_key=%s AND status<>'ai'
            ORDER BY updated_at DESC,id DESC LIMIT 21 OFFSET %d", [$owner['key'], 20 * ($page - 1)]);
        return ['tickets' => array_map([Store::class, 'format'], array_slice($rows, 0, 20)),
            'page' => $page, 'more' => count($rows) > 20];
    }

    private static function history(array $data): array {
        if (!is_array($data['history'] ?? null)) {
            return [];
        }
        $history = [];
        foreach (array_slice($data['history'], -100) as $entry) {
            if (is_array($entry)) {
                $text = Input::text($entry, 'text', 2000, true);
                if ($text !== '') {
                    $history[] = ['sender' => ($entry['visitor'] ?? false) === true ? 'user' : 'ai', 'text' => $text];
                }
            }
        }
        return $history;
    }

    private static function current(array $data, array $owner): array {
        $id = Input::id($data, 'ticket');
        return $id ? Store::ticket($id, false, $owner['key']) : Store::draft($owner, self::history($data));
    }

    private static function details(array $ticket, int $before = 0): array {
        $messages = Store::messages((int) $ticket['id'], false, 0, $before);
        return ['ticket' => Store::format($ticket), 'messages' => $messages,
            'before' => count($messages) === 100 ? $messages[0]['id'] : null,
            'revision' => (int) $ticket['revision']];
    }

    private static function send(array $data, array $owner): array {
        Identity::limit('send:' . $owner['key'], 25);
        $message = Input::text($data, 'message', 4000, true);
        $files = Input::files();
        if (!$message && !$files) {
            throw new Problem('پیام یا فایل پیوست را وارد کنید.', 422);
        }
        $key = Input::key($data);
        $id = (int) self::current($data, $owner)['id'];

        $start = Store::transaction(static function () use ($id, $owner, $message, $files, $key): array {
            $ticket = Store::ticket($id, true, $owner['key']);
            if (Store::request_exists($id, $key)) {
                return ['ticket' => $ticket];
            }
            if ($ticket['status'] === 'closed') {
                throw new Problem('این گفتگو بسته شده است. یک گفتگوی تازه شروع کنید.', 409);
            }
            if ($ticket['status'] === 'ai' && $ticket['handoff_reason'] !== '') {
                throw new Problem('برای ادامه، فرم انتقال به پشتیبان را کامل کنید.', 409);
            }
            $reason = $ticket['status'] === 'ai' ? Routing::reason($message) : '';
            $pending_at = $ticket['pending_at'] ? strtotime($ticket['pending_at'] . ' UTC') : false;
            if (!$reason && $ticket['status'] === 'ai' && $ticket['pending_ai'] && $pending_at && time() - $pending_at < 65) {
                throw new Problem('پاسخ پیام قبلی در حال دریافت است.', 409);
            }
            Store::message($id, 'user', $message, ['author' => $owner['user'], 'key' => $key]);
            foreach ($files as $file) {
                Store::message($id, 'user', '', ['author' => $owner['user'], 'file' => $file]);
            }
            $changed = ['updated_at' => Store::now(), 'revision' => (int) $ticket['revision'] + 1];
            if ($ticket['status'] !== 'ai') {
                if ($ticket['status'] === 'answered') {
                    Store::transition($ticket, 'pending', $changed);
                } else {
                    Store::patch_ticket($id, $changed);
                }
                return ['ticket' => Store::ticket($id)];
            }
            if ($reason) {
                return ['ticket' => Routing::escalate($ticket, $reason)];
            }
            Store::patch_ticket($id, $changed + ['pending_ai' => $key, 'pending_at' => Store::now()]);
            return ['ticket' => Store::ticket($id), 'sendAi' => true];
        });

        if (empty($start['sendAi'])) {
            return self::details($start['ticket']);
        }
        try {
            $answer = Routing::answer($message, $files, $start['ticket']['ai_session']);
        } catch (\Throwable $error) {
            $answer = ['text' => '', 'sources' => []];
        }

        $ticket = Store::transaction(static function () use ($id, $owner, $key, $answer): array {
            $ticket = Store::ticket($id, true, $owner['key']);
            if ($ticket['status'] !== 'ai' || $ticket['handoff_reason'] !== '' || $ticket['pending_ai'] !== $key) {
                return $ticket;
            }
            $failed = Routing::failed($answer['text']);
            $text = $answer['text'] ?: 'پاسخی از دستیار دریافت نشد. می‌توانید دوباره تلاش کنید یا به پشتیبان پیام بدهید.';
            Store::message($id, 'ai', $text, ['sources' => $answer['sources'], 'unsuccessful' => $failed]);
            return self::record_outcome($ticket);
        });
        return self::details($ticket);
    }

    private static function record_outcome(array $ticket): array {
        $id = (int) $ticket['id'];
        $table = Store::table('messages');
        $latest = Store::rows("SELECT unsuccessful FROM $table WHERE ticket_id=%d AND sender='ai' ORDER BY id DESC LIMIT 2", [$id]);
        $count = 0;
        foreach ($latest as $answer) {
            if (!(int) $answer['unsuccessful']) {
                break;
            }
            $count++;
        }
        Store::patch_ticket($id, [
            'failure_count' => $count, 'pending_ai' => null, 'pending_at' => null,
            'updated_at' => Store::now(), 'revision' => (int) $ticket['revision'] + 1,
        ]);
        $changed = Store::ticket($id);
        return $count >= 2 ? Routing::escalate($changed, 'failures') : $changed;
    }

    private static function handoff(array $data, array $owner): array {
        Identity::limit('handoff:' . $owner['key'], 16);
        $complete = ($data['complete'] ?? false) === true;
        $topic = $complete ? Input::id($data, 'topic') : 0;
        if ($complete && !$topic) {
            throw new Problem('یکی از موضوع‌های فهرست مؤسسات مالی را انتخاب کنید.', 422);
        }
        $id = (int) self::current($data, $owner)['id'];
        $ticket = Store::transaction(static function () use ($id, $owner, $topic): array {
            $ticket = Store::ticket($id, true, $owner['key']);
            return Routing::escalate($ticket, 'request', $topic);
        });
        return self::details($ticket);
    }

    private static function feedback(array $data, array $owner): array {
        $id = Input::id($data, 'ticket');
        $message = Input::id($data, 'message');
        $ticket = Store::transaction(static function () use ($id, $message, $owner): array {
            $ticket = Store::ticket($id, true, $owner['key']);
            if ($ticket['status'] !== 'ai' || $ticket['handoff_reason'] !== '') {
                return $ticket;
            }
            if ($ticket['pending_ai']) {
                throw new Problem('پاسخ جدید در حال دریافت است.', 409);
            }
            $table = Store::table('messages');
            $latest = Store::row("SELECT id,unsuccessful FROM $table WHERE ticket_id=%d AND sender='ai' ORDER BY id DESC LIMIT 1", [$id]);
            if (!$latest || (int) $latest['id'] !== $message || (int) $latest['unsuccessful']) {
                return $ticket;
            }
            Store::execute("UPDATE $table SET unsuccessful=1 WHERE id=%d AND ticket_id=%d", [$message, $id]);
            return self::record_outcome($ticket);
        });
        return self::details($ticket);
    }

    private static function file(int $ticket, array $owner, int $message): never {
        self::owned_ticket($ticket, $owner);
        Input::download($ticket, $message, false);
        exit;
    }
}
