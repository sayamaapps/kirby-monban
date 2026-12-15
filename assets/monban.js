/*
 * Monban: loads the ALTCHA widget, registers its workers and, when the page
 * asks for them, the German labels. Kirby serves every plugin asset under a
 * folder of its own, so the script gets the URLs as data attributes of its
 * own script tag instead of relative imports (Guard::scriptAttributes()).
 * Workers are files, not blob: URLs, so a Content Security Policy with
 * worker-src 'self' is enough. Nothing here talks to a foreign host.
 *
 * The widget is invisible, and so is its error: when the challenge cannot be
 * loaded or solved, the form is not sent. The script then shows the message
 * Guard::fields() printed next to the widget and scrolls to it, because the
 * form may be longer than the screen.
 */
const tag = document.querySelector('script[data-monban-altcha]');

/** Seconds the challenge may take to load before the attempt counts as failed. */
const PATIENCE = 20;

// The widget's events do not bubble, so the listener sits in the capture phase.
document.addEventListener('statechange', (event) => {
	const widget = event.target;
	if (!(widget instanceof Element) || !widget.matches('.monban-widget')) {
		return;
	}
	const message = (widget.closest('form') ?? document).querySelector('.monban-message');
	if (!message) {
		return;
	}
	const state = event.detail?.state;
	if (state === 'verifying') {
		message.textContent = '';
	} else if (state === 'error') {
		message.textContent = message.dataset.monbanMessage;
		message.scrollIntoView({ block: 'center' });
		// In the state `error` the widget swallows the next click; reset, it checks again at once.
		widget.reset?.();
	}
}, true);

if (!tag) {
	console.warn('Monban: no script tag with data-monban-* attributes, the widget cannot load (README, Own script tag).');
} else {
	const urls = tag.dataset;
	import(urls.monbanAltcha)
		.then(() => {
			const registry = globalThis.$altcha;
			if (registry && registry.defaults) {
				registry.defaults.set('fetch', (url, init) => fetch(url, { ...init, signal: AbortSignal.timeout?.(PATIENCE * 1000) }));
			}
			if (registry && registry.algorithms) {
				const worker = (url) => () => new Worker(url);
				for (const name of ['PBKDF2/SHA-256', 'PBKDF2/SHA-384', 'PBKDF2/SHA-512']) {
					registry.algorithms.set(name, worker(urls.monbanPbkdf2));
				}
				for (const name of ['SHA-256', 'SHA-384', 'SHA-512']) {
					registry.algorithms.set(name, worker(urls.monbanSha));
				}
			}
			if (urls.monbanI18n) {
				import(urls.monbanI18n).catch(() => {
					console.warn('Monban: labels not loaded, English is used: ' + urls.monbanI18n);
				});
			}
		})
		.catch((error) => {
			console.error('Monban: the widget did not load, forms are refused without it: ' + urls.monbanAltcha, error);
		});
}
