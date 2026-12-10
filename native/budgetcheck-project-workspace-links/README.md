<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck and ProjectCheck workspace links

Apply these patches with zero fuzz after the BudgetCheck annual plan companion (1.6.1.6) and the ProjectCheck project detail companion (2.0.108.1), at the respective app roots. The resulting versions are BudgetCheck 1.6.1.7 and ProjectCheck 2.0.108.2. BudgetCheck migration 1036 creates the relation and its event history. Retain the previous packages and a consistent database snapshot before deployment. Both native versions and completed migration are required to advertise the four MCP tools.

BudgetCheck owns the relationship. A project and a project workspace may each participate in one active pair. Linking requires a BudgetCheck manager and ProjectCheck edit authority. Detaching requires a BudgetCheck manager and ProjectCheck edit or deletion authority, plus a reason. Reads and history check current access to both endpoints. Native confirmed writes lock the project before the workspace. Deletion hooks detach active links and record the reason. Archiving retains the relationship under the native access rules. Reusing an exact operation after detachment or replacement returns its original authorized receipt.

Nextcloud 35.0.2 and PostgreSQL 18.4 used the archived packages below. The MCP and native browser rehearsed one pair, duplicate replay, an occupied endpoint, detachment, reattachment under the same ID and paged native history. After a new pair was attached, the prior receipt retained its native identity.

| Rehearsal archive | SHA-256 |
| --- | --- |
| BudgetCheck 1.6.1.7 | `bb684e0b7902a02af59694af9f32a94f5c3caef4c288c7be2948a60fde213d51` |
| ProjectCheck 2.0.108.2 | `6c0fadea26ef145f9c3acec1ced5289652621a884ba42f74b3ee86bb9748294f` |

The association covers the ProjectCheck project and BudgetCheck project workspace. Contract, customer, document and allocation links need their own native contracts. The current pair does not establish whether project costs, revenue, payments or time are complete.
