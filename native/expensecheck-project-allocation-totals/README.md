<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# ExpenseCheck project allocation totals

This companion upgrades the pinned ExpenseCheck 1.0.3 artifact to 1.0.3.1 and adds the versioned public `ExpProjectAllocationTotalsReadFacade`. It leaves the existing F23 `ExpProjectTotalsReadFacade` unchanged for its current consumers.

The new facade reports approved and settled amounts by project and claim currency. It sums native line allocations tagged with a ProjectCheck ID. ExpenseCheck validates each line's allocations in `MoneyMathService::resolveAllocations`: rows must use one allocation mode, and their resolved minor-unit amounts must add up exactly to that line's claim-currency amount.

If a claim has any project-tagged allocation row, those explicit shares take precedence over the claim-header project ID. The facade then includes only tagged shares and does not fall back to the full claim total. Any unassigned portion remains unassigned. If a claim has no project-tagged allocation rows, a legacy claim-header project ID continues to attribute the full claim total, preserving legacy linkage without double counting.

The facade accepts an optional inclusive submitted-date window matching F23, returns aggregate totals only, and returns no claimant, claim, line, merchant, or receipt data. Allocation and legacy totals are combined by one `UNION ALL` statement, so both branches share one database statement snapshot. Database failures propagate to the MCP adapter; they are not reported as a healthy zero. It has no writes or migrations.

The patch is based on the SHA-pinned ExpenseCheck 1.0.3 upstream artifact recorded by the companion builder. The MCP adapter must fail closed unless this facade reports `FACADE_VERSION >= 1`.
