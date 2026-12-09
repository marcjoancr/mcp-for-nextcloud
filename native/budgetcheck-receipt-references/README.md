<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck Files references

This companion patch targets the released BudgetCheck 1.6.1 archive
[budgetcheck-1.6.1.tar.gz](https://github.com/aSoftwareByDesignRepository/nextcloud-budgetcheck/releases/tag/v1.6.1).
Its SHA-256 is `b54b34bc18252a154899924bf9428c3ad4ac1d103572995ec042f9892b475a2d`.
The patch reports version 1.6.1.1 to Nextcloud so its additive migration runs
on upgrade. It is a locally qualified companion build.

BudgetCheck owns receipt references in `bc_tx_attachments`. The gallery opens
the original through Files with its current access checks. BudgetCheck also
checks the transaction and workspace before listing a reference. A workspace
member without Files access sees neither its filename nor its attachment
count. Unlinking or purging a reference leaves the original intact. Existing
BudgetCheck uploads continue to use native app data.

MCP discovers the attaching tool once the patched service detects its native
schema. Confirmation checks the transaction version, file identity, ETag and
current MCP/Files grants. The native insert, audit entry and MCP operation
checkpoint share a transaction. MCP preview rejects an existing reference.
Concurrent or repeated native inserts converge on the existing attachment
under the native locks.

## Rehearsal

Use a fresh disposable Nextcloud 35/PostgreSQL fixture or a restored test
backup with synthetic data. Apply the patch from the BudgetCheck directory
with the same BudgetCheck archive.

    patch --dry-run --fuzz=0 -p1 < budgetcheck-1.6.1.patch
    patch --fuzz=0 -p1 < budgetcheck-1.6.1.patch

If BudgetCheck is installed, let Nextcloud's normal upgrade apply the native
migration. Update the MCP package through its own normal upgrade to install
the migration checkpoint column. Reload the web runtime after replacing the
PHP app files so cached classes and routes use the new source. Run these commands as the Nextcloud
administration user after taking a database and file backup in the environment
being upgraded.

    php occ mcp:budgetcheck:migrate-receipts WORKSPACE_ID MANAGER_UID
    php occ mcp:budgetcheck:migrate-receipts WORKSPACE_ID MANAGER_UID --apply

Repeat for each workspace being migrated. The default run is read-only and
returns counts. Apply locks each legacy row and checks its workspace and
transaction fingerprints, original actor, current BudgetCheck and Files
access, source ETag and closed periods. Rows that fail a check remain
available for operator review. The old records retain the original audit
metadata. The native attachment records the migration time. Import and
checkpoint commit together, so repeating the command also respects references
subsequently unlinked in BudgetCheck. A pending review yields exit status 1.

BudgetCheck and MCP must be backed up and restored together when rolling back
an applied migration. Keep the legacy archive and checkpoint column during
rollout. Disabling the companion code after import hides native references
from the older UI. To roll back, restore the rehearsal snapshot or reconcile
the affected native references and restore the corresponding checkpoints as
one operation. The original Files objects are independent of this migration.
The old archive holds the source ETag and has no historical content digest.

`tests/roundtrip.php` runs inside a disposable Nextcloud installation at
`/var/www/html` with Apache on `http://localhost`, an `audit-admin` account
and generated fixtures. Copy it to `/tmp` and copy `Credential.php`,
`Http.php`, `LoginFactory.php`, `McpClient.php` and `ToolReply.php` from
`mcp/tests/Integration/Support/` into `/tmp/check-support/`.
Run as the container's web-server user.

    php -d memory_limit=1G /tmp/roundtrip.php

For an upgrade rehearsal, run with `seed` against the unmodified MCP
2.18.0 and BudgetCheck 1.6.1. Install the candidate packages using the
regular Nextcloud upgrade flow, reload Apache or PHP, and run again with
`check` against the same disposable database and Files volume.

The test exercises the web endpoints used by the attachment UI. The
mobile client's attachment screens have their own route and are outside this
qualification.

## Pinned inputs

| File | SHA-256 |
| --- | --- |
| `appinfo/info.xml` | `d4eb8f1e282ef61535f1169544b3ba3145a9e5c02cbced8d5e74e17bd506efaa` |
| `lib/Service/TransactionAttachmentService.php` | `10571e07d88fbf8dc990d7da0746138ce0d5ba9652628ef613e57448167268b4` |
| `lib/Service/TransactionService.php` | `bab4333c21e5586dd2f2dd3cf285d862a1e519263b2fe97487459e233b1804af` |
| `js/common/attachment-gallery.js` | `fd0d4bdeaf2fe1ff1e28d740bbdb0589c130f08eedb1ea781c95454128e3643d` |
| `budgetcheck-1.6.1.patch` | `592d290dffa8e1be445304a1a96ffb64a0dcca7ecb9043bdcf26845ffc1afb0f` |
