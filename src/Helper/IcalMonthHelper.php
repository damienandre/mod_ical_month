<?php

/**
 * @package    mod_ical_month
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace DamienAndre\Module\IcalMonth\Site\Helper;

\defined('_JEXEC') or die;

use DamienAndre\Module\IcalMonth\Site\Calendar\MonthGrid;
use DamienAndre\Module\IcalMonth\Site\Ical\Feed;
use DamienAndre\Module\IcalMonth\Site\Ical\FeedStore;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Http\HttpFactory;
use Joomla\Registry\Registry;

class IcalMonthHelper
{
    /**
     * Answers index.php?option=com_ajax&module=ical_month&format=raw with the HTML of one month.
     *
     * Joomla finds the module only if the visitor may see it on the page given by Itemid.
     */
    public function getAjax(): string
    {
        $app    = Factory::getApplication();
        $module = ModuleHelper::getModuleById((string) $app->getInput()->getInt('id'));

        if (empty($module->id) || $module->module !== 'mod_ical_month') {
            $app->setHeader('status', 404, true);

            return '';
        }

        return ModuleHelper::renderRawModule($module, new Registry($module->params));
    }

    /**
     * Collects everything that the layout shows.
     */
    public function getMonth(Registry $params, CMSApplicationInterface $app, int $moduleId): array
    {
        $timezone = $this->timezone((string) $params->get('timezone'), (string) $app->get('offset', 'UTC'));
        $today    = new \DateTimeImmutable('today', $timezone);
        $current  = $today->modify('first day of this month');
        $earliest = $current->modify('-' . max(0, (int) $params->get('months_back', 12)) . ' months');
        $latest   = $current->modify('+' . max(0, (int) $params->get('months_ahead', 18)) . ' months');
        $month    = min(max($this->askedMonth($app, $timezone) ?? $current, $earliest), $latest);
        $grid     = new MonthGrid($month, (int) $params->get('first_day', 1));

        [$calendars, $events, $incomplete] = $this->load($params, $timezone, $grid);

        $previous = $month->modify('-1 month');
        $next     = $month->modify('+1 month');
        $itemId   = $app->getInput()->getInt('Itemid');

        return [
            'month'      => $month,
            'today'      => $today->format('Y-m-d'),
            'weeks'      => $grid->weeks($events),
            'events'     => $events,
            'calendars'  => $calendars,
            'incomplete' => $incomplete,
            'previous'   => $previous >= $earliest ? $this->link($previous) : null,
            'next'       => $next <= $latest ? $this->link($next) : null,
            'current'    => $month != $current ? $this->link($current) : null,
            'ajaxUrl'    => Route::_(
                'index.php?option=com_ajax&module=ical_month&format=raw&id=' . $moduleId . ($itemId ? '&Itemid=' . $itemId : ''),
                false
            ),
        ];
    }

    /**
     * Reads the month from the URL, as year=2027&month=1.
     *
     * com_content keeps a cached copy of an article for each value of these two parameters. With a
     * name of our own, it would show the month that was cached first.
     */
    private function askedMonth(CMSApplicationInterface $app, \DateTimeZone $timezone): ?\DateTimeImmutable
    {
        $year  = $app->getInput()->getInt('year');
        $month = $app->getInput()->getInt('month');

        // A list in the URL, such as year[]=2027, gives an array.
        if (!\is_int($year) || !\is_int($month) || $year < 1 || $year > 9999 || $month < 1 || $month > 12) {
            return null;
        }

        return new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $timezone);
    }

    /** Formats a date with the month and day names of the site language. */
    public static function date(\DateTimeImmutable $date, string $format): string
    {
        return (new Date($date->format('Y-m-d H:i:s'), $date->getTimezone()))->format($format, true);
    }

    /** Says when an event takes place, as briefly as its dates allow. */
    public static function when(array $event): string
    {
        $day   = Text::_('MOD_ICAL_MONTH_DAY_FORMAT');
        $time  = Text::_('MOD_ICAL_MONTH_TIME_FORMAT');
        $start = self::date($event['start'], $day);

        if ($event['allDay']) {
            $end = self::date($event['end']->modify('-1 day'), $day);

            return $start === $end ? $start : $start . ' – ' . $end;
        }

        $start .= ', ' . self::date($event['start'], $time);

        if ($event['end'] == $event['start']) {
            return $start;
        }

        $sameDay = $event['start']->format('Ymd') === $event['end']->format('Ymd');

        return $start . ' – ' . ($sameDay ? '' : self::date($event['end'], $day) . ', ') . self::date($event['end'], $time);
    }

    /** Makes a description safe to show. Google sends either plain text or simple HTML. */
    public static function description(string $text): string
    {
        if (preg_match('~</?(?:a|b|br|em|i|li|ol|p|span|strong|u|ul)(?:\s[^>]*)?/?>~i', $text)) {
            // Keep addresses such as <ann@example.org>, which the filter would take for a tag.
            $text   = preg_replace('~<([^\s<>"\'=]+(?:@|://)[^\s<>"\']*)>~', '&lt;$1&gt;', $text);
            $filter = InputFilter::getInstance(
                ['a', 'b', 'br', 'em', 'i', 'li', 'ol', 'p', 'span', 'strong', 'u', 'ul'],
                ['href'],
                InputFilter::ONLY_ALLOW_DEFINED_TAGS,
                InputFilter::ONLY_ALLOW_DEFINED_ATTRIBUTES
            );

            return nl2br($filter->clean($text, 'html'));
        }

        $html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = preg_replace('~\bhttps?://(?:(?!&quot;|&#039;|&lt;|&gt;)[^\s])+(?<![.,;:!?)])~i', '<a href="$0">$0</a>', $html);

        return nl2br($html);
    }

    /** Chooses black or white text, whichever reads better on a colour. */
    public static function textColor(string $color): string
    {
        $light = 0;

        foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
            $value  = hexdec(substr($color, 1 + 2 * $i, 2)) / 255;
            $light += $weight * ($value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4);
        }

        return $light > 0.179 ? '#000000' : '#ffffff';
    }

    private function load(Registry $params, \DateTimeZone $timezone, MonthGrid $grid): array
    {
        $calendars  = [];
        $events     = [];
        $incomplete = false;
        $rows       = array_map(static fn (mixed $row): object => (object) $row, array_values((array) $params->get('calendars', [])));
        $urls       = array_map(static fn (object $row): string => self::url((string) ($row->source ?? '')), $rows);
        $feeds      = $this->store(max(5, (int) $params->get('feed_cache', 60)) * 60)->getAll(array_filter($urls));

        foreach ($rows as $index => $row) {
            $url = $urls[$index];
            $ics = $feeds[$url] ?? null;

            if ($ics === null) {
                $incomplete = true;
                continue;
            }

            // One calendar that cannot be read must not hide the others.
            try {
                $feed  = new Feed($ics, $timezone);
                $found = $feed->between($grid->from, $grid->to);
            } catch (\Throwable $e) {
                self::log($url, $e);
                $incomplete = true;
                continue;
            }

            $color = (string) ($row->color ?? '');

            $calendars[$index] = [
                'name'  => trim((string) ($row->label ?? '')) ?: $feed->getName() ?: Text::_('MOD_ICAL_MONTH_UNNAMED'),
                'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : '#2952A3',
            ];

            foreach ($found as $event) {
                $events[] = $event + ['calendar' => $index];
            }
        }

        return [$calendars, $events, $incomplete];
    }

    /** Accepts the address of an ICS file or the ID of a public Google calendar. */
    public static function url(string $source): string
    {
        $source = trim($source);

        if (preg_match('~^(?:https?|webcal)://~i', $source)) {
            return preg_replace('~^webcal:~i', 'https:', $source);
        }

        return str_contains($source, '@')
            ? 'https://calendar.google.com/calendar/ical/' . rawurlencode($source) . '/public/basic.ics'
            : '';
    }

    /** Keeps the feeds in Joomla's cache, which must work even when the site's own cache is switched off. */
    private function store(int $maxAge): FeedStore
    {
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
            ->createCacheController('output', ['defaultgroup' => 'mod_ical_month', 'lifetime' => intdiv(FeedStore::KEEP, 60), 'caching' => true]);

        $download = static function (string $url, int $timeout): string {
            $response = (new HttpFactory())->getHttp(['follow_location' => true])->get($url, [], $timeout);

            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException('HTTP ' . $response->getStatusCode(), $response->getStatusCode());
            }

            return (string) $response->getBody();
        };

        return new FeedStore($cache, $download, self::log(...), $maxAge);
    }

    private static function log(string $url, \Throwable $error): void
    {
        Log::add('Cannot read ' . $url . ': ' . $error->getMessage(), Log::WARNING, 'mod_ical_month');
    }

    private function link(\DateTimeImmutable $month): string
    {
        $uri = clone Uri::getInstance();
        $uri->setVar('year', $month->format('Y'));
        $uri->setVar('month', $month->format('n'));

        return $uri->toString(['path', 'query']);
    }

    private function timezone(string $own, string $global): \DateTimeZone
    {
        try {
            return new \DateTimeZone($own ?: $global);
        } catch (\Exception) {
            return new \DateTimeZone('UTC');
        }
    }
}
