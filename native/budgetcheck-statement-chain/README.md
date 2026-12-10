<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck consecutive statements

Migration 1037 adds the exact predecessor and successor statement IDs, the reviewer and the reviewed closing date and balance. A statement can have one direct predecessor and one direct successor. The pair must belong to one treasury account in the same currency. The prior period must be reconciled at preview and confirmation.

The Treasury page and `budgetcheck_link_consecutive_statements` use the same service. The new interval starts after the prior closing date and includes the current closing date. Review both statement IDs, dates and amounts before confirming. The account reconciliation returns the interval and restores a partial status if a later record changes the verified coverage. Existing imports and cash-event matches retain their IDs.

Apply after `budgetcheck-document-intake` on the pinned base using the suite assembler. Run the `statement-chain` rehearsal on disposable data before deploying. Preserve the previous native archive and a matching database backup as described in the [native deployment guide](../README.md).
