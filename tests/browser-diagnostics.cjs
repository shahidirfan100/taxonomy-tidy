const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

const out = process.env.BROWSER_ARTIFACTS || 'browser-artifacts';
const viewports = [
    { width: 1440, height: 900 },
    { width: 768, height: 1024 },
    { width: 390, height: 844 },
    { width: 320, height: 720 },
];

async function inspect(context, label, execute, expected = () => false) {
    await fs.mkdir(out, { recursive: true });
    const errors = [], warnings = [], measurements = [], responses = [];
    context.on('response', response => {
        const request = response.request();
        const entry = { method: request.method(), url: response.url(), status: response.status() };
        responses.push(entry);
        if (entry.status >= 400 && !expected(entry)) errors.push({ type: 'http', ...entry });
    });
    context.on('requestfailed', request => {
        errors.push({ type: 'network', method: request.method(), url: request.url(), message: request.failure()?.errorText });
    });
    context.on('page', page => {
        page.on('pageerror', error => errors.push({ type: 'javascript', url: page.url(), message: error.message }));
        page.on('console', message => {
            const entry = { type: 'console-' + message.type(), url: message.location().url, message: message.text() };
            if (message.type() === 'error') {
                // Only the exact, asserted denial document may produce a browser-generated 403 message.
                if (!(/^Failed to load resource:.*\b403\b/.test(entry.message) && expected({ method: 'GET', url: entry.url, status: 403 }))) {
                    errors.push(entry);
                }
            } else if (message.type() === 'warning') warnings.push(entry);
        });
    });
    await context.tracing.start({ screenshots: true, snapshots: true, sources: true });
    const measure = async (page, stage) => {
        await page.waitForLoadState('load');
        const session = await context.newCDPSession(page);
        try {
            await session.send('Performance.enable');
            const { metrics } = await session.send('Performance.getMetrics');
            const navigation = await page.evaluate(() => {
                const n = performance.getEntriesByType('navigation')[0];
                return n ? { domContentLoaded: n.domContentLoadedEventEnd, duration: n.duration, transferSize: n.transferSize } : null;
            });
            measurements.push({
                stage, url: page.url(), viewport: page.viewportSize(), navigation,
                chrome: Object.fromEntries(metrics.filter(m => ['Nodes', 'JSHeapUsedSize', 'LayoutCount', 'TaskDuration'].includes(m.name)).map(m => [m.name, m.value])),
            });
            assert.ok(navigation && navigation.duration > 0 && navigation.duration < 30000, stage + ': load must complete in 30 seconds on the disposable local site');
        } finally {
            await session.detach();
        }
    };
    let failure;
    try {
        await execute({ measure, responses });
        for (const page of context.pages()) await page.waitForLoadState('load');
        assert.deepEqual(errors, [], label + ': browser errors');
    } catch (error) {
        failure = error;
        for (const [index, page] of context.pages().entries()) {
            await page.screenshot({ path: path.join(out, label + '-failure-' + index + '.png'), fullPage: true, timeout: 5000 }).catch(() => {});
        }
    } finally {
        await fs.writeFile(path.join(out, label + '.json'), JSON.stringify({ errors, warnings, responses, measurements }, null, 2));
        await context.tracing.stop({ path: path.join(out, label + '.zip') });
        await context.close();
    }
    if (failure) throw failure;
}

async function responsive(page, selector, stage) {
    const root = page.locator(selector).first();
    await root.waitFor({ state: 'visible' });
    const measurements = [];
    for (const viewport of viewports) {
        await page.setViewportSize(viewport);
        await page.evaluate(() => document.fonts.ready);
        const geometry = await root.evaluate(element => {
            const box = element.getBoundingClientRect();
            const outside = [...element.querySelectorAll('*')].filter(node => {
                const bounds = node.getBoundingClientRect();
                return bounds.width > 0 && (bounds.left < -2 || bounds.right > innerWidth + 2);
            }).slice(0, 12).map(node => ({ tag: node.tagName, className: String(node.className), name: node.getAttribute('name'), position: getComputedStyle(node).position, scrollTable: Boolean(node.closest('.tt-table-wrap')) }));
            const style = getComputedStyle(element);
            return { viewport: innerWidth, scroll: document.documentElement.scrollWidth, left: box.left, right: box.right, fontSize: style.fontSize, color: style.color, outside };
        });
        measurements.push(geometry);
        await fs.writeFile(path.join(out, stage + '-geometry.json'), JSON.stringify(measurements, null, 2));
        assert.ok(geometry.scroll <= geometry.viewport + 2 && geometry.left >= -2 && geometry.right <= geometry.viewport + 2,
            stage + ': layout overflow at ' + viewport.width + ': ' + JSON.stringify(geometry));
        await page.screenshot({ path: path.join(out, stage + '-' + viewport.width + '.png'), fullPage: true });
    }
    await page.setViewportSize(viewports[0]);
}

module.exports = { inspect, responsive, viewports };
