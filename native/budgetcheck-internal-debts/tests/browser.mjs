// SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { webkit, chromium } from '../../../mcp/node_modules/playwright/index.mjs';

const script = await readFile(process.argv[2], 'utf8');
const browserType = process.env.BUDGETCHECK_BROWSER === 'webkit' ? webkit : chromium;
const base = '/cloud/index.php/apps/budgetcheck/api/internal-debts';
const pageUrl = 'http://127.0.0.1:39771/cloud/index.php/apps/budgetcheck/debts?workspaceId=17';
const browser = await browserType.launch({ headless: true });
try {
    const page = await browser.newPage({ viewport: { width: 375, height: 812 }, locale: 'es-ES' });
    const requested = [];
    let listRequests = 0;
    await page.route('http://127.0.0.1:39771/**', async route => {
        const url = new URL(route.request().url());
        if (url.pathname.endsWith('/debts')) {
            return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="es"><body>
                <div data-bc-debts data-workspace-id="17" data-currency="EUR" data-decimals="2" data-can-manage="0" data-api-base="${base}">
                  <div data-bc-debts-status role="status">Loading</div>
                  <button type="button" data-bc-debts-retry hidden>Retry</button>
                  <button type="button" data-bc-debts-next hidden>Next</button>
                  <table><tbody data-bc-debts-rows><tr><td>Loading</td></tr></tbody></table>
                </div></body></html>` });
        }
        if (url.pathname === base) {
            requested.push(url);
            listRequests++;
            if (url.searchParams.get('workspaceId') !== '17' || listRequests === 2) {
                return route.fulfill({ status: 400, json: { message: 'Test request rejected' } });
            }
            return route.fulfill({ json: { items: [{
                id: 8, title: 'Fixture obligation', debtorName: 'Debtor', creditorName: 'Creditor',
                incurredOn: '2026-01-05', currency: 'EUR', currencyDecimals: 2,
                amountMinor: 170558, settledMinor: 0, outstandingMinor: 170558, status: 'open',
            }], nextAfterId: 8 } });
        }
        if (url.pathname === `${base}/17/8`) {
            return route.fulfill({ json: { settlements: [], nextAfterId: null } });
        }
        return route.abort();
    });
    await page.goto(pageUrl);
    const firstRequest = page.waitForRequest(request => new URL(request.url()).pathname === base);
    await page.addScriptTag({ content: script });
    assert.equal(new URL((await firstRequest).url()).searchParams.get('workspaceId'), '17');
    await page.getByText('Fixture obligation').waitFor();
    assert.match(await page.locator('[data-bc-debts-rows]').innerText(), /1[.\s]?705,58\s*€/);
    await page.locator('[data-bc-debts-next]').click();
    await page.getByText('Test request rejected').waitFor();
    await page.locator('[data-bc-debts-retry]').click();
    await page.getByText('Fixture obligation').waitFor();
    assert.equal(requested[1].searchParams.get('afterId'), '8');
    assert.equal(requested[2].searchParams.get('afterId'), '8');
    console.log('Debt page sends the workspace, formats the balance and recovers after an HTTP error under /cloud.');
} finally {
    await browser.close();
}
