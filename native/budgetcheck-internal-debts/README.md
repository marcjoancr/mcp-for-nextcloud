<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck internal debts

This version-pinned companion patch targets the released BudgetCheck 1.6.1
archive. Its SHA-256 is `b54b34bc18252a154899924bf9428c3ad4ac1d103572995ec042f9892b475a2d`.
The patch adds BudgetCheck-owned debt, settlement and reversal tables, the native
service, API and workspace page. Migration `Version1028Date20261209091000`
runs with the version increment supplied by the
[receipt companion](../budgetcheck-receipt-references/README.md).
The debt patch SHA-256 is
`5bf1f7cc6a417c560d78ea145b973a6c1f032608fb4b5d9788fae168e948185a`.

Debt and settlement primary keys are allocated by the native database sequences.
Legacy MCP IDs are stored only as unique source IDs, linked to a hash of the
immutable legacy record. The explicit `mcp:budgetcheck:migrate-debts` command
prints the source-to-native ID mapping during dry-run/apply. Reversed legacy
settlements import with their native reversal and contribute zero to the stored
settled balance. Existing legacy records remain read-only. Normal debt reads and
writes do not trigger migration. No debt operation creates a BudgetCheck ledger
transaction.

Settlement kind is persisted as `payment` or `expense_compensation`; the latter
requires a bounded concept. Reads and mutations remain manager-only. Workspace
deletion cascades the debt history with its workspace.

## Rehearsal

Use a disposable Nextcloud 35/PostgreSQL fixture and synthetic records. Apply the
patch from the BudgetCheck directory against the exact 1.6.1 source:

```sh
patch --dry-run --fuzz=0 -p1 < budgetcheck-1.6.1.patch
patch --fuzz=0 -p1 < budgetcheck-1.6.1.patch
```

After the combined app upgrade, review each workspace using a read-only dry-run,
then explicitly apply the migration after resolving any `needsReview` rows:

```sh
php occ mcp:budgetcheck:migrate-debts WORKSPACE_ID MANAGER_UID
php occ mcp:budgetcheck:migrate-debts WORKSPACE_ID MANAGER_UID --apply
```

Keep the original MCP debt archive and coordinated database backup until the
migration report and mapped histories have been reviewed. The migration
qualifies current workspace identities and prints mappings. Legacy operation
receipts using the old namespace require review before using the mapped
native debt or settlement ID.

The HTTP rehearsal uses `tests/roundtrip.php` in a disposable Nextcloud
installation with Apache on `http://localhost` and an `audit-admin` account.
Copy the script to `/tmp/roundtrip.php` and the five HTTP fixture helpers
listed by the receipt companion to `/tmp/check-support/`. Run it as the web
user of that environment.

    MCP_CHECK_DISPOSABLE=1 php -d memory_limit=1G /tmp/roundtrip.php

The fixture creates synthetic records, tests both interfaces, rehearses the
collision/reversal migration, and deletes its synthetic BudgetCheck workspace
to verify native lifecycle cleanup. Its source archive remains available for
checking the migration mapping.
