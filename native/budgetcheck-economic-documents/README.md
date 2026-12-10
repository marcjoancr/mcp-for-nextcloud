<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck economic documents

Apply this companion after statement reconciliation for the pinned BudgetCheck 1.6.1 source. Migration 1034 adds native economic documents, lines, recorded payments and allocations. The assembled app advertises 1.6.1.5. Apply the patch with `patch --fuzz=0 -p1` at the native app root. Retain the previous native app package and an aligned database backup before upgrading.

A received or issued document records the external counterparty and optional collector as native BudgetCheck counterparties. The document keeps their names at creation. Its lines store exact base, tax and total amounts in the workspace currency. Issue date, service period, due date and payment date retain their separate meanings. Missing dates stay unknown. A possible duplicate with the same counterparty and reference needs a selected reviewed match and a reason before confirmation.

An allocation points to the exact share of an existing booked expense. The full invoice and its original file remain available under their respective permissions. The reference opens the original Files object, including its current access rules. A documentary payment can link an existing treasury event with the matching dates, direction and amount. Outstanding balances use the recorded payments. Treasury and ledger entries retain their original identities.

The disposable PostgreSQL rehearsal used a mixed document, a single booked business expense, one explicit share allocation, one partial payment with an unknown date and one payment linked to a treasury event. The browser displayed the original Files document and added a further partial payment. Retrying recovered the same payment id and amount, which the MCP read back.
