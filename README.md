# Monban

Spam protection for forms in [Kirby CMS](https://getkirby.com) 5 and 6: a proof of work the browser solves on its own, a decoy field, a time check and a throttle, all served from your own server.

**Versions:** Kirby 5 and 6 · PHP 8.2 to 8.5 · MIT · [Changes](CHANGELOG.md)

Monban (門番, the gatekeeper) stands in front of a form. A visitor notices nothing: no puzzle, no checkbox, no pictures of buses. The browser does a short calculation when the form is sent ([ALTCHA](https://altcha.org), proof of work), and the server checks the answer in a fraction of a millisecond. A script that posts straight to your endpoint, fills every field it finds or sends within a second is refused before your code runs. Nothing is loaded from a third party, nothing is stored in the visitor's browser.

## Features

- Works with any form: one snippet inside the `<form>`, one call in the handler.
- Proof of work (ALTCHA 3, PBKDF2/SHA-256) in a Web Worker, invisible to the visitor; the answer is signed, expires and counts once.
- Decoy field off screen (not `display: none`, which bots recognise), signed time stamp against instant submits.
- `Guard::throttle()`: attempts per key and window, for example per form, per visitor or per mail address; `Guard::release()` gives one back when the mail fails. Keys are stored as an HMAC with the site's secret.
- A visible message when the proof fails, for example because the connection is gone: the form keeps its entries and can be sent again.
- Zero configuration: the secret is generated and kept in the plugin's cache. Pin one with `sayamaapps.monban.secret`.
- Own server only: widget, workers and labels are plugin assets; no inline code, no `blob:` workers, no foreign host, no cookies. `default-src 'self'` is enough.
- English and German labels.

## Requirements

- Kirby 5 or 6 (`getkirby/cms` `^5.0 || ^6.0`); Kirby 6 needs PHP 8.3 or newer
- PHP 8.2, 8.3, 8.4 or 8.5
- Composer: the plugin depends on `altcha-org/altcha` (PHP). A ZIP install has no verifier.
- A browser with Web Workers and `crypto.subtle` (every current browser). Without JavaScript, the form is refused with `Guard::MISSING`; say so in your form (see Usage).

## Installation

```sh
composer require sayamaapps/kirby-monban
```

The plugin lands in `site/plugins/monban/`. Add that folder to `.gitignore` and deploy it like `vendor/`.

## Usage

### In the form

Print the protection inside the `<form>`. It prints the decoy field, the time stamp, the widget and, once per page, the stylesheet and script tags:

```php
<form method="post" action="<?= url('kontakt') ?>">
    <?php snippet('monban') ?>
    <label for="email">E-Mail</label>
    <input id="email" type="email" name="email" required>
    <button type="submit">Send</button>
</form>
```

The widget is invisible. When the visitor presses the button, it fetches a challenge from `/monban/challenge`, solves it (about a second on a phone with the defaults) and sends the form with the answer in the field `monban`.

When the challenge cannot be loaded within 20 seconds or cannot be solved, the form is not sent. Monban then shows a message where the snippet stands, scrolls to it and leaves the entries in place; the next click tries again. The message is `<div class="monban-message" role="alert">` with the text from `Guard::MESSAGES`; style it in your own stylesheet.

A page with the snippet is left out of Kirby's page cache, because a cached time stamp would be too old for every visitor after `maximum` seconds. A cache in front of Kirby (CDN, reverse proxy, a cache plugin that stores HTML) has to leave out these pages too. A form in the footer of every page therefore switches the page cache off for all of them; give such a form a page of its own.

### In the handler

Check before anything else happens:

```php
use Sayamaapps\Monban\Guard;

$result = Guard::check(kirby(), kirby()->request()->data());
if ($result !== Guard::OK) {
    // Refuse. Guard::HONEYPOT is a bot: answer as if everything worked and do nothing.
    // Everything else: print the form again with the entries and ask the visitor to send it once more.
}
```

`check()` returns one of:

| Result | Meaning |
|---|---|
| `Guard::OK` | Every check passed. |
| `Guard::HONEYPOT` | The decoy field was filled: a bot, in rare cases a browser extension that fills in forms. Pretend success and do nothing. Each case leaves a line without content in PHP's error log; rename the field (`honeypot`) when real visitors are caught. |
| `Guard::TOO_FAST` | Sent within `minimum` seconds after the form was printed. |
| `Guard::TOO_OLD` | The form was open longer than `maximum` seconds. |
| `Guard::MISSING` | No answer, no time stamp or a forged one: a script without a browser, or JavaScript off. |
| `Guard::EXPIRED` | The challenge was older than `expires` seconds. |
| `Guard::REPLAY` | This answer was used before. |
| `Guard::INVALID` | A wrong answer or a tampered challenge. |

With `sayamaapps.monban.active` set to `false`, the snippet prints nothing and `check()` returns `OK`: for a staging site or a test.

### Throttle

The proof makes every single request cost something; it does not limit how many arrive. Count attempts per key, in the plugin's cache:

```php
Guard::throttle($kirby, $key, $max, $minutes); // true: allowed and counted
Guard::release($kirby, $key);                  // gives one attempt back
Guard::visitorKey($kirby, $form);              // a key for the visitor's IP address at this form
```

`throttle()` returns `true` and counts the attempt while fewer than `$max` attempts fell into the window. The window starts with the first attempt and ends `$minutes` minutes later.

**A contact form** limits the visitor and the form as a whole. A limit per mail address alone does not help: a bot writes a new address into every request. Tell the visitor honestly when a limit is reached, or a real request is lost without anybody noticing, and give the attempts back when the mail could not be sent:

```php
$visitor = Guard::visitorKey(kirby(), 'contact');
if (!Guard::throttle(kirby(), $visitor, 5, 60)) {
    // "Too many messages. Please call us: 01234 567890."
    return;
}
if (!Guard::throttle(kirby(), 'form:contact', 30, 60)) {
    Guard::release(kirby(), $visitor);
    // The same message.
    return;
}

try {
    kirby()->email([/* … */]);
} catch (Throwable $error) {
    Guard::release(kirby(), $visitor);
    Guard::release(kirby(), 'form:contact');
    // "Your message could not be sent. Please try again or call us."
}
```

Choose the limit per form well above what arrives on a busy day, because a bot can use it up for everybody.

**A newsletter sign-up** sends a mail to an address somebody typed in, so here the address needs a limit too. Silence is right in this case: the address already got its mail.

```php
if (!Guard::throttle(kirby(), 'mail:' . $email, 1, 1440)) {
    // This address already got a mail today. Pretend success and send nothing.
}
```

`visitorKey()` uses the address of the request; of an IPv6 address the first 64 bits, which is one connection. **Behind a reverse proxy or CDN** every request comes from the proxy, and all visitors would share one limit. Pass the visitor's address as third argument there, and only from a header your own proxy sets: `Guard::visitorKey(kirby(), 'contact', $address)`.

### Without JavaScript

The proof needs JavaScript. A form sent without it fails with `Guard::MISSING`. Tell the visitor in your error message, or offer another way to reach you next to the form.

## Options

Every option is `sayamaapps.monban.<name>`, written flat in `site/config/config.php`.

| Option | Default | Meaning |
|---|---|---|
| `active` | `true` | `false` switches Monban off: no fields, every check passes. |
| `secret` | `null` | Secret that signs challenges and time stamps, 32 characters or more. `null`: generated once and kept in the cache. |
| `cache` | `true` | The plugin's cache (`site/cache`): secret, used challenges, throttle counters. `false` needs a `secret` and switches replay protection and throttle off. |
| `cost` | `1000` | PBKDF2 iterations per attempt in the browser. |
| `rounds` | `3000` | Highest counter the browser may have to try; the server draws between a third and this. Work ≈ `rounds` × `cost`. |
| `expires` | `600` | Seconds a challenge stays valid. |
| `minimum` | `3` | Seconds a form has to be open before it may be sent. `0` switches the wait off. |
| `maximum` | `86400` | Seconds a form may stay open. |
| `honeypot` | `'website'` | Name of the decoy field. Change it when your form has a real field of that name. |
| `language` | request, default language, `locale`, then English | Labels, `en` or `de`. |
| `style` | `true` | `false` omits the `<link>` tags, for sites that serve the stylesheets themselves. |
| `script` | `true` | `false` omits the script tag; the site prints its own with `Guard::scriptAttributes()` (see Own script tag). |

A value Monban cannot use (a `secret` that is too short, a `honeypot` that is no field name, an `active` that is neither `true` nor `false`) does not stop the form; Monban uses the default and writes a line to PHP's error log, at most once a day (with every form where the cache is off or its folder is not writable).

Replay protection and throttle take an exclusive file lock in the cache folder, so parallel requests on one server cannot all pass the same check. The lock protects **one server only**: with a cache shared across several servers (memcached, Redis, APCu), parallel requests on different servers are not serialized. A request that cannot get the lock within two seconds is turned away: `throttle()` returns `false`, and the answer counts as `Guard::INVALID` (the challenge stays unused).

Example:

```php
return [
    'sayamaapps.monban.secret'   => 'a-long-random-string-of-at-least-32-characters',
    'sayamaapps.monban.language' => 'de',
    'sayamaapps.monban.honeypot' => 'homepage',
];
```

### Own script tag

`snippet('monban')` prints the stylesheet and script tags with the first form on a page. A site that prints them in `<head>` calls `Guard::tags()` there. A site that wants to write the script tag itself sets `sayamaapps.monban.script` to `false` and prints the attributes of `Guard::scriptAttributes()`: `src` (monban.js), `type` and the `data-monban-*` URLs of the widget, the workers and the labels. Without those attributes the script loads nothing and says so in the console. The files cannot be bundled: Kirby serves each one under a folder of its own, and the script imports them by these URLs.

```php
<script <?= Html::attr(Sayamaapps\Monban\Guard::scriptAttributes(kirby())) ?>></script>
```

### Difficulty

With the defaults a phone needs about a second, a laptop a fraction of that, and the server about 0.1 ms per check. Raise `rounds` when bots still get through; lower it when visitors on old phones wait too long. A bot that runs a real browser can solve the puzzle; it pays with CPU time per submission, and `throttle()` caps what it gets for it.

## Content Security Policy

Every file comes from your server under `/media/plugins/sayamaapps/monban/`. The widget runs as `<script type="module">`, the workers are files (no `blob:`), the styles are stylesheets (no inline `<style>`), the challenge is fetched from your own origin. `default-src 'self'` covers everything; with separate directives you need `script-src 'self'`, `style-src 'self'`, `worker-src 'self'` and `connect-src 'self'`.

## Privacy

Monban processes no visitor data beyond the form itself: no cookies, no browser storage, no fingerprinting, no request to a third party. The ALTCHA widget's "human interaction signature" is switched off. The time stamp and the puzzle answer are checked and forgotten; a hash of the signature of a used challenge stays in the cache until the challenge has expired. `throttle()` stores a number and the end of the window under an HMAC of the key with the site's secret: neither a mail address nor an IP address is in the cache as text, and without the secret nobody can find one by trying candidates. With a generated secret, the secret lies in the same cache folder; set `sayamaapps.monban.secret` to keep the two apart.

Expired entries are deleted from the file cache when a form is printed or an attempt is counted, at most every ten minutes. On a site nobody visits they stay until the next visit.

## Snippets and functions

| Name | Use |
|---|---|
| `snippet('monban')` | The protection of one form, inside the `<form>`. |
| `Guard::check($kirby, $input)` | Checks a submitted form; `OK` or the first failed check. |
| `Guard::throttle($kirby, $key, $max, $minutes)` | Counts attempts per key. |
| `Guard::release($kirby, $key)` | Gives one attempt back. |
| `Guard::visitorKey($kirby, $form, $address)` | Key of one visitor at one form, for the two above. |
| `Guard::fields($kirby)` | What the snippet prints, for your own snippet. |
| `Guard::tags($kirby)` | The `<link>` and `<script>` tags, once per page, for a site that prints them in `<head>`. |
| `Puzzle::challenge($kirby)` | A fresh challenge as an array, for your own route. |

A site that needs its own markup creates `site/snippets/monban.php`; Kirby uses that file instead of Monban's.

## Maintenance

Tests: `composer test`; in the browser `npm ci && npx playwright install && npm test` in `tests/browser/`. Checks: see [CONTRIBUTING](.github/CONTRIBUTING.md). Issues and pull requests are welcome, without a support promise. Report security problems privately through GitHub's vulnerability reporting ([SECURITY](.github/SECURITY.md)).

## License

MIT, see [LICENSE.md](LICENSE.md). The bundled ALTCHA widget is MIT as well, © Daniel Regeci, see [assets/ALTCHA-LICENSE.txt](assets/ALTCHA-LICENSE.txt).
