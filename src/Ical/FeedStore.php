<?php

/**
 * @package    mod_ical_month
 * @copyright  (C) 2027 Damien André
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace DamienAndre\Module\IcalMonth\Site\Ical;

\defined('_JEXEC') or die;

/**
 * Keeps a copy of each feed, and asks for a new one when the copy is too old.
 */
final class FeedStore
{
    /** Seconds that the last good copy may be shown when the calendar service does not answer. */
    public const KEEP = 30 * 86400;

    /** Seconds to wait before asking again after a failure. */
    private const RETRY = 300;

    /** Seconds that other visitors get the old copy while one request asks for a new one. */
    private const LEASE = 30;

    /** Seconds to wait for an answer. */
    private const TIMEOUT = 8;

    /** HTTP answers that mean that the calendar was removed or made private. */
    private const GONE = [401, 403, 404, 410];

    private bool $failed = false;

    /**
     * @param   object    $cache     Has get($key) and store($value, $key), like Joomla's output cache
     * @param   \Closure  $download  Gets an address and a timeout. Returns the text, or throws an
     *                               exception that has the HTTP status as its code, if there is one
     * @param   \Closure  $log       Gets the address and the error of a failed download
     * @param   int       $maxAge    Seconds before a copy is too old
     */
    public function __construct(
        private object $cache,
        private \Closure $download,
        private \Closure $log,
        private int $maxAge
    ) {
    }

    /** Returns the feed, or null when there is neither an answer nor a copy that may be shown. */
    public function get(string $url): ?string
    {
        $key  = md5($url);
        $copy = $this->copy($key);

        if ($copy['expires'] > time()) {
            return $copy['ics'];
        }

        if ($copy['ics'] !== null) {
            // After one failure, leave the other refreshes to the next visitors, so that nobody waits for several.
            if ($this->failed) {
                return $copy['ics'];
            }

            $this->cache->store(['expires' => time() + self::LEASE] + $copy, $key);
        }

        try {
            $ics = ($this->download)($url, self::TIMEOUT);

            if (!str_contains($ics, 'BEGIN:VCALENDAR')) {
                throw new \RuntimeException('Not an ICS file');
            }

            $copy = ['ics' => $ics, 'fetched' => time(), 'expires' => time() + $this->maxAge];
        } catch (\Throwable $e) {
            ($this->log)($url, $e);
            $this->failed = true;
            $other        = $this->copy($key);

            // Another visitor may have had an answer in the meantime.
            if ($other['fetched'] > $copy['fetched']) {
                return $other['ics'];
            }

            if (\in_array($e->getCode(), self::GONE, true) || $copy['fetched'] < time() - self::KEEP) {
                $copy['ics'] = null;
            }

            $copy['expires'] = time() + self::RETRY;
        }

        $this->cache->store($copy, $key);

        return $copy['ics'];
    }

    private function copy(string $key): array
    {
        $copy = $this->cache->get($key);

        return (\is_array($copy) ? $copy : []) + ['ics' => null, 'fetched' => 0, 'expires' => 0];
    }
}
