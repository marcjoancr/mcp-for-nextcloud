<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# ContractCheck and BudgetCheck economic document links

Apply the paired BudgetCheck 1.6.1.9 and ContractCheck 1.0.4.3 companions. ContractCheck migration 1003 owns the relationship between an exact native contract document and one economic document or one of its existing allocations. The link needs ContractCheck edit rights, BudgetCheck workspace manager access and readable original evidence. An allocation also requires manager access to the expense workspace. MCP adds both modules’ grants and the user’s effective Files scope.

Archiving the contract retains its relationship. Detaching preserves the historic ID and reason. An active relationship prevents unlinking the ContractCheck document. A BudgetCheck workspace deletion deactivates its links inside the workspace deletion transaction. The native file stays in Files after unlink. A relationship may carry exact references to existing economic data and does not book an expense.
