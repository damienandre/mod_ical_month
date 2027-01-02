<?php

/**
 * @package    mod_ical_month
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace DamienAndre\Module\IcalMonth\Site\Ical;

\defined('_JEXEC') or die;

/**
 * Reads an iCalendar (ICS) document and lists its events for a period.
 */
final class Feed
{
    private string $name = '';

    /** @var array<int, array<string, mixed>> */
    private array $events = [];

    public function __construct(string $ics, private \DateTimeZone $timezone)
    {
        $this->parse($ics);
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Lists the events that overlap a period, repeated events included.
     *
     * Each event has start, end (exclusive), allDay, summary, description and location. Dates are
     * in the time zone given to the constructor.
     *
     * @return array<int, array<string, mixed>>
     */
    public function between(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        // Moved or edited occurrences replace the one that the rule would give.
        $replaced = [];

        foreach ($this->events as $event) {
            if ($event['recurrenceId']) {
                $replaced[$event['uid']][self::key($event['recurrenceId'], $event['recurrenceIsDate'])] = true;
            }
        }

        $result = [];

        foreach ($this->events as $event) {
            if ($event['cancelled']) {
                continue;
            }

            $starts = [$event['start']];

            // An occurrence that starts before the period can still reach into it.
            $early  = $from->modify('-' . ($event['allDay'] ? $event['days'] : intdiv($event['seconds'], 86400) + 1) . ' days');

            if (!$event['recurrenceId'] && ($event['rrule'] !== '' || $event['rdate'])) {
                $starts = $event['rrule'] !== '' ? Recurrence::expand($event['start'], $event['rrule'], $to, $early) : $starts;
                $starts = array_merge($starts, $event['rdate']);
                $skip   = $replaced[$event['uid']] ?? [];
                $unique = [];

                foreach ($event['exdate'] as [$date, $isDate]) {
                    $skip[self::key($date, $isDate || $event['allDay'])] = true;
                }

                foreach ($starts as $start) {
                    $key = self::key($start, $event['allDay']);

                    // Some programs exclude a whole day, also for an event with a time.
                    if (!isset($skip[$key]) && !isset($skip[self::key($start, true)])) {
                        $unique[$key] = $start;
                    }
                }

                $starts = $unique;
            }

            foreach ($starts as $start) {
                // All-day events last whole days. Others last a fixed time, also when the clock changes.
                $end = $event['allDay']
                    ? $start->modify('+' . $event['days'] . ' days')
                    : $start->setTimestamp($start->getTimestamp() + $event['seconds']);

                if ($start >= $to || $end < $from || ($end == $from && $end > $start)) {
                    continue;
                }

                $result[] = [
                    'start'       => $start->setTimezone($this->timezone),
                    'end'         => $end->setTimezone($this->timezone),
                    'allDay'      => $event['allDay'],
                    'summary'     => $event['summary'],
                    'description' => $event['description'],
                    'location'    => $event['location'],
                ];
            }
        }

        return $result;
    }

    private static function key(\DateTimeImmutable $date, bool $isDate): string
    {
        return $isDate ? 'day ' . $date->format('Ymd') : (string) $date->getTimestamp();
    }

    private function parse(string $ics): void
    {
        // A long line continues on the next one, after a space or a tab.
        $ics   = preg_replace('/^\xEF\xBB\xBF|(?:\r\n|\n|\r)[ \t]/', '', $ics);
        $lines = preg_split('/\r\n|\n|\r/', $ics);
        $stack = [];
        $props = [];

        foreach ($lines as $line) {
            if (!preg_match('/^([A-Za-z0-9-]+)((?:;[^=:;]+=(?:"[^"]*"|[^":;]*))*):(.*)$/s', $line, $m)) {
                continue;
            }

            $name  = strtoupper($m[1]);
            $value = $m[3];

            if ($name === 'BEGIN') {
                $stack[] = strtoupper(trim($value));
                $props   = end($stack) === 'VEVENT' ? [] : $props;
            } elseif ($name === 'END') {
                if (array_pop($stack) === 'VEVENT') {
                    $this->addEvent($props);
                }
            } elseif (end($stack) === 'VCALENDAR' && $name === 'X-WR-CALNAME') {
                $this->name = self::unescape($value);
            } elseif (end($stack) === 'VEVENT') {
                $tzid           = preg_match('/;TZID=("?)([^";]+)\1/i', $m[2], $t) ? $t[2] : '';
                $props[$name][] = [$value, $tzid];
            }
        }
    }

    private function addEvent(array $props): void
    {
        $start = $this->dates($props['DTSTART'] ?? [])[0] ?? null;

        if (!$start) {
            return;
        }

        $allDay  = self::isDate($props['DTSTART'][0][0]);
        $end     = $this->dates($props['DTEND'] ?? [])[0] ?? null;
        $days    = 1;
        $seconds = 0;

        if (!$end && isset($props['DURATION'])) {
            try {
                $end = $start->add(new \DateInterval(ltrim(trim($props['DURATION'][0][0]), '+')));
            } catch (\Exception) {
                $end = null;
            }
        }

        if ($end && $allDay) {
            $days = max(1, (int) $start->diff($end)->format('%r%a'));
        } elseif ($end) {
            $seconds = max(0, $end->getTimestamp() - $start->getTimestamp());
        }

        $exdate = [];

        foreach ($props['EXDATE'] ?? [] as [$list, $tzid]) {
            foreach (explode(',', $list) as $value) {
                foreach ($this->dates([[$value, $tzid]]) as $date) {
                    $exdate[] = [$date, self::isDate($value)];
                }
            }
        }

        $rrule = $props['RRULE'][0][0] ?? '';

        if ($allDay) {
            // Some programs write the last day as midnight UTC, which is the day before in America.
            $rrule = preg_replace('/(UNTIL=\d{8})T000000Z?/i', '$1', $rrule);
        }

        $this->events[] = [
            'uid'              => $props['UID'][0][0] ?? '',
            'start'            => $start,
            'allDay'           => $allDay,
            'days'             => $days,
            'seconds'          => $seconds,
            'rrule'            => $rrule,
            'rdate'            => $this->dates($props['RDATE'] ?? []),
            'exdate'           => $exdate,
            'recurrenceId'     => $this->dates($props['RECURRENCE-ID'] ?? [])[0] ?? null,
            'recurrenceIsDate' => self::isDate($props['RECURRENCE-ID'][0][0] ?? ''),
            'cancelled'        => strtoupper(trim($props['STATUS'][0][0] ?? '')) === 'CANCELLED',
            'summary'          => trim(self::unescape($props['SUMMARY'][0][0] ?? '')),
            'description'      => trim(self::unescape($props['DESCRIPTION'][0][0] ?? '')),
            'location'         => trim(self::unescape($props['LOCATION'][0][0] ?? '')),
        ];
    }

    /** @return \DateTimeImmutable[] */
    private function dates(array $values): array
    {
        $dates = [];

        foreach ($values as [$list, $tzid]) {
            foreach (explode(',', $list) as $value) {
                if (!preg_match('/^(\d{8})(?:T(\d{6})(Z?))?/', trim($value), $m)) {
                    continue;
                }

                // A date without a time is that day wherever the reader is.
                $zone = match (true) {
                    !isset($m[2])   => $this->timezone,
                    $m[3] === 'Z'   => new \DateTimeZone('UTC'),
                    default         => $this->zone($tzid),
                };

                try {
                    $dates[] = new \DateTimeImmutable($m[1] . 'T' . ($m[2] ?? '000000'), $zone);
                } catch (\Exception) {
                    continue;
                }
            }
        }

        return $dates;
    }

    private function zone(string $tzid): \DateTimeZone
    {
        if ($tzid === '') {
            return $this->timezone;
        }

        try {
            return new \DateTimeZone($tzid);
        } catch (\Exception) {
            // Outlook writes Windows names, such as "Romance Standard Time".
            $iana = class_exists(\IntlTimeZone::class) ? \IntlTimeZone::getIDForWindowsID($tzid) : false;

            return $iana ? new \DateTimeZone($iana) : $this->timezone;
        }
    }

    private static function isDate(string $value): bool
    {
        return (bool) preg_match('/^\d{8}$/', trim($value));
    }

    private static function unescape(string $value): string
    {
        return preg_replace_callback('/\\\\(.)/s', static fn (array $m): string => strtolower($m[1]) === 'n' ? "\n" : $m[1], $value);
    }
}
