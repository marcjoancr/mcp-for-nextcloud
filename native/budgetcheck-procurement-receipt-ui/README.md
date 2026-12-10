<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck procurement receipt links

Apply this native UI companion to the pinned BudgetCheck 1.6.1.9 source after `budgetcheck-economic-documents` and `budgetcheck-procurement-receipt-link`. It adds a receipt section to the existing `/apps/budgetcheck/economic-documents` page and exposes the relation service through native, session-authenticated endpoints. Keep it in the same suite assembly as the BudgetCheck receipt-link service and InventoryCheck receipt-read facade.

Selecting a received invoice displays its authorized receipt relationships with the exact invoice line, allocation, order sheet, stock movement, item, location, quantity and state IDs returned by the native service. A workspace manager can enter an exact order-sheet and movement ID, review the native preview, then confirm. The server validates current BudgetCheck manager access and the exact InventoryCheck receipt, order, item and location scope on every request. Browser mutations use Nextcloud's native request-token behavior through BudgetCheck's shared API helper.

An active relation can be reviewed and detached with a required reason. The detach preview is checked against the exact document and relation before confirmation. Detaching preserves the invoice, allocated amount and stock movement. List results omit relationships whose current endpoint permissions have been revoked.

This companion only handles native session access. MCP tool grants and OAuth scopes are independent. This companion advertises BudgetCheck 1.6.1.10. The page currently reads the first 25 relation rows; the API supports cursor pagination for clients that need older history.
