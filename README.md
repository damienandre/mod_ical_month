# mod_ical_month

A Joomla module that shows public calendars in a month view, as part of the page rather than in an iframe.

- Reads any number of Google calendars or ICS files and shows them together, each in its own colour.
- Needs no API key and no Google account: it reads the public ICS address of each calendar.
- Shows repeated events, including moved and cancelled occurrences.
- Opens the details of an event on a click, and turns into a list on narrow screens.
- Visitors can hide a calendar from the legend, and change month without reloading the page.
- Available in English, French and Dutch.

Requires Joomla 5 or 6 and PHP 8.1 or later.

## Install

1. On GitHub, choose **Code**, then **Download ZIP**.
2. In Joomla, go to **System**, **Install: Extensions**, **Upload Package File**, and drop the ZIP there.
3. Go to **Content**, **Site Modules**, **New**, and choose **iCal Month**.
4. Add your calendars. For a Google calendar, enter the **Calendar ID** found in its settings under *Integrate calendar*. The calendar must be public.

To show the module inside an article, type `{loadmoduleid 123}` in the article, with the ID of your module. Assign the module to that page, or to all pages.

## Good to know

- The module keeps a copy of each calendar for 60 minutes (see *Refresh Interval*). To see a change at once, clear the `mod_ical_month` cache in **System**, **Clear Cache**. Google may take longer to update its own ICS files.
- If a calendar does not answer, the last copy is shown for up to 30 days. A calendar that was removed or made private disappears at the next refresh.
- To change the display, make a template override of `mod_ical_month`.

## Develop

`php tests/run.php` checks the calendar code without Joomla. `php tests/joomla.php /path/to/joomla` checks the code that uses Joomla's classes.

## License

GNU General Public License version 3 or later. See [LICENSE](LICENSE).
