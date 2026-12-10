<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# InventoryCheck Files originals for serialized assets

Migration 1025 records the exact original for an acquisition invoice or warranty. Linking requires a current asset revision and readable Files original. Once linked, a changed ETag appears as stale. The native asset history records linking and detaching. Detaching preserves the original and the asset’s stock, ownership and custody state.

The Files tab inputs an exact file ID and uses the same native service as MCP. MCP additionally checks the active Files scope when reading or linking. Users with native asset edit access can detach a known relation without receiving private Files details. Rehearse `asset-files` for MCP and `asset-files-browser` for native readback.
