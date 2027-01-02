<?php

/**
 * @package    mod_ical_month
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace DamienAndre\Module\IcalMonth\Site\Ical;

\defined('_JEXEC') or die;

/**
 * Expands an iCalendar RRULE (RFC 5545) into start dates.
 *
 * Supports FREQ=DAILY, WEEKLY, MONTHLY and YEARLY with INTERVAL, COUNT, UNTIL, WKST, BYDAY,
 * BYMONTHDAY, BYMONTH and BYSETPOS, which covers what Google Calendar produces. A rule that uses
 * anything else yields the first date only, rather than dates that could be wrong.
 */
final class Recurrence
{
    private const DAYS = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];

    private const SUPPORTED = ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'WKST', 'BYDAY', 'BYMONTHDAY', 'BYMONTH', 'BYSETPOS'];

    /** Stops rules that never produce a date, such as 30 February. */
    private const MAX_PERIODS = 20000;

    /**
     * @param   \DateTimeImmutable  $start  First occurrence, in the time zone of the event
     * @param   string              $rule   RRULE value
     * @param   \DateTimeImmutable  $to     Occurrences starting at or after this moment are left out
     * @param   ?\DateTimeImmutable $from   Occurrences before this moment may be left out, to save time
     *
     * @return  \DateTimeImmutable[]
     */
    public static function expand(\DateTimeImmutable $start, string $rule, \DateTimeImmutable $to, ?\DateTimeImmutable $from = null): array
    {
        $parts = [];

        foreach (explode(';', strtoupper(trim($rule))) as $part) {
            if (str_contains($part, '=')) {
                [$name, $value] = explode('=', $part, 2);
                $parts[$name]   = $value;
            }
        }

        $freq  = $parts['FREQ'] ?? '';
        $until = isset($parts['UNTIL']) ? self::until($parts['UNTIL'], $start) : null;

        if (
            array_diff(array_keys($parts), self::SUPPORTED)
            || !\in_array($freq, ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)
            || (isset($parts['UNTIL']) && !$until)
        ) {
            return $start < $to ? [$start] : [];
        }

        $interval = max(1, (int) ($parts['INTERVAL'] ?? 1));
        $count    = isset($parts['COUNT']) ? (int) $parts['COUNT'] : PHP_INT_MAX;
        $setPos   = self::numbers($parts['BYSETPOS'] ?? '');
        $result   = [];
        $found    = 0;

        // A rule with COUNT has to be followed from its first date.
        $skip     = $from && $from > $start && !isset($parts['COUNT']) ? self::periodsBefore($freq, $start, $from, $interval) : 0;

        for ($i = $skip; $i < $skip + self::MAX_PERIODS; $i++) {
            [$periodStart, $days] = self::period($freq, $start, $i * $interval, $parts);

            if ($periodStart >= $to || ($until && $periodStart > $until)) {
                break;
            }

            if ($setPos) {
                $picked = [];

                foreach ($setPos as $position) {
                    $index = $position > 0 ? $position - 1 : \count($days) + $position;

                    if (isset($days[$index])) {
                        $picked[$index] = $days[$index];
                    }
                }

                ksort($picked);
                $days = $picked;
            }

            foreach ($days as $day) {
                $date = $start->setDate((int) $day->format('Y'), (int) $day->format('n'), (int) $day->format('j'));

                if ($date < $start) {
                    continue;
                }

                if ($date >= $to || ($until && $date > $until) || $found >= $count) {
                    return $result;
                }

                $result[] = $date;
                $found++;
            }
        }

        return $result;
    }

    /** Counts the periods that certainly end before a moment. */
    private static function periodsBefore(string $freq, \DateTimeImmutable $start, \DateTimeImmutable $from, int $interval): int
    {
        $years = (int) $from->format('Y') - (int) $start->format('Y');
        $units = match ($freq) {
            'DAILY'   => $start->diff($from)->days,
            'WEEKLY'  => intdiv($start->diff($from)->days, 7),
            'MONTHLY' => $years * 12 + (int) $from->format('n') - (int) $start->format('n'),
            default   => $years,
        };

        return max(0, intdiv($units - 2, $interval));
    }

    /**
     * Lists the candidate days of one period, in order, with the first moment of that period.
     */
    private static function period(string $freq, \DateTimeImmutable $start, int $offset, array $parts): array
    {
        $months    = self::numbers($parts['BYMONTH'] ?? '');
        $monthDays = self::numbers($parts['BYMONTHDAY'] ?? '');
        $weekDays  = self::weekDays($parts['BYDAY'] ?? '');
        $midnight  = $start->setTime(0, 0);

        switch ($freq) {
            case 'DAILY':
                $first = $midnight->modify("+$offset days");
                $days  = [$first];
                break;

            case 'WEEKLY':
                $weekStart = self::DAYS[$parts['WKST'] ?? 'MO'] ?? 1;
                $back      = ((int) $start->format('N') - $weekStart + 7) % 7;
                $first     = $midnight->modify("-$back days")->modify('+' . ($offset * 7) . ' days');
                $days      = self::range($first, 7);
                $weekDays  = $weekDays ?: [[0, (int) $start->format('N')]];
                break;

            case 'MONTHLY':
                $first = $midnight->modify('first day of this month')->modify("+$offset months");
                $days  = self::range($first, (int) $first->format('t'));

                if (!$weekDays && !$monthDays) {
                    $monthDays = [(int) $start->format('j')];
                }

                break;

            default:
                $first = $midnight->setDate((int) $start->format('Y') + $offset, 1, 1);
                $days  = self::range($first, 365 + (int) $first->format('L'));

                if (!$weekDays && !$monthDays) {
                    $monthDays = [(int) $start->format('j')];
                    $months    = $months ?: [(int) $start->format('n')];
                } elseif (!$weekDays && !$months) {
                    $months = range(1, 12);
                }
        }

        // "2nd Friday" counts within the month, except in a yearly rule without BYMONTH.
        $withinYear = $freq === 'YEARLY' && !$months;

        $days = array_filter($days, static function (\DateTimeImmutable $day) use ($months, $monthDays, $weekDays, $withinYear): bool {
            if ($months && !\in_array((int) $day->format('n'), $months, true)) {
                return false;
            }

            $number = (int) $day->format('j');
            $length = (int) $day->format('t');

            if ($monthDays && !\in_array($number, $monthDays, true) && !\in_array($number - $length - 1, $monthDays, true)) {
                return false;
            }

            if (!$weekDays) {
                return true;
            }

            if ($withinYear) {
                $number = (int) $day->format('z') + 1;
                $length = 365 + (int) $day->format('L');
            }

            foreach ($weekDays as [$nth, $weekDay]) {
                if (
                    $weekDay === (int) $day->format('N')
                    && ($nth === 0 || $nth === intdiv($number - 1, 7) + 1 || $nth === -intdiv($length - $number, 7) - 1)
                ) {
                    return true;
                }
            }

            return false;
        });

        return [$first, array_values($days)];
    }

    /** @return \DateTimeImmutable[] */
    private static function range(\DateTimeImmutable $first, int $length): array
    {
        $days = [];

        for ($i = 0; $i < $length; $i++) {
            $days[] = $first->modify("+$i days");
        }

        return $days;
    }

    /** A date without a time includes that whole day. Gives null for a value that is not a date. */
    private static function until(string $value, \DateTimeImmutable $start): ?\DateTimeImmutable
    {
        if (!preg_match('/^(\d{8})(?:T(\d{6})(Z?))?$/', $value, $m)) {
            return null;
        }

        $zone = ($m[3] ?? '') === 'Z' ? new \DateTimeZone('UTC') : $start->getTimezone();

        try {
            return new \DateTimeImmutable($m[1] . 'T' . ($m[2] ?? '235959'), $zone);
        } catch (\Exception) {
            return null;
        }
    }

    /** @return int[] */
    private static function numbers(string $list): array
    {
        return $list === '' ? [] : array_map('intval', explode(',', $list));
    }

    /** @return array<array{int, int}> Pairs of position (0 for every) and ISO weekday */
    private static function weekDays(string $list): array
    {
        preg_match_all('/([+-]?\d+)?(MO|TU|WE|TH|FR|SA|SU)/', $list, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $m): array => [(int) $m[1], self::DAYS[$m[2]]], $matches);
    }
}
