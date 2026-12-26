<?php
defined('ABSPATH') || exit;

final class Earnix_Goal_Calendar {
    const MIN_YEAR = 1;
    const MAX_YEAR = 3176;
    const MONTHS = [
        'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
        'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند',
    ];

    // Nowruz calculation from K. M. Borkowski's Persian calendar algorithm.
    private static function new_year(int $year): DateTimeImmutable {
        $breaks = [9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];
        $previous = -61;
        $solar_leaps = -14;
        foreach ($breaks as $next) {
            $span = $next - $previous;
            if ($year < $next) break;
            $solar_leaps += intdiv($span, 33) * 8 + intdiv($span % 33, 4);
            $previous = $next;
        }
        $years = $year - $previous;
        $solar_leaps += intdiv($years, 33) * 8 + intdiv($years % 33 + 3, 4);
        if ($span % 33 === 4 && $span - $years === 4) ++$solar_leaps;
        $gregorian_year = $year + 621;
        $gregorian_leaps = intdiv($gregorian_year, 4) - intdiv((intdiv($gregorian_year, 100) + 1) * 3, 4) - 150;
        $march = 20 + $solar_leaps - $gregorian_leaps;
        return new DateTimeImmutable(sprintf('%04d-03-%02d', $gregorian_year, $march), new DateTimeZone('UTC'));
    }

    static function from_gregorian(string $date): string {
        $day = new DateTimeImmutable($date, new DateTimeZone('UTC'));
        $year = (int) $day->format('Y') - 621;
        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR + 1) return '';
        $start = self::new_year($year);
        if ($day < $start) $start = self::new_year(--$year);
        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) return '';
        $offset = (int) $start->diff($day)->days;
        $month = $offset < 186 ? intdiv($offset, 31) + 1 : intdiv($offset - 186, 30) + 7;
        $day_of_month = $offset < 186 ? $offset % 31 + 1 : ($offset - 186) % 30 + 1;
        return sprintf('%04d-%02d-%02d', $year, $month, $day_of_month);
    }

    static function to_gregorian(string $input): string {
        $date = Earnix_Recovery_SMS::digits($input);
        if (!preg_match('~\A([0-9]{4})([/\-])([0-9]{1,2})\2([0-9]{1,2})\z~', $date, $parts)) return '';
        [, $year, , $month, $day] = $parts;
        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR || $month < 1 || $month > 12 || $day < 1 || $day > 31) return '';
        $offset = $month <= 6 ? ($month - 1) * 31 : 186 + ($month - 7) * 30;
        $result = self::new_year((int) $year)->modify('+' . ($offset + $day - 1) . ' days')->format('Y-m-d');
        return self::from_gregorian($result) === sprintf('%04d-%02d-%02d', $year, $month, $day) ? $result : '';
    }

    static function digits(string $text): string {
        return strtr($text, ['0'=>'۰', '1'=>'۱', '2'=>'۲', '3'=>'۳', '4'=>'۴', '5'=>'۵', '6'=>'۶', '7'=>'۷', '8'=>'۸', '9'=>'۹']);
    }

    static function month_label(string $period): string {
        [$year, $month] = explode('-', $period);
        return self::MONTHS[(int) $month - 1] . ' ' . self::digits($year);
    }

    static function minimum_deadline(string $solar_today): string {
        [$year, $month, $day] = array_map('intval', explode('-', $solar_today));
        if (++$month === 13) {
            $month = 1;
            ++$year;
        }
        $last_day = 31;
        if ($month >= 7) $last_day = 30;
        if ($month === 12) {
            $last_day = self::new_year($year)->diff(self::new_year($year + 1))->days - (6 * 31 + 5 * 30);
        }
        return sprintf('%04d-%02d-%02d', $year, $month, min($day, $last_day));
    }

    static function previous_month_end(DateTimeImmutable $now): DateTimeImmutable {
        $day = (int) substr(self::from_gregorian($now->format('Y-m-d')), 8);
        return $now->modify("-{$day} days");
    }

    static function picker_years(int $first): string {
        $start = self::new_year($first);
        $years = '';
        for ($year = $first; $year <= self::MAX_YEAR; ++$year) {
            $next = self::new_year($year + 1);
            $weekday = ((int) $start->format('w') + 1) % 7;
            $years .= dechex($weekday + ($start->diff($next)->days === 366 ? 7 : 0));
            $start = $next;
        }
        return $years;
    }

    static function legacy_period(string $period): string {
        // Old monthly totals lack a deposit day. Assign them to the Solar month
        // containing the midpoint of the original Gregorian month.
        return substr(self::from_gregorian($period . '-15'), 0, 7);
    }
}
