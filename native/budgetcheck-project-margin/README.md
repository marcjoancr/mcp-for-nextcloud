<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck project margin reviews

This companion adds a native, append-only record of a reviewed project-month margin assessment. It requires the companion that links ProjectCheck projects to BudgetCheck project workspaces and advertises BudgetCheck 1.6.1.11.

`ProjectMarginReviewService` is an internal service for the MCP adapter. Reads require current access to both endpoints of the active relationship. Recording requires a BudgetCheck workspace manager and ProjectCheck project edit access. The service validates the closed assessment shape, serializes writes using the existing ProjectCheck-then-BudgetCheck lock order, rechecks the active relationship under lock, and applies an expected-version check. Each accepted review creates a new version; prior versions are retained.

The stored assessment is limited to the exact period totals, tax basis, booked transaction IDs, time-entry coverage, internal-labor allocation and margin. It does not duplicate transaction descriptions, time-entry descriptions, user labels or other source payload. The review statement is limited to 500 characters. A SHA-256 fingerprint binds the record to the source revisions checked by the MCP adapter. The MCP adapter remains responsible for recomputing current source evidence and rejecting changes before recording or presenting a confirmed margin.

The companion creates `bc_project_margin_reviews` in migration 1040 and adds it to schema readiness and explicit-uninstall cleanup. Removing the native app drops its review history through BudgetCheck's uninstall flow. Disabling the app preserves the table with the rest of the app data.

This is a rehearsal companion. It adds no user-facing native screen or independent public route; access is through the authenticated MCP integration. Rehearse the native upgrade, migration, access boundaries, append-only version behavior and MCP adapter together before deployment.
