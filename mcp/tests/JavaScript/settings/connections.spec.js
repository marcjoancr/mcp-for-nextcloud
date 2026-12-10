// SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
import { test, expect } from '../support/app-fixture.js'

for (const scope of ['admin', 'personal']) {
    test(`${scope} connection revoke uses its scope and preserves plain text confirmation`, async ({ page, app }) => {
        app.state.connections[0].client.host = "D'Avila <client>"
        await app.open(scope === 'admin' ? '/admin#clients' : '/personal')
        const base = scope === 'admin' ? '/api/connections' : '/api/my/connections'
        expect(app.calls.find(call => call.path === base).query).toEqual(scope === 'admin' ? { page: '1', search: '' } : { page: '1' })
        page.once('dialog', async dialog => {
            expect(dialog.message()).toContain("D'Avila <client>")
            await dialog.accept()
        })
        await page.getByRole('button', { name: /^Revoke (the )?connection|^Revoke D'Avila/ }).first().click()
        await expect(page.locator('#mcp-connections-status')).toHaveText('Connection revoked.')
        expect(app.calls.find(call => call.method === 'DELETE').path).toBe(base + '/1')
        expect(app.calls.find(call => call.method === 'DELETE').headers.requesttoken).toBe('synthetic-request-token')
        expect(app.calls.find(call => call.method === 'DELETE').headers['content-type']).toBeUndefined()
        if (scope === 'admin') await expect(page.locator('#mcp-count-connections')).toHaveText('1')
        else {
            expect(app.calls.some(call => call.path.startsWith('/api/connections'))).toBe(false)
            await expect(page.getByRole('button', { name: /Revoke all/ })).toHaveCount(0)
        }
    })
}

test('connection cancel sends nothing and failed revoke reaches status without Toast', async ({ page, app }) => {
    await app.open('/personal')
    await page.evaluate(() => { delete window.OCP })
    page.once('dialog', dialog => dialog.dismiss())
    await page.getByRole('button', { name: 'Revoke client.example', exact: true }).first().click()
    expect(app.calls.filter(call => call.method === 'DELETE')).toHaveLength(0)
    app.on('DELETE', '/api/my/connections/1', () => ({ status: 500 }))
    page.once('dialog', dialog => dialog.accept())
    await page.getByRole('button', { name: 'Revoke client.example', exact: true }).first().click()
    await expect(page.locator('#mcp-connections-status')).toHaveText('Could not revoke the connection.')
})

test('personal connection tool selection is keyboard operable and saved with its revision', async ({ page, app }) => {
	const rows = [
		{ name: 'files_read', module: 'files', title: 'Read file', description: 'Read file contents.', available: true, selected: false },
		{ name: 'files_edit', module: 'files', title: 'Edit file', description: 'Edit file contents.', available: false, selected: false },
	]
	app.on('GET', '/settings/my/connections/1/tools', () => ({ body: { revision: '0:0', tools: rows } }))
	app.on('PUT', '/settings/my/connections/1/tools', ({ body }) => ({
		body: { revision: '0:1', tools: rows.map(tool => ({ ...tool, selected: body.tools.includes(tool.name) })) },
	}))
	await app.open('/personal')
	await page.getByRole('button', { name: 'Manage tools for client.example' }).first().click()
	await expect(page.getByRole('dialog', { name: 'Tools for this connection' })).toBeVisible()
	await expect(page.getByText('Blocked by your administrator')).toBeVisible()
	const read = page.locator('#mcp-tool-selection-list input[value="files_read"]')
	await read.focus()
	await page.keyboard.press('Space')
	await expect(read).toBeChecked()
	await page.getByRole('button', { name: 'Save selection' }).click()
	await expect(page.locator('#mcp-tool-selection-status')).toHaveText('Tool selection saved.')
	const save = app.calls.find(call => call.method === 'PUT' && call.path === '/settings/my/connections/1/tools')
	expect(save.body).toEqual({ tools: ['files_read'], revision: '0:0' })
	expect(save.headers['content-type']).toContain('application/json')
})

test('late tool loads and saves cannot replace a different connection selection', async ({ page, app }) => {
	const rows = [{ name: 'files_read', module: 'files', title: 'Read file', description: 'Read file contents.', available: true, selected: false }]
	let aSelected = false
	let aLoads = 0
	let releaseLoad
	let releaseSave
	app.on('GET', '/settings/my/connections/1/tools', () => {
		if (aLoads++ > 0) return { body: { revision: 'a:0', tools: rows.map(tool => ({ ...tool, selected: aSelected })) } }
		return new Promise(resolve => { releaseLoad = () => resolve({ body: { revision: 'a:0', tools: rows.map(tool => ({ ...tool, selected: aSelected })) } }) })
	})
	app.on('GET', '/settings/my/connections/2/tools', () => ({ body: { revision: 'b:0', tools: rows.map(tool => ({ ...tool, selected: true })) } }))
	app.on('PUT', '/settings/my/connections/1/tools', () => new Promise(resolve => { aSelected = true; releaseSave = () => resolve({ body: { revision: 'a:1', tools: rows.map(tool => ({ ...tool, selected: true })) } }) }))
	app.on('PUT', '/settings/my/connections/2/tools', ({ body }) => ({ body: { revision: 'b:1', tools: rows.map(tool => ({ ...tool, selected: body.tools.includes(tool.name) })) } }))
	await app.open('/personal')
	const dialog = page.getByRole('dialog', { name: 'Tools for this connection' })
	await page.getByRole('button', { name: 'Manage tools for client.example' }).first().click()
	await expect(dialog).toBeVisible()
	await page.keyboard.press('Escape')
	await expect(dialog).toBeHidden()
	await page.getByRole('button', { name: 'Manage tools for client.example' }).nth(1).click()
	await expect(dialog).toBeVisible()
	await expect(page.locator('#mcp-tool-selection-list input[value="files_read"]')).toBeChecked()
	releaseLoad()
	await page.waitForTimeout(20)
	await expect(page.locator('#mcp-tool-selection-list input[value="files_read"]')).toBeChecked()
	await page.keyboard.press('Escape')
	await expect(dialog).toBeHidden()
	await page.getByRole('button', { name: 'Manage tools for client.example' }).first().click()
	await expect(dialog).toBeVisible()
	const read = page.locator('#mcp-tool-selection-list input[value="files_read"]')
	await expect(read).not.toBeChecked()
	await dialog.getByText('Read file', { exact: true }).click()
	await expect(read).toBeChecked()
	await page.getByRole('button', { name: 'Save selection' }).click()
	await expect.poll(() => app.calls.some(call => call.method === 'PUT' && call.path === '/settings/my/connections/1/tools')).toBe(true)
	await page.keyboard.press('Escape')
	await expect(dialog).toBeHidden()
	await page.getByRole('button', { name: 'Manage tools for client.example' }).nth(1).click()
	await expect(dialog).toBeVisible()
	await expect(page.locator('#mcp-tool-selection-list input[value="files_read"]')).toBeChecked()
	releaseSave()
	await page.waitForTimeout(20)
	await expect(page.locator('#mcp-tool-selection-list input[value="files_read"]')).toBeChecked()
})

test('personal sharing variants keep saved choices and require an explicit replacement', async ({ page, app }) => {
	const rows = [{ name: 'files_share', module: 'files', title: 'Share file', description: 'Share a file.', available: true, selected: true, variants: ['share'], approvedVariants: ['share', 'link'] }]
	app.on('GET', '/settings/my/connections/1/tools', () => ({ body: { revision: 'v:0', tools: rows } }))
	app.on('PUT', '/settings/my/connections/1/tools', ({ body }) => ({ body: { revision: 'v:1', tools: [{ ...rows[0], variants: body.variants.files_share }] } }))
	await app.open('/personal')
	await page.getByRole('button', { name: 'Manage tools for client.example' }).first().click()
	const people = page.getByRole('checkbox', { name: 'People and groups' })
	const links = page.getByRole('checkbox', { name: 'Public links' })
	await expect(people).toBeChecked()
	await expect(links).not.toBeChecked()
	await page.getByText('Public links', { exact: true }).click()
	await page.getByText('People and groups', { exact: true }).click()
	await expect(links).toBeChecked()
	await expect(people).not.toBeChecked()
	await page.getByRole('button', { name: 'Save selection' }).click()
	await expect(page.locator('#mcp-tool-selection-status')).toHaveText('Tool selection saved.')
	expect(app.calls.find(call => call.method === 'PUT' && call.path === '/settings/my/connections/1/tools').body).toEqual({
		tools: ['files_share'], revision: 'v:0', variants: { files_share: ['link'] },
	})
})

test('admin revoke-user encodes UID, resets the page and refreshes counts', async ({ page, app }) => {
    app.state.connections[0].uid = 'team/one'
    await app.open('/admin#clients')
    page.once('dialog', dialog => dialog.accept())
    await page.getByRole('button', { name: 'Revoke all connections of Alice' }).first().click()
    await expect(page.locator('#mcp-connections-status')).toHaveText('Connections of Alice revoked.')
    expect(app.calls.find(call => call.method === 'DELETE').path).toBe('/api/connections/users/team%2Fone')
    await expect(page.locator('#mcp-count-connections')).toHaveText('0')
    await expect(page.locator('#mcp-connections-table')).toContainText('No active connections.')
})

test('connection load retries and removing the final row returns to the previous page', async ({ page, app }) => {
    let failed = true
    let removed = false
    app.on('GET', '/api/my/connections', ({ query, state }) => {
        if (failed) return { status: 500 }
        const pageNumber = Number(query.get('page'))
        return { body: { connections: removed && pageNumber === 2 ? [] : state.connections.slice(0, 1), page: pageNumber, hasMore: pageNumber === 1 } }
    })
    app.on('DELETE', '/api/my/connections/1', () => { removed = true; return { body: {} } })
    await app.open('/personal')
    failed = false
    await page.getByRole('button', { name: 'Retry', exact: true }).click()
    await page.locator('#mcp-connections-next').click()
    await expect(page.locator('#mcp-connections-page-info')).toHaveText('Page 2')
    page.once('dialog', dialog => dialog.accept())
    await page.getByRole('button', { name: 'Revoke client.example', exact: true }).click()
    await expect(page.locator('#mcp-connections-page-info')).toHaveText('Page 1')
})

test('connection pager stays out of the way until another page exists', async ({ page, app }) => {
    await app.open('/personal')
    await expect(page.locator('#mcp-connections .mcp-pager')).toBeHidden()

    app.on('GET', '/api/my/connections', ({ query, state }) => ({
        body: { connections: state.connections.slice(0, 1), page: Number(query.get('page')), hasMore: true },
    }))
    await page.reload()
    await expect(page.locator('#mcp-connections .mcp-pager')).toBeVisible()
    await expect(page.locator('#mcp-connections-next')).toBeEnabled()
})

for (const path of ['/admin#clients', '/personal']) {
    test('phone connection actions fit the viewport on ' + path, async ({ page, app }) => {
        await page.setViewportSize({ width: 390, height: 844 })
        app.state.connections[0].client.host = 'x'.repeat(70) + '.example'
        await app.open(path)
        const row = page.locator('#mcp-connections-table tbody tr').first()
        await expect(row.locator('button').first()).toBeVisible()
        const bounds = await row.evaluate(tr => Array.from(tr.querySelectorAll('button'), button => {
            const { left, right } = button.getBoundingClientRect()
            return left >= 0 && right <= document.documentElement.clientWidth
        }))
        expect(bounds.every(Boolean)).toBe(true)
        const headers = await row.locator('xpath=ancestor::table').locator('thead th').allTextContents()
        expect(await row.locator('[data-label]').evaluateAll(cells => cells.map(cell => cell.dataset.label)))
            .toEqual(headers.map(text => text.trim()))
    })
}

for (const viewport of [{ width: 1440, height: 900 }, { width: 390, height: 640 }]) {
	test(`tool selector keeps its actions in view with a long list at ${viewport.width}px`, async ({ page, app }) => {
		await page.setViewportSize(viewport)
		const rows = Array.from({ length: 60 }, (_, index) => ({
			name: `files_${index}`, module: 'files', title: `File operation ${index}`,
			description: 'A tool description shown below its title.', available: true, selected: index === 0,
		}))
		app.on('GET', '/settings/my/connections/0/tools', () => ({ body: { revision: '0:0', tools: rows } }))
		app.on('PUT', '/settings/my/connections/0/tools', ({ body }) => ({ body: { ...body, revision: '0:1' } }))
		await app.open('/personal')
		// The fixture loads app styles only. Supply the core layout variables used by NcDialog.
		await page.addStyleTag({ content: `
			:root {
				--header-height: 50px;
				--body-container-margin: 8px;
				--default-clickable-area: 34px;
				--default-grid-baseline: 4px;
				--border-radius-container: 12px;
			}
			dialog { margin: 0; }
		` })
		const trigger = page.getByRole('button', { name: 'Manage available tools' })
		await trigger.click()
		const dialog = page.getByRole('dialog', { name: 'Tools for this connection' })
		await expect(dialog.getByText('File operation 0', { exact: true })).toBeVisible()
		const bounds = await dialog.locator('.modal-container').boundingBox()
		expect(bounds.y).toBeGreaterThanOrEqual(0)
		expect(bounds.y + bounds.height).toBeLessThanOrEqual(viewport.height + 1)
		expect(Math.abs(bounds.x + bounds.width / 2 - viewport.width / 2)).toBeLessThan(3)
		await expect(dialog.getByRole('button', { name: 'Save selection' })).toBeInViewport()
		const list = dialog.locator('#mcp-tool-selection-list')
		expect(await list.evaluate(node => node.scrollHeight > node.clientHeight)).toBe(true)
		const title = await dialog.getByText('File operation 0', { exact: true }).boundingBox()
		const description = await dialog.getByText(rows[0].description, { exact: true }).first().boundingBox()
		expect(description.y).toBeGreaterThan(title.y)
		const search = dialog.getByRole('searchbox')
		await search.fill('File operation 59')
		await expect(dialog.getByText('File operation 0', { exact: true })).toBeHidden()
		await dialog.getByText('File operation 59', { exact: true }).click()
		await expect(dialog.getByRole('checkbox', { name: 'File operation 59' })).toBeChecked()
		await dialog.getByRole('button', { name: 'Save selection' }).click()
		await expect(dialog.getByText('Tool selection saved.')).toBeVisible()
		expect(app.calls.find(call => call.method === 'PUT').body.tools).toEqual(['files_0', 'files_59'])
		await search.press('Escape')
		await expect(dialog).toBeHidden()
		await expect(trigger).toBeFocused()
	})
}

test('closing the selector before its opening transition returns focus to the trigger', async ({ page, app }) => {
	await app.open('/personal')
	await page.addStyleTag({ content: '.modal-in-enter-active, .fade-enter-active { transition-duration: 8s !important; }' })
	app.on('GET', '/settings/my/connections/0/tools', () => ({ body: { revision: '0:0', tools: [] } }))
	const trigger = page.getByRole('button', { name: 'Manage available tools' })
	await trigger.click()
	const dialog = page.getByRole('dialog', { name: 'Tools for this connection' })
	await dialog.getByRole('searchbox').press('Escape')
	await expect(dialog).toBeHidden()
	await expect(trigger).toBeFocused()
})

test('bulk selection toggles a section, the catalog and search results without selecting blocked tools', async ({ page, app }) => {
	const rows = [
		{ name: 'files_read', module: 'files', title: 'Read file', available: true, selected: true },
		{ name: 'files_move', module: 'files', title: 'Move file', available: true, selected: false },
		{ name: 'files_copy', module: 'files', title: 'Move file copy', available: false, selected: false },
		{ name: 'deck_read', module: 'deck', title: 'Read boards', available: true, selected: false },
	]
	const endpoint = '/settings/my/connections/1/tools'
	app.on('GET', endpoint, () => ({ body: { revision: '0:0', tools: rows } }))
	app.on('PUT', endpoint, ({ body }) => ({
		body: { revision: '0:1', tools: rows.map(tool => ({ ...tool, selected: body.tools.includes(tool.name) })) },
	}))
	await app.open('/personal')
	await page.getByRole('button', { name: 'Manage tools for client.example' }).first().click()
	const dialog = page.getByRole('dialog', { name: 'Tools for this connection' })
	const section = dialog.getByRole('checkbox', { name: 'Select section Files' })
	await expect(section).toHaveJSProperty('indeterminate', true)
	await section.press('Space')
	await expect(dialog.getByText('2 of 3 available tools selected')).toBeVisible()
	const all = dialog.getByRole('checkbox', { name: 'Select all', exact: true })
	await all.press('Space')
	await expect(dialog.getByText('3 of 3 available tools selected')).toBeVisible()
	await all.press('Space')
	await expect(dialog.getByText('0 of 3 available tools selected')).toBeVisible()
	await all.press('Space')

	await dialog.getByRole('searchbox').fill('Move file')
	const results = dialog.getByRole('checkbox', { name: 'Select results', exact: true })
	await expect(results).toBeChecked()
	await results.press('Space')
	await expect(dialog.getByText('2 of 3 available tools selected')).toBeVisible()
	await dialog.getByRole('button', { name: 'Save selection' }).click()
	await expect(dialog.getByText('Tool selection saved.')).toBeVisible()
	expect(app.calls.find(call => call.method === 'PUT').body.tools.sort()).toEqual(['deck_read', 'files_read'])
})

test('bulk selection keeps sharing choices explicit and reveals a missing action on save', async ({ page, app }) => {
	const rows = [
		{ name: 'files_share', module: 'files', title: 'Share file', available: true, selected: true, approvedVariants: ['share', 'link'], variants: ['share'] },
		{ name: 'files_other', module: 'files', title: 'Other sharing tool', available: true, selected: false, approvedVariants: ['share', 'link'], variants: [] },
	]
	const endpoint = '/settings/my/connections/0/tools'
	app.on('GET', endpoint, () => ({ body: { revision: '0:0', tools: rows } }))
	app.on('PUT', endpoint, ({ body }) => ({ body: { ...body, revision: '0:1' } }))
	await app.open('/personal')
	await page.getByRole('button', { name: 'Manage available tools' }).click()
	const dialog = page.getByRole('dialog', { name: 'Tools for this connection' })
	await dialog.getByRole('checkbox', { name: 'Select all', exact: true }).press('Space')
	await dialog.getByRole('searchbox').fill('Share file')
	await dialog.getByRole('button', { name: 'Save selection' }).click()
	await expect(dialog.getByRole('status')).toHaveText('Choose at least one allowed action for Other sharing tool.')
	expect(app.calls.some(call => call.method === 'PUT')).toBe(false)
	const people = dialog.getByRole('checkbox', { name: 'People and groups' })
	const links = dialog.getByRole('checkbox', { name: 'Public links' })
	await expect(people.first()).toBeChecked()
	await expect(people.last()).toBeFocused()
	await expect(people.last()).not.toBeChecked()
	await expect(links.last()).not.toBeChecked()
	await people.last().press('Space')
	await dialog.getByRole('button', { name: 'Save selection' }).click()
	await expect(dialog.getByText('Tool selection saved.')).toBeVisible()
	expect(app.calls.find(call => call.method === 'PUT').body.variants).toEqual({ files_share: ['share'], files_other: ['share'] })
})
