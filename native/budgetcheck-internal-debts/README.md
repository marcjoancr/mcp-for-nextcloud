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
`f090bad956bf3ade586836e06db0fc8948011310df705b15c0e2f3bdc6fa2a3d`.

Debt and settlement primary keys are allocated by the native database sequences.
Legacy MCP IDs are stored only as unique source IDs, linked to a hash of the
immutable legacy record. The explicit `mcp:budgetcheck:migrate-debts` command
prints the source-to-native ID mapping during dry-run/apply. Reversed legacy
settlements import with their native reversal and contribute zero to the stored
settled balance. Existing legacy records remain read-only. Normal debt reads and
writes do not trigger migration. No debt operation creates a BudgetCheck ledger
transaction.

Settlement kind is persisted as `payment` or `expense_compensation`; the latter
requires a bounded concept. Managers can manage the workspace debt records. A current workspace member can read only the obligations in which they are a party. Each native list and detail request applies that filter. Workspace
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

## Browser tests

Install the repository's locked JavaScript dependencies from `mcp/`. Run the
browser contract with the patched application script:

    node native/budgetcheck-internal-debts/tests/browser.mjs PATH_TO_BUDGETCHECK/js/internal-debts.js

The browser contract verifies the workspace query, subdirectory routing, local
money format, pagination and recovery after an HTTP error. The companion HTTP
roundtrip exercises permissions, payment, compensation, reversal, and
cancellation. `browser-live.mjs` exercises the native page from an isolated
Nextcloud with a synthetic `audit-admin` account and a workspace with a synthetic
member named “Fixture Participant”. It accepts `BUDGETCHECK_TEST_BASE` (loopback
origin), `BUDGETCHECK_TEST_PASSWORD` (volatile fixture password), and
`BUDGETCHECK_TEST_WORKSPACE` (numeric workspace ID). Set
`BUDGETCHECK_TEST_PARTICIPANT_PASSWORD` to also sign in as the disposable
`fixture-party` and exercise their read-only debt view. The browser returns the debt
ID for a read-back through MCP.
