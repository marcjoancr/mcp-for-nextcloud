<!-- SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech> -->
<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# Tools

The module catalogs include `mcp_status`, `mcp_guide` and native-dependent
workflows. The visible subset depends on installed apps, qualified native APIs,
current account permissions and connection selection. Use `tools/list` and the
tool guide for the admitted catalog; a fixed installation-wide count does not
represent every account's available tools.

Each tool only appears in `tools/list` and can only be called when it is assigned to the user, selected for the connection, and its required apps and operation prerequisites are enabled for that user. Grant and app are checked again on every call. Everything runs as the authenticated user, through their own Nextcloud folder, and the Nextcloud permissions and shares keep applying.

### Tool guide (`mcp_guide`)

`mcp_guide` (title **Tool guide**) describes the tools to the model itself, so it does not have to guess what each one does:

- **no argument** — one line per module with the tool titles, only for the modules available **to that user** (the same grant and app filter as `tools/list`: a disabled module or one without a grant does not appear);
- **with `module`** (`files`, `notes`, `calendar`, `contacts`, `tasks`, `deck`, `talk`, `people`, `logs`, `mail`, `forms`, `customercheck`) — each tool of the module: description, whether it reads or writes, parameters with type, whether required, description, `enum` and limits, and the confirmations it requires;
- **with `tool`** — a single tool, with the module it belongs to.

The guide is written in English; the model relays it in the user’s language.

The text comes from the real definitions (`ToolModule::definitions()`, `inputSchema`, `annotations` and `ToolPresentation`), so changing a tool's schema changes the guide: there is no second copy of the documentation to keep up to date. What the schema does not carry — how to find things, with which paths and IDs, and where writes stop — goes in `ToolGuideNotes::guideNotes()`, a short note per module, written next to the module. The response carries the same content in markdown and in `structuredContent`, and the tool is read-only: it reads definitions, it never runs a tool.

A module or tool the user cannot see is refused with a message that lists what they can use. There is no approval stored on the server: the rule of confirming before writing lives in the `instructions` of `initialize` and applies to every tool that changes something.

Plus:

- **Conversational confirmation before every write (`confirm: true`)**: any tool that changes data only executes when called with `confirm: true`. Without it, the server returns the plan (`requiresConfirmation: true`) and makes no changes. The assistant must present the plan to the user and only repeat the call with `confirm: true` after explicit approval. No approval state or tokens are kept on the server.
- **OCR through Workflow OCR**: when the Workflow OCR app is installed, scanned PDFs gain a text layer that `files_read` reads normally. Without it, a PDF or image with no text comes back with `text_layer: false` and a notice, and the admin page shows the OCR status with a link to install it. Nothing is blocked.
- **Friendly tool titles** in the client ("Search files", "List calendars") and MCP annotations (`readOnlyHint`, `destructiveHint`) so clients can ask before risky actions.
- **Safety confirmations** for resources that belong to someone else: shared folders, team folders, other people's Deck boards and calendars. The server refuses the first call and returns a ready-made message, and the assistant must ask the user before repeating it with `confirm_shared: true`. *(Deck and Calendar since 0.6.6; Files and Notes since 0.7.0)*
- **Optional apps respected**: tools and admin matrix columns of an app that is disabled (for everyone or for a given user) are hidden.
- **Localized UI**: admin matrix, personal page, consent screen and every message a tool shows follow the language of the user's Nextcloud account. All modules are covered (Files, Notes, Calendar, Contacts, Tasks, Deck, Talk, the shared messages, the checkout pages and the calendar selftest). English source and Catalan, German, Brazilian Portuguese and Spanish UI catalogs are included. Selected new UI messages still require human language review, including rendered German administration UI. Operational docs also retain Catalan and European Portuguese drafts with their own pending provenance; tool descriptions stay English, because the model is what reads them.
- **Both MCP eras**: stateless MCP `2026-07-28` (`server/discover`) and the classic `initialize` flow (`2025-06-18` and earlier) on the same endpoint.

- [Files](tools/files.md)
- [Notes](tools/notes.md)
- [Calendar](tools/calendar.md)
- [Contacts](tools/contacts.md)
- [Tasks](tools/tasks.md)
- [Deck](tools/deck.md)
- [Logs](tools/logs.md)
- [Talk](tools/talk.md)
- [People](tools/people.md)
- [Mail](tools/mail.md)
- [Forms](tools/forms.md) — the five legacy tools retain their Forms 5.3 API floor and page bounds. The 65-tool catalog also covers construction, settings, sharing, own submissions, results, files, comments, administration, complete exports and recoverable lifecycle operations. Extended workflows require the exact qualified Forms 5.4.2 companion and independent grants/selection; `forms_capabilities` reports runtime readiness. Reading structure does not grant results, respondent identities, file access or editing.

### CustomerCheck

CustomerCheck 1.6.193 or 1.7.0 provides seven reads for workspaces, companies, contacts,
opportunities, follow-ups and agreements. The original eight writes can create or update
companies and contacts, create opportunities and change their stage, and add or
complete follow-ups. Administrators assign each tool explicitly, users select it
for the connection, and CustomerCheck checks the user's workspace role.

Start by listing workspaces and locating the company. For a write, review the
plan and repeat the same arguments with the returned `plan_state` and
`operation_id` after approval. If the record changed, approve the new plan.
Repeating a successful confirmation returns the existing operation receipt.

The customer link tool connects a CustomerCheck company to an existing
ProjectCheck customer using their IDs. Assign the link tool in CustomerCheck
and the **link existing ProjectCheck customers** operation in ProjectCheck.
Select the tool for the connection. Linking requires ProjectCheck 2.0.108,
write access to the CustomerCheck workspace, and native ProjectCheck app and
customer access.

### Check suite integrations

The Check tools require the native app version listed below, an explicit MCP
tool grant, and selection on the connection. Each app also applies its native
access rules. The MCP hides tools for disabled or missing apps and checks
native access again when a tool is called.

| App and version | Reads | Confirmed writes |
| --- | --- | --- |
| AudioCheck 1.3.15 | List your personal playlists and search audio files within your Files scope. | Create or rename a personal playlist and add an accessible track. |
| BookingCheck 0.10.5 | List upcoming events and availability. Administrators with the waitlist feature can list entries and expiry dates for one target. | Create an unlisted offering draft. Waitlist administrators can decline an entry and may trigger reallocation and the native notification queue.
| BudgetCheck 1.6.1 / local companion 1.6.1.1 | List workspaces, categories, transactions, members, recurring rules and internal debts. Read monthly household totals, forecasts and project workspace summaries. | Create household and project workspaces, add categories, manage members and recurring rules, and record or correct transactions. Link a Nextcloud receipt to a transaction. Workspace managers can record internal debts, settle them, rectify settlements and cancel an unpaid debt. |
| CareCheck 0.4.3 | Read aggregate counts for daily route coverage within the dispatcher’s native scope. Prepare a task catalogue entry for review. | Staff can add an active entry to the shared task catalogue. |
| ContractCheck 1.0.4 | List visible contracts, read computed deadlines, list accessible documents, and prepare a review task. | Create a restricted fixed-term draft, update a visible contract, or link a file with native access to both resources. |
| DefectCheck 1.0.2 | List and read published forms as a native app administrator. Read a linked ticket within TicketCheck helpdesk permissions. | Submit a report without contact fields, locations or attachments. Submission requires the native TicketCheck defect intake facade. |
| DutyCheck 0.3.16 | Read your published or closed shifts for a date range of up to 90 days. Planners can list open draft periods, employees and locations. | Add a shift to an open draft period within your planning scope.
| ExpenseCheck 1.0.3 | Page through your own claims and list your receipt and claim line metadata. | Create your own standard expense claim draft with a title and currency. File your inbox receipt on an exact line of your editable claim. |
| HealthCheck 1.4.5 (logcheck) | Read alert readiness, watcher status and accumulated alert fingerprints with native entitlement and MCP log access. | Mute an exact fingerprint for up to 24 hours with the [native HealthCheck companion](https://github.com/marcjoancr/mcp-for-nextcloud/tree/main/native/logcheck-timed-mutes). |
| HomeCheck 1.1.5 | Read summaries and tiles in your own navigation layout. | Reorder the tiles in your saved layout.
| InventoryCheck 1.6.0 | List visible locations, items, stock balances and movement history. | Office users can create and edit items and locations. Stock tools post receipts, issues, adjustments, transfers and issues against authorized projects or work orders. |
| KanzleiCheck 0.2.0 | List recent document request statuses and deadlines for one organisation. Staff need a native responsibility assignment. Prepare a document request for an accessible organisation. | Create an open request with its items. The native app publishes it to the organisation and may send configured reminders. |
| MaintenanceCheck 1.3.5 | List visible work orders and read a work order summary, its checklist and photo metadata. | Create a corrective work order draft with the native office role. Record an assigned checklist result or attach a JPEG, PNG or WebP from your Files scope to the assigned order. |
| NachweisCheck 0.4.3 | Read a visible grant project, its work packages, deadlines, active financing positions and dossier readiness. | Record your time on a bookable work package or an ordinary receipt split across active financing positions.
| ProjectCheck 2.0.108 | Search customers and projects, read authorized budgets and time entries, and list team time for an authorized project and date range. | Create customers and projects, configure project budget and rate settings, change project status, record your own time and correct unsettled entries with native permissions. |
| SnackCheck 1.2.0 | List your recent self-recorded consumption and look up available items and prices at the default site. | Record your own consumption at the default site in the open period. The confirmation shows the item, quantity, and charge. |
| SurveyCheck 1.0.3 | Read aggregate results from an archived survey with native owner access and suppression of small response groups. | Create a confidential, owner-only survey draft.
| TicketCheck 2.7.0 | Page through standard helpdesk tickets and their non-internal comment activity as an agent or administrator. | Create a standard ticket or a ticket for a linked CRM customer, or add an internal note. Assign a ticket to an eligible user and let TicketCheck send its assignment notifications. |
| TourCheck 0.1.7 | Read a round summary for a site visible to the caller, including schedule and status. Prepare an incident report for an authorised site or round. | Open an incident. The native app records it in its compliance journal, runs configured Flow rules and may notify supervisors for critical severity. |
| WorkTimeCheck 1.13.1 (arbeitszeitcheck) | Page through your own time entries and absences. Compare your approved absences with your DutyCheck shifts. | Submit your own manual time entry to an assigned manager’s native approval queue when manual capture and manager approval are enabled. Request your own absence. The native app chooses the approval route and sends its configured notifications. The native WorkTimeCheck correction companion adds requests for corrections to your own entries. |

To set up an empty installation through the MCP, use the identifier returned
by each confirmed write in the next tool call.

- **BudgetCheck.** Create the workspace, list the default categories or add one,
  and record the first transaction. Project workspaces have a start and end date.
  A manager can assign workspace roles and maintain recurring rules. Choose the
  posting mode explicitly when a rule should book expenses automatically.
- **ProjectCheck.** Search for the customer or create one, create the project
  with its customer ID, then record time with the project ID. The budget and
  rate can be configured at creation or updated later. Team time follows
  ProjectCheck's permissions for the project.
- **InventoryCheck.** Create a location and an item, then post a stock receipt
  with both IDs. Use the same records for later movements or a project issue.

Internal debts use the native BudgetCheck domain in the qualified companion.
Workspace managers can use the same records in BudgetCheck and MCP. Choose
two distinct workspace members and use the currency's minor units. Record
either a payment already made or an expense compensation with a concept.
A reversal preserves the original settlement and records its reason, actor
and time. A debt with zero active settlements can be cancelled. The
BudgetCheck ledger stays separate from internal obligations. Migrate
historical MCP records through OCC before using debt tools in a workspace
with a pending import.

To attach a receipt, install the qualified BudgetCheck Files-reference
companion and pass the workspace, transaction and existing file IDs.
Set `includeReceipts` to list native uploads and Files references the caller
can read. Files references open the original with its current access checks.
The companion targets BudgetCheck 1.6.1. Before importing legacy receipt
references, rehearse each workspace with
`php occ mcp:budgetcheck:migrate-receipts WORKSPACE_ID MANAGER_UID`.

ProjectCheck corrections accept date, hours and description for your own
entries before invoicing or payment. InventoryCheck movement history supports
item, location and Unix timestamp filters. Filtering by project shows stock
issues posted against that project and requires selecting the ProjectCheck
project-read tool on the connection.

The cross-module tools require the native app and MCP prerequisites on each
side. InventoryCheck stores a native movement reference against the exact
ProjectCheck project or MaintenanceCheck work order ID. TicketCheck resolves
its customer through the company's existing CRM link. BudgetCheck reads its
own project workspaces by ID and can show their summaries alongside a separately selected ProjectCheck project.
For contract review, `contractcheck_prepare_review_task` supplies the contract
ID, revision and due date. Use the ID as `contractId`, the returned `revision`,
and a writable task `calendar` with `contractcheck_create_review_task`. After
reviewing its confirmation plan, reuse the same `operation_id` and `plan_state`
if the response is lost. This retrieves the same native task when Nextcloud
can verify it. A shared task calendar requires `confirm_shared: true`.

CareCheck, KanzleiCheck and TourCheck preparation returns proposed data for
review. Creating the native record is a separate confirmed operation.

A DefectCheck submission uses the published form's slug and schema version.
The result includes the report ID and reference. Use the report ID to look up
its ticket with both native app permissions and both MCP grants. The read
returns the ticket number and status. TicketCheck 2.7.0 from the Nextcloud
App Store lacks the native defect intake facade required for submission.
[DefectCheck source](https://github.com/aSoftwareByDesignRepository/nextcloud-defectcheck/tree/8e33ab04443850616dd29e01ab9ebe0bbf7bf9ef)
and [TicketCheck source](https://github.com/aSoftwareByDesignRepository/nextcloud-ticketcheck/tree/e033ad895d2b4a419642b0a1f2c17f88a3b202aa).

HealthCheck evaluates expiry while filtering each new match. Existing
notifications already queued retain their prior delivery rules. The fingerprint
read returns hashes and counts without exposing sample log messages.

The WorkTimeCheck companion shares correction persistence and approval with
the app's web endpoint. The MCP correction applies to your own entries without
ProjectCheck links. The new absence and correction tools apply the native
mobile license and user-seat checks for Basic authentication.

Check write confirmations include the
`plan_state` and `operation_id` returned by preview. Repeat the same
confirmation after a lost response to recover the existing operation receipt.

### Forms response limits

For `forms_read_responses`, pass the form `id`, `limit` (default 50, maximum 100) and `offset`. Follow `nextOffset` while `hasMore` is true. Each submission includes at most 200 answers, with `answersTruncated` indicating omitted answers. Text longer than 1 KiB has `textTruncated: true`. Uploaded file answers are omitted and reported through `fileAnswersOmitted`. Anonymous submissions omit respondent IDs even when the form's anonymity setting later changes. A submitter's ability to view their own responses does not grant access to the full result set through this tool.

`mcp_status` provides diagnostics without reading user data. Server identity in
protocol, tool, prompt and resource metadata reports the installed app version
from Nextcloud rather than a copied upstream release number.

[Operational guides](../guides/README.md).

English · [Español](../../es/reference/tools.md) · [Català](../../ca/reference/tools.md) · [Português (Brasil)](../../pt-BR/reference/tools.md) · [Português (Portugal)](../../pt-PT/reference/tools.md)
