<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck expense splits and partner balances

Apply after the ledger filters, occurrence history and amount revisions companions. Migration 1030 adds the native split and allocation records and marks imported debt provenance. It does not infer a workspace's opening balance. An authorized manager explicitly designates an existing reviewed debt and supplies a reason.

Split shares use exact minor units. For basis points, the remainder goes to shares in descending fractional remainder order, breaking ties by beneficiary ID and allocation type. A confirmed split keeps the existing booked transaction and its receipts. New partner obligations stay in the expense workspace. An explicit link to an existing opening balance can cross workspaces when the manager has access to both and currencies match. Documenting that opening balance creates no additional debt.

The balance view uses the workspace date and currency identity of each debt. It accounts for effective settlement dates and recorded reversals and cancellations, and withholds totals for incomplete or inconsistent history. A settlement by compensation in the debt app does not create another expense.

Patch SHA-256 is `ef6fa48dfdfb5bd90906e80408d66f9f9b6d75848cd1b507475a05b8ca26a59b`.
