<?php

namespace Sayamaapps\Monban;

use Kirby\Cms\App;

/**
 * Counts attempts per key in the plugin's cache: `Guard::throttle()`,
 * `Guard::release()` and `Guard::visitorKey()` lead here.
 *
 * A counter holds the number of attempts and the end of its window. The window
 * starts with the first attempt and does not move, so a form that gets a
 * request now and then never locks itself. Its name is an HMAC of the key with
 * the site's secret: whoever reads the cache folder cannot find out an e-mail
 * address or an IP by trying candidates, as a plain hash would allow.
 *
 * @package   Kirby Monban
 * @author    Simon Räder
 * @link      https://github.com/sayamaapps/kirby-monban
 * @copyright Simon Räder
 * @license   https://opensource.org/licenses/MIT
 */
class Throttle
{
	/** Counts an attempt; true while fewer than `$max` attempts fell into the window. See Guard::throttle(). */
	public static function attempt(App $kirby, string $key, int $max, int $minutes): bool
	{
		$cache = $kirby->cache(Options::CACHE);
		if (!$cache->enabled()) {
			return $max > 0; // nothing to count in
		}
		// The secret takes the lock itself when it is created, so the name is built before the lock is held.
		$name = self::name($kirby, $key);
		// Count and compare in one step, or parallel requests all read the old count.
		return Lock::run($kirby, static function () use ($kirby, $name, $max, $minutes): bool {
			[$count, $until] = self::read($kirby, $name) ?? [0, time() + max(1, $minutes) * 60];
			if ($count >= $max) {
				return false;
			}
			self::write($kirby, $name, $count + 1, $until);
			return true;
		}, false);
	}

	/** Name of the counter in the cache. */
	private static function name(App $kirby, string $key): string
	{
		return 'throttle-' . hash_hmac('sha256', 'throttle:' . $key, Options::secret($kirby));
	}

	/**
	 * The part of an IP address that stands for one visitor: an IPv4 address as
	 * it is, of an IPv6 address the first 64 bits, because one connection gets
	 * at least that many addresses to choose from.
	 */
	private static function network(string $address): string
	{
		$packed = filter_var($address, FILTER_VALIDATE_IP) === false ? false : inet_pton($address);
		if ($packed === false || strlen($packed) === 4) {
			return $address;
		}
		// An IPv4 address written as IPv6 (::ffff:192.0.2.1) is an IPv4 address.
		if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
			return (string)inet_ntop(substr($packed, 12));
		}
		return (string)inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
	}

	/**
	 * Attempts and end of the window, or null when there is no counter or its window is over.
	 *
	 * @return array{int, int}|null
	 */
	private static function read(App $kirby, string $name): array|null
	{
		$counter = $kirby->cache(Options::CACHE)->get($name);
		if (!is_array($counter) || !is_int($counter['count'] ?? null) || !is_int($counter['until'] ?? null) || $counter['until'] <= time()) {
			return null;
		}
		return [$counter['count'], $counter['until']];
	}

	/** Takes one attempt back; false when the lock stayed taken. See Guard::release(). */
	public static function release(App $kirby, string $key): bool
	{
		$cache = $kirby->cache(Options::CACHE);
		if (!$cache->enabled()) {
			return true;
		}
		$name = self::name($kirby, $key);
		return Lock::run($kirby, static function () use ($kirby, $cache, $name): bool {
			[$count, $until] = self::read($kirby, $name) ?? [0, 0];
			if ($count > 1) {
				self::write($kirby, $name, $count - 1, $until);
				return true;
			}
			$cache->remove($name);
			return true;
		}, false);
	}

	/** The key of one visitor at one form. See Guard::visitorKey(). */
	public static function visitorKey(App $kirby, string $form, string|null $address): string
	{
		if ($address === null) {
			$request = $kirby->visitor()->ip();
			$address = is_string($request) ? $request : '';
		}
		return 'visitor:' . $form . ':' . self::network($address);
	}

	/** Keeps a counter until its window ends. */
	private static function write(App $kirby, string $name, int $count, int $until): void
	{
		$minutes = max(1, (int)ceil(($until - time()) / 60));
		$kirby->cache(Options::CACHE)->set($name, ['count' => $count, 'until' => $until], $minutes);
	}
}
