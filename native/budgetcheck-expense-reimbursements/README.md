<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# ExpenseCheck reimbursement links

The BudgetCheck 1.6.1.13 companion adds migration 1041 on top of the transaction import companion. It stores a relationship between a settled ExpenseCheck claim and an existing booked BudgetCheck expense. The relationship records the original settlement row, batch, amount, currency, ledger transaction, actor and recording time.

The native workspace lock serializes changes to a movement with link confirmation. Unique claim and transaction indexes also cover competing operations in different workspaces. Repeating the same pairing returns the original link. Current readback identifies changes separately from the durable link.

The MCP supplies the native ExpenseCheck finance checks and the settlement evidence. Only the reimbursable part of the settled claim participates, using the same claim-currency amount as the native settlement export. The link leaves the original transaction and settlement as independent native records.
