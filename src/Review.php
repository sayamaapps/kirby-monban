<?php

namespace Sayamaapps\Monban;

use Kirby\Cms\App;
use Throwable;

/**
 * Finds settings Monban cannot use as written. The form keeps working with the
 * default, and a line in PHP's error log tells the developer.
 *
 * @package   Kirby Monban
 * @author    Simon Räder
 * @link      https://github.com/sayamaapps/kirby-monban
 * @copyright Simon Räder
 * @license   https://opensource.org/licenses/MIT
 */
class Review
{
	/** Tells whether the problem was not reported within a day, and remembers it. */
	private static function isNew(App $kirby, string $problem): bool
	{
		try {
			$cache = $kirby->cache(Options::CACHE);
			$name = 'notice-' . hash('sha256', $problem);
			if ($cache->get($name) !== null) {
				return false;
			}
			$cache->set($name, true, 1440);
		} catch (Throwable) {
			return true;
		}
		return true;
	}

	/**
	 * Settings Monban does not use as written, one sentence each. Never names the value of the secret.
	 *
	 * @return list<string>
	 */
	public static function problems(App $kirby): array
	{
		$problems = [];
		if (!is_bool(Options::get($kirby, 'active', true))) {
			$problems[] = Options::PREFIX . 'active is neither true nor false, so Monban stays on.';
		}
		if (Options::get($kirby, 'honeypot', 'website') !== Options::honeypot($kirby)) {
			$problems[] = Options::PREFIX . 'honeypot is not a valid field name, so "website" is used.';
		}
		$secret = Options::get($kirby, 'secret');
		if ($secret !== null && (!is_string($secret) || strlen($secret) < Options::SECRET_MIN)) {
			$problems[] = Options::PREFIX . 'secret is not a text of ' . Options::SECRET_MIN . ' characters or more, so a generated one is used.';
		}
		return $problems;
	}

	/**
	 * Writes the problems() to PHP's error log, each at most once a day. Where
	 * the cache cannot remember that (switched off, folder not writable), with
	 * every form.
	 */
	public static function report(App $kirby): void
	{
		foreach (self::problems($kirby) as $problem) {
			if (self::isNew($kirby, $problem)) {
				error_log('Monban: ' . $problem);
			}
		}
	}
}
