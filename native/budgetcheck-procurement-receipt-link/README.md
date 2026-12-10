<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# Stock receipts linked to booked invoice allocations

BudgetCheck migration 1039 associates one exact InventoryCheck receipt from an explicit native order with one existing expense allocation on an incoming invoice. The paired InventoryCheck facade verifies the native movement and order identity, that the item was on the order, current Office access and the exact location scope. The reviewed preview keeps stock quantity and allocated amount separate.

BudgetCheck retains the active pair and its detach events. One active relation can use a movement or allocation at a time. Both BudgetCheck workspaces are locked in ascending order before reviewed changes are applied. Removing a relationship preserves the incoming invoice, expense allocation and stock receipt. MCP additionally requires InventoryCheck read access and the corresponding BudgetCheck tool grant.

Apply both native app patches using the suite assembler and run the `procurement` rehearsal before deploying the pair.
