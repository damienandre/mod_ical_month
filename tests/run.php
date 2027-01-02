<?php

/**
 * Checks the calendar code without Joomla. Run with: php tests/run.php
 *
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

use DamienAndre\Module\IcalMonth\Site\Calendar\MonthGrid;
use DamienAndre\Module\IcalMonth\Site\Ical\Feed;
use DamienAndre\Module\IcalMonth\Site\Ical\FeedStore;
use DamienAndre\Module\IcalMonth\Site\Ical\Recurrence;

define('_JEXEC', 1);

require __DIR__ . '/../src/Ical/Recurrence.php';
require __DIR__ . '/../src/Ical/Feed.php';
require __DIR__ . '/../src/Ical/FeedStore.php';
require __DIR__ . '/../src/Calendar/MonthGrid.php';

$tz       = new DateTimeZone('Europe/Brussels');
$at       = static fn (string $text): DateTimeImmutable => new DateTimeImmutable($text, $tz);
$failures = 0;

$same = static function (string $what, mixed $expected, mixed $actual) use (&$failures): void {
    $ok = $expected === $actual;
    $failures += $ok ? 0 : 1;
    echo $ok ? 'ok    ' : 'FAIL  ', $what, "\n";

    if (!$ok) {
        echo '  expected ', json_encode($expected), "\n  actual   ", json_encode($actual), "\n";
    }
};

// Recurrence
$dates = static fn (string $start, string $rule, string $to = '2030-01-01'): string => implode(' ', array_map(
    static fn (DateTimeImmutable $date): string => $date->format('md'),
    Recurrence::expand($at($start), $rule, $at($to))
));
$same('weekly on two days', '0104 0108 0111 0115', $dates('2027-01-04', 'FREQ=WEEKLY;BYDAY=MO,FR;COUNT=4'));
$same('first Friday of the month', '0101 0205 0305', $dates('2027-01-01', 'FREQ=MONTHLY;BYDAY=1FR;COUNT=3'));
$same('last Friday of the month', '0129 0226 0326', $dates('2027-01-29', 'FREQ=MONTHLY;BYDAY=-1FR;UNTIL=20270401T000000Z'));
$same('the 31st skips short months', '0131 0331 0531', $dates('2027-01-31', 'FREQ=MONTHLY;COUNT=3'));
$same('29 February skips common years', '0229 0229', $dates('2024-02-29', 'FREQ=YEARLY', '2030-01-01'));
$same('UNTIL includes its day', '0101 0102 0103', $dates('2027-01-01', 'FREQ=DAILY;UNTIL=20270103'));
$same('unsupported rule gives the first date', '0101', $dates('2027-01-01', 'FREQ=HOURLY;COUNT=5'));
$same('invalid UNTIL gives the first date', '0101 | 0101', $dates('2027-01-01', 'FREQ=DAILY;UNTIL=20271399') . ' | ' . $dates('2027-01-01', 'FREQ=DAILY;UNTIL=soon'));

$rules = [
    'FREQ=DAILY;INTERVAL=3', 'FREQ=WEEKLY;INTERVAL=2;BYDAY=MO,SU;WKST=SU', 'FREQ=MONTHLY;INTERVAL=5;BYDAY=-1FR',
    'FREQ=MONTHLY;BYMONTHDAY=31', 'FREQ=YEARLY;INTERVAL=3', 'FREQ=DAILY;COUNT=900', 'FREQ=WEEKLY;UNTIL=20270210',
];

foreach ($rules as $rule) {
    $from = $at('2027-02-01');
    $late = static fn (array $list): array => array_values(array_filter($list, static fn (DateTimeImmutable $date): bool => $date >= $from));
    $all  = Recurrence::expand($at('2024-01-31 19:30'), $rule, $at('2031-01-01'));
    $same("skipping ahead keeps the dates: $rule", true, $late($all) == $late(Recurrence::expand($at('2024-01-31 19:30'), $rule, $at('2031-01-01'), $from)));
}

// Feed
$event = static fn (string ...$lines): string => "BEGIN:VEVENT\r\n" . implode("\r\n", $lines) . "\r\nEND:VEVENT\r\n";
$ics   = "BEGIN:VCALENDAR\r\nX-WR-CALNAME:Club\\, Namur\r\n"
    . $event('UID:a', 'DTSTART;TZID=Europe/Brussels:20270319T193000', 'DTEND;TZID=Europe/Brussels:20270319T230000',
        'RRULE:FREQ=WEEKLY;COUNT=4', 'EXDATE;TZID=Europe/Brussels:20270326T193000', 'SUMMARY:Open eve', ' ning',
        'BEGIN:VALARM', 'DESCRIPTION:Not this one', 'END:VALARM')
    . $event('UID:a', 'RECURRENCE-ID;TZID=Europe/Brussels:20270402T193000', 'DTSTART:20270403T120000Z', 'DTEND:20270403T130000Z', 'SUMMARY:Moved')
    . $event('UID:b', 'DTSTART;VALUE=DATE:20270327', 'DTEND;VALUE=DATE:20270330', 'SUMMARY:Tournament')
    . $event('UID:c', 'DTSTART;VALUE=DATE:20270327', 'STATUS:CANCELLED', 'SUMMARY:Cancelled')
    . $event('UID:d', 'DTSTART;TZID=Romance Standard Time:20270320T100000', 'DURATION:PT90M', 'SUMMARY:Lesson')
    . "END:VCALENDAR\r\n";
$feed  = new Feed($ics, $tz);
$list  = array_map(
    static fn (array $e): string => $e['start']->format('md Hi') . '-' . $e['end']->format('md Hi') . ' ' . $e['summary'] . $e['description'],
    $feed->between($at('2027-03-01'), $at('2027-05-01'))
);
$same('calendar name', 'Club, Namur', $feed->getName());
$same('events, across a clock change', [
    '0319 1930-0319 2300 Open evening',
    '0409 1930-0409 2300 Open evening',
    '0403 1400-0403 1500 Moved',
    '0327 0000-0330 0000 Tournament',
    '0320 1000-0320 1130 Lesson',
], $list);
$same('an event that ended at midnight is over', 0, count($feed->between($at('2027-03-30'), $at('2027-04-01'))));

$days = static fn (string ...$lines): array => array_map(
    static fn (array $e): string => $e['start']->format('md'),
    (new Feed("\u{FEFF}BEGIN:VCALENDAR\r\nX-WR-CALNAME:Marked\r\n" . $event(...$lines), $tz))->between($at('2027-01-01'), $at('2027-02-01'))
);
$same('a whole day excluded from an event with a time', ['0104', '0106'], $days(
    'DTSTART;TZID=Europe/Brussels:20270104T100000', 'RRULE:FREQ=DAILY;COUNT=3', 'EXDATE;VALUE=DATE:20270105'
));
$same('a long repeated event that began before the period', ['1227'], $days('DTSTART;VALUE=DATE:20201227', 'DTEND;VALUE=DATE:20210106', 'RRULE:FREQ=YEARLY'));
$same('a byte order mark does not hide the name', 'Marked', (new Feed("\u{FEFF}BEGIN:VCALENDAR\r\nX-WR-CALNAME:Marked\r\nEND:VCALENDAR", $tz))->getName());

$west = new DateTimeZone('America/New_York');
foreach (['20270106', '20270106T000000Z', '20270107T045959Z'] as $until) {
    $feed = new Feed("BEGIN:VCALENDAR\r\n" . $event('DTSTART;VALUE=DATE:20270104', "RRULE:FREQ=DAILY;UNTIL=$until"), $west);
    $same("last day of an all-day series in New York, UNTIL=$until", 3, count($feed->between(new DateTimeImmutable('2027-01-01', $west), new DateTimeImmutable('2027-02-01', $west))));
}

// Copies of feeds
$cache = new class () {
    public array $data = [];

    public function get(string $key): mixed
    {
        return $this->data[$key] ?? false;
    }

    public function store(mixed $value, string $key): void
    {
        $this->data[$key] = $value;
    }
};
$old    = "BEGIN:VCALENDAR\r\nOLD";
$new    = "BEGIN:VCALENDAR\r\nNEW";
$answer = $old;
$calls  = [];
$shown  = null;
$reply  = static function (string $url, int $timeout) use (&$answer, &$calls, &$shown, $cache): string {
    $calls[] = $url;
    // What another visitor finds during the download: text, or false when they have to ask too.
    $copy  = $cache->data[md5($url)] ?? ['expires' => 0];
    $shown = $copy['expires'] > time() ? $copy['ics'] : false;

    return is_string($answer) ? $answer : throw new RuntimeException('Failed', $answer);
};
$store  = static fn (): FeedStore => new FeedStore($cache, $reply, static function (): void {
}, 3600);
$get = static fn (string $url): ?string => $store()->getAll([$url])[$url];
$age = static function (string $url, int $seconds) use ($cache): void {
    $cache->data[md5($url)] = ['expires' => 0, 'fetched' => time() - $seconds] + $cache->data[md5($url)];
};

$same('the first download', [$old, false], [$get('u'), $shown]);
$same('a fresh copy is not read again', [$old, ['u']], [$get('u'), $calls]);

$age('u', 4000);
$answer = 503;
$same('no answer: the old copy, also for others', [$old, $old], [$get('u'), $shown]);
$calls = [];
$same('a failure is not asked again at once', [$old, []], [$get('u'), $calls]);

$age('u', 4000);
$answer = '<html>';
$same('a wrong answer: the old copy', $old, $get('u'));

$age('u', 4000);
$answer = $new;
$same('a new answer after failures', $new, $get('u'));

$age('u', FeedStore::KEEP - 100);
$answer = 503;
$get('u');
$age('u', FeedStore::KEEP + 100);
$same('a copy that is too old is dropped', null, $get('u'));

foreach ([403, 404, 410] as $status) {
    $cache->data = [];
    $answer      = $old;
    $get('u');
    $age('u', 4000);
    $answer = $status;
    $same("HTTP $status: the calendar is gone", null, $get('u'));
}

// Each address has its own answer from here: text, or the code of a failure.
$answers = ['a' => $old, 'b' => $old];
$calls   = [];
$reply   = static function (string $url) use (&$answers, &$calls): string {
    $calls[] = $url;

    return is_string($answers[$url]) ? $answers[$url] : throw new RuntimeException('Failed', $answers[$url]);
};
$visit   = static fn (array $urls): array => (new FeedStore($cache, $reply, static function (): void {
}, 3600))->getAll($urls);
// Lets time pass, without changing which copy waits longest.
$later = static function (int $seconds) use ($cache): void {
    foreach ($cache->data as &$copy) {
        $copy['expires'] -= $seconds;
        $copy['fetched'] -= $seconds;
    }
};

$cache->data = [];
$visit(['a', 'b']);
$later(4000);
$answers = ['a' => 0, 'b' => $new];
$calls   = [];
$same('nobody waits for a second feed', [['a' => $old, 'b' => $old], ['a']], [$visit(['a', 'b']), $calls]);
$later(4000);
$same('the feed that was skipped goes first', $new, $visit(['a', 'b'])['b']);

foreach ([0, 28, 404, 503] as $code) {
    $cache->data = [];
    $answers     = ['a' => $old, 'b' => $old];
    $visit(['a', 'b']);
    $answers['a'] = $code;
    $behind       = 0;
    $most         = 0;

    for ($i = 1; $i <= 50; $i++) {
        $later(4000);
        $answers['b'] = "BEGIN:VCALENDAR\r\n$i";
        $behind       = $visit(['a', 'b'])['b'] === $answers['b'] ? 0 : $behind + 1;
        $most         = max($most, $behind);
    }

    $same("a feed that keeps failing ($code) does not hold up the next one", $code < 100 ? 1 : 0, $most);
}

$cache->data = [];
$answers     = ['a' => $old];
$visit(['a']);
$later(4000);
$answers = ['a' => 0, 'c' => $new];
$same('a feed without a copy is asked for anyway', $new, $visit(['a', 'c'])['c']);

$race = new FeedStore($cache, static function () use ($cache, $new): string {
    $cache->store(['ics' => $new, 'fetched' => time(), 'expires' => time() + 3600], md5('r'));

    throw new RuntimeException('Failed', 404);
}, static function (): void {
}, 3600);
$same('a failure does not replace the answer of another visitor', [$new, $new], [$race->getAll(['r'])['r'], $cache->data[md5('r')]['ics']]);

// Month grid
$grid = new MonthGrid($at('2027-01-01'), 1);
$same('Monday first', '2026-12-28 2027-02-01', $grid->from->format('Y-m-d') . ' ' . $grid->to->format('Y-m-d'));
$same('Sunday first', '2026-12-27', (new MonthGrid($at('2027-01-01'), 0))->from->format('Y-m-d'));

$weeks = $grid->weeks([
    ['start' => $at('2027-01-08'), 'end' => $at('2027-01-13'), 'allDay' => true, 'summary' => 'Long'],
    ['start' => $at('2027-01-09'), 'end' => $at('2027-01-11'), 'allDay' => true, 'summary' => 'Overlap'],
    ['start' => $at('2027-01-08 20:00'), 'end' => $at('2027-01-09 01:00'), 'allDay' => false, 'summary' => 'Late'],
]);
$same('bar starts', 3, $weeks[1][4]['bars'][0]['span']);
$same('bar goes on next week', [2, true, false], [$weeks[2][0]['bars'][0]['span'], $weeks[2][0]['bars'][0]['continued'], $weeks[2][0]['bars'][0]['continues']]);
$same('overlapping bar takes the next row', 1, $weeks[1][5]['bars'][1]['key']);
$same('late evening stays on its day', [[2], []], [$weeks[1][4]['events'], $weeks[1][5]['events']]);

echo $failures ? "\n$failures failed\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
