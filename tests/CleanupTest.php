<?php

use PHPUnit\Framework\Attributes\CoversClass;
use Sayamaapps\Monban\Cleanup;
use Sayamaapps\Monban\Guard;
use Sayamaapps\Monban\Lock;
use Sayamaapps\Monban\Options;

/**
 * Expired entries leave the cache folder without being read again by name,
 * and only they do.
 */
#[CoversClass(Cleanup::class)]
#[CoversClass(Guard::class)]
#[CoversClass(Lock::class)]
final class CleanupTest extends MonbanTestCase
{
	public function testAnAttemptCleansUpToo(): void
	{
		$kirby = $this->used();
		$this->age(400 * 86400);
		Guard::throttle($kirby, 'mail:clara@example.com', 1, 60);

		expect([], $this->entries('seen-'), 'the used challenge');
		expect(1, count($this->entries('throttle-')), 'only the new counter is left');
	}

	public function testAtMostOnceWithinTheInterval(): void
	{
		$kirby = $this->used();
		Guard::fields($kirby);
		$file = $kirby->cache(Options::CACHE)->root() . '/seen-' . hash('sha256', 'old') . '.cache';
		file_put_contents($file, json_encode(['created' => time() - 7200, 'minutes' => 11, 'value' => 1]));

		Guard::fields($kirby);
		holds(is_file($file), 'the folder was cleaned a moment ago');
		$this->age(Cleanup::INTERVAL * 60);
		Guard::fields($kirby);
		holds(!is_file($file), 'the next run takes it');
	}

	public function testDoesNotWaitForTheLock(): void
	{
		$kirby = $this->used();
		$this->age(7200);
		$handle = fopen($this->site . '/cache/' . Lock::FILE, 'c');
		holds($handle !== false && flock($handle, LOCK_EX | LOCK_NB), 'another request holds the lock');

		$started = microtime(true);
		Cleanup::run($kirby);
		holds(microtime(true) - $started < 0.5, 'a visitor does not wait for the cleanup');
		expect(1, count($this->entries('seen-')), 'nothing is deleted without the lock');

		fclose($handle);
		Cleanup::run($kirby);
		expect([], $this->entries('seen-'), 'the next request does it');
	}

	public function testPrintingAFormDeletesOnlyWhatHasExpired(): void
	{
		$kirby = $this->used();
		$secret = Options::secret($kirby);
		$this->age(7200);
		Guard::fields($kirby);

		expect([], $this->entries('seen-'), 'the used challenge is gone');
		expect(1, count($this->entries('throttle-')), 'of the counters, the one for a day is left');
		holds(!Guard::throttle($kirby, 'mail:ben@example.com', 1, 1440), 'and still counts');
		expect($secret, Options::secret($kirby), 'the secret stays');
	}

	/** Leaves entries as requests do: a used challenge, two counters and the generated secret. */
	private function used(): \Kirby\Cms\App
	{
		$kirby = $this->app(['sayamaapps.monban.secret' => null]);
		$kirby->cache(Options::CACHE)->set('seen-' . hash('sha256', 'signature'), time(), 11);
		Guard::throttle($kirby, 'mail:anna@example.com', 1, 60);
		Guard::throttle($kirby, 'mail:ben@example.com', 1, 1440);
		return $kirby;
	}
}
