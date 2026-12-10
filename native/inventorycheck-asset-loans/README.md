<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# InventoryCheck serialized asset loans

Migration 1024 stores asset loans and the custody state they temporarily replace. Check out or return one exact serialized asset under its native revision and the actor's current location permissions. A return closes the active loan, restores the prior custody and retains the loan history and owner shares. No stock movement is recorded for either transition.

The Assets page and MCP use the same native loan records. The corresponding UI overlay is `inventorycheck-asset-loan-ui`. Assemble both after the tracked stock pagination companion. Run the `inventory` rehearsal to verify browser and MCP round trips with synthetic serials.
