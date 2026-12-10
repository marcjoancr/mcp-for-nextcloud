<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck documentary payment corrections

Apply after the ContractCheck economic document linkage patch. A manager can review the change in outstanding amount and correct the exact payment from the document page. The native service uses the same workspace lock as payment recording. The payment keeps its ID, timestamp and reason in history. Existing Treasury events and ledger movements retain their links and amounts.
