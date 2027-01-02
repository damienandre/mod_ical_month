<?php

/**
 * Checks the code that needs Joomla's own classes. Run with: php tests/joomla.php /path/to/joomla
 *
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

use DamienAndre\Module\IcalMonth\Site\Helper\IcalMonthHelper;

define('_JEXEC', 1);
define('JPATH_BASE', $argv[1]);

require JPATH_BASE . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require __DIR__ . '/../src/Helper/IcalMonthHelper.php';

$failures = 0;
$same     = static function (string $what, string $expected, string $actual) use (&$failures): void {
    $failures += $expected === $actual ? 0 : 1;
    echo $expected === $actual ? "ok    $what\n" : "FAIL  $what\n  expected $expected\n  actual   $actual\n";
};
$text = IcalMonthHelper::description(...);

$same('plain address', 'Ann &lt;ann@example.org&gt; or Bob', $text('Ann <ann@example.org> or Bob'));
$same('plain link', 'See <a href="https://ok.be/x?a=1&amp;b=2">https://ok.be/x?a=1&amp;b=2</a>.', $text('See https://ok.be/x?a=1&b=2.'));
$same('invalid UTF-8', "Caf\u{FFFD}", $text("Caf\xe9"));
$same('HTML link', '<b>Go</b> <a href="https://ok.be/?a=1&amp;b=2">here</a>', $text('<b>Go</b> <a href="https://ok.be/?a=1&amp;b=2">here</a>'));
$same('address inside HTML', '<b>Ann</b> &lt;ann@example.org&gt; &lt;https://ok.be/x&gt;', $text('<b>Ann</b> <ann@example.org> <https://ok.be/x>'));
$same('scripts', '<b>x</b><a>bad</a>', $text('<b onclick="x()">x</b><img src=x onerror=alert(1)><a href="javascript:alert(1)">bad</a>'));
$same('tag dressed up as an address', '<b>x</b>', $text('<b>x</b><img/src=x/onerror=alert(1)//a@b>'));

$same('calendar ID', 'https://calendar.google.com/calendar/ical/a%40group.calendar.google.com/public/basic.ics', IcalMonthHelper::url(' a@group.calendar.google.com '));
$same('webcal address', 'https://example.org/a.ics', IcalMonthHelper::url('webcal://example.org/a.ics'));
$same('other text', '', IcalMonthHelper::url('file:///etc/passwd'));

$same('text on a dark colour', '#ffffff', IcalMonthHelper::textColor('#2952A3'));
$same('text on a light colour', '#000000', IcalMonthHelper::textColor('#AB8B00'));

echo $failures ? "\n$failures failed\n" : "\nAll passed\n";
exit($failures ? 1 : 0);
