<?php

use PHPUnit\Framework\Attributes\CoversClass;
use Sayamaapps\Monban\Guard;
use Sayamaapps\Monban\Review;

/**
 * Settings Monban cannot use leave a line in PHP's error log.
 */
#[CoversClass(Guard::class)]
#[CoversClass(Review::class)]
final class ReviewTest extends MonbanTestCase
{
	public function testACacheFolderThatCannotBeWrittenDoesNotStopTheForm(): void
	{
		file_put_contents($this->site . '/cache/site.example', 'a file where the folder should be');

		$html = Guard::fields($this->app(['sayamaapps.monban.honeypot' => 'no spaces allowed']));
		holds(str_contains($html, '</altcha-widget>'), 'the form is printed');
		expect(1, substr_count($this->log(), 'honeypot is not'), 'and the problem is logged');
	}

	public function testProblemsAreLoggedOnceADay(): void
	{
		$wrong = ['sayamaapps.monban.active' => 'false', 'sayamaapps.monban.honeypot' => 'no spaces allowed', 'sayamaapps.monban.secret' => 'too short'];
		expect(3, count(Review::problems($this->app($wrong))), 'one sentence for each');

		Guard::fields($this->app($wrong));
		Guard::fields($this->app($wrong));
		foreach (['active is neither', 'honeypot is not', 'secret is not'] as $problem) {
			expect(1, substr_count($this->log(), 'sayamaapps.monban.' . $problem), 'once, not on every request: ' . $problem);
		}
		holds(!str_contains($this->log(), 'too short'), 'the secret itself is not logged');

		$this->age(86400);
		Guard::fields($this->app($wrong));
		expect(2, substr_count($this->log(), 'secret is not'), 'again on the next day');
	}

	public function testProperSettingsAreNoProblem(): void
	{
		expect([], Review::problems($this->app()), 'the settings of the tests');
		expect([], Review::problems($this->app(['sayamaapps.monban.secret' => null])), 'the defaults');
		Guard::fields($this->app());
		expect('', $this->log(), 'nothing is logged');
	}
}
