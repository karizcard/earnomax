<?php
defined('ABSPATH') || exit;

function earnix_solar_date(string $gregorian, bool $with_year = true): string {
    if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $gregorian, $parts)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return '';
    }

    $solar = Earnix_Goal_Calendar::from_gregorian($gregorian);
    if ($solar === '') {
        return '';
    }
    [$year, $month, $day] = array_map('intval', explode('-', $solar));
    return Earnix_Goal_Calendar::digits($day . ' ' . Earnix_Goal_Calendar::MONTHS[$month - 1] . ($with_year ? ' ' . $year : ''));
}

function earnix_solar_timestamp(int $timestamp, ?DateTimeZone $timezone = null, bool $with_year = true): string {
    return earnix_solar_date(wp_date('Y-m-d', $timestamp, $timezone), $with_year);
}

function earnix_solar_stored_label(string $value): string {
    $value = trim($value);
    $ascii = Earnix_Recovery_SMS::digits($value);
    if (preg_match('~\A((?:17|18|19|20|21)\d{2})[/-](\d{1,2})[/-](\d{1,2})\z~', $ascii, $parts)) {
        return earnix_solar_date(sprintf('%04d-%02d-%02d', $parts[1], $parts[2], $parts[3])) ?: '—';
    }
    if (preg_match('/\A(?:17|18|19|20|21)\d{2}\z/', $ascii)) {
        // A Gregorian year without a month or day spans two possible Solar years.
        return Earnix_Goal_Calendar::digits(((int) $ascii - 622) . '–' . ((int) $ascii - 621));
    }
    return Earnix_Goal_Calendar::digits($value);
}

function earnix_solar_front_date_is_default(string $format): bool {
    return $format === '' && !is_admin() && !is_feed() && !wp_is_serving_rest_request();
}

add_filter('get_the_date', static function ($value, $format, WP_Post $post) {
    if (!earnix_solar_front_date_is_default($format)) return $value;
    $date = get_post_datetime($post);
    return $date ? (earnix_solar_date($date->format('Y-m-d')) ?: $value) : $value;
}, 10, 3);

add_filter('get_the_modified_date', static function ($value, $format, ?WP_Post $post) {
    if (!$post || !earnix_solar_front_date_is_default($format)) return $value;
    $date = get_post_datetime($post, 'modified');
    return $date ? (earnix_solar_date($date->format('Y-m-d')) ?: $value) : $value;
}, 10, 3);

add_filter('get_comment_date', static function ($value, $format, $comment) {
    if (!$comment || !earnix_solar_front_date_is_default($format)) return $value;
    return earnix_solar_date(substr($comment->comment_date, 0, 10)) ?: $value;
}, 10, 3);

function earnix_solar_clock_script(string $handle): void {
    wp_add_inline_script($handle, <<<'JS'
window.earnixSolarUtc = (() => {
    const persian = new Intl.DateTimeFormat('en-u-ca-persian', { year: 'numeric', month: 'numeric', day: 'numeric', timeZone: 'UTC' });
    const ymd = date => Object.fromEntries(persian.formatToParts(date).filter(part => part.type !== 'literal').map(part => [part.type, Number(part.value)]));
    const dayMs = 86400000;
    return input => {
        const ascii = input.trim().replace(/[۰-۹٠-٩]/g, digit => digit.charCodeAt(0) & 15);
        const match = /^(\d{4})([/\-])(\d{1,2})\2(\d{1,2})\s+(\d{1,2}):(\d{2})$/.exec(ascii);
        if (!match) return new Date(NaN);
        const [year, month, day, hour, minute] = [match[1], match[3], match[4], match[5], match[6]].map(Number);
        if (year < 1 || year > 3176 || month < 1 || month > 12 || day < 1 || day > 31 || hour > 23 || minute > 59) return new Date(NaN);
        let start = Date.UTC(year + 621, 2, 17);
        for (let i = 0; i < 9; i++, start += dayMs) {
            const first = ymd(start);
            if (first.year !== year || first.month !== 1 || first.day !== 1) continue;
            const offset = (month <= 6 ? (month - 1) * 31 : 186 + (month - 7) * 30) + day - 1;
            const result = new Date(start + offset * dayMs + (hour * 60 + minute) * 60000);
            const check = ymd(result);
            return check.year === year && check.month === month && check.day === day ? result : new Date(NaN);
        }
        return new Date(NaN);
    };
})();
JS, 'before');
}
