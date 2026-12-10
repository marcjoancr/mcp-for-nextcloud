<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# CustomerCheck native commercial dossier screen

Apply `customercheck-1.7.0.patch` after `customercheck-commercial-dossier/customercheck-1.7.0.patch`. It extends CustomerCheck 1.7.0.4 to 1.7.0.5 without adding a migration. The parent assembler/MCP version gate must include the resulting app version.

The company detail page gains a dossier card with stable, paged history for opportunity, contract, and accepted-project links. Each row shows the native IDs, current state, version, endpoint title when available, and retained audit events. Links navigate to the native CustomerCheck deal list, ContractCheck contract detail, or ProjectCheck project detail. Hidden/inaccessible endpoints stay omitted by the native services.

Attach and detach actions require the current CustomerCheck write scope and use separate preview and confirmation requests. Contract attach additionally requires the current actor to have ContractCheck app access and the ContractCheck manager role; the exact contract is rechecked server-side. Existing accepted-project links can be detached through their own native service. Original proposal, acceptance, deal, contract, and project records are never changed by link removal.

## Browser flow for serial rehearsal

Open a CustomerCheck company detail page and inspect `#crm-commercial-dossier`.

1. As a read-only workspace member, verify the links list loads and both attach forms are absent. Open an existing link row, if present, and confirm the audit history is readable. A row whose native endpoint is no longer visible should not appear.
2. As a CustomerCheck writer, choose a proposal and one of that company's opportunities. Click **Review link** and verify the preview names both exact IDs. Click **Confirm link** and verify the new active link ID, version, and audit history appear.
3. If ContractCheck is enabled and the actor is a ContractCheck manager, choose a proposal, then an accepted exact revision; enter an existing contract ID. Review the exact revision, acceptance, and contract IDs before confirmation. As a non-manager or with ContractCheck unavailable, verify the form is hidden and the explanatory status is shown. Try a contract from another scope and confirm the native endpoint returns the same not-found response as a missing ID.
4. On an active dossier row, enter a detach reason and click **Review detach**. Confirm the row ID/version, click **Confirm detach**, and verify the row becomes detached with a retained audit event. Reopen the linked native records and verify they remain unchanged.
5. When any section has more than 20 rows, use **Load more** and verify it advances independently for opportunity, contract, and accepted-project links without duplicating earlier rows.

Useful selectors are `#crm-commercial-dossier`, `[data-dossier-status]`, `[data-dossier-list]`, `[data-dossier-more]`, `[data-dossier-opportunity-form]`, `[data-dossier-contract-form]`, `[data-attach-status]`, and row-level **Review detach** / **Confirm detach** buttons.
