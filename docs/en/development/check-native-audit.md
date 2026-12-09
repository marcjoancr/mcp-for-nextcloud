<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# Check suite native integration audit

The baseline is MCP 2.18.0 at `b1c9349c85719538f5b31755ac98333ea4fe8511`.
The published merge `5f5c4a3e24ce18e73a581ff78d49089de42c98ad`
has the same source tree.
The [tool inventory](check-tool-inventory.md) records 143 definitions from 21
optional modules, including 61 tools in BudgetCheck, ProjectCheck,
InventoryCheck, and ContractCheck. Its source analysis covers owning app,
service entry points, authorization, persistence, the confirmation and
recovery mechanism, effects, and unit coverage. Independent runtime proof
is recorded here. Production inspection used read-only queries and excluded
account identities and business records from output. Minico ran Nextcloud
35.0.3. The inspected debt matched its archived principal and unsettled
state. All four reported archived receipt references were present and their
source ETags matched the current Files metadata. That comparison did not
exercise the native import or evaluate current Files access as each owner.

## Compatibility

| Integration | Minico version in the audit | Qualified source and runtime |
| --- | --- | --- |
| MCP | 2.18.0 | Working tree exercised in disposable Nextcloud 35.0.2 with PostgreSQL. Minico remains on 2.18.0. |
| BudgetCheck | 1.6.1 | Read-only native attachment discovery also works on 1.6.1. The attaching tool and native debt tools require their companion services and schemas on the local 1.6.1.1 build. The separate recurring cadence patch targets the same archive. |
| ProjectCheck | 2.0.108 | Exact native version. Transition matrix and permission checks qualified on PostgreSQL. |
| InventoryCheck | 1.6.0 | Exact native version. MCP reference tools also require their destination app and effective grant. |
| ContractCheck | 1.0.4 | Exact native version. Restricted document storage and web listing qualified. Tasks review needs the Tasks app and authorization. |
| CustomerCheck | 1.7.0 | Released MCP 2.18.0 only qualifies 1.6.193, which hides the installed module. The candidate accepts the two exact versions. On 1.7.0, confirmed company creation and editing matched native reads. ProjectCheck linking retains its independent app and grant prerequisites. |
| MaintenanceCheck | Disabled or absent | The adapter pins 1.3.5. Inventory issues to work orders could not be exercised on Minico. |
| Tasks | Disabled or absent for the audited connection | Contract review task preparation and creation are unavailable to that connection. |
| Other Check apps | No other Check app returned as enabled in Minico | See the inventory for individual native pins and recorded gates. |

## BudgetCheck

**Confirmed debt ownership error.** MCP 2.18.0 wrote obligations,
settlements and reversals into its own three tables. BudgetCheck did not
have that domain or an interface for those records. The
[native debt companion](../../../native/budgetcheck-internal-debts/README.md)
adds the BudgetCheck service, native persistence, workspace page, and
manager-only API. Payment, expense compensation with a concept, partial and
full settlement, reversal and cancellation operate on the debt history
and leave the budget ledger separate.

The MCP adapter uses the native plans and mutations, with the MCP
operation journal retaining confirmation and replay data. The migration
is an explicit, workspace-scoped OCC command. It imports with new native
identifiers and retains the original identifiers as source mappings. It
preserves the principal, settled balance, date, parties, and reversal audit.
The old tables are the immutable source archive. A workspace with pending
legacy rows refuses MCP debt calls until reconciliation completes. Legacy
operation receipts are refused on the new native path when their identity
cannot be established in the native namespace.

The combined BudgetCheck rehearsal passed with all three companions applied to
the pristine 1.6.1 archive. MCP/native round trips covered debt creation,
partial and complete settlement, expense compensation, reversal, cancellation,
replay and a workspace viewer denied by both interfaces. The migration test
deliberately collided a legacy ID with an existing native obligation, imported
a reversed payment to the mapped native settlement, checked the exact unchanged
balance, repeated apply, and created a new native obligation afterward. A
synthetic workspace deletion removed its native debts and dependent rows
while preserving the legacy archive. The test ledger stayed empty throughout.

**Confirmed divergence.** Version 2.18.0 persisted Files receipt references
in `mcp_bc_receipt_links`. The native transaction UI uses
`TransactionAttachmentService` and `bc_tx_attachments`. The native
attachment catalog and the MCP link table never met. The rewritten adapter
reads native attachments. The [native receipt companion](../../../native/budgetcheck-receipt-references/README.md)
adds Files references to the native attachment model. Both the BudgetCheck
workspace check and the original Files ACL apply when the native UI opens
one. The technical MCP receipt still records the result for replay.

The isolated rehearsal exercised both directions over HTTP, a private
file, a workspace viewer, duplicate prevention, opening and removing the
reference from the native web endpoints, and MCP readback. The OCC migration
was tested with an eligible legacy row and another whose source ETag had
changed. The test confirmed read-only rehearsal, one native import,
repeated apply, and unlink without reimport or loss of the source file.
The migration leaves ineligible records for review. A second fixture started
from the actual 2.18.0 and 1.6.1 archives and generated a legacy row through
the released MCP. After upgrading both apps and reloading the web runtime,
the existing source was visible through the native web endpoint and MCP
under the same native attachment ID.

**Confirmed recurrence error.** Interval generation used the last clamped
date as the next anchor. The January 31 fixture generated on March 28.
The [native cadence patch](../../../native/budgetcheck-recurring-cadence/README.md)
keeps the start date's day and rechecks book-only mode under the rule lock
during a cron sweep. The registered background job was exercised twice
against the same data. The test also covered monthly, quarterly, yearly and
custom intervals, pause/reactivation, explicit plan promotion as the same
transaction, and a closed period. Current installed rules, month snapshots,
already booked expenses, and stored next due dates stay with BudgetCheck.
The test verified workspace-local dates by changing the workspace between
two zones with different local dates. The test also confirmed that a planned
occurrence does not count towards actual spending and its promotion updates
both the monthly budget and the forecast once.

**Native API coverage.** The current MCP tools use native workspace,
category, transaction, member, summary, budget and recurrence services.
Workspace updates and category updates/deactivation, transaction deletion
and recurring plan promotion, income rules, and reusable budget defaults
already have native service entry points. MCP's monthly target tool writes
one monthly period, while native category budget defaults can populate
individual months. A durable annual budget object and a general-purpose
treasury, member advance, transfer and reconciliation model would require
further native product work. A project-type BudgetCheck workspace owns its
own ledger and forecast. ProjectCheck owns time, rates and the project
budget. The current cross-read joins explicitly supplied identifiers at
request time. A persistent association requires one native app to own
and validate the foreign ID, including unlinking and removal of the other
resource. No native association between these exact app versions was found.

## ProjectCheck

**Confirmed rollback after a valid terminal transition.** Native 2.0.108
permits Active to Completed. A native service call in isolation completed
and persisted the transition. A full MCP confirmation against the same
version called that service and then rolled back. The post-effect check
asked whether the now-Completed project could still change status.
ProjectCheck correctly refused a second transition from a terminal state.
MCP misinterpreted that result as a loss of authority before committing.
The fix rechecks native project-management authority independently of the
new workflow state, while preview and confirmation still check transition
permission. A project team member with the Manager team role needs
separate native project-edit authority to change status. In the Minico
connection that matched the reported catalog, the actor currently satisfies
that initial check. No matching event was retained in the bounded production
warning log. The isolated HTTP reproduction provides the failure trace.
The adapter also explains disallowed targets once access is established.

| Current status | Native allowed targets |
| --- | --- |
| Active | On Hold, Completed, Cancelled, Archived |
| On Hold | Active, Completed, Cancelled, Archived |
| Archived | Active, On Hold |
| Completed | None |
| Cancelled | None |

The native app supports richer customer and project metadata, team
membership and effective-dated member rates, authorized team-time
correction, and billing settlement flows. MCP's current adapters
cover the listed eleven operations and gate corrections to the caller's own
eligible entries. Native 2.0.108 lacks a structured recurring revenue or
budget schedule. Fixed total, project hourly rates and cost modes do not
distinguish a recurring commitment or pending quote from a zero total.
That distinction requires a native model before it can feed predictable
revenue or profitability. The native internal project enum still requires
an existing customer at creation. Creating a customerless internal project
requires changing native validation and its data model.

## InventoryCheck and ContractCheck

InventoryCheck stores locations, items, movements and balances natively.
It uses native item and location validation, fixed-scale quantities, native
permissions per location, and the same locks and stock policy as its UI
for adjustments, receipts, issues and transfers. MCP commits the result
checkpoint with the native SQL operation. Low-stock notifications are a
subsequent side effect. A notification exception previously hid an already
committed stock adjustment from the first MCP response. The adjustment now
reports the committed result as other InventoryCheck writers do. The
unit regression test verifies success, replay, and one notification
attempt. An isolated MCP receipt of 2.5 stock units matched the exact
native balance and one movement in the web and MCP histories. A separate
replay retained the movement identity and one history row for that operation.
A non-office actor was denied a stock write and an oversized issue left stock
and history intact. Two concurrent confirmations against a
single stock unit committed exactly one issue and left zero stock.
The native code namespace rejects collisions between a location code
and a SKU or scan code. InventoryCheck movement references preserve a project or work
order ID in native history. A reciprocal tab or backlink in the destination
applications requires separate native support. Personal and shared asset
ownership remain feature gaps distinct from stock quantities and locations.

ContractCheck owns its drafts, revision and expiry/pre-notice calculations.
Its document service persists links and checks the caller's current Files
visibility. In the isolated 1.0.4 runtime a confirmed MCP draft and document link
appeared in the native API and the MCP readback. A restricted document
listed for the authorized user and its native contract returned 404 to an
unprivileged user. Partner, renewal and economic fields exceed MCP's
current draft/update schemas. Contract review returns a proposed Tasks
item and requires a distinct confirmed Tasks write with stable identity.
The contracted data and the task retain their respective access controls.

## CustomerCheck

The exact native-version gate explains the separate absence of CustomerCheck
in Minico's catalog. The candidate qualifies the official
[CustomerCheck 1.7.0 artifact](https://github.com/aSoftwareByDesignRepository/nextcloud-customercheck/releases/tag/v1.7.0)
alongside 1.6.193. The isolated test drove company creation, reading and
editing through MCP and compared the native CompanyService result after
each write. A user outside the native access door received no CustomerCheck
tools. The native workspace service also refused the unassigned user.
The ProjectCheck link retains its existing independent prerequisites.

## Exact production catalog discrepancy

Four live OAuth profiles were compared with the reported per-app tool
counts and omissions. One profile matched. The first failures were
confirmed before connection selection. The absent tools were also outside
that profile's connection selection where inspected.

| Tool | Cause on the matching Minico profile |
| --- | --- |
| `budgetcheck_read_project_operations` | Primary tool grant present. Explicit supplemental ProjectCheck read grant missing. |
| `projectcheck_list_project_time_entries` | Effective tool grant missing. |
| `inventorycheck_issue_to_project` | Primary tool grant present. Explicit supplemental ProjectCheck read grant missing. |
| `inventorycheck_issue_to_maintenance` | MaintenanceCheck required and unavailable. |
| `contractcheck_prepare_review_task` | Tasks required and unavailable. |
| `contractcheck_create_review_task` | Tasks required and unavailable. |

The audits involved no grant or selection changes. Discovery gates for
app availability, native version and access are verified separately
from a tool call's resource access. An installed app returning on
`occ app:list` alone does not establish that its tools are visible.
