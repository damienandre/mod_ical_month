<?php

/**
 * @package    mod_ical_month
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use DamienAndre\Module\IcalMonth\Site\Helper\IcalMonthHelper;
use Joomla\CMS\Language\Text;

/**
 * @var \Joomla\CMS\Application\SiteApplication $app
 * @var \stdClass                               $module
 * @var \Joomla\Registry\Registry               $params
 * @var \DateTimeImmutable                      $month
 * @var string                                  $today
 * @var array                                   $weeks
 * @var array                                   $events
 * @var array                                   $calendars
 * @var bool                                    $incomplete
 * @var ?string                                 $previous
 * @var ?string                                 $next
 * @var ?string                                 $current
 * @var string                                  $ajaxUrl
 */

$wa = $app->getDocument()->getWebAssetManager();
$wa->getRegistry()->addExtensionRegistryFile('mod_ical_month');
$wa->useStyle('mod_ical_month')->useScript('mod_ical_month');

$e      = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$id     = 'ical-month-' . $module->id;
$time   = Text::_('MOD_ICAL_MONTH_TIME_FORMAT');
$style  = static fn (array $event): string => '--im-color:' . $calendars[$event['calendar']]['color']
    . ';--im-text:' . IcalMonthHelper::textColor($calendars[$event['calendar']]['color']);
$title  = static fn (array $event): string => $event['summary'] !== '' ? $event['summary'] : Text::_('MOD_ICAL_MONTH_UNTITLED');
$shown  = [];

// The button that opens the details of an event.
$button = static function (int $key, string $class = '', string $extra = '') use ($events, $e, $id, $time, $style, $title): string {
    $event = $events[$key];
    $clock = $event['allDay'] ? '' : '<span class="ical-month__time">' . $e(IcalMonthHelper::date($event['start'], $time)) . '</span> ';

    return '<button type="button" class="ical-month__event' . ($event['allDay'] ? ' is-all-day' : '') . $class . '" style="' . $style($event) . $extra . '"'
        . ' data-calendar="' . $event['calendar'] . '" popovertarget="' . $id . '-event-' . $key . '">' . $clock . $e($title($event)) . '</button>';
};

$arrow = static function (?string $url, string $target, string $label, string $icon) use ($e): string {
    return $url === null
        ? '<span class="btn btn-outline-secondary disabled" aria-hidden="true">' . $icon . '</span>'
        : '<a class="btn btn-outline-secondary" rel="nofollow" href="' . $e($url) . '" data-month="' . $target . '" aria-label="' . $e($label) . '">' . $icon . '</a>';
};
?>
<div class="ical-month" id="<?php echo $id; ?>" data-url="<?php echo $e($ajaxUrl); ?>">
    <div class="ical-month__bar">
        <h3 class="ical-month__title" aria-live="polite"><?php echo $e(IcalMonthHelper::date($month, 'F Y')); ?></h3>
        <div class="ical-month__nav">
            <?php if ($current !== null) : ?>
                <a class="btn btn-outline-secondary" rel="nofollow" href="<?php echo $e($current); ?>" data-month="<?php echo substr($today, 0, 7); ?>"><?php echo Text::_('MOD_ICAL_MONTH_TODAY'); ?></a>
            <?php endif; ?>
            <?php echo $arrow($previous, $month->modify('-1 month')->format('Y-m'), Text::_('MOD_ICAL_MONTH_PREVIOUS'), '‹'); ?>
            <?php echo $arrow($next, $month->modify('+1 month')->format('Y-m'), Text::_('MOD_ICAL_MONTH_NEXT'), '›'); ?>
        </div>
    </div>

    <?php if ($incomplete) : ?>
        <p class="alert alert-warning"><?php echo Text::_('MOD_ICAL_MONTH_INCOMPLETE'); ?></p>
    <?php endif; ?>

    <?php if ($calendars && $params->get('show_legend', 1)) : ?>
        <ul class="ical-month__legend">
            <?php foreach ($calendars as $index => $calendar) : ?>
                <li><label style="--im-color:<?php echo $calendar['color']; ?>">
                    <input type="checkbox" value="<?php echo $index; ?>" checked hidden>
                    <span class="ical-month__dot"></span><?php echo $e($calendar['name']); ?>
                </label></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <table class="ical-month__grid">
        <thead>
            <tr>
                <?php foreach ($weeks[0] as $day) : ?>
                    <th scope="col"><abbr title="<?php echo $e(IcalMonthHelper::date($day['date'], 'l')); ?>"><?php echo $e(IcalMonthHelper::date($day['date'], 'D')); ?></abbr></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($weeks as $week) : ?>
                <tr>
                    <?php foreach ($week as $day) : ?>
                        <?php $date = $day['date']->format('Y-m-d'); ?>
                        <td class="<?php echo ($day['inMonth'] ? '' : 'is-outside') . ($date === $today ? ' is-today' : ''); ?>">
                            <time class="ical-month__day" datetime="<?php echo $date; ?>"<?php echo $date === $today ? ' aria-current="date"' : ''; ?>><?php echo $day['date']->format('j'); ?></time>
                            <?php foreach ($day['bars'] as $bar) : ?>
                                <?php if ($bar && $bar['span']) : ?>
                                    <?php $shown[$bar['key']] = true; ?>
                                    <?php echo $button($bar['key'], ' is-bar' . ($bar['continued'] ? ' is-continued' : '') . ($bar['continues'] ? ' continues' : ''), ';--im-span:' . $bar['span']); ?>
                                <?php else : ?>
                                    <span class="ical-month__space"></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php foreach ($day['events'] as $key) : ?>
                                <?php $shown[$key] = true; ?>
                                <?php echo $button($key); ?>
                            <?php endforeach; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php // Narrow screens get this list instead of the grid. ?>
    <ol class="ical-month__list">
        <?php $empty = true; ?>
        <?php foreach (array_merge(...$weeks) as $day) : ?>
            <?php $keys = array_merge(array_column(array_filter($day['bars']), 'key'), $day['events']); ?>
            <?php if (!$day['inMonth'] || !$keys) : ?>
                <?php continue; ?>
            <?php endif; ?>
            <?php $empty = false; ?>
            <li<?php echo $day['date']->format('Y-m-d') === $today ? ' class="is-today"' : ''; ?>>
                <span class="ical-month__date"><?php echo $e(IcalMonthHelper::date($day['date'], 'l j')); ?></span>
                <?php foreach ($keys as $key) : ?>
                    <?php echo $button($key); ?>
                <?php endforeach; ?>
            </li>
        <?php endforeach; ?>
        <?php if ($empty) : ?>
            <li class="ical-month__none"><?php echo Text::_('MOD_ICAL_MONTH_NO_EVENTS'); ?></li>
        <?php endif; ?>
    </ol>

    <?php foreach (array_keys($shown) as $key) : ?>
        <?php $event = $events[$key]; ?>
        <div class="ical-month__details" id="<?php echo $id . '-event-' . $key; ?>" style="<?php echo $style($event); ?>" popover role="dialog" aria-labelledby="<?php echo $id . '-title-' . $key; ?>">
            <button type="button" class="btn-close" popovertarget="<?php echo $id . '-event-' . $key; ?>" popovertargetaction="hide" aria-label="<?php echo $e(Text::_('JCLOSE')); ?>"></button>
            <h4 id="<?php echo $id . '-title-' . $key; ?>"><?php echo $e($title($event)); ?></h4>
            <p><?php echo $e(IcalMonthHelper::when($event)); ?></p>
            <?php if ($event['location'] !== '') : ?>
                <p class="ical-month__place"><?php echo nl2br($e($event['location'])); ?></p>
            <?php endif; ?>
            <?php if ($event['description'] !== '') : ?>
                <div class="ical-month__description"><?php echo IcalMonthHelper::description($event['description']); ?></div>
            <?php endif; ?>
            <p class="ical-month__calendar"><span class="ical-month__dot"></span><?php echo $e($calendars[$event['calendar']]['name']); ?></p>
        </div>
    <?php endforeach; ?>
</div>
