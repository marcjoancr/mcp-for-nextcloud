// SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const origin = process.env.CHECK_BROWSER_ORIGIN;
const password = process.env.CHECK_BROWSER_PASSWORD;
const scenario = process.argv[2];
const test = scenario.split('-')[0];
const fixture = JSON.parse(process.argv[3]);
assert.match(origin ?? '', /^http:\/\/127\.0\.0\.1:[0-9]+$/);
assert.ok(password && Number.isSafeInteger(fixture.id) && fixture.id > 0);
const url = path => origin + '/index.php/apps/' + test + path;

async function responseJson(response) {
    if (!response.ok()) throw new Error('HTTP ' + response.status() + ' ' + await response.text());
    return response.json();
}

function responseFor(page, method, path) {
    return page.waitForResponse(response => response.request().method() === method
        && new URL(response.url()).pathname.replace(/^\/index\.php/, '') === '/apps/' + test + path);
}

async function nativeRead(page, path) {
    const requesttoken = await page.evaluate(() => window.OC.requestToken);
    return responseJson(await page.request.get(url(path), { headers: { requesttoken, Accept: 'application/json' } }));
}

async function budgetcheck(page) {
    const filters = new URLSearchParams({
        workspaceId: fixture.workspace, from: fixture.date, to: fixture.date, externalRef: 'BROWSER-INVOICE-451',
        isPlanned: '0', receiptId: fixture.receiptId,
    });
    const filteredResponse = responseFor(page, 'GET', '/api/transactions');
    await page.goto(url('/transactions?' + filters));
    const initial = await filteredResponse;
    for (const [key, value] of filters) assert.equal(new URL(initial.url()).searchParams.get(key), value);
    const matching = await responseJson(initial);
    assert.deepEqual(matching.items.map(item => item.id), [fixture.id]);
    assert.equal(matching.total, 1);
    const row = page.locator('[data-bc-tx-id="' + fixture.id + '"]');
    await row.getByText('Fixture stationery').waitFor();
    const wrongState = new URLSearchParams(filters);
    wrongState.set('isPlanned', '1');
    const nonmatching = await nativeRead(page, '/api/transactions?' + wrongState);
    assert.deepEqual(nonmatching.items, []);
    assert.equal(nonmatching.total, 0);
    const exportResponse = await page.request.get(url('/export/transactions?' + filters + '&format=csv'));
    assert.ok(exportResponse.ok());
    assert.match(await exportResponse.text(), /Fixture stationery/);
    const exportEmpty = await page.request.get(url('/export/transactions?' + wrongState + '&format=csv'));
    assert.ok(exportEmpty.ok());
    assert.doesNotMatch(await exportEmpty.text(), /Fixture stationery/);
    await row.getByRole('button', { name: 'Actions for Fixture stationery' }).click();
    await row.getByRole('menuitem', { name: 'Edit', exact: true }).click();
    const modal = page.getByRole('dialog');
    await modal.getByRole('button', { name: 'Open browser-receipt-original.txt in gallery' }).first().waitFor();
    const attachmentsPath = '/api/transactions/' + fixture.id + '/attachments';
    const attachments = await nativeRead(page, attachmentsPath);
    assert.ok(attachments.attachments.some(link => link.id === fixture.receiptId));

    await modal.locator('[name=title]').fill('Edited through BudgetCheck');
    await modal.getByLabel('Add receipt or image').setInputFiles({
        name: 'browser-native-receipt.pdf', mimeType: 'application/pdf',
        buffer: Buffer.from('%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n'),
    });
    const updated = responseFor(page, 'PUT', '/api/transactions/' + fixture.id);
    const uploaded = responseFor(page, 'POST', attachmentsPath);
    await modal.getByRole('button', { name: 'Save changes', exact: true }).click();
    assert.ok((await updated).ok());
    assert.ok((await uploaded).ok());
    await row.getByText('Edited through BudgetCheck').waitFor();
    const after = await nativeRead(page, attachmentsPath);
    return { ...fixture, uploadId: after.attachments.find(link => link.fileName === 'browser-native-receipt.pdf').id };
}

async function budgetcheckRecurringHistory(page) {
    await page.goto(url('/settings/recurring?workspaceId=' + fixture.workspace));
    const rule = page.getByRole('row').filter({ hasText: 'Synthetic subscription' });
    await rule.getByRole('button', { name: /Occurrence history/ }).click();
    const history = page.locator('[data-bc-occurrence-history]');
    await history.getByRole('listitem').filter({ hasText: 'Skipped in a closed period' }).waitFor();
    assert.ok((await history.getByRole('listitem').filter({ hasText: 'Booked from plan' }).innerText()).includes('#' + fixture.promotedId));
    const payload = await nativeRead(page, '/api/workspaces/' + fixture.workspace + '/recurring-rules/' + fixture.id + '/occurrences');
    assert.ok(payload.items.some(item => item.outcome === 'promoted' && item.transactionId === fixture.promotedId));
    assert.ok(payload.items.some(item => item.occurrenceDate === '2028-04-30' && item.outcome === 'skipped_closed'));
    if (!fixture.verifyAmountRevision) return fixture;
    await rule.getByRole('button', { name: /Amount revisions/ }).click();
    const revisions = page.locator('[data-bc-amount-revisions]');
    await revisions.getByRole('listitem').filter({ hasText: '412.50' }).waitFor();
    await revisions.getByLabel('Effective date').fill('2028-06-30');
    await revisions.getByLabel('New amount').fill('425.00');
    const revisionPath = '/api/workspaces/' + fixture.workspace + '/recurring-rules/' + fixture.id + '/amount-revisions';
    const preview = responseFor(page, 'GET', revisionPath + '/preview');
    await revisions.getByRole('button', { name: 'Preview changes' }).click();
    const latestPreview = await responseJson(await preview);
    assert.ok(latestPreview.occurrences.some(item => item.affected && item.afterAmountMinor === 42500));
    const saved = responseFor(page, 'POST', revisionPath);
    await revisions.getByRole('button', { name: 'Schedule amount change' }).click();
    const result = await responseJson(await saved);
    assert.equal(result.revision.effectiveDate, '2028-06-30');
    return { ...fixture, uiAmountRevisionId: result.revision.id };
}

async function budgetcheckExpenseSplits(page) {
    await page.goto(url('/transactions?workspaceId=' + fixture.workspace + '&from=2028-11-30&to=2028-12-03'));
    const historical = page.locator('[data-bc-tx-id="' + fixture.id + '"]');
    assert.equal(await page.evaluate(() => typeof window.BudgetCheckExpenseSplits?.open), 'function');
    const historicalResponse = responseFor(page, 'GET', '/api/workspaces/' + fixture.workspace + '/transactions/' + fixture.id + '/expense-split');
    await historical.getByRole('button', { name: 'Partner split' }).click();
    assert.equal((await responseJson(await historicalResponse)).classified, true);
    const dialog = page.getByRole('dialog');
    await dialog.getByText('Confirmed split').waitFor();
    await dialog.getByRole('listitem').filter({ hasText: 'Debt #' + fixture.openingDebtId }).waitFor();
    await dialog.getByRole('button', { name: 'Close', exact: true }).click();

    const personal = page.locator('[data-bc-tx-id="' + fixture.uiTransactionId + '"]');
    await personal.getByRole('button', { name: 'Partner split' }).click();
    await dialog.getByLabel('Payer').fill(fixture.actorUid);
    await dialog.getByLabel('Expense classification').selectOption('personal');
    await dialog.getByLabel('Beneficiary').fill(fixture.actorUid);
    await dialog.getByLabel('Share type').selectOption('personal');
    await dialog.getByLabel('Amount or basis points').fill('12.34');
    const api = '/api/workspaces/' + fixture.workspace + '/transactions/' + fixture.uiTransactionId + '/expense-split';
    const preview = responseFor(page, 'POST', api + '/preview');
    await dialog.getByRole('button', { name: 'Preview changes' }).click();
    assert.equal((await responseJson(await preview)).allocations[0].amountMinor, 1234);
    const saved = responseFor(page, 'POST', api);
    await dialog.getByRole('button', { name: 'Confirm split' }).click();
    const result = await responseJson(await saved);
    assert.equal(result.allocations[0].amountMinor, 1234);
    assert.equal(result.bookedHasPaymentEvidence, false);
    await dialog.getByRole('button', { name: 'Close', exact: true }).click();

    await page.goto(url('/debts?workspaceId=' + fixture.debtWorkspace));
    const balances = page.locator('[data-bc-debt-balance]');
    await balances.getByLabel('Participant').selectOption('fixture-party');
    await balances.getByLabel('Through date').fill('2028-12-02');
    await balances.getByRole('button', { name: 'Show balance' }).click();
    await balances.getByRole('listitem').filter({ hasText: /Payable.*1,555\.58/ }).waitFor();
    return { ...fixture, uiSplitId: result.splitId };
}

async function projectcheck(page) {
    const projectUrl = new URL(fixture.url);
    const fixtureUrl = origin + projectUrl.pathname + projectUrl.search;
    await page.goto(fixtureUrl);
    await page.getByRole('heading', { name: 'Fixture delivery', exact: true }).waitFor();
    const path = '/api/projects/' + fixture.id;
    const before = (await nativeRead(page, path)).project;
    assert.equal(before.id, fixture.id);

    await page.goto(url('/projects/' + fixture.id + '/edit'));
    await page.locator('#project-form [name=name]').fill('Edited through ProjectCheck');
    const summary = page.locator('#short_description');
    const disclosure = summary.locator('xpath=ancestor::details').first();
    if (await disclosure.count() && await disclosure.getAttribute('open') === null) {
        await disclosure.locator('summary').first().click();
    }
    assert.equal(await summary.inputValue(), 'Fixture project summary');
    await summary.fill('Project summary changed through the browser');
    const save = responseFor(page, 'POST', '/projects/' + fixture.id + '/update');
    await page.getByRole('button', { name: 'Save project', exact: true }).click();
    const response = await save;
    const redirect = response.headers().location;
    assert.ok([302, 303].includes(response.status()));
    assert.equal(new URL(redirect, origin).searchParams.get('message'), 'success', redirect);
    await page.goto(fixtureUrl);
    await page.getByRole('heading', { name: 'Edited through ProjectCheck', exact: true }).waitFor();
    const after = (await nativeRead(page, path)).project;
    assert.equal(after.id, fixture.id);
    return fixture;
}

async function customercheckProposals(page) {
    await page.goto(url('/companies/' + fixture.id));
    await page.locator('#crm-360-tab-deals').click();
    const section = page.locator('#crm-commercial-proposals');
    await section.getByText('Revisions and acceptance', { exact: true }).click();
    await section.getByText('Printed materials', { exact: false }).first().waitFor();
    const path = '/api/v1/companies/' + fixture.id + '/commercial-proposals/' + fixture.proposalId;
    const proposal = (await nativeRead(page, path)).data;
    assert.equal(proposal.current.amountMinor, 0);
    assert.equal(proposal.current.acceptance, null);
    assert.equal(proposal.versions[0].amountMinor, 35000);
    assert.equal(proposal.versions[0].acceptance.versionId, fixture.acceptedId);
    return fixture;
}

async function customercheckTerms(page) {
    await page.goto(url('/companies/' + fixture.id));
    await page.locator('#crm-360-tab-deals').click();
    const section = page.locator('#crm-commercial-terms');
    await section.getByText(/350\.00 EUR/).waitFor();
    const path = '/api/v1/companies/' + fixture.id + '/commercial-terms';
    const before = (await nativeRead(page, path)).data;
    assert.equal(before.current.effectiveDateStatus, 'provisional');
    const form = section.locator('[data-commercial-terms-form]');
    await form.locator('[name=amountEur]').fill('351.23');
    const saved = responseFor(page, 'POST', path);
    await form.getByRole('button', { name: 'Append commercial revision' }).click();
    await page.getByRole('button', { name: 'Append revision', exact: true }).click();
    const changed = (await responseJson(await saved)).data;
    assert.equal(changed.current.amountCents, 35123);
    assert.equal(changed.seriesId, before.seriesId);
    return { ...fixture, uiRevisionId: changed.current.id };
}

async function projectcheckCommercial(page) {
    await page.goto(url('/projects/' + fixture.internalId));
    await page.getByRole('heading', { name: 'Fixture internal operations', exact: true }).waitFor();
    await page.getByText('No customer', { exact: true }).first().waitFor();
    const internal = await nativeRead(page, '/api/projects/' + fixture.internalId);
    assert.equal(internal.customerId, null);
    await page.goto(url('/projects/' + fixture.id));
    await page.getByText(/920\.00 EUR/).first().waitFor();
    await page.goto(url('/projects/' + fixture.id + '/edit'));
    const status = page.locator('#price_intent_status');
    const disclosure = status.locator('xpath=ancestor::details').first();
    if (await disclosure.count() && await disclosure.getAttribute('open') === null) {
        await disclosure.locator('summary').first().click();
    }
    assert.equal(await status.inputValue(), 'agreed');
    await status.selectOption('free');
    assert.equal(await page.locator('#price_intent_amount').isDisabled(), true);
    const save = responseFor(page, 'POST', '/projects/' + fixture.id + '/update');
    await page.getByRole('button', { name: 'Save project', exact: true }).click();
    const response = await save;
    assert.ok([302, 303].includes(response.status()));
    assert.equal(new URL(response.headers().location, origin).searchParams.get('message'), 'success');
    await page.goto(url('/projects/' + fixture.id));
    await page.getByText('Explicitly free', { exact: true }).waitFor();
    const after = await nativeRead(page, '/api/projects/' + fixture.id);
    assert.deepEqual(after.commercialPrice, { status: 'free', type: null, amount: null, currency: null });
    return fixture;
}

async function contractcheck(page) {
    const path = '/api/contracts/' + fixture.id;
    await page.goto(url('/contracts/' + fixture.id));
    await page.getByRole('heading', { name: 'Fixture contract', exact: true }).waitFor();
    const { data: before } = await nativeRead(page, path);
    assert.equal(before.id, fixture.id);
    assert.equal(before.title, 'Fixture contract');

    await page.goto(url('/contracts/' + fixture.id + '/edit'));
    const title = page.locator('#cc-f-title');
    await page.locator('#cc-f-revision').waitFor({ state: 'attached' });
    await page.waitForFunction(() => document.querySelector('#cc-f-title')?.value === 'Fixture contract');
    await title.fill('Edited through ContractCheck');
    const save = responseFor(page, 'PUT', path);
    await page.getByRole('button', { name: 'Save contract' }).press('Enter');
    assert.ok((await save).ok());
    await page.getByRole('heading', { name: 'Edited through ContractCheck', exact: true }).waitFor();
    const { data: after } = await nativeRead(page, path);
    assert.equal(after.id, fixture.id);
    assert.equal(after.title, 'Edited through ContractCheck');
    await page.getByRole('heading', { name: after.title, exact: true }).waitFor();
    return fixture;
}

async function contractcheckDraft(page) {
    await page.goto(url('/contracts/' + fixture.id + '/edit'));
    await page.waitForFunction(() => document.querySelector('#cc-f-title')?.value === 'Fixture incomplete service');
    assert.equal(await page.locator('#cc-f-end').inputValue(), '');
    assert.equal(await page.locator('#cc-f-anchor').inputValue(), '');
    await page.locator('#cc-f-end').fill('2028-07-31');
    await page.locator('#cc-f-notice-value').fill('30');
    await page.locator('#cc-f-notice-unit').selectOption('days');
    await page.locator('#cc-f-anchor').selectOption('contract_end');
    const path = '/api/contracts/' + fixture.id;
    const saved = responseFor(page, 'PUT', path);
    await page.getByRole('button', { name: 'Save contract' }).click();
    assert.ok((await saved).ok());
    await page.getByRole('heading', { name: 'Fixture incomplete service', exact: true }).waitFor();
    const after = (await nativeRead(page, path)).data;
    assert.equal(after.status, 'draft');
    assert.equal(after.endDate, '2028-07-31');
    assert.notEqual(after.revision, fixture.revision);
    return { ...fixture, uiRevision: after.revision };
}

async function inventorycheck(page) {
    await page.goto(url('/items/' + fixture.id));
    await page.getByRole('heading', { name: 'Fixture cable', exact: true }).waitFor();
    const historyPath = '/api/movements';
    const query = '?itemId=' + fixture.id + '&locationId=' + fixture.location;
    const before = await nativeRead(page, historyPath + query);
    assert.ok(before.data.some(row => row.id === fixture.movementId));
    const row = page.getByRole('row').filter({ hasText: 'Browser shelf' });
    await row.getByRole('cell', { name: '7', exact: true }).waitFor();
    await row.getByRole('button', { name: 'Receive', exact: true }).click();
    const modal = page.getByRole('dialog');
    await modal.getByLabel('Quantity', { exact: true }).fill('2');
    const receive = responseFor(page, 'POST', '/api/movements/receive');
    await modal.getByRole('button', { name: 'Receive', exact: true }).click();
    const result = await responseJson(await receive);
    await row.getByRole('cell', { name: '9', exact: true }).waitFor();
    const after = await nativeRead(page, historyPath + query);
    assert.ok(after.data.some(row => row.id === result.movements[0].id));
    return { ...fixture, browserMovementId: result.movements[0].id };
}

async function budgetcheckTreasury(page) {
    const path = `/api/workspaces/${fixture.workspace}/treasury/accounts`;
    await page.goto(url('/treasury?workspaceId=' + fixture.workspace));
    const picker = page.locator('[data-treasury-account-select]');
    await picker.locator(`option[value="${fixture.id}"]`).waitFor({ state: 'attached' });
    await picker.selectOption(String(fixture.id));
    await page.locator(`[data-event-id="${fixture.reimbursementId}"]`).getByText('Partner reimbursement').waitFor();
    await page.locator('[data-treasury-calculated]').getByText(/1,100\.00/).waitFor();
    const nativeAccount = await nativeRead(page, `${path}/${fixture.id}`);
    assert.equal(nativeAccount.account.calculatedBalanceMinor, 110000);
    assert.equal(nativeAccount.account.reconciliation.reconciledBalanceMinor, null);

    const opening = page.locator('[data-treasury-opening]');
    await opening.getByLabel('Name').fill('Browser cash account');
    await opening.getByLabel('Declared opening balance').fill('12.00');
    await opening.getByLabel('Opening balance date').fill(fixture.date);
    const previewAccount = responseFor(page, 'POST', path + '/preview');
    await opening.getByRole('button', { name: 'Review account' }).click();
    assert.equal((await responseJson(await previewAccount)).after.openingBalanceMinor, 1200);
    const saveAccount = responseFor(page, 'POST', path);
    await opening.getByRole('button', { name: 'Confirm account' }).click();
    const { account } = await responseJson(await saveAccount);
    await opening.getByText('Saved.').waitFor();

    const event = page.locator('[data-treasury-event]');
    await event.getByLabel('Type').selectOption('receipt');
    await event.getByLabel('Destination account').selectOption(String(account.id));
    await event.locator('input[name=eventDate]').fill(fixture.date);
    await event.getByLabel(/^Amount/).fill('3.21');
    await event.getByLabel('Concept').fill('Browser receipt');
    const eventBase = `/api/workspaces/${fixture.workspace}/treasury/events`;
    const previewEvent = responseFor(page, 'POST', eventBase + '/preview');
    await event.getByRole('button', { name: 'Review cash event' }).click();
    const plan = await responseJson(await previewEvent);
    assert.equal(plan.accountBalancesAfterMinor[account.id], 1521);
    const saveEvent = responseFor(page, 'POST', eventBase + '/confirm');
    await event.getByRole('button', { name: 'Confirm cash event' }).click();
    const saved = await responseJson(await saveEvent);
    await page.locator(`[data-event-id="${saved.event.id}"]`).getByText('Browser receipt').waitFor();
    return { ...fixture, uiAccountId: account.id, uiEventId: saved.event.id };
}

async function budgetcheckStatements(page) {
    const path = `/api/workspaces/${fixture.workspace}/treasury/accounts/${fixture.id}/statements`;
    await page.goto(url('/treasury?workspaceId=' + fixture.workspace));
    const picker = page.locator('[data-treasury-account-select]');
    await picker.locator(`option[value="${fixture.id}"]`).waitFor({ state: 'attached' });
    await picker.selectOption(String(fixture.id));
    const statements = page.locator('[data-bc-treasury-statements]');
    await statements.getByText('Import statement CSV', { exact: true }).click();
    const form = statements.locator('[data-statement-import-form]');
    await form.getByLabel('Statement file').setInputFiles({
        name: 'browser-statement.csv', mimeType: 'text/csv',
        buffer: Buffer.from(`date,amount,memo,ref\n${fixture.date},2.23,Browser bank export,bank-001\n`),
    });
    await form.getByLabel('Date column').fill('date');
    await form.getByLabel('Amount column').fill('amount');
    await form.getByLabel('Description column').fill('memo');
    await form.getByLabel('Reference column').fill('ref');
    await form.getByLabel('Statement closing date').fill(fixture.date);
    await form.getByLabel('Statement closing balance').fill('102.23');
    const preview = responseFor(page, 'POST', path + '/preview');
    await form.getByRole('button', { name: 'Preview statement' }).click();
    assert.equal((await responseJson(await preview)).rows[0].signedAmountMinor, 223);
    const saved = responseFor(page, 'POST', path);
    await form.getByRole('button', { name: 'Confirm statement import' }).click();
    const imported = await responseJson(await saved);
    await statements.getByLabel('Cash event for row', { exact: false }).selectOption(String(fixture.browserEventId));
    await statements.getByRole('button', { name: 'Review reconciliation' }).click();
    const confirmation = responseFor(page, 'POST', `/api/workspaces/${fixture.workspace}/treasury/statements/${imported.importId}/reconcile`);
    await statements.getByRole('button', { name: 'Confirm reconciliation' }).click();
    assert.equal((await responseJson(await confirmation)).reconciledCount, 1);
    await page.locator('[data-treasury-reconciled]').getByText(/102\.23/).waitFor();
    return { ...fixture, uiImportId: imported.importId };
}

async function budgetcheckCashOutlook(page) {
    const path = `/api/workspaces/${fixture.id}/treasury/commitments`;
    await page.goto(url(`/treasury?workspaceId=${fixture.id}`));
    const panel = page.locator('[data-future-cash-outlook]');
    const form = panel.locator('[data-commitment-create]');
    await form.locator(`[name=accountId] option[value="${fixture.accountId}"]`).waitFor({ state: 'attached' });
    const create = async (label, amount, date) => {
        await form.locator('[name=accountId]').selectOption(String(fixture.accountId));
        await form.locator('[name=amount]').fill(amount);
        await form.locator('[name=expectedDate]').fill(date ?? '');
        await form.locator('[name=concept]').fill(label);
        const review = responseFor(page, 'POST', path + '/preview');
        await form.getByRole('button', { name: 'Review expectation' }).click();
        const plan = await responseJson(await review);
        assert.equal(plan.intent.expectedDate, date);
        const confirmed = responseFor(page, 'POST', path);
        await form.getByRole('button', { name: 'Confirm expectation' }).click();
        return (await responseJson(await confirmed)).commitment.id;
    };
    const resolvedId = await create('Browser cash linked event', '13.00', fixture.expectedDate);
    const incoming = panel.getByRole('row').filter({ hasText: 'Browser cash linked event' });
    await incoming.getByRole('spinbutton', { name: 'Exact existing cash event ID' }).fill(String(fixture.eventId));
    const resolvePlan = responseFor(page, 'POST', `${path}/${resolvedId}/resolve/preview`);
    await incoming.getByRole('button', { name: 'Review actual event' }).click();
    const preview = await responseJson(await resolvePlan);
    assert.equal(preview.expectedDate, fixture.expectedDate);
    assert.equal(preview.actualEvent.eventDate, fixture.today);
    const resolved = responseFor(page, 'POST', `${path}/${resolvedId}/resolve`);
    await incoming.getByRole('button', { name: 'Confirm resolution' }).click();
    assert.equal((await responseJson(await resolved)).commitment.resolvedEventId, fixture.eventId);
    await incoming.waitFor({ state: 'detached' });
    const cancelledId = await create('Browser unknown date cancellation', '7.00', null);
    const incomplete = panel.getByRole('row').filter({ hasText: 'Browser unknown date cancellation' });
    await incomplete.getByPlaceholder('Reason for cancelling this expectation').fill('Synthetic correction from Treasury');
    const cancelPlan = responseFor(page, 'POST', `${path}/${cancelledId}/cancel/preview`);
    await incomplete.getByRole('button', { name: 'Review cancellation' }).click();
    assert.equal((await responseJson(await cancelPlan)).commitment.id, cancelledId);
    const cancelled = responseFor(page, 'POST', `${path}/${cancelledId}/cancel`);
    await incomplete.getByRole('button', { name: 'Confirm cancellation' }).click();
    assert.equal((await responseJson(await cancelled)).commitment.state, 'cancelled');
    return { ...fixture, resolvedId, cancelledId };
}

async function budgetcheckStatementChain(page) {
    const path = `/api/workspaces/${fixture.workspace}/treasury/statements/chain`;
    await page.goto(url('/treasury?workspaceId=' + fixture.workspace));
    const picker = page.locator('[data-treasury-account-select]');
    await picker.locator(`option[value="${fixture.id}"]`).waitFor({ state: 'attached' });
    await picker.selectOption(String(fixture.id));
    const statements = page.locator('[data-bc-treasury-statements]');
    const current = statements.locator('[data-statement-imports]');
    await current.locator(`option[value="${fixture.currentImportId}"]`).waitFor({ state: 'attached' });
    await current.selectOption(String(fixture.currentImportId));
    await statements.getByText('Link consecutive statements', { exact: true }).click();
    await statements.locator('[data-statement-chain-prior]').selectOption(String(fixture.priorImportId));
    const preview = responseFor(page, 'POST', path + '/preview');
    await statements.getByRole('button', { name: 'Review statement link' }).click();
    const plan = await responseJson(await preview);
    assert.deepEqual(plan.prior, { importId: fixture.priorImportId, closingDate: fixture.priorClosingDate, closingBalanceMinor: 11000 });
    assert.deepEqual(plan.current, { importId: fixture.currentImportId, closingDate: fixture.currentClosingDate, closingBalanceMinor: 11500 });
    const saved = responseFor(page, 'POST', path);
    await statements.getByRole('button', { name: 'Confirm statement link' }).click();
    const result = await responseJson(await saved);
    assert.equal(result.priorImportId, fixture.priorImportId);
    assert.equal(result.currentImportId, fixture.currentImportId);
    await page.locator('[data-treasury-reconciled]').getByText(/115\.00/).waitFor();
    return { ...fixture, chainId: result.chainId };
}

async function customercheckDossier(page) {
    const source = `/api/v1/companies/${fixture.id}/commercial-dossier-links`;
    const load = responseFor(page, 'GET', source);
    await page.goto(url('/companies/' + fixture.id));
    const data = (await responseJson(await load)).data;
    assert.equal(data.contracts.items[0].id, fixture.contractLinkId);
    assert.equal(data.contracts.items[0].acceptanceId, fixture.acceptanceId);
    assert.equal(data.opportunities.items[0].dealId, fixture.opportunityId);
    assert.equal(data.projects.items[0].projectId, fixture.projectId);
    await page.locator('#crm-360-tab-deals').click();
    const panel = page.locator('#crm-commercial-dossier');
    async function detachLink(linkId, reason) {
        const row = panel.locator('[data-dossier-list] > li').filter({ hasText: `Link #${linkId} ·` }).filter({
            has: page.locator(`a[href$="/contracts/${fixture.contractId}"]`),
        });
        await row.getByRole('link').waitFor();
        await row.getByLabel('Reason for detaching this link').fill(reason);
        const mutation = source + `/${linkId}/detach`;
        const review = responseFor(page, 'POST', mutation + '/preview');
        await row.getByRole('button', { name: 'Review detach' }).click();
        const reviewed = (await responseJson(await review)).data;
        assert.equal(reviewed.target.linkId, linkId);
        assert.equal(reviewed.target.edge.contractId, fixture.contractId);
        const detach = responseFor(page, 'POST', mutation);
        await row.getByRole('button', { name: 'Confirm detach' }).click();
        await responseJson(await detach);
        await row.getByText('detached', { exact: false }).waitFor();
    }

    await detachLink(fixture.contractLinkId, 'Synthetic browser dossier correction');
    const proposalId = data.contracts.items[0].proposalId;
    const form = panel.locator('[data-dossier-contract-form]');
    await form.locator('[data-contract-proposal]').selectOption(String(proposalId));
    await form.locator('[data-contract-acceptance]').selectOption(`1:${fixture.acceptanceId}`);
    await form.locator('[data-contract-id]').fill(String(fixture.contractId));
    const review = responseFor(page, 'POST', source + '/attach/preview');
    await form.getByRole('button', { name: 'Review link' }).click();
    const plan = (await responseJson(await review)).data;
    assert.equal(plan.target.contractId, fixture.contractId);
    assert.equal(plan.target.acceptanceId, fixture.acceptanceId);
    const apply = responseFor(page, 'POST', source + '/attach');
    await form.getByRole('button', { name: 'Confirm link' }).click();
    const attached = (await responseJson(await apply)).data;
    assert.notEqual(attached.id, fixture.contractLinkId);
    assert.equal(attached.state, 'active');
    await detachLink(attached.id, 'Synthetic browser reattachment review');
    return { ...fixture, reattachedLinkId: attached.id };
}

async function budgetcheckProcurementReceipts(page) {
    const path = `/api/workspaces/${fixture.workspace}/documents/${fixture.id}/procurement-receipts`;
    await page.goto(url('/economic-documents?workspaceId=' + fixture.workspace));
    const picker = page.locator('[data-doc-select]');
    await picker.locator(`option[value="${fixture.id}"]`).waitFor({ state: 'attached' });
    await picker.selectOption(String(fixture.id));
    const panel = page.locator('[data-doc-procurement-section]');
    const link = panel.locator('[data-doc-procurement-list] li').filter({ hasText: `#${fixture.movementId}` });
    await link.getByText('active', { exact: false }).waitFor();
    const data = await nativeRead(page, path);
    assert.equal(data.items[0].id, fixture.linkId);
    assert.equal(data.items[0].lineId, fixture.lineId);
    assert.equal(data.items[0].orderSheetId, fixture.orderSheetId);
    const detach = responseFor(page, 'POST', path + `/${fixture.linkId}/detach`);
    page.on('dialog', async dialog => {
        await dialog.accept(dialog.type() === 'prompt' ? 'Synthetic browser correction' : undefined);
    });
    await link.getByRole('button', { name: 'Review unlink' }).click();
    await responseJson(await detach);
    await link.getByText('detached', { exact: false }).waitFor();
    return fixture;
}

async function budgetcheckEconomicDocuments(page) {
    const path = `/api/workspaces/${fixture.workspace}/documents/${fixture.id}`;
    await page.goto(url('/economic-documents?workspaceId=' + fixture.workspace));
    const doc = page.locator('[data-bc-economic-documents]');
    const picker = doc.locator('[data-doc-select]');
    await picker.locator(`option[value="${fixture.id}"]`).waitFor({ state: 'attached' });
    await picker.selectOption(String(fixture.id));
    await doc.getByRole('cell', { name: 'Personal line excluded from shared expense', exact: true }).waitFor();
    await doc.getByRole('link', { name: 'source-document.pdf' }).waitFor();
    const data = (await nativeRead(page, path)).document;
    assert.equal(data.sourceFile.id, fixture.fileId);
    assert.equal(data.expenseReferences.length, 1);
    assert.equal(data.expenseReferences[0].amountMinor, 4800);
    assert.equal(data.outstandingMinor, 9400);

    const payment = doc.locator('[data-doc-payment]');
    await payment.getByLabel('Amount', { exact: true }).fill('1.23');
    const preview = responseFor(page, 'POST', path + '/payments/preview');
    await payment.getByRole('button', { name: 'Review payment' }).click();
    const plan = await responseJson(await preview);
    assert.equal(plan.payment.paidOn, null);
    assert.equal(plan.outstandingAfterMinor, 9277);
    const save = responseFor(page, 'POST', path + '/payments');
    await payment.getByRole('button', { name: 'Confirm payment' }).click();
    const savedPayment = await save;
    const updated = await responseJson(savedPayment);
    assert.equal(updated.payments.at(-1).amountMinor, 123);
    const requesttoken = await page.evaluate(() => window.OC.requestToken);
    const replay = await responseJson(await page.request.post(url(path + '/payments'), {
        data: savedPayment.request().postDataJSON(), headers: { requesttoken, Accept: 'application/json' },
    }));
    assert.equal(replay.recordedPaymentId, updated.recordedPaymentId);
    assert.equal(replay.outstandingMinor, 9277);
    await doc.locator('[data-doc-fields]').getByText(/92\.77/).waitFor();
    const correction = doc.locator('[data-doc-payment-void]');
    const hasCorrection = await correction.count() === 1;
    if (hasCorrection) {
        await correction.locator('[name=paymentId]').selectOption(String(updated.recordedPaymentId));
        await correction.getByLabel('Reason', { exact: true }).fill('Browser fixture payment correction');
        const reviewedCorrection = responseFor(page, 'POST', path + '/payment-corrections/preview');
        await correction.getByRole('button', { name: 'Review correction' }).click();
        const correctionPlan = await responseJson(await reviewedCorrection);
        assert.equal(correctionPlan.outstandingBeforeMinor, 9277);
        assert.equal(correctionPlan.outstandingAfterMinor, 9400);
        const confirmCorrection = responseFor(page, 'POST', path + '/payment-corrections');
        await correction.getByRole('button', { name: 'Confirm correction' }).click();
        const corrected = (await responseJson(await confirmCorrection)).document;
        assert.equal(corrected.payments.at(-1).id, updated.recordedPaymentId);
        assert.equal(corrected.payments.at(-1).status, 'voided');
        await doc.locator('[data-doc-payments]').getByText(/Browser fixture payment correction/).waitFor();
    }
    return { ...fixture, uiPaymentId: updated.recordedPaymentId, uiPaymentVoided: hasCorrection };
}

async function budgetcheckAnnualPlans(page) {
    await page.goto(url('/annual-plans?workspaceId=' + fixture.workspace));
    await page.locator('#bc-annual-year').fill(String(fixture.year));
    await page.locator('#bc-annual-year').press('Tab');
    await page.getByRole('button', { name: /Annual license/ }).click();
    const detail = page.locator('[data-bc-annual-detail]');
    await detail.getByText(/^Known annual price/).waitFor();
    const api = `/api/workspaces/${fixture.workspace}/annual-plans/${fixture.id}`;
    const before = (await nativeRead(page, api)).plan;
    assert.equal(before.knownAnnualPriceMinor, 12001);
    assert.equal(before.actuals[0].cashPaymentEvidence, false);
    const form = page.locator('[data-bc-annual-form]');
    await form.getByLabel('Known annual price').fill('0');
    await form.locator('[data-bc-planned-month="12"]').fill('0');
    const preview = responseFor(page, 'POST', api + '/preview-revision');
    await form.getByRole('button', { name: 'Review plan' }).click();
    assert.equal((await responseJson(await preview)).after.knownAnnualPriceMinor, 0);
    const save = responseFor(page, 'POST', api + '/revisions');
    await form.getByRole('button', { name: 'Confirm plan' }).click();
    const changed = (await responseJson(await save)).plan;
    assert.equal(changed.knownAnnualPriceMinor, 0);
    assert.equal(changed.months[0].reserveMinor, 1300);
    assert.notEqual(changed.revisionId, fixture.priorRevisionId);
    return { ...fixture, uiRevisionId: changed.revisionId };
}

async function budgetcheckProjectWorkspaceLink(page) {
    await page.goto(url('/dashboard?workspaceId=' + fixture.workspace));
    const card = page.locator('[data-bc-project-link]');
    await card.getByRole('link', { name: /Open linked project/ }).waitFor();
    const api = '/api/project-workspace-links';
    const initial = await nativeRead(page, api + '/workspaces/' + fixture.workspace);
    assert.equal(initial.link.id, fixture.id);
    assert.equal(initial.link.projectId, fixture.project);
    const detach = api + '/' + fixture.id + '/detach';
    await card.getByLabel('Reason for detaching').fill('Browser rehearsal detachment');
    const review = responseFor(page, 'POST', detach + '/preview');
    await card.getByRole('button', { name: 'Review detachment' }).click();
    assert.equal((await responseJson(await review)).before.linkId, fixture.id);
    const saved = responseFor(page, 'POST', detach);
    await card.getByRole('button', { name: 'Confirm project relationship' }).click();
    assert.equal((await responseJson(await saved)).link.state, 'detached');
    await card.getByText('No visible project link.').waitFor();
    await card.getByLabel('ProjectCheck project ID').fill(String(fixture.project));
    const linkReview = responseFor(page, 'POST', api + '/preview');
    await card.getByRole('button', { name: 'Review project link' }).click();
    assert.equal((await responseJson(await linkReview)).before.projectId, fixture.project);
    const relink = responseFor(page, 'POST', api);
    await card.getByRole('button', { name: 'Confirm project relationship' }).click();
    const updated = (await responseJson(await relink)).link;
    assert.equal(updated.id, fixture.id);
    assert.equal(updated.revision, 3);
    await card.getByRole('link', { name: /Open linked project/ }).waitFor();
    return { ...fixture, uiRelinkRevision: updated.revision };
}

async function inventorycheckCycleCount(page) {
    await page.goto(url('/stocktake/' + fixture.id));
    const row = page.getByRole('row').filter({ hasText: 'Rehearsal untracked cable' });
    const input = row.getByLabel('Counted quantity');
    await input.waitFor();
    assert.equal(Number(await input.inputValue()), 5);
    const line = '/api/cycle-counts/lines/' + fixture.lineId;
    const saved = responseFor(page, 'PUT', line);
    await input.fill('6');
    await input.press('Tab');
    assert.equal(Number((await responseJson(await saved)).qtyCounted), 6);
    await page.getByText('Saved', { exact: true }).waitFor();
    return fixture;
}

async function inventorycheckAsset(page) {
    await page.goto(url('/assets'));
    await page.getByRole('button', { name: 'Rehearsal serialized asset', exact: true }).click();
    const details = page.locator('form').filter({ has: page.getByRole('heading', { name: 'Asset details', exact: true }) });
    await details.locator('[name=name]').fill('Edited through InventoryCheck');
    const saved = responseFor(page, 'PUT', '/api/assets/' + fixture.key + '/details');
    await details.getByRole('button', { name: 'Save details', exact: true }).click();
    const record = (await responseJson(await saved)).asset;
    assert.equal(record.id, fixture.id);
    assert.deepEqual(record.owners.map(owner => owner.shareBps).sort(), [4000, 6000]);
    await page.getByRole('heading', { name: 'Edited through InventoryCheck', exact: true }).waitFor();
    await page.getByRole('heading', { name: 'Asset history', exact: true }).waitFor();
    const loanForm = page.locator('form').filter({ has: page.getByRole('heading', { name: 'Loan asset', exact: true }) });
    if (await loanForm.count() === 0) return { ...fixture, uiRevision: record.revision };

    const path = '/api/assets/' + fixture.key + '/loans';
    await loanForm.locator('[name=borrower]').fill(JSON.stringify({ kind: 'company', companyName: 'Browser borrowing company' }));
    await loanForm.locator('[name=loanDueOn]').fill('2028-07-14');
    const preview = responseFor(page, 'POST', path + '/preview');
    await loanForm.getByRole('button', { name: 'Review asset loan change' }).click();
    assert.equal((await responseJson(await preview)).dueOn, '2028-07-14');
    const confirmation = responseFor(page, 'POST', path);
    await loanForm.getByRole('button', { name: 'Confirm asset loan' }).click();
    const open = await responseJson(await confirmation);
    assert.equal(open.loan.state, 'open');

    const returnForm = page.locator('form').filter({ has: page.getByRole('heading', { name: 'Return asset', exact: true }) });
    await returnForm.getByText('Loaned to Browser borrowing company', { exact: true }).waitFor();
    const returnPreview = responseFor(page, 'POST', path + '/preview');
    await returnForm.getByRole('button', { name: 'Review asset loan change' }).click();
    assert.equal((await responseJson(await returnPreview)).loan.id, open.loan.id);
    const returnConfirmation = responseFor(page, 'POST', path);
    await returnForm.getByRole('button', { name: 'Confirm asset return' }).click();
    const returned = await responseJson(await returnConfirmation);
    assert.equal(returned.loan.state, 'returned');
    assert.equal(returned.loan.id, open.loan.id);
    assert.equal(returned.stockMovementCreated, false);
    return { ...fixture, uiRevision: returned.revision, uiLoanId: returned.loan.id };
}

async function inventorycheckAssetFiles(page) {
    await page.goto(url('/assets'));
    await page.getByRole('button', { name: 'Rehearsal serialized asset', exact: true }).click();
    const panel = page.locator('[data-asset-file-references]');
    const path = `/api/assets/${fixture.key}/files`;
    await panel.locator('[name=fileId]').fill(String(fixture.fileId));
    await panel.locator('[name=role]').selectOption('warranty');
    const preview = responseFor(page, 'POST', path + '/preview');
    await panel.getByRole('button', { name: 'Review file link' }).click();
    const plan = await responseJson(await preview);
    assert.equal(plan.fileId, fixture.fileId);
    assert.equal(plan.role, 'warranty');
    const save = responseFor(page, 'POST', path);
    await panel.getByRole('button', { name: 'Confirm file link' }).click();
    const linked = await responseJson(await save);
    assert.equal(linked.fileLink.fileId, fixture.fileId);
    await panel.getByText('Warranty: browser-asset-warranty.txt', { exact: true }).waitFor();
    await panel.locator('[name=reason]').fill('Synthetic warranty link removal');
    const review = responseFor(page, 'POST', path + '/detach/preview');
    await panel.getByRole('button', { name: 'Review detach' }).click();
    assert.equal((await responseJson(await review)).fileLink.id, linked.fileLink.id);
    const removed = responseFor(page, 'POST', path + '/detach');
    await panel.getByRole('button', { name: 'Confirm detach' }).click();
    const detached = await responseJson(await removed);
    assert.equal(detached.fileLink.id, linked.fileLink.id);
    assert.equal(detached.fileLink.state, 'detached');
    assert.equal(detached.originalFilePreserved, true);
    return { ...fixture, fileLinkId: linked.fileLink.id };
}

const scenarios = { budgetcheck, 'customercheck-dossier': customercheckDossier, 'budgetcheck-procurement-receipts': budgetcheckProcurementReceipts, 'budgetcheck-project-link': budgetcheckProjectWorkspaceLink, 'budgetcheck-annual-plans': budgetcheckAnnualPlans, 'budgetcheck-economic-documents': budgetcheckEconomicDocuments, 'budgetcheck-statements': budgetcheckStatements, 'budgetcheck-statement-chain': budgetcheckStatementChain, 'budgetcheck-cash-outlook': budgetcheckCashOutlook, 'budgetcheck-treasury': budgetcheckTreasury, 'budgetcheck-recurring-history': budgetcheckRecurringHistory, 'budgetcheck-expense-splits': budgetcheckExpenseSplits, projectcheck, 'customercheck-terms': customercheckTerms, 'customercheck-proposals': customercheckProposals, 'projectcheck-commercial': projectcheckCommercial, contractcheck, 'contractcheck-draft': contractcheckDraft, inventorycheck,
    'inventorycheck-cycle-count': inventorycheckCycleCount, 'inventorycheck-asset': inventorycheckAsset, 'inventorycheck-asset-files': inventorycheckAssetFiles };
assert.ok(Object.hasOwn(scenarios, scenario));
const browser = await chromium.launch();
try {
    const page = await browser.newPage({ viewport: { width: 1240, height: 900 }, locale: 'en-US' });
    page.on('pageerror', failure => console.error(failure.message));
    page.setDefaultTimeout(12000);
    await page.goto(origin + '/index.php/login');
    await page.locator('#user').fill('audit-admin');
    await page.locator('#password').fill(password);
    await page.locator('#password').press('Enter');
    await page.waitForURL(target => !target.pathname.endsWith('/login'));
    const result = await scenarios[scenario](page);
    if (process.env.CHECK_BROWSER_SCREENSHOT) {
        await page.locator('#content').screenshot({ path: process.env.CHECK_BROWSER_SCREENSHOT });
    }
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
