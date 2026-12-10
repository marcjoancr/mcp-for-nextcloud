<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# InventoryCheck reviewed cycle count

Apply the patch with zero fuzz at the root of InventoryCheck 1.6.0, upstream archive SHA-256 `75a6f78963a0b73dd958aaba63e950db5085d07fdc27f07b78d70044786545b1`. The candidate advertises 1.6.0.1 and introduces no schema migration. The additive serialized-asset companion supersedes that version with 1.6.0.2 and retains the cycle-count code.

The native campaign counts untracked items. Office users create, start and close campaigns. Users with native app and location access may record quantities. The confirmation fingerprint covers every exact frozen, counted and live quantity and posting state. The MCP closes only complete, consistent campaigns. An unchanged quantity produces no adjustment. The journal and native posting share a database transaction.

The final 1.6.0.2 rehearsal seeded seven units, recorded five through MCP and changed the count to six through the native browser. The prior close was rejected after that edit. Confirming the new review posted one adjustment, and repeating the operation retained the same native campaign without new movements. The serial-tracked fixture was outside this campaign. See the [asset companion](../inventorycheck-assets/README.md) for the qualified combined archive.

Notifications run best effort after the ledger commit. Recovering a receipt does not send them again. A process outage between commit and dispatch can leave a notification unsent.
