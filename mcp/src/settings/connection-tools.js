// SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
import { createApp, h, nextTick, reactive, shallowRef } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { normalizeToolSelection, toolSelectionPayload } from './connection-tools-selection.js'
import './connection-tools.css'

const toolRowId = name => 'mcp-connection-tool-' + name

const moduleLabels = {
    files: 'Files', notes: 'Notes', deck: 'Deck', calendar: 'Calendar', contacts: 'Contacts',
    tasks: 'Tasks', people: 'People', talk: 'Talk', logs: 'Server log', mail: 'Mail', forms: 'Forms',
}

export function mountConnectionTools(root, request, localize) {
    const current = shallowRef(null)
    const t = (app, message, params) => localize(app, message, params, undefined, { escape: false })
    const moduleLabel = module => t('mcp', moduleLabels[module] || module)

    async function open(id, trigger) {
        const session = reactive({
            endpoint: '/settings/my/connections/' + encodeURIComponent(id) + '/tools',
            trigger,
            sharedProfile: id === '0',
            selection: null,
            query: '',
            expanded: new Set(['files']),
            saving: false,
            message: t('mcp', 'Loading tools…'),
        })
        current.value = session
        try {
            const loaded = await request('GET', session.endpoint, undefined, { json: false })
            if (current.value !== session) return
            session.selection = normalizeToolSelection(loaded)
            session.message = ''
        } catch {
            if (current.value === session) session.message = t('mcp', 'Could not load this connection’s tools.')
        }
    }

    async function save(session) {
        if (session !== current.value || session.saving || !session.selection) return
        const { selection } = session
        const { payload, missingVariants } = toolSelectionPayload(selection)
        if (missingVariants) {
            session.message = t('mcp', 'Choose at least one allowed action for {tool}.', { tool: missingVariants.title })
            session.query = ''
            session.expanded.add(missingVariants.module)
            await nextTick()
            if (session === current.value) {
                document.getElementById(toolRowId(missingVariants.name))?.querySelector('fieldset input')?.focus()
            }
            return
        }
        session.saving = true
        session.message = t('mcp', 'Saving selection…')
        try {
            const saved = await request('PUT', session.endpoint, payload, { uncertainWrite: true })
            if (current.value !== session) return
            session.selection = normalizeToolSelection({ ...selection, ...saved })
            session.message = t('mcp', 'Tool selection saved.')
        } catch (failure) {
            if (current.value !== session) return
            session.message = failure.message === '409'
                ? t('mcp', 'Available tools changed. Reload this selection before saving.')
                : t('mcp', 'Could not save this selection. Your changes are still here.')
        } finally {
            if (current.value === session) session.saving = false
        }
    }

    function variantLabel(variant) {
        if (variant === 'share') return t('mcp', 'People and groups')
        if (variant === 'link') return t('mcp', 'Public links')
        return variant
    }

    function toolRow(session, tool) {
        const { selection } = session
        const selected = selection.tools.includes(tool.name)
        return h('div', { class: 'mcp-connection-tools__row', id: toolRowId(tool.name), key: tool.name }, [
            h(NcCheckboxRadioSwitch, {
                value: tool.name, modelValue: selection.tools, description: tool.description,
                disabled: session.saving,
                'onUpdate:modelValue': tools => {
                    selection.tools = tools
                    session.message = ''
                },
            }, { default: () => h('strong', tool.title) }),
            tool.approvedVariants?.length ? h('fieldset', { class: 'mcp-connection-tools__variants' }, [
                h('legend', t('mcp', 'Allowed actions')),
                ...tool.approvedVariants.map(variant => h(NcCheckboxRadioSwitch, {
                    key: variant,
                    value: variant,
                    modelValue: selection.variants[tool.name] || [],
                    disabled: session.saving || !selected,
                    'onUpdate:modelValue': variants => {
                        selection.variants[tool.name] = variants
                        session.message = ''
                    },
                }, { default: () => variantLabel(variant) })),
            ]) : null,
        ])
    }

    function bulkToggle(session, tools, label, ariaLabel = label) {
        const selected = new Set(session.selection.tools)
        const names = tools.map(tool => tool.name)
        const count = names.filter(name => selected.has(name)).length
        return h(NcCheckboxRadioSwitch, {
            class: 'mcp-connection-tools__bulk',
            ariaLabel,
            modelValue: count === names.length,
            indeterminate: count > 0 && count < names.length,
            disabled: session.saving,
            'onUpdate:modelValue': checked => {
                const updated = new Set(session.selection.tools)
                for (const name of names) {
                    if (checked) updated.add(name)
                    else updated.delete(name)
                }
                session.selection.tools = [...updated]
                session.message = ''
            },
        }, { default: () => label })
    }

    function toolGroups(session, available, blocked, filtered) {
        const groups = new Map()
        for (const tool of available) {
            if (!groups.has(tool.module)) groups.set(tool.module, [])
            groups.get(tool.module).push(tool)
        }
        const panels = Array.from(groups, ([module, tools]) => h('details', {
            key: module,
            open: filtered || session.expanded.has(module),
            onToggle: event => {
                if (session.query.trim()) return
                if (event.currentTarget.open) session.expanded.add(module)
                else session.expanded.delete(module)
            },
        }, [
            h('summary', t('mcp', '{catalog} · {count} tools', { catalog: moduleLabel(module), count: tools.length })),
            bulkToggle(session, tools, t('mcp', 'Select section'), t('mcp', 'Select section {catalog}', { catalog: moduleLabel(module) })),
            ...tools.map(tool => toolRow(session, tool)),
        ]))
        if (blocked.length) {
            panels.push(h('details', { key: 'blocked', open: filtered }, [
                h('summary', t('mcp', 'Blocked by your administrator')),
                h('ul', blocked.map(tool => h('li', { key: tool.name },
                    tool.title + ' — ' + (tool.reason || t('mcp', 'Not available'))))),
            ]))
        }
        return panels.length ? panels : h('p', t('mcp', 'No tools match these filters.'))
    }

    function dialogContent(session) {
        const { selection } = session
        const query = session.query.trim().toLocaleLowerCase()
        const matches = tool => !query || [tool.title, tool.description, tool.name, moduleLabel(tool.module)]
            .some(value => value?.toLocaleLowerCase().includes(query))
        const available = selection?.allowedTools.filter(matches) ?? []
        const blocked = selection?.blockedTools.filter(matches) ?? []
        return [
            h('p', { class: 'mcp-connection-tools__hint' }, session.sharedProfile
                ? t('mcp', 'This selection is shared by app-password and other connections that do not identify a separate OAuth client.')
                : t('mcp', 'Choose the tools this client may use. Your administrator decides which tools are available.')),
            selection ? h(NcTextField, {
                class: 'mcp-connection-tools__search',
                type: 'search',
                label: t('mcp', 'Search'),
                modelValue: session.query,
                'onUpdate:modelValue': query => { session.query = query },
            }) : null,
            available.length ? h('div', { class: 'mcp-connection-tools__bulk-all' }, [
                bulkToggle(session, available, query ? t('mcp', 'Select results') : t('mcp', 'Select all')),
            ]) : null,
            h('div', { id: 'mcp-tool-selection-status', role: 'status' }, session.message),
            h('div', { id: 'mcp-tool-selection-list' }, selection ? toolGroups(session, available, blocked, !!query) : []),
        ]
    }

    function dialogActions(session, dismiss) {
        const { selection } = session
        const selected = selection?.tools.length ?? 0
        return [
            selection ? h('div', { class: 'mcp-connection-tools__count', 'aria-live': 'polite' }, [
                h('div', t('mcp', '{selected} of {available} available tools selected', {
                    selected, available: selection.allowedTools.length,
                })),
                selected === 0 ? h('div', t('mcp', 'With no data tools selected, only built-in MCP guidance and status tools remain; they reveal no user resources.')) : null,
            ]) : null,
            h('div', { class: 'mcp-connection-tools__buttons' }, [
                h(NcButton, { disabled: session.saving, onClick: dismiss }, { default: () => t('mcp', 'Cancel') }),
                h(NcButton, { variant: 'primary', disabled: !selection || session.saving, onClick: () => save(session) },
                    { default: () => t('mcp', 'Save selection') }),
            ]),
        ]
    }

    const app = createApp({
        render() {
            const session = current.value
            if (!session) return null
            const dismiss = async () => {
                if (current.value !== session) return
                current.value = null
                // A fast close may happen before NcDialog activates its focus trap.
                await nextTick()
                if (!current.value && session.trigger.isConnected) session.trigger.focus()
            }
            return h(NcDialog, {
                name: t('mcp', 'Tools for this connection'),
                size: 'normal',
                dialogClasses: 'mcp-connection-tools',
                contentClasses: 'mcp-connection-tools__content',
                setReturnFocus: () => session.trigger.isConnected ? session.trigger : false,
                onClosing: dismiss,
                onKeydown: event => {
                    // NcDialog's global shortcut skips input elements.
                    if (event.key !== 'Escape' || event.isComposing || event.defaultPrevented) return
                    event.preventDefault()
                    event.stopPropagation()
                    dismiss()
                },
            }, {
                default: () => dialogContent(session),
                actions: () => dialogActions(session, dismiss),
            })
        },
    })
    app.mount(root)
    return { open, destroy() { current.value = null; app.unmount() } }
}
