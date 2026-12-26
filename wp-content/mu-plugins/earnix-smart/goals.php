<?php
defined('ABSPATH') || exit;
require_once __DIR__ . '/goal-calendar.php';

final class Earnix_Goals {
    const SCREEN = 'goal-tracker';
    const META = '_earnix_goal_v1';
    const OPT_IN = '_earnix_goal_monthly_opt_in';
    const PERIOD = '_earnix_goal_last_report';
    const LIMIT = 1000000000000;

    static function url(): string {
        return Earnix_Account::url(self::SCREEN);
    }

    static function read(int $id): array {
        $goal = get_user_meta($id, self::META, true);
        return is_array($goal) ? $goal : [];
    }

    static function input(string $key): string {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? trim(wp_unslash($value)) : '';
    }

    static function money(string $value): ?int {
        $value = str_replace([',', '٬', ' '], '', Earnix_Recovery_SMS::digits($value));
        if (!preg_match('/\A[0-9]{1,13}\z/', $value) || (int) $value > self::LIMIT) return null;
        return (int) $value;
    }

    static function monthly_due(string $deadline, string $today): int {
        if ($deadline <= $today) return 0;
        [$year, $month, $day] = array_map('intval', explode('-', Earnix_Goal_Calendar::from_gregorian($today)));
        [$end_year, $end_month, $end_day] = array_map('intval', explode('-', Earnix_Goal_Calendar::from_gregorian($deadline)));
        return max(1, ($end_year - $year) * 12 + $end_month - $month + ($end_day > $day ? 1 : 0));
    }

    static function entries(array $goal): array {
        $entries = $goal['entries'] ?? [];
        if (($goal['entry_calendar'] ?? '') === 'solar') return $entries;
        $solar = [];
        foreach ($entries as $period => $amount) {
            $month = Earnix_Goal_Calendar::legacy_period($period);
            $solar[$month] = ($solar[$month] ?? 0) + $amount;
        }
        return $solar;
    }

    static function math(array $goal, string $as_of): array {
        $current = $goal['start'];
        $period = substr(Earnix_Goal_Calendar::from_gregorian($as_of), 0, 7);
        foreach (self::entries($goal) as $month => $amount) {
            if ($month <= $period) $current += $amount;
        }
        $remaining = max(0, $goal['target'] - $current);
        $months = self::monthly_due($goal['deadline'], $as_of);
        $planned = $goal['monthly'];
        return [
            'current' => $current,
            'remaining' => $remaining,
            'percent' => (int) min(100, floor(100 * $current / $goal['target'])),
            'months' => $remaining === 0 ? 0 : ($planned > 0 ? intdiv($remaining + $planned - 1, $planned) : null),
            'needed' => $remaining === 0 ? 0 : ($months > 0 ? intdiv($remaining + $months - 1, $months) : null),
            'periods' => $months,
        ];
    }

    private static function back(string $status): void {
        wp_safe_redirect(add_query_arg('goal_status', $status, self::url()), 303);
        exit;
    }

    static function handle(): void {
        check_admin_referer('earnix_goals');
        $id = get_current_user_id();
        if (!$id) self::back('invalid');
        $goal = self::read($id);
        $action = self::input('goal_action');
        if ($action === 'setup') {
            $title = sanitize_text_field(self::input('goal_title'));
            $target = self::money(self::input('goal_target'));
            $start = self::money(self::input('goal_start'));
            $monthly = self::money(self::input('goal_monthly'));
            $deadline = Earnix_Goal_Calendar::to_gregorian(self::input('goal_deadline_solar'));
            $today = wp_date('Y-m-d');
            if ($title === '' || mb_strlen($title) > 80 || !$target || $start === null || $monthly === null || $deadline === '') {
                self::back('invalid');
            }
            $minimum = Earnix_Goal_Calendar::minimum_deadline(Earnix_Goal_Calendar::from_gregorian($today));
            if ($deadline !== ($goal['deadline'] ?? '') && Earnix_Goal_Calendar::from_gregorian($deadline) < $minimum) {
                self::back('early_deadline');
            }
            $next = [
                'title' => $title, 'target' => $target, 'start' => $start, 'monthly' => $monthly, 'deadline' => $deadline,
                'created' => $goal['created'] ?? $today, 'entries' => self::entries($goal), 'entry_calendar' => 'solar',
                'opt_in' => self::input('goal_opt_in') === '1',
            ];
            if (($goal !== $next) && !update_user_meta($id, self::META, wp_slash($next), $goal)) self::back('error');
            if ($next['opt_in']) update_user_meta($id, self::OPT_IN, $next['created']);
            else delete_user_meta($id, self::OPT_IN);
            self::back('saved');
        }

        if ($action === 'contribution' && $goal) {
            $amount = self::money(self::input('goal_contribution'));
            if ($amount === null) self::back('invalid');
            $month = substr(Earnix_Goal_Calendar::from_gregorian(wp_date('Y-m-d')), 0, 7);
            $next = $goal;
            $next['entries'] = self::entries($goal);
            $next['entries'][$month] = $amount;
            $next['entry_calendar'] = 'solar';
            if (($goal !== $next) && !update_user_meta($id, self::META, wp_slash($next), $goal)) self::back('error');
            self::back('recorded');
        }
        self::back('invalid');
    }

    static function report(int $id): array {
        $report = get_user_meta($id, self::PERIOD, true);
        if (!is_string($report)) return [];
        $data = json_decode($report, true);
        return is_array($data) ? $data : [];
    }

    private static function describe(array $facts): string {
        return match ($facts['tracking']) {
            'done' => 'تا پایان این دوره، پس‌انداز ثبت‌شده به مبلغ هدف رسیده بود.',
            'late' => 'مهلت هدف تا پایان این دوره گذشته بود و بخشی از مبلغ هدف باقی مانده بود.',
            'ahead' => 'با مبلغ ماهانه‌ای که برای هدف وارد کردید، زمان تخمینی در محدودهٔ مهلت هدفتان بود.',
            'behind' => 'با مبلغ ماهانه‌ای که وارد کردید، زمان تخمینی از مهلت هدف بیشتر بود. می‌توانید مبلغ یا مهلت را در سناریوها بررسی کنید.',
            default => 'با ثبت مبلغ ماهانه، می‌توانید مسیر تخمینی رسیدن به هدف را ببینید.',
        };
    }

    static function generate_report(int $id, string $period, string $period_end): void {
        $goal = self::read($id);
        if (!$goal || empty($goal['opt_in']) || $goal['created'] > $period_end
            || (self::report($id)['period'] ?? '') === $period) return;
        $math = self::math($goal, $period_end);
        $entry = self::entries($goal)[$period] ?? null;
        $facts = [
            'tracking' => !$math['remaining'] ? 'done' : (!$math['periods'] ? 'late'
                : ($math['months'] === null ? 'unset' : ($math['months'] <= $math['periods'] ? 'ahead' : 'behind'))),
            'momentum' => $entry === null ? 'unrecorded' : ($entry > 0 ? 'saved' : 'zero'),
            'progress' => !$math['remaining'] ? 'complete' : ($math['percent'] < 50 ? 'early' : 'halfway'),
        ];
        $tip = earnix_goals_ai_tip($facts);
        if (self::read($id) !== $goal) return;
        $record = ['period' => $period, 'calendar' => 'solar', 'date' => $period_end, 'amount' => $entry, 'balance' => $math['current'],
            'description' => self::describe($facts), 'tip' => $tip];
        if (update_user_meta($id, self::PERIOD, wp_slash(wp_json_encode($record, JSON_UNESCAPED_UNICODE)))
            && class_exists('Earnix_Notifications')) {
            Earnix_Notifications::send($id, 'goal-review-' . $period, 'account', 'مرور ماهانهٔ هدف آماده است',
                'ثبت این ماه و مسیر رسیدن به هدفتان را در پنل بررسی کنید.', self::url());
        }
    }

    static function schedule(): void {
        if (!wp_next_scheduled('earnix_goal_monthly')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'earnix_goal_monthly');
        }
    }

    static function process_due(): void {
        $last_day = Earnix_Goal_Calendar::previous_month_end(current_datetime())->format('Y-m-d');
        $period = substr(Earnix_Goal_Calendar::from_gregorian($last_day), 0, 7);
        $ids = get_users(['fields' => 'ID', 'number' => 20, 'orderby' => 'ID', 'order' => 'ASC', 'meta_query' => [
            ['key' => self::OPT_IN, 'value' => $last_day, 'compare' => '<=', 'type' => 'DATE'],
            ['relation' => 'OR',
                ['key' => self::PERIOD, 'compare' => 'NOT EXISTS'],
                ['key' => self::PERIOD, 'value' => '"period":"' . $period . '"', 'compare' => 'NOT LIKE'],
            ],
        ]]);
        $count = 0;
        foreach ($ids as $id) {
            $id = (int) $id;
            $goal = self::read($id);
            if (!$goal || empty($goal['opt_in']) || $goal['created'] > $last_day
                || (self::report($id)['period'] ?? '') === $period) continue;
            $lock = 'earnix_goal_lock_' . $id;
            $timestamp = (int) get_option($lock, 0);
            if ($timestamp && $timestamp < time() - 300) delete_option($lock);
            if (!add_option($lock, time(), '', false)) continue;
            try {
                self::generate_report($id, $period, $last_day);
            } finally {
                delete_option($lock);
            }
            if (++$count >= 5) break;
        }
    }
}

add_action('init', [Earnix_Goals::class, 'schedule']);
add_action('earnix_goal_monthly', [Earnix_Goals::class, 'process_due']);

