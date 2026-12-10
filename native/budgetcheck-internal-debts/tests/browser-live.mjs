// SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
import assert from 'node:assert/strict';
import { chromium } from '../../../mcp/node_modules/playwright/index.mjs';

const origin = process.env.BUDGETCHECK_TEST_BASE;
const password = process.env.BUDGETCHECK_TEST_PASSWORD;
const workspaceId = Number(process.env.BUDGETCHECK_TEST_WORKSPACE);
assert.match(origin ?? '', /^http:\/\/127\.0\.0\.1:[0-9]+$/);
assert.ok(password && Number.isSafeInteger(workspaceId) && workspaceId > 0);
const browser = await chromium.launch();
try {
    const page = await browser.newPage({ viewport: { width: 390, height: 840 }, locale: 'en-US' });
    await page.goto(origin + '/index.php/login');
    await page.locator('#user').fill('audit-admin');
    await page.locator('#password').fill(password);
    await page.locator('#password').press('Enter');
    await page.waitForURL(url => !url.pathname.endsWith('/login'));
    const dialogs = [];
    page.on('dialog', async dialog => {
        dialogs.push(dialog.type());
        await dialog.accept();
    });

    const getDebts = page.waitForResponse(response => {
        const url = new URL(response.url());
        return url.pathname.endsWith('/api/internal-debts') && url.searchParams.get('workspaceId') === String(workspaceId);
    });
    await page.goto(origin + '/index.php/apps/budgetcheck/debts?workspaceId=' + workspaceId);
    assert.equal((await getDebts).status(), 200);
    const form = page.locator('[data-bc-debt-create]');
    await form.getByLabel('Concept').fill('Browser fixture obligation');
    await form.getByLabel('Debtor').selectOption({ label: 'Fixture Participant' });
    await form.getByLabel('Creditor').selectOption('audit-admin');
    await form.locator('[name=amount]').fill('1705.58');
    await form.locator('[name=incurredOn]').fill('2026-12-01');
    assert.deepEqual(await form.locator(':invalid').evaluateAll(fields => fields.map(field => ({
        name: field.name, reason: field.validationMessage,
    }))), []);
    await form.evaluate(node => {
        node.dataset.testSubmitCount = '0';
        node.addEventListener('submit', () => { node.dataset.testSubmitCount = String(Number(node.dataset.testSubmitCount) + 1); });
    });
    const button = form.getByRole('button', { name: 'Record debt' });
    const details = await button.evaluate(node => ({ type: node.type, ownsForm: node.form?.matches('[data-bc-debt-create]') }));
    assert.deepEqual(details, { type: 'submit', ownsForm: true });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const [created] = await Promise.all([
        page.waitForResponse(response => response.request().method() === 'POST'
            && new URL(response.url()).pathname.endsWith('/api/internal-debts'), { timeout: 8000 }),
        button.press('Enter'),
    ]).catch(async error => {
        throw new Error([error.message, await page.locator('[data-bc-debts-status]').innerText(),
            await form.getAttribute('data-test-submit-count'), dialogs.join(','), new URL(page.url()).pathname, ...errors].join(' / '));
    });
    assert.equal(created.status(), 201);
    const createdDebt = (await created.json()).debt;
    const row = page.locator('[data-bc-debt-row="' + createdDebt.id + '"]');
    await row.getByText('Browser fixture obligation').waitFor();
    assert.match(await row.innerText(), /1,705\.58/);
    await row.getByText('View history', { exact: true }).click();
    await row.getByText('No settlements recorded.').waitFor();
    await row.getByLabel('Settlement amount').fill('150');
    await row.getByLabel('Paid on', { exact: true }).fill('2026-12-02');
    const optionalConcept = row.getByLabel('Expense concept');
    assert.equal(await optionalConcept.isVisible(), false);
    await row.getByRole('combobox').selectOption('expense_compensation');
    assert.equal(await optionalConcept.getAttribute('required'), '');
    await optionalConcept.fill('Synthetic advance');
    const settle = page.waitForResponse(response => response.request().method() === 'POST'
        && new URL(response.url()).pathname.endsWith('/settlements'));
    await row.getByRole('button', { name: 'Record settlement' }).click();
    const settled = await settle;
    assert.equal(settled.status(), 200);
    assert.equal((await settled.json()).debt.outstandingMinor, 155558);
    await row.getByText(/1,555\.58/).waitFor();
    const historyFromApi = await page.request.get(origin + '/index.php/apps/budgetcheck/api/internal-debts/'
        + workspaceId + '/' + createdDebt.id);
    assert.ok(historyFromApi.ok());
    const detail = await historyFromApi.json();
    assert.equal(detail.debt.id, createdDebt.id);
    const detailUrl = new URL(detail.debt.url);
    await page.goto(origin + detailUrl.pathname + detailUrl.search);
    await row.getByText('Synthetic advance', { exact: false }).waitFor();
    assert.equal(await page.locator('[data-bc-debt-row]').count(), 1);
    if (process.env.BUDGETCHECK_TEST_SCREENSHOT) {
        await page.locator('[data-bc-debts]').screenshot({ path: process.env.BUDGETCHECK_TEST_SCREENSHOT });
    }
    const participantPassword = process.env.BUDGETCHECK_TEST_PARTICIPANT_PASSWORD;
    if (participantPassword) {
        const participant = await browser.newPage({ viewport: { width: 390, height: 840 }, locale: 'en-US' });
        await participant.goto(origin + '/index.php/login');
        await participant.locator('#user').fill('fixture-party');
        await participant.locator('#password').fill(participantPassword);
        await participant.locator('#password').press('Enter');
        await participant.waitForURL(url => !url.pathname.endsWith('/login'));
        await participant.goto(origin + detailUrl.pathname + detailUrl.search);
        const authorized = participant.locator('[data-bc-debt-row="' + createdDebt.id + '"]');
        await authorized.getByText('Synthetic advance', { exact: false }).waitFor();
        assert.equal(await participant.locator('[data-bc-debt-create]').count(), 0);
        assert.equal(await authorized.getByRole('button', { name: /settlement|cancel debt/i }).count(), 0);
    }
    console.log(JSON.stringify({ workspaceId, debtId: createdDebt.id, outstandingMinor: 155558 }));
} finally {
    await browser.close();
}
