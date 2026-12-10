// SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

/** Accept the catalog rows as well as a saved selection returned with the previous catalog. */
export function normalizeToolSelection(data) {
    const { revision, tools, allowedTools = [], blockedTools = [] } = data
    const variants = data.variants && !Array.isArray(data.variants) ? data.variants : {}
    if (!tools?.length || typeof tools[0] !== 'object') {
        return { revision, tools: tools || [], variants, allowedTools, blockedTools }
    }
    return {
        revision,
        tools: tools.filter(tool => tool.selected).map(tool => tool.name),
        variants: {
            ...variants,
            ...Object.fromEntries(tools.filter(tool => Array.isArray(tool.variants)).map(tool => [tool.name, tool.variants])),
        },
        allowedTools: tools.filter(tool => tool.available !== false),
        blockedTools: tools.filter(tool => tool.available === false),
    }
}

export function toolSelectionPayload({ revision, tools, variants, allowedTools }) {
    const chosen = new Set(tools)
    const scoped = allowedTools.filter(tool => chosen.has(tool.name) && tool.approvedVariants?.length)
    const missingVariants = scoped.find(tool => !(variants[tool.name] || []).some(variant => tool.approvedVariants.includes(variant)))
    const payload = { revision, tools: [...tools] }
    if (scoped.length) {
        payload.variants = Object.fromEntries(scoped.map(tool => [tool.name, [...(variants[tool.name] || [])]]))
    }
    return { payload, missingVariants }
}
