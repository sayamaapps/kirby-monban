<?php

/**
 * The site of the browser tests, as a router script for PHP's built-in server:
 * a form at `/`, which posts to `/send`, and the plugin as Kirby serves it. The
 * form is long, so its button and its top are never on the screen together, and
 * every response carries the Content Security Policy the README promises to
 * work with. `/send` answers with the result of Guard::check().
 *
 * Usage: MONBAN_SITE=<empty folder> php -S 127.0.0.1:<port> tests/browser/server.php
 */

use Kirby\Cms\App;
use Kirby\Http\Response;
use Sayamaapps\Monban\Guard;

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/index.php';

App::$enableWhoops = false;

$site = (string)getenv('MONBAN_SITE');
$policy = ['Content-Security-Policy' => "default-src 'self'"];

echo (new App([
	'roots' => [
		'index' => $site . '/public',
		'content' => $site . '/content',
		'site' => $site . '/site',
		'cache' => $site . '/cache',
		'media' => $site . '/public/media',
		'storage' => $site . '/storage',
	],
	'options' => [
		'url' => 'http://' . $_SERVER['HTTP_HOST'],
		'sayamaapps.monban.cost' => 100,
		'sayamaapps.monban.rounds' => 100,
		'sayamaapps.monban.minimum' => 0,
		'sayamaapps.monban.language' => (string)getenv('MONBAN_LANGUAGE') ?: null,
	],
	'routes' => [
		[
			'pattern' => '/',
			'action' => fn () => new Response(
				'<!doctype html><html lang="en"><title>Gasthaus Muster</title><form method="post" action="/send">'
				. snippet('monban', [], true)
				. '<label>Message <input name="message" required></label>' . str_repeat('<p>Gasthaus Muster</p>', 80)
				. '<button name="button" value="pressed">Send</button></form></html>',
				'text/html',
				200,
				$policy
			),
		],
		[
			'pattern' => 'send',
			'method' => 'POST',
			'action' => fn () => new Response(
				'<!doctype html><title>Result</title><p id="result">' . Guard::check(App::instance(), App::instance()->request()->data()) . '</p>',
				'text/html',
				200,
				$policy
			),
		],
	],
]))->render();
