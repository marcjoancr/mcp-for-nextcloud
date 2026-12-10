<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck effective-dated recurring amounts

Apply the 1.6.1 amount revision patch after the companion providing occurrence history. Migration 1031 stores prospective dated revisions. Generation uses a per-date schedule override first, then the latest amount revision effective on that date, then the rule's default amount. Already generated rows retain their native amounts and identifiers. The revision prevents changing the workspace currency while its scheduled value is still expressed in that currency.

Patch SHA-256 is `64a1614cff02ea290abe9bc16d12dfa4bac6bdad9b2f26630195347010e58bf0`.
