<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# Check tool inventory

This inventory records the Check tools registered by `mcp/lib/Modules/Check/CheckModuleCatalog.php` at the v2.18.0 baseline. It is a static source audit. Service adapters and tests show intended API boundaries; they do not prove persistence or visibility in a deployed Check user interface. Installed app versions and production tool discovery must be checked on the target server.

The catalog registers 21 modules and 143 tool definitions. BudgetCheck (29), ProjectCheck (11), InventoryCheck (13), and ContractCheck (8) account for the 61 tools called out in the integration audit.

## Shared contracts

- **Catalog:** each `*ToolCatalog.php` names the tool classes; the `Tools/` class defines its MCP name, operation, schema, and extra grants.
- **Availability:** each definition's module/operation grant is intersected with user app availability, extra app dependencies, module-level native access/version checks, and OAuth connection selection. See `mcp/lib/Modules/Check/Tools/CheckToolDefinition.php`, `mcp/lib/Mcp/Tools/Discovery/ToolAvailability.php`, and `mcp/lib/Mcp/Tools/ToolRegistry.php`.
- **Native access:** `Access/` delegates app/user/resource checks to the native services resolved under `Integration/`. Schemas validate MCP arguments; native services remain the intended authority for business rules.
- **Persistence:** unless called out below, source intent is app-owned services/storage; no MCP domain table is declared in those module directories. The MCP operation journal and plan-state are technical recovery/idempotency data, not Check records. Static calls do not establish UI parity.
- **Writes:** `CheckToolDefinition` adds `plan_state` and `operation_id` to writes. `mcp/lib/Modules/Check/Execution/CheckLocalWrite.php` provides confirmed, grant-rechecked, idempotent local-write coordination where wired. External DAV effects use module-specific recovery and are not necessarily part of a local transaction.
- **Cross-app grants:** extra grants below are required in addition to the tool's primary Check grant, and corresponding apps must be enabled. Conditional access is called out where applicable.

## Four audited modules

### BudgetCheck

- **Native app/version pin:** `budgetcheck` `1.6.1` (`Integration/BudgetCheckNativeServices.php`).
- **MCP 2.19.0 compatibility:** MCP detects `TransactionAttachmentService::supportsFileReferences()` and exposes `budgetcheck_attach_transaction_receipt` only when the installed native service reports support. This check is not part of the v2.18.0 baseline; confirm installed service behavior before relying on the tool.
- **Persistence exception:** internal debts/settlements/reversals use MCP tables `mcp_bc_debts`, `mcp_bc_settlements`, `mcp_bc_settlement_reversals` via `Debts/InternalDebtStore.php`; receipt links use `mcp_bc_receipt_links` via `Receipts/BudgetCheckReceiptStore.php`. These are MCP-owned business records and do not establish native UI parity. Other operations target native services from `Integration/BudgetCheckNativeServices.php`.
- **Extra grants:** `budgetcheck_read_project_operations`: `projectcheck:read` plus ProjectCheck enabled; `budgetcheck_attach_transaction_receipt`: `files:read`; `budgetcheck_list_transactions`: checks `files:read` when receipt data is requested.
- **Catalog:** `mcp/lib/Modules/Check/BudgetCheck/BudgetCheckToolCatalog.php`.
- **Tests:** `mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php`, `mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckReaderTest.php`, `mcp/tests/Unit/Modules/Check/BudgetCheck/InternalDebtTest.php`, and `mcp/tests/Unit/Modules/Check/BudgetCheck/InternalDebtOperationsTest.php`.

Tools: `budgetcheck_list_workspaces`, `budgetcheck_list_transactions`, `budgetcheck_read_monthly_summary`, `budgetcheck_read_forecast`, `budgetcheck_read_project_summary`, `budgetcheck_read_project_operations`, `budgetcheck_create_monthly_target`, `budgetcheck_create_transaction`, `budgetcheck_update_transaction`, `budgetcheck_attach_transaction_receipt`, `budgetcheck_list_categories`, `budgetcheck_create_workspace`, `budgetcheck_create_category`, `budgetcheck_list_workspace_members`, `budgetcheck_add_workspace_member`, `budgetcheck_update_workspace_member`, `budgetcheck_remove_workspace_member`, `budgetcheck_add_workspace_group`, `budgetcheck_update_workspace_group`, `budgetcheck_remove_workspace_group`, `budgetcheck_list_recurring_rules`, `budgetcheck_create_recurring_expense`, `budgetcheck_update_recurring_expense`, `budgetcheck_list_internal_debts`, `budgetcheck_read_internal_debt`, `budgetcheck_record_internal_debt`, `budgetcheck_record_internal_settlement`, `budgetcheck_reverse_internal_settlement`, `budgetcheck_cancel_internal_debt`.

### ProjectCheck

- **Native app/version pin:** `projectcheck` `2.0.108` (`Integration/ProjectCheckNativeServices.php`).
- **Persistence:** native ProjectCheck services/storage are the source-level integration target; no ProjectCheck domain table is declared in the MCP module.
- **Extra grants:** none declared by the module's tools.
- **Catalog:** `mcp/lib/Modules/Check/ProjectCheck/ProjectCheckToolCatalog.php`.
- **Tests:** `mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php`, `mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckReaderTest.php`, `mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckProjectsTest.php`, and `mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckTimeEntryUpdateTest.php`.

Tools: `projectcheck_search_projects`, `projectcheck_read_project`, `projectcheck_list_own_time_entries`, `projectcheck_create_own_time_entry`, `projectcheck_update_own_time_entry`, `projectcheck_create_project`, `projectcheck_change_project_status`, `projectcheck_search_customers`, `projectcheck_create_customer`, `projectcheck_update_project_budget`, `projectcheck_list_project_time_entries`.

### InventoryCheck

- **Native app/version pin:** `inventorycheck` `1.6.0` (`Integration/InventoryCheckNativeServices.php`).
- **Persistence:** movements, items, locations, balances, and native references target InventoryCheck services. MCP journal entries retain recovery metadata and resource references, not stock ledger rows. Linked writes are coordinated in `Writing/InventoryCheckLinkedIssues.php`.
- **Extra grants:** `inventorycheck_issue_to_project`: `projectcheck:read` plus ProjectCheck enabled; `inventorycheck_issue_to_maintenance`: `maintenancecheck:read` plus MaintenanceCheck enabled.
- **Catalog:** `mcp/lib/Modules/Check/InventoryCheck/InventoryCheckToolCatalog.php`.
- **Tests:** `mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php`.

Tools: `inventorycheck_list_locations`, `inventorycheck_list_items`, `inventorycheck_list_balances`, `inventorycheck_list_movement_history`, `inventorycheck_create_location`, `inventorycheck_update_location`, `inventorycheck_create_item`, `inventorycheck_update_item`, `inventorycheck_adjust_stock`, `inventorycheck_transfer_stock`, `inventorycheck_post_stock_movement`, `inventorycheck_issue_to_project`, `inventorycheck_issue_to_maintenance`.

### ContractCheck

- **Native app/version pin:** `contractcheck` `1.0.4` (`Integration/ContractCheckNativeServices.php`).
- **Persistence:** contract operations target native ContractCheck services/storage. Document association uses native document service calls and Files access checks in `Writing/ContractCheckDocuments.php`; source alone does not prove display in the native UI.
- **Extra grants:** document listing/linking requires `files:read`; review-task preparation/creation requires `tasks:create` plus Tasks enabled. `contractcheck_create_review_task` is a confirmed external Tasks write with stable task identity recovery in `Writing/ContractCheckReviewTaskWriter.php`.
- **Catalog:** `mcp/lib/Modules/Check/ContractCheck/ContractCheckToolCatalog.php`.
- **Tests:** `mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckModuleTest.php`, `mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckUpdatesTest.php`, `mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php`, `mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckReviewTaskTest.php`, and `mcp/tests/Unit/Modules/Check/ContractCheck/CreateReviewTaskDefinitionTest.php`.

Tools: `contractcheck_list_contracts`, `contractcheck_read_contract`, `contractcheck_list_documents`, `contractcheck_create_contract_draft`, `contractcheck_prepare_review_task`, `contractcheck_create_review_task`, `contractcheck_update_contract`, `contractcheck_link_document`.

## Remaining Check modules

`Native app/version pin` is the app ID and exact version declared in each `Integration/*NativeServices.php`; it is the MCP source's expected version, not Minico's installed version. Persistence is app-owned by source intent; no MCP domain table is declared under these module directories.

| Module | Native app/version pin | Extra grants in definitions | Version source | Catalog and unit test |
| --- | --- | --- | --- | --- |
| CustomerCheck | `customercheck` 1.6.193 in the baseline, 1.7.0 also qualified in the candidate | `customercheck_link_projectcheck_customer`: `projectcheck:link_customer`, ProjectCheck enabled | `mcp/lib/Modules/Check/CustomerCheck/Integration/CustomerCheckNativeServices.php` | `mcp/lib/Modules/Check/CustomerCheck/CustomerCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/CustomerCheck/CustomerCheckModuleTest.php` |
| MaintenanceCheck | `maintenancecheck` 1.3.5 | `maintenancecheck_attach_existing_file_photo`: `files:read` | `mcp/lib/Modules/Check/MaintenanceCheck/Integration/MaintenanceCheckNativeServices.php` | `mcp/lib/Modules/Check/MaintenanceCheck/MaintenanceCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckModuleTest.php` |
| WorkTimeCheck | `arbeitszeitcheck` 1.13.1 | `worktimecheck_compare_own_absences_with_duty`: `dutycheck:read`, DutyCheck enabled | `mcp/lib/Modules/Check/WorkTimeCheck/Integration/WorkTimeCheckNativeServices.php` | `mcp/lib/Modules/Check/WorkTimeCheck/WorkTimeCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/WorkTimeCheck/WorkTimeCheckModuleTest.php` |
| TicketCheck | `ticketcheck` 2.7.0 | Customer-support creation: `customercheck:read`, CustomerCheck enabled | `mcp/lib/Modules/Check/TicketCheck/Integration/TicketCheckNativeServices.php` | `mcp/lib/Modules/Check/TicketCheck/TicketCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckModuleTest.php` |
| DefectCheck | `defectcheck` 1.0.2 | Linked-ticket read: `ticketcheck:read`; report submission: `ticketcheck:create`; TicketCheck enabled | `mcp/lib/Modules/Check/DefectCheck/Integration/DefectCheckNativeServices.php` | `mcp/lib/Modules/Check/DefectCheck/DefectCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/DefectCheck/DefectCheckModuleTest.php` |
| ExpenseCheck | `expensecheck` 1.0.3 | `expensecheck_file_own_inbox_receipt`: `files:read` | `mcp/lib/Modules/Check/ExpenseCheck/Integration/ExpenseCheckNativeServices.php` | `mcp/lib/Modules/Check/ExpenseCheck/ExpenseCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/ExpenseCheck/ExpenseCheckModuleTest.php` |
| DutyCheck | `dutycheck` 0.3.16 | None declared | `mcp/lib/Modules/Check/DutyCheck/Integration/DutyCheckNativeServices.php` | `mcp/lib/Modules/Check/DutyCheck/DutyCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/DutyCheck/DutyCheckModuleTest.php` |
| NachweisCheck | `nachweischeck` 0.4.3 | None declared | `mcp/lib/Modules/Check/NachweisCheck/Integration/NachweisCheckNativeServices.php` | `mcp/lib/Modules/Check/NachweisCheck/NachweisCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/NachweisCheck/NachweisCheckModuleTest.php` |
| BookingCheck | `bookingcheck` 0.10.5 | None declared | `mcp/lib/Modules/Check/BookingCheck/Integration/BookingCheckNativeServices.php` | `mcp/lib/Modules/Check/BookingCheck/BookingCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/BookingCheck/BookingCheckModuleTest.php` |
| KanzleiCheck | `kanzleicheck` 0.2.0 | None declared | `mcp/lib/Modules/Check/KanzleiCheck/Integration/KanzleiCheckNativeServices.php` | `mcp/lib/Modules/Check/KanzleiCheck/KanzleiCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/KanzleiCheck/KanzleiCheckModuleTest.php` |
| HealthCheck | `logcheck` 1.4.5 | None declared | `mcp/lib/Modules/Check/HealthCheck/Integration/HealthCheckNativeServices.php` | `mcp/lib/Modules/Check/HealthCheck/HealthCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/HealthCheck/HealthCheckModuleTest.php` |
| SurveyCheck | `surveycheck` 1.0.3 | None declared | `mcp/lib/Modules/Check/SurveyCheck/Integration/SurveyCheckNativeServices.php` | `mcp/lib/Modules/Check/SurveyCheck/SurveyCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/SurveyCheck/SurveyCheckModuleTest.php` |
| AudioCheck | `audiocheck` 1.3.15 | `audiocheck_search_library`, `audiocheck_add_playlist_track`: `files:read` | `mcp/lib/Modules/Check/AudioCheck/Integration/AudioCheckNativeServices.php` | `mcp/lib/Modules/Check/AudioCheck/AudioCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/AudioCheck/AudioCheckModuleTest.php` |
| HomeCheck | `homecheck` 1.1.5 | None declared | `mcp/lib/Modules/Check/HomeCheck/Integration/HomeCheckNativeServices.php` | `mcp/lib/Modules/Check/HomeCheck/HomeCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/HomeCheck/HomeCheckModuleTest.php` |
| TourCheck | `tourcheck` 0.1.7 | None declared | `mcp/lib/Modules/Check/TourCheck/Integration/TourCheckNativeServices.php` | `mcp/lib/Modules/Check/TourCheck/TourCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/TourCheck/TourCheckModuleTest.php` |
| SnackCheck | `snackcheck` 1.2.0 | None declared | `mcp/lib/Modules/Check/SnackCheck/Integration/SnackCheckNativeServices.php` | `mcp/lib/Modules/Check/SnackCheck/SnackCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/SnackCheck/SnackCheckModuleTest.php` |
| CareCheck | `carecheck` 0.4.3 | None declared | `mcp/lib/Modules/Check/CareCheck/Integration/CareCheckNativeServices.php` | `mcp/lib/Modules/Check/CareCheck/CareCheckToolCatalog.php`; `mcp/tests/Unit/Modules/Check/CareCheck/CareCheckModuleTest.php` |

Tools:

- **CustomerCheck:** `customercheck_list_workspaces`, `customercheck_search_companies`, `customercheck_read_company`, `customercheck_list_contacts`, `customercheck_list_deals`, `customercheck_list_activities`, `customercheck_list_agreements`, `customercheck_create_company`, `customercheck_update_company`, `customercheck_create_contact`, `customercheck_update_contact`, `customercheck_create_deal`, `customercheck_change_deal_stage`, `customercheck_create_activity`, `customercheck_complete_activity`, `customercheck_link_projectcheck_customer`.
- **MaintenanceCheck:** `maintenancecheck_list_work_orders`, `maintenancecheck_read_work_order`, `maintenancecheck_list_work_order_checklist`, `maintenancecheck_list_work_order_photos`, `maintenancecheck_create_work_order_draft`, `maintenancecheck_set_checklist_result`, `maintenancecheck_attach_existing_file_photo`.
- **WorkTimeCheck:** `worktimecheck_list_own_time_entries`, `worktimecheck_list_own_absences`, `worktimecheck_compare_own_absences_with_duty`, `worktimecheck_request_own_manual_entry`, `worktimecheck_request_own_absence`, `worktimecheck_request_own_time_entry_correction`.
- **TicketCheck:** `ticketcheck_list_tickets`, `ticketcheck_list_ticket_activity`, `ticketcheck_add_internal_note`, `ticketcheck_assign_ticket`, `ticketcheck_create_ticket`, `ticketcheck_create_customer_support_ticket`.
- **DefectCheck:** `defectcheck_list_published_forms`, `defectcheck_read_published_form`, `defectcheck_read_linked_ticket`, `defectcheck_submit_report`.
- **ExpenseCheck:** `expensecheck_list_own_expenses`, `expensecheck_list_own_receipt_items`, `expensecheck_create_own_expense_draft`, `expensecheck_file_own_inbox_receipt`.
- **DutyCheck:** `dutycheck_list_own_shifts`, `dutycheck_list_draft_targets`, `dutycheck_create_shift_draft`.
- **NachweisCheck:** `nachweischeck_read_project`, `nachweischeck_list_work_packages`, `nachweischeck_list_deadlines`, `nachweischeck_read_dossier_readiness`, `nachweischeck_list_financing_positions`, `nachweischeck_record_own_time`, `nachweischeck_record_receipt`.
- **BookingCheck:** `bookingcheck_list_upcoming_events`, `bookingcheck_create_offering_draft`, `bookingcheck_list_waitlist`, `bookingcheck_decline_waitlist_entry`.
- **KanzleiCheck:** `kanzleicheck_list_document_requests`, `kanzleicheck_prepare_document_request`, `kanzleicheck_create_document_request`.
- **HealthCheck:** `healthcheck_read_alert_status`, `healthcheck_list_alert_fingerprints`, `healthcheck_mute_alert_temporarily`.
- **SurveyCheck:** `surveycheck_read_aggregated_results`, `surveycheck_create_survey_draft`.
- **AudioCheck:** `audiocheck_list_own_playlists`, `audiocheck_create_own_playlist`, `audiocheck_search_library`, `audiocheck_rename_own_playlist`, `audiocheck_add_playlist_track`.
- **HomeCheck:** `homecheck_read_own_layout_summary`, `homecheck_list_own_layout`, `homecheck_reorder_own_layout`.
- **TourCheck:** `tourcheck_read_round_summary`, `tourcheck_prepare_incident`, `tourcheck_create_incident`.
- **SnackCheck:** `snackcheck_list_my_consumptions`, `snackcheck_list_default_site_items`, `snackcheck_record_own_consumption`.
- **CareCheck:** `carecheck_read_coverage_summary`, `carecheck_prepare_operational_task`, `carecheck_create_catalog_task`.

## Test and runtime limits

The shared boundary and write-plan contracts are covered by `mcp/tests/Architecture/CheckBoundaryTest.php`, `mcp/tests/Unit/Modules/Check/CheckLocalWriteTest.php`, and `mcp/tests/Unit/Contract/WritePlanContractTest.php`. The module tests listed above are unit tests, not proof of installed-app compatibility or interface parity. Version values come from source constants and must be compared with deployed app versions when diagnosing absent tools. This inventory used no production data or credentials and changed no permissions or app settings.

## Per-tool source and grant index

The primary and supplemental grants below come from the tool definitions.
The tool source links to the adapters that enforce native resource roles,
handle validation and invoke the owning app. Entries called through a
closure or workflow coordinator use the tool source as the starting point.
Named unit coverage means the exact tool name or tool class appears in the
linked test. The module suite may cover the same operation through its
adapter. For native storage, workflow and endpoint evidence, see the
[compatibility audit](check-native-audit.md).

### CustomerCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`customercheck_list_workspaces`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/ListWorkspaces.php) | `customercheck:read` | `reader.listWorkspaces` | Module suite |
| [`customercheck_search_companies`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/SearchCompanies.php) | `customercheck:read` | `reader.searchCompanies` | [CustomerCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CustomerCheck/CustomerCheckModuleTest.php) |
| [`customercheck_read_company`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/ReadCompany.php) | `customercheck:read` | `reader.readCompany` | [CustomerCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CustomerCheck/CustomerCheckModuleTest.php) |
| [`customercheck_list_contacts`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/ListContacts.php) | `customercheck:read` | `reader.listContacts` | Module suite |
| [`customercheck_list_deals`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/ListDeals.php) | `customercheck:read` | `reader.listDeals` | Module suite |
| [`customercheck_list_activities`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/ListActivities.php) | `customercheck:read` | `reader.listActivities` | Module suite |
| [`customercheck_list_agreements`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/ListAgreements.php) | `customercheck:read` | `reader.listAgreements` | Module suite |
| [`customercheck_create_company`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/CreateCompany.php) | `customercheck:create` | See tool source | [CustomerCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CustomerCheck/CustomerCheckModuleTest.php) |
| [`customercheck_update_company`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/UpdateCompany.php) | `customercheck:edit` | See tool source | [CustomerCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CustomerCheck/CustomerCheckModuleTest.php) |
| [`customercheck_create_contact`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/CreateContact.php) | `customercheck:create` | See tool source | [CustomerCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CustomerCheck/CustomerCheckModuleTest.php) |
| [`customercheck_update_contact`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/UpdateContact.php) | `customercheck:edit` | See tool source | Module suite |
| [`customercheck_create_deal`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/CreateDeal.php) | `customercheck:create` | See tool source | Module suite |
| [`customercheck_change_deal_stage`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/ChangeDealStage.php) | `customercheck:edit` | See tool source | Module suite |
| [`customercheck_create_activity`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/CreateActivity.php) | `customercheck:create` | See tool source | [CustomerCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CustomerCheck/CustomerCheckModuleTest.php) |
| [`customercheck_complete_activity`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/CompleteActivity.php) | `customercheck:edit` | See tool source | Module suite |
| [`customercheck_link_projectcheck_customer`](../../../mcp/lib/Modules/Check/CustomerCheck/Tools/LinkProjectCheckCustomer.php) | `customercheck:edit`<br>`projectcheck:link_customer`<br>Requires `projectcheck` | See tool source | [CustomerCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CustomerCheck/CustomerCheckModuleTest.php) |

### ProjectCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`projectcheck_search_projects`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/SearchProjects.php) | `projectcheck:read` | `reader.searchProjects` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_read_project`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/ReadProject.php) | `projectcheck:read` | `reader.readProject` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_list_own_time_entries`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/ListOwnTimeEntries.php) | `projectcheck:read` | `reader.listOwnTimeEntries` | Module suite |
| [`projectcheck_create_own_time_entry`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/CreateOwnTimeEntry.php) | `projectcheck:create` | `entries.snapshot`<br>`entries.apply`<br>`entries.authorize` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_update_own_time_entry`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/UpdateOwnTimeEntry.php) | `projectcheck:edit` | `entries.updateSnapshot`<br>`entries.applyUpdate`<br>`entries.authorize` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_create_project`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/CreateProject.php) | `projectcheck:create` | `projects.createSnapshot`<br>`projects.create`<br>`projects.createAuthorize` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_change_project_status`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/ChangeProjectStatus.php) | `projectcheck:edit` | `projects.statusSnapshot`<br>`projects.changeStatus`<br>`projects.statusAuthorize` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_search_customers`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/SearchCustomers.php) | `projectcheck:read` | `reader.searchCustomers` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_create_customer`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/CreateCustomer.php) | `projectcheck:create` | `customers.snapshot`<br>`customers.create`<br>`customers.authorize` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_update_project_budget`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/UpdateProjectBudget.php) | `projectcheck:edit` | `projects.budgetSnapshot`<br>`projects.updateBudget`<br>`projects.budgetAuthorize` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |
| [`projectcheck_list_project_time_entries`](../../../mcp/lib/Modules/Check/ProjectCheck/Tools/ListProjectTimeEntries.php) | `projectcheck:read` | `reader.listProjectTimeEntries` | [ProjectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ProjectCheck/ProjectCheckModuleTest.php) |

### ContractCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`contractcheck_list_contracts`](../../../mcp/lib/Modules/Check/ContractCheck/Tools/ListContracts.php) | `contractcheck:read` | `reader.list` | [ContractCheckCatalogTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php) |
| [`contractcheck_read_contract`](../../../mcp/lib/Modules/Check/ContractCheck/Tools/ReadContract.php) | `contractcheck:read` | `reader.read` | [ContractCheckCatalogTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php) |
| [`contractcheck_list_documents`](../../../mcp/lib/Modules/Check/ContractCheck/Tools/ListContractDocuments.php) | `contractcheck:read`<br>`files:read` | `reader.list` | [ContractCheckCatalogTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php) |
| [`contractcheck_create_contract_draft`](../../../mcp/lib/Modules/Check/ContractCheck/Tools/CreateContractDraft.php) | `contractcheck:create` | `drafts.snapshot`<br>`drafts.apply`<br>`drafts.authorize` | [ContractCheckCatalogTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php)<br>[ContractCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckModuleTest.php) |
| [`contractcheck_prepare_review_task`](../../../mcp/lib/Modules/Check/ContractCheck/Tools/PrepareContractReviewTask.php) | `contractcheck:read`<br>`tasks:create`<br>Requires `tasks` | `reader.prepareReviewTask` | [ContractCheckCatalogTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php) |
| [`contractcheck_create_review_task`](../../../mcp/lib/Modules/Check/ContractCheck/Tools/CreateReviewTask.php) | `contractcheck:create`<br>`tasks:create`<br>Requires `tasks` | `writer.execute` | [ContractCheckCatalogTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php)<br>[ContractCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckModuleTest.php) |
| [`contractcheck_update_contract`](../../../mcp/lib/Modules/Check/ContractCheck/Tools/UpdateContract.php) | `contractcheck:edit` | `updates.snapshot`<br>`updates.apply`<br>`updates.authorize` | [ContractCheckCatalogTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php)<br>[ContractCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckModuleTest.php) |
| [`contractcheck_link_document`](../../../mcp/lib/Modules/Check/ContractCheck/Tools/LinkContractDocument.php) | `contractcheck:edit`<br>`files:read` | `documents.snapshot`<br>`documents.apply`<br>`documents.authorize` | [ContractCheckCatalogTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckCatalogTest.php)<br>[ContractCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ContractCheck/ContractCheckModuleTest.php) |

### InventoryCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`inventorycheck_list_locations`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/ListLocations.php) | `inventorycheck:read` | `reader.listLocations` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_list_items`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/ListItems.php) | `inventorycheck:read` | `reader.listItems` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_list_balances`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/ListBalances.php) | `inventorycheck:read` | `reader.listBalances` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_list_movement_history`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/ListMovementHistory.php) | `inventorycheck:read` | `destinations.project`<br>`reader.listMovementHistory` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_create_location`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/CreateLocation.php) | `inventorycheck:create` | See tool source | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_update_location`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/UpdateLocation.php) | `inventorycheck:edit` | See tool source | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_create_item`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/CreateItem.php) | `inventorycheck:create` | See tool source | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_update_item`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/UpdateItem.php) | `inventorycheck:edit` | See tool source | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_adjust_stock`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/AdjustStock.php) | `inventorycheck:edit` | `adjustments.snapshot`<br>`adjustments.apply`<br>`adjustments.authorize`<br>`native.movements` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_transfer_stock`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/TransferStock.php) | `inventorycheck:edit` | `transfers.snapshot`<br>`transfers.apply`<br>`transfers.authorize`<br>`native.movements` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_post_stock_movement`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/PostStockMovement.php) | `inventorycheck:edit` | `movements.snapshot`<br>`movements.apply`<br>`movements.authorize`<br>`native.movements` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_issue_to_project`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/IssueToProject.php) | `inventorycheck:edit`<br>`projectcheck:read`<br>Requires `projectcheck` | `issues.snapshot`<br>`issues.apply`<br>`issues.authorize`<br>`native.movements` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |
| [`inventorycheck_issue_to_maintenance`](../../../mcp/lib/Modules/Check/InventoryCheck/Tools/IssueToMaintenance.php) | `inventorycheck:edit`<br>`maintenancecheck:read`<br>Requires `maintenancecheck` | `issues.snapshot`<br>`issues.apply`<br>`issues.authorize`<br>`native.movements` | [InventoryCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/InventoryCheck/InventoryCheckModuleTest.php) |

### BudgetCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`budgetcheck_list_workspaces`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ListWorkspaces.php) | `budgetcheck:read` | `reader.listWorkspaces` | Module suite |
| [`budgetcheck_list_transactions`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ListTransactions.php) | `budgetcheck:read` | `reader.listTransactions`<br>`receipts.readVisible` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_read_monthly_summary`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ReadMonthlySummary.php) | `budgetcheck:read` | `reader.readMonthlySummary` | Module suite |
| [`budgetcheck_read_forecast`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ReadForecast.php) | `budgetcheck:read` | `reader.readForecast` | Module suite |
| [`budgetcheck_read_project_summary`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ReadProjectSummary.php) | `budgetcheck:read` | `reader.readProjectSummary` | Module suite |
| [`budgetcheck_read_project_operations`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ReadProjectOperations.php) | `budgetcheck:read`<br>`projectcheck:read`<br>Requires `projectcheck` | `reader.readProjectSummary` | Module suite |
| [`budgetcheck_create_monthly_target`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/CreateMonthlyTarget.php) | `budgetcheck:create` | `targets.snapshot`<br>`targets.apply`<br>`targets.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_create_transaction`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/CreateTransaction.php) | `budgetcheck:create` | `transactions.snapshot`<br>`transactions.apply`<br>`transactions.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_update_transaction`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/UpdateTransaction.php) | `budgetcheck:edit` | `transactions.snapshotUpdate`<br>`transactions.applyUpdate`<br>`transactions.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_attach_transaction_receipt`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/AttachTransactionReceipt.php) | `budgetcheck:edit`<br>`files:read` | `receipts.snapshot`<br>`receipts.apply`<br>`receipts.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_list_categories`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ListCategories.php) | `budgetcheck:read` | `reader.listCategories` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_create_workspace`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/CreateWorkspace.php) | `budgetcheck:create` | `onboarding.workspaceSnapshot`<br>`onboarding.createWorkspace`<br>`onboarding.authorizeWorkspace`<br>`onboarding.workspaceReferences` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_create_category`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/CreateCategory.php) | `budgetcheck:create` | `onboarding.categorySnapshot`<br>`onboarding.createCategory`<br>`onboarding.authorizeCategory`<br>`onboarding.categoryReferences` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_list_workspace_members`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ListWorkspaceMembers.php) | `budgetcheck:read` | `members.list` | Module suite |
| [`budgetcheck_add_workspace_member`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/AddWorkspaceMember.php) | `budgetcheck:create` | `members.addSnapshot`<br>`members.add`<br>`members.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_update_workspace_member`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/UpdateWorkspaceMember.php) | `budgetcheck:edit` | `members.updateSnapshot`<br>`members.update`<br>`members.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_remove_workspace_member`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/RemoveWorkspaceMember.php) | `budgetcheck:delete` | `members.removeSnapshot`<br>`members.remove`<br>`members.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_add_workspace_group`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/AddWorkspaceGroup.php) | `budgetcheck:create` | `members.addGroupSnapshot`<br>`members.addGroup`<br>`members.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_update_workspace_group`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/UpdateWorkspaceGroup.php) | `budgetcheck:edit` | `members.updateGroupSnapshot`<br>`members.updateGroup`<br>`members.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_remove_workspace_group`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/RemoveWorkspaceGroup.php) | `budgetcheck:delete` | `members.removeGroupSnapshot`<br>`members.removeGroup`<br>`members.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_list_recurring_rules`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ListRecurringRules.php) | `budgetcheck:read` | `reader.listRecurringRules` | Module suite |
| [`budgetcheck_create_recurring_expense`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/CreateRecurringExpense.php) | `budgetcheck:create` | `rules.createSnapshot`<br>`rules.create`<br>`rules.authorizeCreate` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_update_recurring_expense`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/UpdateRecurringExpense.php) | `budgetcheck:edit` | `rules.updateSnapshot`<br>`rules.update`<br>`rules.authorizeUpdate` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_list_internal_debts`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ListInternalDebts.php) | `budgetcheck:read` | `debts.list` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_read_internal_debt`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ReadInternalDebt.php) | `budgetcheck:read` | `debts.read` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_record_internal_debt`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/RecordInternalDebt.php) | `budgetcheck:create` | `debts.createSnapshot`<br>`debts.create`<br>`debts.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_record_internal_settlement`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/RecordInternalSettlement.php) | `budgetcheck:edit` | `debts.settlementSnapshot`<br>`debts.settle`<br>`debts.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_reverse_internal_settlement`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/ReverseInternalSettlement.php) | `budgetcheck:edit` | `debts.reversalSnapshot`<br>`debts.reverse`<br>`debts.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |
| [`budgetcheck_cancel_internal_debt`](../../../mcp/lib/Modules/Check/BudgetCheck/Tools/CancelInternalDebt.php) | `budgetcheck:edit` | `debts.cancellationSnapshot`<br>`debts.cancel`<br>`debts.authorize` | [BudgetCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BudgetCheck/BudgetCheckModuleTest.php) |

### MaintenanceCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`maintenancecheck_list_work_orders`](../../../mcp/lib/Modules/Check/MaintenanceCheck/Tools/ListWorkOrders.php) | `maintenancecheck:read` | `reader.listWorkOrders` | [MaintenanceCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckModuleTest.php) |
| [`maintenancecheck_read_work_order`](../../../mcp/lib/Modules/Check/MaintenanceCheck/Tools/ReadWorkOrder.php) | `maintenancecheck:read` | `reader.readWorkOrder` | [MaintenanceCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckModuleTest.php) |
| [`maintenancecheck_list_work_order_checklist`](../../../mcp/lib/Modules/Check/MaintenanceCheck/Tools/ReadWorkOrderChecklist.php) | `maintenancecheck:read` | `reader.readChecklist` | [MaintenanceCheckDraftTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckDraftTest.php)<br>[MaintenanceCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckModuleTest.php) |
| [`maintenancecheck_list_work_order_photos`](../../../mcp/lib/Modules/Check/MaintenanceCheck/Tools/ListWorkOrderPhotos.php) | `maintenancecheck:read` | `reader.listPhotos` | [MaintenanceCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckModuleTest.php) |
| [`maintenancecheck_create_work_order_draft`](../../../mcp/lib/Modules/Check/MaintenanceCheck/Tools/CreateWorkOrderDraft.php) | `maintenancecheck:create` | `drafts.snapshot`<br>`drafts.apply`<br>`drafts.authorize` | [MaintenanceCheckDraftTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckDraftTest.php)<br>[MaintenanceCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckModuleTest.php) |
| [`maintenancecheck_set_checklist_result`](../../../mcp/lib/Modules/Check/MaintenanceCheck/Tools/SetChecklistResult.php) | `maintenancecheck:edit` | `checklist.snapshot`<br>`checklist.apply`<br>`checklist.authorize` | [MaintenanceCheckDraftTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckDraftTest.php)<br>[MaintenanceCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckModuleTest.php) |
| [`maintenancecheck_attach_existing_file_photo`](../../../mcp/lib/Modules/Check/MaintenanceCheck/Tools/AttachExistingFilePhoto.php) | `maintenancecheck:edit`<br>`files:read` | `attachment.execute` | [MaintenanceCheckDraftTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckDraftTest.php)<br>[MaintenanceCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/MaintenanceCheck/MaintenanceCheckModuleTest.php) |

### WorkTimeCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`worktimecheck_list_own_time_entries`](../../../mcp/lib/Modules/Check/WorkTimeCheck/Tools/ListOwnTimeEntries.php) | `worktimecheck:read` | `reader.listOwnTimeEntries` | [WorkTimeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/WorkTimeCheck/WorkTimeCheckModuleTest.php) |
| [`worktimecheck_list_own_absences`](../../../mcp/lib/Modules/Check/WorkTimeCheck/Tools/ListOwnAbsences.php) | `worktimecheck:read` | `reader.listOwnAbsences` | [WorkTimeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/WorkTimeCheck/WorkTimeCheckModuleTest.php) |
| [`worktimecheck_compare_own_absences_with_duty`](../../../mcp/lib/Modules/Check/WorkTimeCheck/Tools/CompareOwnDutyAbsences.php) | `worktimecheck:read`<br>`dutycheck:read`<br>Requires `dutycheck` | `reader.compare` | [WorkTimeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/WorkTimeCheck/WorkTimeCheckModuleTest.php) |
| [`worktimecheck_request_own_manual_entry`](../../../mcp/lib/Modules/Check/WorkTimeCheck/Tools/RequestOwnManualEntry.php) | `worktimecheck:create` | `entries.withWriteLocks`<br>`entries.snapshot`<br>`entries.apply`<br>`entries.authorize` | [WorkTimeCheckManualEntryTest](../../../mcp/tests/Unit/Modules/Check/WorkTimeCheck/WorkTimeCheckManualEntryTest.php)<br>[WorkTimeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/WorkTimeCheck/WorkTimeCheckModuleTest.php) |
| [`worktimecheck_request_own_absence`](../../../mcp/lib/Modules/Check/WorkTimeCheck/Tools/RequestOwnAbsence.php) | `worktimecheck:create` | `requests.execute` | [WorkTimeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/WorkTimeCheck/WorkTimeCheckModuleTest.php) |
| [`worktimecheck_request_own_time_entry_correction`](../../../mcp/lib/Modules/Check/WorkTimeCheck/Tools/RequestOwnTimeEntryCorrection.php) | `worktimecheck:edit` | `corrections.execute` | [WorkTimeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/WorkTimeCheck/WorkTimeCheckModuleTest.php) |

### TicketCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`ticketcheck_list_tickets`](../../../mcp/lib/Modules/Check/TicketCheck/Tools/ListTickets.php) | `ticketcheck:read` | `reader.listTickets` | [TicketCheckInternalNoteTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckInternalNoteTest.php)<br>[TicketCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckModuleTest.php) |
| [`ticketcheck_list_ticket_activity`](../../../mcp/lib/Modules/Check/TicketCheck/Tools/ListTicketActivity.php) | `ticketcheck:read` | `reader.listTicketActivity` | [TicketCheckInternalNoteTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckInternalNoteTest.php)<br>[TicketCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckModuleTest.php) |
| [`ticketcheck_add_internal_note`](../../../mcp/lib/Modules/Check/TicketCheck/Tools/AddInternalNote.php) | `ticketcheck:create` | `notes.snapshot`<br>`notes.apply`<br>`notes.authorize` | [TicketCheckInternalNoteTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckInternalNoteTest.php)<br>[TicketCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckModuleTest.php) |
| [`ticketcheck_assign_ticket`](../../../mcp/lib/Modules/Check/TicketCheck/Tools/AssignTicket.php) | `ticketcheck:edit` | `assignments.execute` | [TicketCheckInternalNoteTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckInternalNoteTest.php)<br>[TicketCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckModuleTest.php) |
| [`ticketcheck_create_ticket`](../../../mcp/lib/Modules/Check/TicketCheck/Tools/CreateTicket.php) | `ticketcheck:create` | `creation.snapshot`<br>`creation.apply`<br>`creation.authorize` | [TicketCheckInternalNoteTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckInternalNoteTest.php)<br>[TicketCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckModuleTest.php) |
| [`ticketcheck_create_customer_support_ticket`](../../../mcp/lib/Modules/Check/TicketCheck/Tools/CreateCustomerSupportTicket.php) | `ticketcheck:create`<br>`customercheck:read`<br>Requires `customercheck` | `tickets.snapshot`<br>`tickets.apply`<br>`tickets.authorize` | [TicketCheckInternalNoteTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckInternalNoteTest.php)<br>[TicketCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TicketCheck/TicketCheckModuleTest.php) |

### DefectCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`defectcheck_list_published_forms`](../../../mcp/lib/Modules/Check/DefectCheck/Tools/ListPublishedForms.php) | `defectcheck:read` | `reader.listForms` | [DefectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/DefectCheck/DefectCheckModuleTest.php) |
| [`defectcheck_read_published_form`](../../../mcp/lib/Modules/Check/DefectCheck/Tools/ReadPublishedForm.php) | `defectcheck:read` | `reader.readForm` | [DefectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/DefectCheck/DefectCheckModuleTest.php) |
| [`defectcheck_read_linked_ticket`](../../../mcp/lib/Modules/Check/DefectCheck/Tools/ReadLinkedTicket.php) | `defectcheck:read`<br>`ticketcheck:read`<br>Requires `ticketcheck` | `reader.linkedTicket` | [DefectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/DefectCheck/DefectCheckModuleTest.php) |
| [`defectcheck_submit_report`](../../../mcp/lib/Modules/Check/DefectCheck/Tools/SubmitReport.php) | `defectcheck:create`<br>`ticketcheck:create`<br>Requires `ticketcheck` | `reports.execute` | [DefectCheckContractTest](../../../mcp/tests/Unit/Modules/Check/DefectCheck/DefectCheckContractTest.php)<br>[DefectCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/DefectCheck/DefectCheckModuleTest.php) |

### ExpenseCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`expensecheck_list_own_expenses`](../../../mcp/lib/Modules/Check/ExpenseCheck/Tools/ListOwnExpenses.php) | `expensecheck:read` | `reader.listOwnExpenses` | [ExpenseCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ExpenseCheck/ExpenseCheckModuleTest.php) |
| [`expensecheck_list_own_receipt_items`](../../../mcp/lib/Modules/Check/ExpenseCheck/Tools/ListOwnReceiptItems.php) | `expensecheck:read` | `reader.listOwnReceiptItems` | [ExpenseCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ExpenseCheck/ExpenseCheckModuleTest.php) |
| [`expensecheck_create_own_expense_draft`](../../../mcp/lib/Modules/Check/ExpenseCheck/Tools/CreateOwnExpenseDraft.php) | `expensecheck:create` | `drafts.snapshot`<br>`drafts.apply`<br>`drafts.authorize` | [ExpenseCheckDraftTest](../../../mcp/tests/Unit/Modules/Check/ExpenseCheck/ExpenseCheckDraftTest.php)<br>[ExpenseCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ExpenseCheck/ExpenseCheckModuleTest.php) |
| [`expensecheck_file_own_inbox_receipt`](../../../mcp/lib/Modules/Check/ExpenseCheck/Tools/FileOwnInboxReceipt.php) | `expensecheck:edit`<br>`files:read` | `filing.execute` | [ExpenseCheckDraftTest](../../../mcp/tests/Unit/Modules/Check/ExpenseCheck/ExpenseCheckDraftTest.php)<br>[ExpenseCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/ExpenseCheck/ExpenseCheckModuleTest.php) |

### DutyCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`dutycheck_list_own_shifts`](../../../mcp/lib/Modules/Check/DutyCheck/Tools/ListOwnShifts.php) | `dutycheck:read` | `reader.listOwnShifts` | [DutyCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/DutyCheck/DutyCheckModuleTest.php) |
| [`dutycheck_list_draft_targets`](../../../mcp/lib/Modules/Check/DutyCheck/Tools/ListDraftTargets.php) | `dutycheck:read` | `reader.listDraftTargets` | [DutyCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/DutyCheck/DutyCheckModuleTest.php) |
| [`dutycheck_create_shift_draft`](../../../mcp/lib/Modules/Check/DutyCheck/Tools/CreateShiftDraft.php) | `dutycheck:create` | `drafts.snapshot`<br>`drafts.apply`<br>`drafts.authorize` | [DutyCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/DutyCheck/DutyCheckModuleTest.php) |

### NachweisCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`nachweischeck_read_project`](../../../mcp/lib/Modules/Check/NachweisCheck/Tools/ReadProject.php) | `nachweischeck:read` | `reader.readProject` | [NachweisCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/NachweisCheck/NachweisCheckModuleTest.php) |
| [`nachweischeck_list_work_packages`](../../../mcp/lib/Modules/Check/NachweisCheck/Tools/ListWorkPackages.php) | `nachweischeck:read` | `reader.listWorkPackages` | [NachweisCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/NachweisCheck/NachweisCheckModuleTest.php) |
| [`nachweischeck_list_deadlines`](../../../mcp/lib/Modules/Check/NachweisCheck/Tools/ListDeadlines.php) | `nachweischeck:read` | `reader.listDeadlines` | [NachweisCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/NachweisCheck/NachweisCheckModuleTest.php) |
| [`nachweischeck_read_dossier_readiness`](../../../mcp/lib/Modules/Check/NachweisCheck/Tools/ReadDossierReadiness.php) | `nachweischeck:read` | `reader.readReadiness` | [NachweisCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/NachweisCheck/NachweisCheckModuleTest.php) |
| [`nachweischeck_list_financing_positions`](../../../mcp/lib/Modules/Check/NachweisCheck/Tools/ListFinancingPositions.php) | `nachweischeck:read` | `reader.listFinancingPositions` | [NachweisCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/NachweisCheck/NachweisCheckModuleTest.php) |
| [`nachweischeck_record_own_time`](../../../mcp/lib/Modules/Check/NachweisCheck/Tools/RecordOwnTime.php) | `nachweischeck:create` | `entries.snapshot`<br>`entries.apply`<br>`entries.authorize` | [NachweisCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/NachweisCheck/NachweisCheckModuleTest.php) |
| [`nachweischeck_record_receipt`](../../../mcp/lib/Modules/Check/NachweisCheck/Tools/RecordReceipt.php) | `nachweischeck:create` | `receipts.snapshot`<br>`receipts.apply`<br>`receipts.authorize` | [NachweisCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/NachweisCheck/NachweisCheckModuleTest.php) |

### BookingCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`bookingcheck_list_upcoming_events`](../../../mcp/lib/Modules/Check/BookingCheck/Tools/ListUpcomingEvents.php) | `bookingcheck:read` | `reader.listUpcomingEvents` | [BookingCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BookingCheck/BookingCheckModuleTest.php) |
| [`bookingcheck_create_offering_draft`](../../../mcp/lib/Modules/Check/BookingCheck/Tools/CreateOfferingDraft.php) | `bookingcheck:create` | `drafts.snapshot`<br>`drafts.apply`<br>`drafts.authorize` | [BookingCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BookingCheck/BookingCheckModuleTest.php) |
| [`bookingcheck_list_waitlist`](../../../mcp/lib/Modules/Check/BookingCheck/Tools/ListWaitlist.php) | `bookingcheck:read` | `reader.read` | [BookingCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BookingCheck/BookingCheckModuleTest.php) |
| [`bookingcheck_decline_waitlist_entry`](../../../mcp/lib/Modules/Check/BookingCheck/Tools/DeclineWaitlistEntry.php) | `bookingcheck:delete` | `removal.snapshot`<br>`removal.apply`<br>`removal.authorize` | [BookingCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/BookingCheck/BookingCheckModuleTest.php) |

### KanzleiCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`kanzleicheck_list_document_requests`](../../../mcp/lib/Modules/Check/KanzleiCheck/Tools/ListDocumentRequests.php) | `kanzleicheck:read` | `reader.listRequests` | [KanzleiCheckDocumentRequestWriteTest](../../../mcp/tests/Unit/Modules/Check/KanzleiCheck/KanzleiCheckDocumentRequestWriteTest.php) |
| [`kanzleicheck_prepare_document_request`](../../../mcp/lib/Modules/Check/KanzleiCheck/Tools/PrepareDocumentRequest.php) | `kanzleicheck:read` | `reader.prepareRequest` | [KanzleiCheckDocumentRequestWriteTest](../../../mcp/tests/Unit/Modules/Check/KanzleiCheck/KanzleiCheckDocumentRequestWriteTest.php) |
| [`kanzleicheck_create_document_request`](../../../mcp/lib/Modules/Check/KanzleiCheck/Tools/CreateDocumentRequest.php) | `kanzleicheck:create` | `requests.snapshot`<br>`requests.apply`<br>`requests.authorize` | [KanzleiCheckDocumentRequestWriteTest](../../../mcp/tests/Unit/Modules/Check/KanzleiCheck/KanzleiCheckDocumentRequestWriteTest.php) |

### HealthCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`healthcheck_read_alert_status`](../../../mcp/lib/Modules/Check/HealthCheck/Tools/ReadAlertStatus.php) | `healthcheck:read` | `reader.readAlertStatus` | [HealthCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/HealthCheck/HealthCheckModuleTest.php) |
| [`healthcheck_list_alert_fingerprints`](../../../mcp/lib/Modules/Check/HealthCheck/Tools/ListAlertFingerprints.php) | `healthcheck:read` | `reader.listFingerprints` | [HealthCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/HealthCheck/HealthCheckModuleTest.php) |
| [`healthcheck_mute_alert_temporarily`](../../../mcp/lib/Modules/Check/HealthCheck/Tools/MuteAlertTemporarily.php) | `healthcheck:edit` | `mutes.snapshot`<br>`mutes.apply`<br>`mutes.authorize` | [HealthCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/HealthCheck/HealthCheckModuleTest.php) |

### SurveyCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`surveycheck_read_aggregated_results`](../../../mcp/lib/Modules/Check/SurveyCheck/Tools/ReadAggregatedResults.php) | `surveycheck:read` | `reader.readAggregatedResults` | [SurveyCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/SurveyCheck/SurveyCheckModuleTest.php) |
| [`surveycheck_create_survey_draft`](../../../mcp/lib/Modules/Check/SurveyCheck/Tools/CreateSurveyDraft.php) | `surveycheck:create` | `drafts.snapshot`<br>`drafts.apply`<br>`drafts.authorize` | [SurveyCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/SurveyCheck/SurveyCheckModuleTest.php) |

### AudioCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`audiocheck_list_own_playlists`](../../../mcp/lib/Modules/Check/AudioCheck/Tools/ListOwnPlaylists.php) | `audiocheck:read` | `playlists.listOwn` | [AudioCheckPlaylistTest](../../../mcp/tests/Unit/Modules/Check/AudioCheck/AudioCheckPlaylistTest.php) |
| [`audiocheck_create_own_playlist`](../../../mcp/lib/Modules/Check/AudioCheck/Tools/CreateOwnPlaylist.php) | `audiocheck:create` | `playlists.snapshot`<br>`playlists.apply`<br>`playlists.authorize` | [AudioCheckPlaylistTest](../../../mcp/tests/Unit/Modules/Check/AudioCheck/AudioCheckPlaylistTest.php) |
| [`audiocheck_search_library`](../../../mcp/lib/Modules/Check/AudioCheck/Tools/SearchLibrary.php) | `audiocheck:read`<br>`files:read` | `reader.search` | [AudioCheckPlaylistTest](../../../mcp/tests/Unit/Modules/Check/AudioCheck/AudioCheckPlaylistTest.php) |
| [`audiocheck_rename_own_playlist`](../../../mcp/lib/Modules/Check/AudioCheck/Tools/RenameOwnPlaylist.php) | `audiocheck:edit` | `changes.renameSnapshot`<br>`changes.rename`<br>`changes.authorize` | [AudioCheckPlaylistTest](../../../mcp/tests/Unit/Modules/Check/AudioCheck/AudioCheckPlaylistTest.php) |
| [`audiocheck_add_playlist_track`](../../../mcp/lib/Modules/Check/AudioCheck/Tools/AddPlaylistTrack.php) | `audiocheck:edit`<br>`files:read` | `changes.trackSnapshot`<br>`changes.addTrack`<br>`changes.authorize` | [AudioCheckPlaylistTest](../../../mcp/tests/Unit/Modules/Check/AudioCheck/AudioCheckPlaylistTest.php) |

### HomeCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`homecheck_read_own_layout_summary`](../../../mcp/lib/Modules/Check/HomeCheck/Tools/ReadOwnLayoutSummary.php) | `homecheck:read` | `reader.readOwnLayoutSummary` | [HomeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/HomeCheck/HomeCheckModuleTest.php) |
| [`homecheck_list_own_layout`](../../../mcp/lib/Modules/Check/HomeCheck/Tools/ListOwnLayout.php) | `homecheck:read` | `stored.listOwn` | [HomeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/HomeCheck/HomeCheckModuleTest.php) |
| [`homecheck_reorder_own_layout`](../../../mcp/lib/Modules/Check/HomeCheck/Tools/ReorderOwnLayout.php) | `homecheck:edit` | `layout.snapshot`<br>`layout.apply`<br>`layout.authorize` | [HomeCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/HomeCheck/HomeCheckModuleTest.php) |

### TourCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`tourcheck_read_round_summary`](../../../mcp/lib/Modules/Check/TourCheck/Tools/ReadRoundSummary.php) | `tourcheck:read` | `reader.readRoundSummary` | [TourCheckIncidentWriteTest](../../../mcp/tests/Unit/Modules/Check/TourCheck/TourCheckIncidentWriteTest.php)<br>[TourCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TourCheck/TourCheckModuleTest.php) |
| [`tourcheck_prepare_incident`](../../../mcp/lib/Modules/Check/TourCheck/Tools/PrepareIncident.php) | `tourcheck:read` | `reader.prepareIncident` | [TourCheckIncidentWriteTest](../../../mcp/tests/Unit/Modules/Check/TourCheck/TourCheckIncidentWriteTest.php)<br>[TourCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TourCheck/TourCheckModuleTest.php) |
| [`tourcheck_create_incident`](../../../mcp/lib/Modules/Check/TourCheck/Tools/CreateIncident.php) | `tourcheck:create` | `submission.execute` | [TourCheckIncidentWriteTest](../../../mcp/tests/Unit/Modules/Check/TourCheck/TourCheckIncidentWriteTest.php)<br>[TourCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/TourCheck/TourCheckModuleTest.php) |

### SnackCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`snackcheck_list_my_consumptions`](../../../mcp/lib/Modules/Check/SnackCheck/Tools/ListMyConsumptions.php) | `snackcheck:read` | `reader.listMyConsumptions` | [SnackCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/SnackCheck/SnackCheckModuleTest.php) |
| [`snackcheck_list_default_site_items`](../../../mcp/lib/Modules/Check/SnackCheck/Tools/ListDefaultSiteItems.php) | `snackcheck:read` | `reader.listDefaultSiteItems` | [SnackCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/SnackCheck/SnackCheckModuleTest.php) |
| [`snackcheck_record_own_consumption`](../../../mcp/lib/Modules/Check/SnackCheck/Tools/RecordOwnConsumption.php) | `snackcheck:create` | `consumption.snapshot`<br>`consumption.apply`<br>`consumption.authorize` | [SnackCheckConsumptionTest](../../../mcp/tests/Unit/Modules/Check/SnackCheck/SnackCheckConsumptionTest.php)<br>[SnackCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/SnackCheck/SnackCheckModuleTest.php) |

### CareCheck

| Tool | Declared permission | Adapter entry points | Named unit coverage |
| --- | --- | --- | --- |
| [`carecheck_read_coverage_summary`](../../../mcp/lib/Modules/Check/CareCheck/Tools/ReadCoverageSummary.php) | `carecheck:read` | `reader.readCoverageSummary` | [CareCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CareCheck/CareCheckModuleTest.php) |
| [`carecheck_prepare_operational_task`](../../../mcp/lib/Modules/Check/CareCheck/Tools/PrepareOperationalTask.php) | `carecheck:read` | `reader.prepareTask` | [CareCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CareCheck/CareCheckModuleTest.php) |
| [`carecheck_create_catalog_task`](../../../mcp/lib/Modules/Check/CareCheck/Tools/CreateCatalogTask.php) | `carecheck:create` | `locks.run`<br>`tasks.snapshot`<br>`tasks.apply`<br>`tasks.authorize` | [CareCheckModuleTest](../../../mcp/tests/Unit/Modules/Check/CareCheck/CareCheckModuleTest.php) |
