import { chromium } from 'playwright';
import { lookup } from 'node:dns/promises';
import { isIP } from 'node:net';

const [, , targetUrl, expectedHost, pinnedIp, outputPath, timeoutValue, browserChannel, requiredSelector] = process.argv;
const timeoutMilliseconds = Math.max(1, Math.min(30_000, Number.parseInt(timeoutValue ?? '20000', 10)));
const startedAt = Date.now();
const hostChecks = new Map();

function writeResult(result) {
    process.stdout.write(`${JSON.stringify(result)}\n`);
}

function isPublicAddress(address) {
    if (isIP(address) === 4) {
        const [a, b] = address.split('.').map(Number);

        return !(a === 0 || a === 10 || a === 127 || (a === 100 && b >= 64 && b <= 127) || (a === 169 && b === 254)
            || (a === 172 && b >= 16 && b <= 31) || (a === 192 && b === 168) || a >= 224);
    }

    const normalized = address.toLowerCase();

    return !(normalized === '::' || normalized === '::1' || normalized.startsWith('fc') || normalized.startsWith('fd')
        || normalized.startsWith('fe80') || normalized.startsWith('::ffff:'));
}

async function isPublicHost(hostname) {
    if (!hostChecks.has(hostname)) {
        hostChecks.set(hostname, (async () => {
            if (hostname === 'localhost' || hostname.endsWith('.localhost')) {
                return false;
            }

            if (isIP(hostname)) {
                return isPublicAddress(hostname);
            }

            try {
                const addresses = await lookup(hostname, { all: true });

                return addresses.length > 0 && addresses.every(({ address }) => isPublicAddress(address));
            } catch {
                return false;
            }
        })());
    }

    return hostChecks.get(hostname);
}

function isValidTarget() {
    try {
        const url = new URL(targetUrl);

        return ['http:', 'https:'].includes(url.protocol) && url.hostname === expectedHost && url.port === '' && isIP(pinnedIp) !== 0 && isPublicAddress(pinnedIp);
    } catch {
        return false;
    }
}

if (!isValidTarget() || !outputPath) {
    writeResult({ error: 'invalid_target' });
    process.exit(0);
}

let browser;

try {
    const args = [
        '--no-first-run',
        '--disable-background-networking',
        '--disable-component-update',
        '--disable-default-apps',
        '--disable-sync',
        `--host-resolver-rules=MAP ${expectedHost} ${pinnedIp},EXCLUDE localhost`,
    ];
    const launchOptions = { headless: true, args };
    browser = browserChannel === 'chromium'
        ? await chromium.launch(launchOptions)
        : await chromium.launch({ ...launchOptions, channel: 'chrome' });

    const context = await browser.newContext({ serviceWorkers: 'block', viewport: { width: 1366, height: 900 }, locale: 'zh-TW' });
    await context.routeWebSocket('**/*', (webSocket) => webSocket.close({ code: 1008, reason: 'Monitoring does not use WebSockets.' }));
    const page = await context.newPage();

    await page.route('**/*', async (route) => {
        try {
            const requestUrl = new URL(route.request().url());

            if (['GET', 'HEAD'].includes(route.request().method())
                && ['http:', 'https:'].includes(requestUrl.protocol)
                && (requestUrl.hostname === expectedHost || await isPublicHost(requestUrl.hostname))) {
                await route.continue();

                return;
            }

            await route.abort('blockedbyclient');
        } catch {
            await route.abort('blockedbyclient').catch(() => {});
        }
    });

    page.setDefaultNavigationTimeout(timeoutMilliseconds);
    page.setDefaultTimeout(timeoutMilliseconds);
    const response = await page.goto(targetUrl, { waitUntil: 'load', timeout: timeoutMilliseconds });
    await page.waitForTimeout(Math.min(2_000, Math.max(0, timeoutMilliseconds - (Date.now() - startedAt) - 3_000)));

    let selectorFound = null;

    if (requiredSelector) {
        selectorFound = await page.locator(requiredSelector).first().isVisible().catch(() => false);
    }

    await page.screenshot({ path: outputPath, type: 'png', fullPage: false });

    writeResult({
        status: response?.status() ?? null,
        final_url: page.url(),
        selector_found: selectorFound,
        form_count: await page.locator('form').count().catch(() => 0),
        elapsed_ms: Date.now() - startedAt,
    });
} catch {
    writeResult({ error: 'browser_navigation_failed' });
} finally {
    if (browser) {
        await browser.close().catch(() => {});
    }
}
