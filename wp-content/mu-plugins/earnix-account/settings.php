<?php
defined('ABSPATH') || exit;

final class Earnix_Account_Settings {
    private const CALENDAR_ZONE = '_earnix_calendar_zone';

    public static function sections(): array {
        return [
            'profile' => ['پروفایل', 'admin-users'],
            'display' => ['نمایش و تقویم', 'admin-appearance'],
            'security' => ['امنیت و نشست‌ها', 'shield'],
        ];
    }

    public static function section(): string {
        $section = $_GET['account_tab'] ?? '';
        return is_string($section) && isset(self::sections()[$section]) ? $section : 'profile';
    }

    public static function url(string $section): string {
        $url = Earnix_Account::url('settings');
        return $section === 'profile' ? $url : add_query_arg('account_tab', $section, $url);
    }

    public static function calendar_zones(): array {
        return ['Asia/Tehran' => 'تهران', 'UTC' => 'UTC', 'America/New_York' => 'نیویورک'];
    }

    public static function calendar_zone(int $user_id): string {
        $zone = $user_id ? get_user_meta($user_id, self::CALENDAR_ZONE, true) : '';
        return is_string($zone) && isset(self::calendar_zones()[$zone]) ? $zone : 'Asia/Tehran';
    }

    public static function save_calendar(): void {
        check_admin_referer('earnix_account_display');
        $zone = $_POST['calendar_zone'] ?? '';
        $user_id = get_current_user_id();
        $result = 'calendar_error';
        if (is_string($zone) && isset(self::calendar_zones()[$zone])) {
            if (self::calendar_zone($user_id) === $zone || update_user_meta($user_id, self::CALENDAR_ZONE, $zone)) {
                $result = 'calendar_saved';
            }
        }

        self::redirect('display', $result);
    }

    public static function close_other_sessions(): void {
        check_admin_referer('earnix_account_sessions');
        $sessions = WP_Session_Tokens::get_instance(get_current_user_id());
        $token = wp_get_session_token();
        if ($token === '' || !$sessions->get($token)) {
            self::redirect('security', 'sessions_error');
        }

        $sessions->destroy_others($token);
        $result = count($sessions->get_all()) === 1 ? 'sessions_closed' : 'sessions_error';
        self::redirect('security', $result);
    }

    private static function redirect(string $section, string $status): void {
        wp_safe_redirect(add_query_arg('account_status', $status, self::url($section)), 303);
        exit;
    }
}
