<?php

/**
 * @package    mod_ical_month
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace DamienAndre\Module\IcalMonth\Site\Calendar;

\defined('_JEXEC') or die;

/**
 * Places events in the weeks and days of a month.
 */
final class MonthGrid
{
    public readonly \DateTimeImmutable $from;

    public readonly \DateTimeImmutable $to;

    /**
     * @param   \DateTimeImmutable  $month     First day of the month, at midnight
     * @param   int                 $firstDay  First day of the week: 1 for Monday, 0 for Sunday
     */
    public function __construct(private \DateTimeImmutable $month, int $firstDay)
    {
        $last       = $month->modify('last day of this month');
        $this->from = $month->modify('-' . (((int) $month->format('w') - $firstDay + 7) % 7) . ' days');
        $this->to   = $last->modify('+' . (7 - ((int) $last->format('w') - $firstDay + 7) % 7) . ' days');
    }

    /**
     * Builds the weeks. Each day has its date, the bars of events that last several days, and its
     * other events. A bar row is null when empty, or has the event key and its span: the number of
     * days it covers from there in this week, or 0 when it started earlier in the week.
     *
     * @param   array  $events  Events with start, end and allDay
     */
    public function weeks(array $events): array
    {
        $events = array_map(static fn (array $e): array => $e + ['first' => self::firstDay($e), 'last' => self::lastDay($e)], $events);

        uasort($events, static fn (array $a, array $b): int => [$a['first'], $b['last'], !$a['allDay'], $a['start'], $a['summary']]
            <=> [$b['first'], $a['last'], !$b['allDay'], $b['start'], $b['summary']]);

        $weeks = [];

        for ($weekStart = $this->from; $weekStart < $this->to; $weekStart = $weekStart->modify('+7 days')) {
            $days = [];

            for ($i = 0; $i < 7; $i++) {
                $date   = $weekStart->modify("+$i days");
                $days[] = ['date' => $date, 'inMonth' => $date->format('Ym') === $this->month->format('Ym'), 'bars' => [], 'events' => []];
            }

            $first = $days[0]['date']->format('Y-m-d');
            $last  = $days[6]['date']->format('Y-m-d');

            foreach ($events as $key => $event) {
                if ($event['last'] < $first || $event['first'] > $last) {
                    continue;
                }

                $index = array_map(static fn (array $day): string => $day['date']->format('Y-m-d'), $days);
                $begin = (int) array_search(max($event['first'], $first), $index, true);
                $end   = (int) array_search(min($event['last'], $last), $index, true);

                if ($event['first'] === $event['last']) {
                    $days[$begin]['events'][] = $key;
                    continue;
                }

                $row = 0;

                while (array_filter(range($begin, $end), static fn (int $i): bool => isset($days[$i]['bars'][$row]))) {
                    $row++;
                }

                for ($i = $begin; $i <= $end; $i++) {
                    $days[$i]['bars'][$row] = [
                        'key'       => $key,
                        'span'      => $i === $begin ? $end - $begin + 1 : 0,
                        'continued' => $event['first'] < $first,
                        'continues' => $event['last'] > $last,
                    ];
                }
            }

            foreach ($days as &$day) {
                if ($day['bars']) {
                    $day['bars'] += array_fill(0, max(array_keys($day['bars'])) + 1, null);
                    ksort($day['bars']);
                }
            }

            unset($day);
            $weeks[] = $days;
        }

        return $weeks;
    }

    private static function firstDay(array $event): string
    {
        return $event['start']->format('Y-m-d');
    }

    /** An evening that ends after midnight belongs to the day it starts. */
    private static function lastDay(array $event): string
    {
        $seconds = $event['end']->getTimestamp() - $event['start']->getTimestamp();

        if (!$event['allDay'] && $seconds < 86400) {
            return self::firstDay($event);
        }

        return $event['end']->modify('-1 second')->format('Y-m-d');
    }
}
