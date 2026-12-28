const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { inspect, responsive } = require('./browser-diagnostics.cjs');

const baseURL = 'http://localhost:8888';
const dashboard = '/wp-admin/admin.php?page=taxonomy-tidy';
const settings = '/wp-admin/admin.php?page=taxonomy-tidy-settings';

async function login(page, user, destination) {
    await page.goto('/wp-login.php?redirect_to=' + encodeURIComponent(baseURL + destination));
    await page.fill('#user_login', user);
    await page.fill('#user_pass', 'password');
    const [response] = await Promise.all([
        page.waitForResponse(res => res.request().isNavigationRequest() && res.url() === baseURL + destination),
        page.click('#wp-submit'),
    ]);
    await page.waitForLoadState('load');
    return response;
}

(async () => {
    const browser = await chromium.launch({ channel: 'chrome' });
    try {
        const context = await browser.newContext({ baseURL, viewport: { width: 1440, height: 900 } });
        await inspect(context, 'taxonomy-admin', async ({ measure, responses }) => {
            const page = await context.newPage();
            page.setDefaultTimeout(30000);
            assert.equal((await login(page, 'admin', dashboard)).status(), 200);
            await page.locator('.tt-scan-form').waitFor();
            assert.ok(responses.some(r => r.status === 200 && r.url.includes('/wp-content/plugins/taxonomy-tidy/assets/css/admin.css')), 'Plugin admin stylesheet was not loaded');
            assert.ok(await page.locator('.tt-wrap').evaluate(el => getComputedStyle(el).getPropertyValue('--tt-ink').trim()), 'Plugin stylesheet has no computed theme token');
            await measure(page, 'dashboard');
            await responsive(page, '.tt-wrap', 'taxonomy-dashboard');
            // Select the seeded category explicitly; scanning all taxonomies produces two distinct merge tables.
            await page.locator('#tt-scan-taxonomy').selectOption('category');
            await Promise.all([
                page.waitForURL(/scan=/),
                page.locator('.tt-scan-form button[type="submit"]').click(),
            ]);
            await page.locator('.tt-bulk-merge-table').waitFor();
            await measure(page, 'scan');
            await responsive(page, '.tt-wrap', 'taxonomy-scan');

            const row = page.locator('.tt-bulk-merge-table tbody tr').filter({ hasText: 'News letter' }).filter({ hasText: 'Newsletter' }).first();
            await row.locator('input.tt-merge-choice').check();
            await row.locator('select').selectOption({ index: 1 });
            const mergeForm = row.locator('xpath=ancestor::form');
            await mergeForm.locator('input[name="create_redirects"]').check();
            await Promise.all([
                page.waitForURL(/view=(preview|bulk-preview)/),
                mergeForm.locator('button[data-bulk-action]').click(),
            ]);
            await page.locator('.tt-review-page').waitFor();
            await measure(page, 'preview');
            await responsive(page, '.tt-wrap', 'taxonomy-preview');
            await page.check('.tt-apply-form input[name="confirm"]');
            await Promise.all([
                page.waitForURL(/page=taxonomy-tidy-activity/),
                page.click('.tt-apply-form button[type="submit"]'),
            ]);
            await page.locator('.tt-activity-table').waitFor();
            await measure(page, 'applied');
            await responsive(page, '.tt-wrap', 'taxonomy-activity');
            const rollback = page.getByRole('button', { name: 'Roll back', exact: true }).first();
            await rollback.waitFor();
            page.once('dialog', dialog => dialog.accept());
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), rollback.click()]);
            await page.locator('.tt-status-rolled_back').waitFor();
            await measure(page, 'rollback');

            await page.goto(settings);
            await page.locator('.tt-settings-panel').waitFor();
            await responsive(page, '.tt-wrap', 'taxonomy-settings');
            const checkbox = page.getByRole('checkbox', { name: /include non-public taxonomies/i });
            await checkbox.focus();
            assert.equal(await checkbox.evaluate(el => document.activeElement === el), true);
            const original = await checkbox.isChecked();
            await checkbox.setChecked(!original);
            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.getByRole('button', { name: 'Save settings' }).click()]);
            await page.goto(settings);
            assert.equal(await checkbox.isChecked(), !original);
            const invalid = await context.request.post('/wp-admin/admin-post.php', {
                form: { action: 'taxonomy_tidy_save_settings', _wpnonce: 'invalid', include_private: original ? '1' : '0' },
                maxRedirects: 0,
            });
            assert.equal(invalid.status(), 403);
            await page.goto(settings);
            assert.equal(await checkbox.isChecked(), !original);
            const start = responses.length;
            assert.equal((await page.goto('/')).status(), 200);
            await measure(page, 'front-page');
            assert.ok(!responses.slice(start).some(r => r.url.includes('/wp-content/plugins/taxonomy-tidy/')), 'Admin-only assets appeared on the front end');
        });
        const subscriber = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
        await inspect(subscriber, 'taxonomy-subscriber', async () => {
            const page = await subscriber.newPage();
            assert.equal((await login(page, 'browser-subscriber', settings)).status(), 403);
            assert.equal(await page.locator('.tt-settings-panel').count(), 0);
        }, entry => entry.method === 'GET' && entry.url === baseURL + settings && entry.status === 403);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
