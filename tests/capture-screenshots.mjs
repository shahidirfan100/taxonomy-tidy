#!/usr/bin/env node
/**
 * Capture the four WordPress.org listing screenshots from a real WordPress
 * install running this plugin and the demo data from screenshot-data.php.
 */
import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';

const base = (process.env.WP_URL || 'http://localhost:8888').replace(/\/$/, '');
const user = process.env.WP_USER || 'admin';
const pass = process.env.WP_PASS || 'password';
const outDir = process.env.SHOT_DIR || 'wordpress-org-assets';
const timeout = 30000;

await mkdir(outDir, { recursive: true });

const browser = await chromium.launch();
const context = await browser.newContext({
	viewport: { width: 1600, height: 900 },
	deviceScaleFactor: 1,
});
const page = await context.newPage();
page.setDefaultTimeout(timeout);

// WordPress 7.x cross-fades admin navigations with the View Transitions API.
// Disable it so a screenshot never catches two pages at once, and keep motion
// settled for a stable capture.
await page.emulateMedia({ reducedMotion: 'reduce' });
await context.addInitScript(() => {
	const style = document.createElement('style');
	style.textContent =
		'@view-transition { navigation: none !important; }' +
		'::view-transition-group(*), ::view-transition-old(*), ::view-transition-new(*) { animation: none !important; }' +
		'#wpadminbar, #wpfooter { display: none !important; }' +
		'html.wp-toolbar { padding-top: 0 !important; }' +
		'#adminmenuwrap, #adminmenuback { top: 0 !important; }';
	const attach = () => (document.head || document.documentElement).appendChild(style);
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', attach);
	} else {
		attach();
	}
});

const consoleErrors = [];
page.on('console', (message) => {
	if (message.type() === 'error') consoleErrors.push(message.text());
});
page.on('pageerror', (error) => consoleErrors.push(error.message));

async function capture(name) {
	await page.evaluate(async () => {
		if (document.fonts && document.fonts.ready) await document.fonts.ready;
		if (document.getAnimations) {
			await Promise.all(document.getAnimations().map((animation) => animation.finished.catch(() => {})));
		}
	});
	await page.waitForTimeout(400);

	// Fixed admin menus only cover the viewport, which leaves a white strip in a
	// tall full-page shot. Size the viewport to the page for the capture.
	const pageHeight = await page.evaluate(() =>
		Math.ceil(Math.max(document.documentElement.scrollHeight, document.body.scrollHeight))
	);
	const captureHeight = Math.min(Math.max(pageHeight, 900), 4000);
	if (captureHeight !== 900) {
		await page.setViewportSize({ width: 1600, height: captureHeight });
		await page.waitForTimeout(250);
	}
	await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
	await page.setViewportSize({ width: 1600, height: 900 });
	console.log(`captured ${outDir}/${name}.png (${page.url()})`);
}

try {
	await page.goto(`${base}/wp-login.php`, { waitUntil: 'domcontentloaded' });
	await page.fill('#user_login', user);
	await page.fill('#user_pass', pass);
	await Promise.all([
		page.waitForURL(/wp-admin/, { timeout }),
		page.click('#wp-submit'),
	]);

	await page.goto(`${base}/wp-admin/admin.php?page=taxonomy-tidy`, { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('.tt-scan-form');
	await Promise.all([
		page.waitForURL(/scan=/, { timeout }),
		page.click('.tt-scan-form button[type="submit"]'),
	]);
	await page.waitForSelector('.tt-bulk-merge-table');
	await capture('screenshot-1');

	const row = page
		.locator('.tt-bulk-merge-table tbody tr')
		.filter({ hasText: 'News letter' })
		.filter({ hasText: 'Newsletter' })
		.first();
	await row.locator('input.tt-merge-choice').check();
	await row.locator('select').selectOption({ index: 1 });
	const mergeForm = row.locator('xpath=ancestor::form');
	await mergeForm.locator('input[name="create_redirects"]').check();
	await Promise.all([
		page.waitForURL(/view=(preview|bulk-preview)/, { timeout }),
		mergeForm.locator('button[data-bulk-action]').click(),
	]);
	await page.waitForSelector('.tt-review-page');
	await capture('screenshot-2');

	await page.check('.tt-apply-form input[name="confirm"]');
	await Promise.all([
		page.waitForURL(/page=taxonomy-tidy-activity/, { timeout }),
		page.click('.tt-apply-form button[type="submit"]'),
	]);
	await page.waitForSelector('.tt-activity-table');
	// Reload without the one-use notice token so the history itself is the focus.
	await page.goto(`${base}/wp-admin/admin.php?page=taxonomy-tidy-activity`, { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('.tt-activity-table');
	await capture('screenshot-3');

	await page.goto(`${base}/wp-admin/admin.php?page=taxonomy-tidy-settings`, { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('.tt-settings-panel');
	await capture('screenshot-4');

	if (consoleErrors.length) {
		throw new Error(`browser console errors:\n${consoleErrors.join('\n')}`);
	}
} finally {
	await browser.close();
}
