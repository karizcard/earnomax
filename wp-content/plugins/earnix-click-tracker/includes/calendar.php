<?php
namespace Earnix\ClickTracker;

use DateTimeImmutable;
use DateTimeZone;

defined('ABSPATH') || exit;

final class Calendar {
    private const BREAKS = [
        -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635,
        2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178,
    ];

    public static function tehran(): DateTimeZone {
        return new DateTimeZone('Asia/Tehran');
    }

    public static function now(): DateTimeImmutable {
        return new DateTimeImmutable('now', self::tehran());
    }

    public static function utc(DateTimeImmutable $date): string {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    // Break-year algorithm from Borkowski's Persian calendar calculations.
    private static function nowruz(int $year): DateTimeImmutable {
        $gregorian = $year + 621;
        $leaps = -14;
        $prior = self::BREAKS[0];
        foreach (array_slice(self::BREAKS, 1) as $break) {
            $jump = $break - $prior;
            if ($year < $break) {
                break;
            }
            $leaps += intdiv($jump, 33) * 8 + intdiv($jump % 33, 4);
            $prior = $break;
        }
        $offset = $year - $prior;
        $leaps += intdiv($offset, 33) * 8 + intdiv(($offset % 33) + 3, 4);
        if ($jump % 33 === 4 && $jump - $offset === 4) {
            $leaps++;
        }
        $gregorian_leaps = intdiv($gregorian, 4) - intdiv((intdiv($gregorian, 100) + 1) * 3, 4) - 150;
        $march = 20 + $leaps - $gregorian_leaps;
        return new DateTimeImmutable(sprintf('%04d-03-%02d', $gregorian, $march), self::tehran());
    }

    public static function parse(string $value): ?DateTimeImmutable {
        $value = trim(Frontend::digits($value));
        if (!preg_match('~\A([0-9]{4})[/-]([0-9]{1,2})[/-]([0-9]{1,2})\z~', $value, $parts)) {
            return null;
        }
        [, $year, $month, $day] = array_map('intval', $parts);
        if ($year < 1200 || $year > 1700 || $month < 1 || $month > 12 || $day < 1) {
            return null;
        }
        $start = self::nowruz($year);
        $max = $month <= 6 ? 31 : ($month < 12 ? 30 : $start->diff(self::nowruz($year + 1))->days - 336);
        if ($day > $max) {
            return null;
        }
        $days = $month <= 6 ? ($month - 1) * 31 : 186 + ($month - 7) * 30;
        return $start->modify('+' . ($days + $day - 1) . ' days');
    }

    public static function date(DateTimeImmutable $local): string {
        $year = (int) $local->format('Y') - 621;
        $start = self::nowruz($year);
        $day = $local->setTime(0, 0);
        if ($day < $start) {
            $start = self::nowruz(--$year);
        }
        $offset = $start->diff($day)->days;
        $month = $offset < 186 ? intdiv($offset, 31) + 1 : intdiv($offset - 186, 30) + 7;
        $date = ($offset < 186 ? $offset % 31 : ($offset - 186) % 30) + 1;
        return sprintf('%04d/%02d/%02d', $year, $month, $date);
    }

    public static function display(string $utc): array {
        $local = (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(self::tehran());
        return [self::date($local), $local->format('H:i:s')];
    }
}
