<?php

use Kirby\Filesystem\Dir;
use Kirby\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use Sayamaapps\Monban\Guard;
use Sayamaapps\Monban\Puzzle;

/**
 * The plugin inside Kirby: the challenge route, the snippet and the assets.
 */
#[CoversClass(Guard::class)]
#[CoversClass(Puzzle::class)]
final class KirbyTest extends MonbanTestCase
{
	/** A site with Kirby's page cache on, one page with a form and one without. */
	private function cachedSite(): Kirby\Cms\App
	{
		foreach (['kontakt' => "<form><?php snippet('monban') ?></form>", 'about' => 'About'] as $name => $template) {
			Dir::make($this->site . '/content/' . $name);
			Dir::make($this->site . '/site/templates');
			file_put_contents($this->site . '/content/' . $name . '/' . $name . '.txt', 'Title: ' . $name);
			file_put_contents($this->site . '/site/templates/' . $name . '.php', $template);
		}
		return $this->app(['cache' => ['pages' => ['active' => true]]]);
	}

	public function testAPageWithAFormStaysOutOfThePageCache(): void
	{
		$html = $this->cachedSite()->page('kontakt')->render();
		holds(preg_match('/name="monban_time" value="([0-9]+)/', $html, $first) === 1, 'a time stamp');
		sleep(1);
		holds(preg_match('/name="monban_time" value="([0-9]+)/', $this->cachedSite()->page('kontakt')->render(), $second) === 1, 'a time stamp on the next request');
		holds((int)$second[1] > (int)$first[1], 'every request gets a stamp of its own');

		$this->cachedSite()->page('about')->render();
		expect(1, count(Dir::index($this->site . '/cache/site.example/pages')), 'only the page without a form is cached');
	}

	public function testAssetsExist(): void
	{
		$kirby = $this->app();
		foreach (['altcha.js', 'altcha.css', 'monban.js', 'monban.css', 'workers/pbkdf2.js', 'workers/sha.js', 'i18n/de.js'] as $file) {
			$url = Guard::assetUrl($kirby, $file);
			holds(is_string($url) && str_ends_with($url, '/' . $file), 'asset served: ' . $file);
			holds(is_file(dirname(__DIR__) . '/assets/' . $file), 'asset on disk: ' . $file);
		}
	}

	public function testChallengeRoute(): void
	{
		$kirby = $this->app();
		$response = $kirby->call(Puzzle::ROUTE, 'GET');

		holds($response instanceof Response, 'the route answers with a response');
		expect('application/json', $response->type(), 'JSON');
		expect('no-store', $response->headers()['Cache-Control'] ?? null, 'never cached');
		holds(isset(json_decode($response->body(), true)['parameters']['keyPrefix']), 'a challenge');
	}

	public function testSnippetPrintsTheFields(): void
	{
		$kirby = $this->app();
		$html = snippet('monban', [], true);

		holds(str_contains($html, '<altcha-widget'), 'the widget');
		holds(str_contains($html, 'name="monban_time"'), 'the time stamp');
		holds(str_contains($html, 'name="website"'), 'the decoy field');
		expect(Guard::MISSING, Guard::check($kirby, [], time()), 'an empty submission is refused');
	}
}
