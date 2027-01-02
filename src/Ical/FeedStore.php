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
    /** Seconds to wait before asking again after a failure. */
    private const RETRY = 300;

    /** Seconds that other visitors get the old copy while one request asks for a new one. */
    private const LEASE = 30;

    /** Seconds to wait for an answer, with and without an old copy to show instead. */
    private const TIMEOUT_WITH_COPY = 3;

    private const TIMEOUT = 8;

    /**
     * @param   object    $cache     Has get($key) and store($value, $key), like Joomla's output cache
     * @param   \Closure  $download  Gets an address and a timeout, and returns the text or throws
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

    /** Returns the feed, or null when there is neither an answer nor an old copy. */
    public function get(string $url): ?string
    {
        $key  = md5($url);
        $copy = $this->cache->get($key);
        $copy = \is_array($copy) ? $copy : ['ics' => null, 'expires' => 0];

        if ($copy['expires'] > time()) {
            return $copy['ics'];
        }

        $this->cache->store(['ics' => $copy['ics'], 'expires' => time() + self::LEASE], $key);

        try {
            $ics = ($this->download)($url, $copy['ics'] === null ? self::TIMEOUT : self::TIMEOUT_WITH_COPY);

            if (!str_contains($ics, 'BEGIN:VCALENDAR')) {
                throw new \RuntimeException('Not an ICS file');
            }

            $copy = ['ics' => $ics, 'expires' => time() + $this->maxAge];
        } catch (\Throwable $e) {
            ($this->log)($url, $e);
            $copy['expires'] = time() + self::RETRY;
        }

        $this->cache->store($copy, $key);

        return $copy['ics'];
    }
}
