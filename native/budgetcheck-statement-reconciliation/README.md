<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck statement reconciliation

Apply this companion after [BudgetCheck treasury](../budgetcheck-treasury/README.md) to advertise native version 1.6.1.4. Migration 1033 adds `bc_statement_imports` and `bc_statement_rows`. Apply the patch with `patch --fuzz=0 -p1` at the native app root. The migration adds reconciliation records while preserving the original accounts, events and transaction ledger.

A manager can review a local CSV from the Treasury page or an authorized Nextcloud file through MCP. The tool requires the Files read grant and checks the caller’s file scope. The mapping explicitly identifies a civil date, signed amount, description and optional statement reference. It binds the exact file bytes, mapping and closing balance to the preview. The persisted import keeps normalized rows, validation outcomes and source hashes. An identical import resumes on its existing id.

Reconciliation confirms selected row and existing cash event pairs. Matching considers account, currency, direction, date and amount. Descriptions help rank candidates. Unmatched, invalid and duplicate rows remain visible for review. A dated statement balance receives reconciled status only after the actual cash balance matches and the selected import accounts for its rows and the movements from the declared account opening through its close. The book of income and expenses remains independent of treasury and statement entries.

The PostgreSQL rehearsal verifies the same import and event ids in HTTP, the native Treasury screen and MCP. An overlapping import with the correct closing balance and a missing movement stays partial.
