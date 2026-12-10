<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# InventoryCheck serialized assets

Apply this companion with zero fuzz after the [cycle-count companion](../inventorycheck-cycle-count/README.md). The combined app advertises 1.6.0.2. The exact combined rehearsal archive has SHA-256 `07dbb20ee552bb565e5be094f2cab2f67418b95be0133c75ecbef2209c213c9c`. Migration 1022 adds the native asset registry, active tag reservation, owner revisions, ownership shares and event history.

The Office role is required. Native location access is checked on asset reads and writes. Ownership shares total exactly 10,000 basis points, and a custodian and physical location are separate records. Unknown acquisition and warranty dates stay null. Retiring an asset retains its identity and history. Asset changes do not create stock movements. A location in use by an asset cannot be deleted until another location is selected or custody is updated.

The browser and MCP rehearsed a 60/40 asset, recorded custody, changed asset details, recovered an operation with the same ID, rejected a stale edit and verified the paginated event history. Retiring the asset left the stock ledger empty in its location. The forms accept ownership and custody through structured JSON fields. Files evidence and serialized-asset lending require additional native support.

Retain the previous package and its aligned database snapshot before deploying either companion. Reapply and verify the patches against qualified upstream contents when upgrading the app.
