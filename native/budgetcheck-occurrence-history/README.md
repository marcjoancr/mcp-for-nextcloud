<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck occurrence history

This companion adds migration 1029 and identifies the combined BudgetCheck candidate as 1.6.1.2. Apply it to the pinned 1.6.1 archive after the receipt, recurrence cadence, debt and ledger filter companions.

Migration 1029 records the identity and then-current amount of legacy recurring transactions in bounded pages. The original amount and currency at generation and earlier skipped dates remain unknown when the source provides no evidence. New generation and promotion events record their result in the native transaction. The history endpoint scopes results by workspace membership and rule ID and orders pages by a descending event ID cursor.

Patch SHA-256 is `c3f627823890c15290ddc9434424e6d5d5df3325b86884b3b06e616bbc6bda71`.

    patch --dry-run --fuzz=0 -p1 < budgetcheck-1.6.1.patch
    patch --fuzz=0 -p1 < budgetcheck-1.6.1.patch

Rehearse the migration and browser flow on synthetic transactions. Preserve the prior app package and the database backup before upgrading a deployed companion. An upstream update requires selecting and qualifying a new patch.
