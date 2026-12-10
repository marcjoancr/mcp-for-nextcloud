<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck ledger filters

Apply this companion to the pinned 1.6.1 archive after the receipt, recurrence and internal debt companions. It adds native ledger filters for an exact external reference, planned or booked rows, and a visible native receipt ID. List, count, analytics and export use the same filter. An exact receipt match requires access to the workspace and receipt, plus access to the original Files object for a file reference. MCP also checks the Files tool grant and its file scope.

This patch changes no stored records and has no schema migration of its own. Qualify it again before applying it to an upstream update. The previously applied companions remain the prerequisites.

Patch SHA-256: `e7b4e277119de209d9a58514b8404382b92eff6f5464c81aee4ea61eb27358c6`.

    patch --dry-run --fuzz=0 -p1 < budgetcheck-1.6.1.patch
    patch --fuzz=0 -p1 < budgetcheck-1.6.1.patch

The Check browser rehearsal seeds an exact reference and a Files receipt, verifies the filtered row and totals through MCP and the native interface, compares the native CSV export, and checks that a mismatched posting state returns no rows.
