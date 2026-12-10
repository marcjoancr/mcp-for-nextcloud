// SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
import { createNextcloud } from '../platform/nextcloud.js'
import { createRequest } from '../platform/http.js'
import { mountPersonalScope } from '../settings/resource-scope.js'
import { mountConnectionTools } from '../settings/connection-tools.js'
import { mountConnections } from '../settings/connections.js'
import { mountConsent } from '../settings/consent.js'

const consent = document.querySelector('.mcp-consent form')
if (consent) mountConsent(consent)

const root = document.getElementById('mcp-personal')
if (root) {
    const host = createNextcloud()
    const request = createRequest(host)
    const toolSelector = mountConnectionTools(root.querySelector('#mcp-connection-tools'), request, host.t)
    mountPersonalScope({ root, ...host, request })
    mountConnections({ root: root.querySelector('#mcp-connections'), pageRoot: root, mode: 'personal', ...host, request, toolSelector })
}
