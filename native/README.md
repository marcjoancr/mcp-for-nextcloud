<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# Native Check companions

The companions in this directory add behavior to pinned upstream Nextcloud apps. The source of business records stays in each native app. The MCP package contains the adapters and the shared operation journal.

## Reproduce the rehearsal packages

Place the upstream release archives in one directory with their names shown below. Run the assembler from the repository root with GNU tar, patch, gzip, and SHA-256 tools. It verifies all source digests, applies patches in dependency order with zero fuzz, removes the invalidated upstream integrity signatures, and creates archives with deterministic timestamps, owner and file permissions.

```bash
bash native/build-check-companions.sh /path/to/archives /path/to/output
(cd mcp && composer package)
```

| Upstream archive | Native version assembled | Companion and migration |
| --- | --- | --- |
| `budgetcheck-1.6.1.tar.gz` | 1.6.1.13 | [BudgetCheck project relationships](budgetcheck-project-workspace-links/README.md), [monthly close](budgetcheck-month-close/README.md), [document payment corrections](budgetcheck-document-payment-ui/README.md), [atomic document intake](budgetcheck-document-intake/README.md), [consecutive statement coverage](budgetcheck-statement-chain/README.md), [cash commitments](budgetcheck-cash-commitments/README.md) and [procurement receipt links](budgetcheck-procurement-receipt-link/README.md) with their [native screen](budgetcheck-procurement-receipt-ui/README.md), [reviewed project margin](budgetcheck-project-margin/README.md) [transaction import reference lookup](budgetcheck-transaction-import/README.md) and [ExpenseCheck reimbursement links](budgetcheck-expense-reimbursements/README.md), migrations through 1041 |
| `customercheck-1.7.0.tar.gz` | 1.7.0.5 | [CustomerCheck commercial terms](customercheck-commercial-terms/README.md), [proposals](customercheck-commercial-proposals/README.md), [proposal evidence](customercheck-proposal-evidence/README.md) and [accepted project links](customercheck-accepted-project-link/README.md), [commercial dossier links](customercheck-commercial-dossier/README.md) and their [native screen](customercheck-commercial-dossier-ui/README.md), migrations 1023–1027 |
| `projectcheck-2.0.108.tar.gz` | 2.0.108.3 | [ProjectCheck details](projectcheck-project-details/README.md), [billing status](projectcheck-billing-transition/README.md) and [price follow-up](projectcheck-missing-prices/README.md) and [accepted project links](customercheck-accepted-project-link/README.md), migrations 2017 and 2018, plus paired BudgetCheck relationship callbacks |
| `contractcheck-1.0.4.tar.gz` | 1.0.4.4 | [ContractCheck drafts](contractcheck-draft-lifecycle/README.md), [costs and parties](contractcheck-scoped-costs-parties/README.md) and [economic document links](contractcheck-budget-document-link/README.md), [contract access for the commercial dossier](customercheck-commercial-dossier/README.md), migration 1003 |
| `inventorycheck-1.6.0.tar.gz` | 1.6.0.6 | [InventoryCheck counts](inventorycheck-cycle-count/README.md), [assets](inventorycheck-assets/README.md), [tracked stock](inventorycheck-tracked-movements/README.md), [location pages](inventorycheck-tracked-stock-pages/README.md), [asset loans](inventorycheck-asset-loans/README.md), [original asset documents](inventorycheck-asset-files/README.md) and [order receipts](budgetcheck-procurement-receipt-link/README.md), migrations 1022–1025 |

If the source directory also contains `expensecheck-1.0.3.tar.gz`, the builder can assemble ExpenseCheck 1.0.3.2 with the [project allocation totals facade](expensecheck-project-allocation-totals/README.md) and [reimbursable line default fix](expensecheck-reimbursable-lines/README.md). Both use the native claim tables. With `ticketcheck-2.7.0.tar.gz` present, the builder can assemble TicketCheck 2.7.0.1 with the [DefectCheck intake facade](ticketcheck-defect-intake/README.md). DefectCheck keeps ownership of the published form and submission record.

MCP exposes the paired project and workspace tools when a qualified BudgetCheck 1.6.1.7–1.6.1.13 and ProjectCheck 2.0.108.2–2.0.108.3 are present with the native relationship schema. Keep those packages aligned when qualifying the pair.

The ContractCheck renewal task additionally requires Tasks 0.18.1 in the rehearsal and the MCP migration that adds the private calendar binding. Contract dates and the task object remain in their native owners.

## Deployment and recovery

Rehearse the same native and MCP archives against a disposable Nextcloud and database before using them on a deployment. Retain the current native app packages and a consistent Nextcloud database and Files snapshot. Follow the instance's app integrity and signing policy for the rebuilt companions. The upstream signature does not cover locally patched bytes.

Upgrade the native apps and their database schema through Nextcloud's normal app upgrade path. Reload the PHP web runtime after replacing code if the instance caches classes or opcode. Check the effective tool catalog, grants, OAuth selection and native data readback with an authorized account.

Keep the prior packages available to restore together with the matching database and Files checkpoint if the upgrade cannot be recovered in place. Restoring only the binaries after users write with the new schema may hide their new records. Qualify new upstream versions before rebasing a companion.

See the [delivery matrix](../docs/superpowers/plans/2026-12-09-check-suite-complete.md) for what passed in rehearsal and the scope that still requires native implementation.
