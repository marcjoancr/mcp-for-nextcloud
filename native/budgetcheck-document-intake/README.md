<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck document intake

The native service records an economic document and one reviewed allocation to a booked split share in the same transaction. The Files original must already exist and be readable. The submitted line, source ETag, both workspace scopes and the available amounts are reviewed before applying. An exact replay recovers the original document, line and allocation IDs.

The operation leaves the original Files object, ledger booking and cash movements in place. The MCP operation requires BudgetCheck create and edit grants, Files read, connection selection and native manager access to both workspaces. Apply this patch after `budgetcheck-document-payment-ui`. It uses the economic document and expense split schema already installed. Run the `intake` rehearsal against the assembled companions.
