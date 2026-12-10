<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck external-reference import lookup

This companion advertises BudgetCheck 1.6.1.12 and adds `TransactionService::findByExternalRefForWorkspace()` for the MCP import adapter. It requires the project-margin companion at BudgetCheck 1.6.1.11.

The lookup first checks the caller's BudgetCheck workspace membership. It searches the complete workspace ledger for the normalized external reference, without date, planned-status or soft-delete filters. It returns at most two minimal rows; zero rows means no match, one means one retained match, and two means the reference is ambiguous. Returned fields are limited to transaction identity, external reference, title, booking date, amount in minor units, version and planned/deleted flags.

Standard native create and update operations already acquire `WorkspaceRowLock` inside their write transaction. The MCP import rechecks external references while its local write transaction holds that same workspace lock, then invokes those native operations. This serializes the import's duplicate check with ledger writes without imposing a global external-reference uniqueness constraint on existing or legitimate records.

The lookup creates no table or migration. BudgetCheck's existing transaction validation remains authoritative for category, date window, amount, tax, recurrence and closed-month rules. Rehearse this companion together with the MCP importer before deployment.
