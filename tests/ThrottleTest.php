<?php

use PHPUnit\Framework\Attributes\CoversClass;
use Sayamaapps\Monban\Guard;
use Sayamaapps\Monban\Throttle;

/**
 * The counters: the window, giving an attempt back, the name in the cache and
 * the key of a visitor.
 */
#[CoversClass(Guard::class)]
#[CoversClass(Throttle::class)]
final class ThrottleTest extends MonbanTestCase
{
	public function testFormAndVisitorLimitsStopABotThatChangesItsAddress(): void
	{
		$kirby = $this->app();
		$send = static function (string $mail, string $address) use ($kirby): bool {
			return Guard::throttle($kirby, Guard::visitorKey($kirby, 'contact', $address), 5, 60) &&
				Guard::throttle($kirby, 'form:contact', 30, 60) &&
				Guard::throttle($kirby, 'mail:' . $mail, 3, 1440);
		};

		$sent = 0;
		for ($i = 0; $i < 20; $i++) {
			$sent += $send('bot' . $i . '@example.com', '192.0.2.1') ? 1 : 0;
		}
		expect(5, $sent, 'one visitor with twenty mail addresses');
		for ($i = 0; $i < 60; $i++) {
			$sent += $send('net' . $i . '@example.com', '198.51.100.' . $i) ? 1 : 0;
		}
		expect(30, $sent, 'many visitors together');
	}

	public function testNameInTheCacheCannotBeGuessed(): void
	{
		$name = function (string $secret): string {
			Guard::throttle($this->app(['sayamaapps.monban.secret' => $secret]), 'mail:anna@example.com', 1, 60);
			$files = $this->entries('throttle-');
			expect(1, count($files), 'one counter');
			unlink($files[0]);
			return pathinfo($files[0], PATHINFO_FILENAME);
		};
		$first = $name(str_repeat('a', 32));

		holds($first !== 'throttle-' . hash('sha256', 'mail:anna@example.com'), 'not the plain hash of the key');
		holds($first !== $name(str_repeat('b', 32)), 'another secret, another name');
		expect($first, $name(str_repeat('a', 32)), 'the same secret, the same name');
	}

	public function testReleaseGivesOneAttemptBack(): void
	{
		$kirby = $this->app();
		Guard::throttle($kirby, 'mail:anna@example.com', 2, 60);
		Guard::throttle($kirby, 'mail:anna@example.com', 2, 60);
		Guard::throttle($kirby, 'mail:ben@example.com', 1, 60);
		holds(!Guard::throttle($kirby, 'mail:anna@example.com', 2, 60), 'the limit is reached');

		holds(Guard::release($kirby, 'mail:anna@example.com'), 'given back');
		holds(Guard::throttle($kirby, 'mail:anna@example.com', 2, 60), 'one attempt again');
		holds(!Guard::throttle($kirby, 'mail:anna@example.com', 2, 60), 'and only one');
		holds(!Guard::throttle($kirby, 'mail:ben@example.com', 1, 60), 'other keys keep their count');

		holds(Guard::release($kirby, 'mail:nobody@example.com'), 'a key without attempts');
		holds(Guard::throttle($kirby, 'mail:nobody@example.com', 1, 60), 'has its limit');
		holds(!Guard::throttle($kirby, 'mail:nobody@example.com', 1, 60), 'and not more');
	}

	public function testReleaseKeepsTheEndOfTheWindow(): void
	{
		$kirby = $this->app();
		Guard::throttle($kirby, 'key', 2, 60);
		Guard::throttle($kirby, 'key', 2, 60);
		$this->age(1800);
		Guard::release($kirby, 'key');
		Guard::throttle($kirby, 'key', 2, 60);
		$this->age(1799);
		holds(!Guard::throttle($kirby, 'key', 2, 60), 'still the first window');
		$this->age(1);
		holds(Guard::throttle($kirby, 'key', 2, 60), 'a new window an hour after the first attempt');
	}

	public function testTheWindowDoesNotMoveWithEachAttempt(): void
	{
		$kirby = $this->app();
		$results = [];
		for ($i = 0; $i < 6; $i++) {
			$results[] = Guard::throttle($kirby, 'form:contact', 3, 1440);
			$this->age(20 * 3600);
		}
		expect(array_fill(0, 6, true), $results, 'three in a day are allowed, so one every twenty hours always is');
	}

	public function testVisitorKey(): void
	{
		$kirby = $this->app();
		$key = static fn (string $address): string => Guard::visitorKey($kirby, 'contact', $address);

		expect($key('2001:db8:1:2::1'), $key('2001:db8:1:2:ffff::9'), 'one IPv6 connection is one visitor');
		holds($key('2001:db8:1:2::1') !== $key('2001:db8:1:3::1'), 'the next connection is another');
		holds($key('192.0.2.1') !== $key('192.0.2.2'), 'two IPv4 addresses are two visitors');
		expect($key('192.0.2.1'), $key('::ffff:192.0.2.1'), 'an IPv4 address written as IPv6');
		holds($key('::ffff:192.0.2.1') !== $key('::ffff:192.0.2.2'), 'and two of them');
		holds($key('unknown') !== $key('192.0.2.1'), 'something that is no address is a visitor of its own');
		holds(Guard::visitorKey($kirby, 'newsletter', '192.0.2.1') !== $key('192.0.2.1'), 'each form counts for itself');
		$kirby->visitor()->ip('192.0.2.7');
		expect($key('192.0.2.7'), Guard::visitorKey($kirby, 'contact'), 'the address of the request by default');
	}

	public function testWithoutCacheNothingIsCounted(): void
	{
		$kirby = $this->app(['sayamaapps.monban.cache' => false, 'sayamaapps.monban.secret' => null]);

		holds(Guard::throttle($kirby, 'key', 1, 60) && Guard::throttle($kirby, 'key', 1, 60), 'every attempt is allowed');
		holds(Guard::release($kirby, 'key'), 'nothing to give back');
	}
}
