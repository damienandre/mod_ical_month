/**
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Changes month without reloading the page, and hides calendars from the legend.
 * Without this script, the month links still work and every calendar is shown.
 */
(() => {
  const setup = (root) => {
    const hidden = new Set();
    let request = null;

    const applyFilter = () => {
      root.querySelectorAll('[data-calendar]').forEach((event) => {
        event.hidden = hidden.has(event.dataset.calendar);
      });
      root.querySelectorAll('.ical-month__list li:not(.ical-month__none)').forEach((day) => {
        day.hidden = !day.querySelector('[data-calendar]:not([hidden])');
      });
    };

    const prepare = () => {
      root.querySelectorAll('.ical-month__legend input').forEach((box) => {
        box.hidden = false;
        box.checked = !hidden.has(box.value);
      });
      // The links that came with a new month lead to the address it was fetched from.
      root.querySelectorAll('a[data-month]').forEach((link) => {
        const url = new URL(window.location.href);
        url.searchParams.set('calmonth', link.dataset.month);
        link.href = url.href;
      });
      applyFilter();
    };

    const load = async (link) => {
      request?.abort();
      request = new AbortController();
      const { signal } = request;
      const url = new URL(root.dataset.url, window.location.href);
      url.searchParams.set('calmonth', link.dataset.month);
      root.setAttribute('aria-busy', 'true');

      try {
        const response = await fetch(url, { signal });
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fresh = html.getElementById(root.id);

        if (!response.ok || !fresh) {
          throw new Error(`HTTP ${response.status}`);
        }

        const label = link.getAttribute('aria-label');
        root.replaceChildren(...fresh.childNodes);
        prepare();
        root.removeAttribute('aria-busy');

        // Keep the keyboard on the same arrow.
        const links = [...root.querySelectorAll('a[data-month]')];
        (links.find((item) => item.getAttribute('aria-label') === label) ?? links[0])?.focus({ preventScroll: true });
      } catch (error) {
        if (!signal.aborted) {
          window.location.href = link.href;
        }
      }
    };

    root.addEventListener('click', (event) => {
      const link = event.target.closest('a[data-month]');

      if (link && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
        event.preventDefault();
        load(link);
      }
    });

    root.addEventListener('change', (event) => {
      if (event.target.closest('.ical-month__legend')) {
        hidden[event.target.checked ? 'delete' : 'add'](event.target.value);
        applyFilter();
      }
    });

    prepare();
  };

  document.querySelectorAll('.ical-month').forEach(setup);
})();
