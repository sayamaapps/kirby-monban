<?php

use Kirby\Cms\App;
use Kirby\Filesystem\Dir;
use Kirby\Template\Snippet;
use Sayamaapps\Monban\Options;

/**
 * A test case with a throwaway site: each test gets an empty directory for
 * content, cache and media, and `app()` builds a Kirby instance over it. The
 * secret is configured unless a test asks for the generated one.
 */
abstract class MonbanTestCase extends PluginTestCase
{
	/** A secret that passes Options::SECRET_MIN. */
	public const SECRET = 'test-secret-with-at-least-thirty-two-characters';

	/** The throwaway site of the current test. */
	protected string $site;

	/** Where PHP's error log went before the test. */
	private string $errorLog = '';

	/** Lets time pass for the plugin's cache: every entry looks as if it was written `$seconds` earlier. */
	protected function age(int $seconds): void
	{
		foreach ($this->entries() as $file) {
			$entry = json_decode((string)file_get_contents($file), true);
			$entry['created'] -= $seconds;
			if (is_array($entry['value']) && isset($entry['value']['until'])) {
				$entry['value']['until'] -= $seconds;
			}
			file_put_contents($file, json_encode($entry));
		}
	}

	/** A new Kirby instance over the throwaway site. Becomes the current instance. */
	protected function app(array $options = []): App
	{
		Snippet::$cache = []; // Kirby remembers snippet paths per process

		return new App([
			'roots' => [
				'index'   => $this->site . '/public',
				'content' => $this->site . '/content',
				'site'    => $this->site . '/site',
				'cache'   => $this->site . '/cache',
				'media'   => $this->site . '/public/media',
				'storage' => $this->site . '/storage',
			],
			'options' => $options + ['url' => 'https://site.example', 'sayamaapps.monban.secret' => self::SECRET],
		]);
	}

	/**
	 * The files of the plugin's cache whose name starts with `$prefix`.
	 *
	 * @return list<string>
	 */
	protected function entries(string $prefix = ''): array
	{
		return glob(App::instance()->cache(Options::CACHE)->root() . '/' . $prefix . '*') ?: [];
	}

	/** What PHP's error log holds for this test. */
	protected function log(): string
	{
		return (string)@file_get_contents($this->site . '/error.log');
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->site = sys_get_temp_dir() . '/monban-' . bin2hex(random_bytes(6));
		Dir::make($this->site . '/content');
		Dir::make($this->site . '/public/media');
		Dir::make($this->site . '/site');
		Dir::make($this->site . '/cache');
		$this->errorLog = (string)ini_set('error_log', $this->site . '/error.log');
	}

	protected function tearDown(): void
	{
		ini_set('error_log', $this->errorLog);
		Dir::remove($this->site);

		parent::tearDown();
	}
}
