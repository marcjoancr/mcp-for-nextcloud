<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# InventoryCheck location pages for tracked stock

Apply after the tracked movement companion. Migration 1023 adds the item, location and code index supporting ordered movement aggregation for one authorized location at a time. The keyset cursor uses native code ordering. Each result expresses the signed on-hand quantity derived from movements recorded at that location. Expiry metadata is joined only for the codes on the returned page. Native visibility checks run for the requested location.
