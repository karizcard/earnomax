<?php
namespace Earnix\ClickTracker;

use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

defined('ABSPATH') || exit;

final class Query {
    public const KINDS = ['member' => 'عضو', 'guest' => 'مهمان ثبت‌شده', 'anonymous' => 'ناشناس'];
    public const DEVICES = ['mobile' => 'موبایل', 'tablet' => 'تبلت', 'desktop' => 'رایانه'];
    private const LOG_PAGE_SIZE = 7;
    private const TIMELINE_PAGE_SIZE = 25;

    private array $conditions = ['1=1'];
    private array $args = [];
    private ?DateTimeImmutable $from;
    private ?DateTimeImmutable $until;

    public function __construct(array $input, string $actor = '', bool $include_dates = true) {
        global $wpdb;
        $get = static function (string $key, int $max = 120) use ($input): string {
            return isset($input[$key]) && is_string($input[$key])
                ? mb_substr(sanitize_text_field(wp_unslash($input[$key])), 0, $max) : '';
        };

        $category = $get('category', 32);
        $kind = $get('kind', 16);
        $item = $get('item', 155);
        $search = $get('search');
        $from = $get('from', 24);
        $to = $get('to', 24);
        $this->from = $from !== '' ? Calendar::parse($from) : null;
        $end = $to !== '' ? Calendar::parse($to) : null;
        if (($from !== '' && !$this->from) || ($to !== '' && !$end)) {
            throw new InvalidArgumentException('تاریخ شمسی معتبر را با قالب ۱۴۰۵/۰۹/۰۷ وارد کنید.');
        }
        if ($end && $this->from && $end < $this->from) {
            throw new InvalidArgumentException('تاریخ پایان باید برابر یا بعد از تاریخ شروع باشد.');
        }
        $this->until = $end?->modify('+1 day');
        if ($include_dates && $this->from) {
            $this->add('e.occurred_utc >= %s', Calendar::utc($this->from));
        }
        if ($include_dates && $this->until) {
            $this->add('e.occurred_utc < %s', Calendar::utc($this->until));
        }

        if (isset(Catalog::CATEGORIES[$category])) {
            $this->add('e.category = %s', $category);
        }
        if (isset(self::KINDS[$kind])) {
            $this->add('e.actor_type = %s', $kind);
        }
        if (preg_match('~\A([a-z-]+)/([a-z0-9_-]{1,120})\z~', $item, $parts) && isset(Catalog::CATEGORIES[$parts[1]])) {
            $this->add('e.category = %s AND e.item_key = %s', $parts[1], $parts[2]);
        }
        if ($search !== '') {
            $text = '%' . $wpdb->esc_like($search) . '%';
            $phone = '%' . $wpdb->esc_like(Frontend::digits($search)) . '%';
            $this->add('(e.person_name LIKE %s OR e.mobile LIKE %s OR e.item_name LIKE %s)', $text, $phone, $text);
        }
        if ($actor !== '') {
            if (!preg_match('/\A[0-9a-f]{64}\z/', $actor)) {
                throw new InvalidArgumentException('شناسهٔ کاربر معتبر نیست.');
            }
            $this->add('e.actor_key = %s', $actor);
        }
    }

    private function add(string $sql, ...$args): void {
        $this->conditions[] = $sql;
        array_push($this->args, ...$args);
    }

    private function where(): string {
        return implode(' AND ', $this->conditions);
    }

    private static function select(string $sql, array $args = []): array {
        global $wpdb;
        $rows = $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql, ARRAY_A);
        if ($wpdb->last_error !== '') {
            throw new RuntimeException('خواندن داده‌های گزارش ناموفق بود.');
        }
        return $rows ?: [];
    }

    public function cards(): array {
        $day = Calendar::now()->setTime(0, 0);
        $now = Calendar::utc($day->modify('+1 day'));
        $today = Calendar::utc($day);
        $yesterday = Calendar::utc($day->modify('-1 day'));
        $last7 = Calendar::utc($day->modify('-6 days'));
        $prev7 = Calendar::utc($day->modify('-13 days'));
        $last30 = Calendar::utc($day->modify('-29 days'));
        $prev30 = Calendar::utc($day->modify('-59 days'));
        $table = Storage::events();
        $where = $this->where();
        $row = self::select(
            "SELECT SUM(e.occurred_utc >= %s AND e.occurred_utc < %s) AS today,
                SUM(e.occurred_utc >= %s AND e.occurred_utc < %s) AS yesterday,
                SUM(e.occurred_utc >= %s AND e.occurred_utc < %s) AS last7,
                SUM(e.occurred_utc >= %s AND e.occurred_utc < %s) AS prev7,
                SUM(e.occurred_utc >= %s AND e.occurred_utc < %s) AS last30,
                SUM(e.occurred_utc >= %s AND e.occurred_utc < %s) AS prev30,
                COUNT(*) AS total, SUM(e.occurred_utc < %s) AS earlier_total
             FROM $table e WHERE $where",
            array_merge([$today, $now, $yesterday, $today, $last7, $now, $prev7, $last7,
                $last30, $now, $prev30, $last30, $last30], $this->args)
        )[0];
        $periods = ['today' => 'yesterday', 'last7' => 'prev7', 'last30' => 'prev30', 'total' => 'earlier_total'];
        $cards = [];
        foreach ($periods as $key => $prior) {
            $count = (int) $row[$key];
            $previous = (int) $row[$prior];
            $cards[$key] = ['count' => $count, 'change' => $previous ? round(100 * ($count - $previous) / $previous, 1) : null];
        }
        return $cards;
    }

    public function summary(int $snapshot = PHP_INT_MAX): array {
        $table = Storage::events();
        $where = $this->where();
        $args = array_merge($this->args, [$snapshot]);
        $counts = self::select(
            "SELECT e.actor_type, COUNT(*) clicks, COUNT(DISTINCT e.actor_key) people
             FROM $table e WHERE $where AND e.id <= %d GROUP BY e.actor_type", $args
        );
        $kinds = array_fill_keys(array_keys(self::KINDS), ['clicks' => 0, 'people' => 0]);
        foreach ($counts as $row) {
            $kinds[$row['actor_type']] = ['clicks' => (int) $row['clicks'], 'people' => (int) $row['people']];
        }
        $categories = array_fill_keys(array_keys(Catalog::CATEGORIES), 0);
        foreach (self::select("SELECT e.category, COUNT(*) clicks FROM $table e
             WHERE $where AND e.id <= %d GROUP BY e.category", $args) as $row) {
            $categories[$row['category']] = (int) $row['clicks'];
        }
        $nonmembers = self::select("SELECT COUNT(DISTINCT COALESCE(e.session_key,e.actor_key)) people
             FROM $table e WHERE $where AND e.id <= %d AND e.actor_type IN ('guest','anonymous')", $args);

        return [
            'total' => array_sum(array_column($kinds, 'clicks')),
            'kinds' => $kinds,
            'categories' => $categories,
            'nonmember_people' => (int) $nonmembers[0]['people'],
        ];
    }

    public function top(): array {
        $table = Storage::events();
        $where = $this->where();
        return self::select("SELECT MAX(e.item_name) name, e.category, COUNT(*) clicks
                 FROM $table e WHERE $where GROUP BY e.category,e.item_key
                 ORDER BY clicks DESC, name ASC LIMIT 10", $this->args);
    }

    public function trend(): array {
        $until = $this->until ?? Calendar::now()->setTime(0, 0)->modify('+1 day');
        $from = $this->from ?? $until->modify('-30 days');
        if ($from >= $until) {
            return [];
        }
        $days = $from->diff($until)->days;
        $step = max(1, (int) ceil($days / 120));
        $windows = [];
        $buckets = [];
        $args = [];
        for ($start = $from; $start < $until; $start = $end) {
            $candidate = $start->modify("+$step days");
            $end = $candidate < $until ? $candidate : $until;
            $label = Calendar::date($start);
            if ($step > 1) {
                $label .= ' تا ' . Calendar::date($end->modify('-1 day'));
            }
            $windows[] = 'SELECT %s AS from_utc, %s AS until_utc, %s AS label';
            $buckets[$label] = ['label' => $label, 'clicks' => 0];
            array_push($args, Calendar::utc($start), Calendar::utc($end), $label);
        }
        $windows = implode(' UNION ALL ', $windows);
        $table = Storage::events();
        $where = $this->where();
        $rows = self::select("SELECT w.label, COUNT(e.id) clicks FROM $table e
             INNER JOIN ($windows) w ON e.occurred_utc >= w.from_utc AND e.occurred_utc < w.until_utc
             WHERE $where GROUP BY w.label", array_merge($args, $this->args));
        foreach ($rows as $row) {
            $buckets[$row['label']]['clicks'] = (int) $row['clicks'];
        }
        return array_values($buckets);
    }

    public static function items(): array {
        $table = Storage::events();
        return self::select("SELECT e.category,e.item_key,MAX(e.item_name) name FROM $table e
            GROUP BY e.category,e.item_key ORDER BY name ASC");
    }

    public function log(int $page): array {
        $table = Storage::events();
        $where = $this->where();
        $grouped = "FROM $table e WHERE $where GROUP BY e.actor_key,e.category,e.item_key";
        $count = (int) self::select(
            "SELECT COUNT(DISTINCT e.actor_key,e.category,e.item_key) total FROM $table e WHERE $where",
            $this->args
        )[0]['total'];
        $pages = max(1, (int) ceil($count / self::LOG_PAGE_SIZE));
        $page = min($pages, max(1, $page));
        // The MAX per group selects the latest event ID while COUNT counts that group's clicks.
        $offset = ($page - 1) * self::LOG_PAGE_SIZE;
        $rows = self::select("SELECT e.*, latest.clicks FROM $table e INNER JOIN (
                SELECT MAX(e.id) latest_id, COUNT(*) clicks $grouped
                ORDER BY latest_id DESC LIMIT %d OFFSET %d
            ) latest ON e.id = latest.latest_id ORDER BY e.id DESC",
            array_merge($this->args, [self::LOG_PAGE_SIZE, $offset]));
        return ['rows' => array_map([self::class, 'format'], $rows), 'page' => $page, 'pages' => $pages, 'count' => $count];
    }

    public function timeline(int $before): array {
        $table = Storage::events();
        $where = $this->where();
        $rows = self::select("SELECT e.* FROM $table e WHERE $where AND e.id < %d ORDER BY e.id DESC LIMIT %d",
            array_merge($this->args, [$before, self::TIMELINE_PAGE_SIZE + 1]));
        $next = count($rows) > self::TIMELINE_PAGE_SIZE ? (int) $rows[self::TIMELINE_PAGE_SIZE - 1]['id'] : null;
        return ['rows' => array_map([self::class, 'format'], array_slice($rows, 0, self::TIMELINE_PAGE_SIZE)), 'next' => $next];
    }

    public static function snapshot(): int {
        $table = Storage::events();
        return (int) self::select("SELECT MAX(id) id FROM $table")[0]['id'];
    }

    public function export_rows(int $snapshot): iterable {
        $table = Storage::events();
        $where = $this->where();
        $cursor = 0;
        do {
            $rows = self::select("SELECT e.* FROM $table e WHERE $where AND e.id > %d AND e.id <= %d
                ORDER BY e.id ASC LIMIT 1000", array_merge($this->args, [$cursor, $snapshot]));
            foreach ($rows as $row) {
                $cursor = (int) $row['id'];
                yield self::format($row);
            }
        } while (count($rows) === 1000);
    }

    private static function format(array $row): array {
        [$date, $time] = Calendar::display($row['occurred_utc']);
        return [
            'actor' => $row['actor_key'],
            'name' => $row['person_name'],
            'mobile' => $row['mobile'],
            'kind' => self::KINDS[$row['actor_type']],
            'category' => Catalog::CATEGORIES[$row['category']],
            'item' => $row['item_name'],
            'date' => $date,
            'time' => $time,
            'clicks' => isset($row['clicks']) ? (int) $row['clicks'] : null,
            'source' => $row['source_page'],
            'destination' => $row['destination'],
            'device' => self::DEVICES[$row['device']],
        ];
    }
}
