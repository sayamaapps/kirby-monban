<?php

namespace Sayamaapps\Monban;

use Kirby\Cache\FileCache;
use Kirby\Cms\App;
use Throwable;

/**
 * Deletes what has expired from the plugin's cache folder. Kirby's file cache
 * removes an expired entry only when the same entry is read again, and nobody
 * reads a used challenge or the counter of a one-time visitor a second time.
 * Other cache types drop expired entries themselves.
 *
 * Runs when a form is printed and when an attempt is counted, at most once per
 * `INTERVAL`, and never waits for the lock.
 *
 * @package   Kirby Monban
 * @author    Simon Räder
 * @link      https://github.com/sayamaapps/kirby-monban
 * @copyright Simon Räder
 * @license   https://opensource.org/licenses/MIT
 */
class Cleanup
{
	/** Seconds one run may take while it holds the lock; the next run goes on with what is left. */
	private const BUDGET = 0.25;

	/** Minutes between two runs. */
	public const INTERVAL = 10;

	/** Entry that marks the last run. */
	private const MARKER = 'cleaned';

	/** Deletes the expired entries of the file cache. */
	private static function delete(App $kirby, FileCache $cache): void
	{
		if ($cache->get(self::MARKER) !== null) {
			return;
		}
		$files = glob($cache->root() . '/*') ?: [];
		shuffle($files); // a run that ends early does not always see the same files
		// Under the lock, so no counter is deleted that another request just started again.
		Lock::run($kirby, static function () use ($cache, $files): bool {
			if ($cache->get(self::MARKER) !== null) {
				return false; // another request was faster
			}
			$cache->set(self::MARKER, true, self::INTERVAL);
			$deadline = microtime(true) + self::BUDGET;
			foreach ($files as $file) {
				$name = pathinfo($file, PATHINFO_FILENAME);
				if (preg_match('/^(notice|seen|throttle)-[0-9a-f]{64}$/', $name) === 1) {
					$cache->get($name); // Kirby deletes the entry when it has expired
				}
				if (microtime(true) > $deadline) {
					break;
				}
			}
			return true;
		}, false, 0.0);
	}

	/**
	 * Deletes the expired entries, unless a run was made within the interval. A
	 * cache folder that cannot be written to never stops the form: the request
	 * that needs the cache reports it.
	 */
	public static function run(App $kirby): void
	{
		try {
			$cache = $kirby->cache(Options::CACHE);
			if ($cache instanceof FileCache && $cache->enabled()) {
				self::delete($kirby, $cache);
			}
		} catch (Throwable) {
			return;
		}
	}
}
