/**
 * What a visitor sees when the proof of work fails, in Chromium, Firefox and
 * WebKit, against the site of server.php.
 *
 * Usage: npm ci && npx playwright install && npm test
 * BROWSERS=firefox npm test runs one browser, SCREENSHOTS=<folder> keeps a
 * picture of the message.
 */
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, describe, test } from 'node:test';
import * as playwright from 'playwright';

const ENGLISH = 'Not sent yet: the spam check did not work. Please try again in a moment.';
const CHALLENGE = '**/monban/challenge';
const site = mkdtempSync(join(tmpdir(), 'monban-browser-'));
let base = '';
let server;

const freePort = () => new Promise((resolve) => {
	const probe = createServer().listen(0, '127.0.0.1', () => {
		const { port } = probe.address();
		probe.close(() => resolve(port));
	});
});

before(async () => {
	const port = await freePort();
	base = `http://127.0.0.1:${port}`;
	server = spawn('php', ['-S', `127.0.0.1:${port}`, join(import.meta.dirname, 'server.php')], {
		env: { ...process.env, MONBAN_SITE: site, PHP_CLI_SERVER_WORKERS: '4' },
		detached: true,
		stdio: 'ignore',
	});
	for (let i = 0; i < 100; i++) {
		if (await fetch(base).then((response) => response.ok, () => false)) {
			return;
		}
		await new Promise((resolve) => setTimeout(resolve, 100));
	}
	throw new Error('PHP\'s built-in server did not start');
});

after(async () => {
	process.kill(-server.pid); // the whole group, the workers outlive PHP's main process
	await new Promise((resolve) => setTimeout(resolve, 500));
	rmSync(site, { recursive: true, force: true });
	await assert.rejects(fetch(base), 'the server is still running');
});

for (const name of (process.env.BROWSERS ?? 'chromium,firefox,webkit').split(',')) {
	describe(name, () => {
		let browser;
		before(async () => {
			browser = await playwright[name].launch();
		});
		after(() => browser.close());

		/** Opens the form, fills it in and returns the page with a count of the sent forms. */
		const open = async (prepare = async () => {}) => {
			const page = await browser.newPage();
			const sent = [];
			page.on('request', (request) => request.method() === 'POST' && sent.push(request.url()));
			await prepare(page);
			await page.goto(base);
			await page.locator('.monban-widget .altcha').waitFor({ state: 'attached' });
			await page.fill('[name=message]', 'A table for four, please.');
			return { page, sent };
		};
		const send = (page) => page.click('button[name=button]');
		const message = (page) => page.locator('.monban-message');

		/** The message is there, with its text and on the screen, and nothing was sent. */
		const assertMessage = async ({ page, sent }, timeout = 5000) => {
			await page.getByRole('alert').filter({ hasText: ENGLISH }).waitFor({ timeout });
			const onScreen = await message(page).evaluate((element) => {
				const { top, bottom, height } = element.getBoundingClientRect();
				return height > 0 && top >= 0 && bottom <= innerHeight;
			});
			assert.ok(onScreen, 'the visitor sees the message without scrolling');
			assert.equal(sent.length, 0, 'the form was not sent');
			assert.equal(await page.inputValue('[name=message]'), 'A table for four, please.', 'the entries stay');
		};

		test('sends the form without a message when the proof works', async () => {
			const { page, sent } = await open();
			assert.equal(await message(page).evaluate((element) => element.getBoundingClientRect().height), 0, 'empty, it takes no space');
			await send(page);
			assert.equal(await page.locator('#result').textContent(), 'ok');
			assert.equal(sent.length, 1);
			await page.close();
		});

		test('shows the message when the challenge fails, and sends on a later click', async () => {
			let broken = true;
			const form = await open((page) => page.route(CHALLENGE, (route) => broken ? route.fulfill({ status: 503, body: '' }) : route.continue()));
			await send(form.page);
			await assertMessage(form);
			if (process.env.SCREENSHOTS) {
				await form.page.screenshot({ path: join(process.env.SCREENSHOTS, `message-${name}.png`) });
			}
			await send(form.page);
			await assertMessage(form);

			broken = false;
			await send(form.page);
			assert.equal(await form.page.locator('#result').textContent(), 'ok');
			assert.equal(form.sent.length, 1);
			await form.page.close();
		});

		test('shows the message when the visitor is offline', async () => {
			const form = await open((page) => page.route(CHALLENGE, (route) => route.abort()));
			await send(form.page);
			await assertMessage(form);
			await form.page.close();
		});

		test('shows the message when the worker cannot load', async () => {
			const form = await open((page) => page.addInitScript(() => {
				window.Worker = class { constructor() { throw new Error('blocked'); } };
			}));
			await send(form.page);
			await assertMessage(form);
			await form.page.close();
		});

		test('shows the message when the challenge never answers', async () => {
			const form = await open((page) => page.route(CHALLENGE, () => {}));
			await send(form.page);
			await assertMessage(form, 30000);
			await form.page.close();
		});
	});
}
