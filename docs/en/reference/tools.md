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

The CustomerCheck 1.6.193 or 1.7.0 baseline provides seven reads for workspaces, companies, contacts,
opportunities, follow-ups and agreements. The original eight writes can create or update
companies and contacts, create opportunities and change their stage, and add or
and complete follow-ups. The companions through 1.7.0.5 expose commercial terms, immutable proposals, Files evidence for the exact accepted revision and a dossier with explicit opportunity, project and contract links. Administrators assign each tool explicitly, users select it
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
customer access. Separate tools read or detach the same link under both apps’
permissions and keep the original ProjectCheck customer.

### Pending work by company or project

Use `customercheck_read_customer_pending_work` with the CustomerCheck workspace and company IDs. It returns visible commercial follow-up, including open opportunities, unfinished activities, proposals awaiting recorded acceptance, recurring terms with an unconfirmed start, and linked contracts. It follows the native CustomerCheck link to the ProjectCheck customer and pages that customer’s accessible projects.

Use `projectcheck_read_project_pending_work` with a ProjectCheck project ID. The report shows commercial price gaps and a page of outstanding document amounts or missing visible expense allocations in the linked BudgetCheck workspace. The document cursor is independent for each project. A document amount refers to the current native accounting record. The report never calculates debt from notes or combines amounts across projects.

The `expectedReceipts` source lists open incoming BudgetCheck cash commitments and preserves a missing expected date as `null`. These entries express planned cash inflows. Documented balances appear independently in `economicDocuments`. Both reports accept `receiptsLimit` for each project's receipt page. Continue a specific project's page with `receiptsAfterId` in the project tool. Follow the returned cursor even when a native page contains only payments and therefore yields no receipts.

Each source reports its availability separately. An empty available page and an unavailable source are distinct. A hidden or absent link does not authorize a lookup of the target. An exact native record link is provided when available. The tool preserves the current connection’s underlying source selection and native access checks.

### Check suite integrations

The five core Check integrations use companion packages assembled by `native/build-check-companions.sh` for the capabilities that require native changes. The source repository maintains the delivery matrix, tool inventory and declared grants.

The Check tools require the native app version listed below, an explicit MCP
tool grant, and selection on the connection. Each app also applies its native
access rules. The MCP hides tools for disabled or missing apps and checks
native access again when a tool is called.

| App and version | Reads | Confirmed writes |
| --- | --- | --- |
| AudioCheck 1.3.15 | List your personal playlists and search audio files within your Files scope. | Create or rename a personal playlist and add an accessible track. |
| BookingCheck 0.10.5 | List upcoming events and availability. Administrators with the waitlist feature can list entries and expiry dates for one target. | Create an unlisted offering draft. Waitlist administrators can decline an entry and may trigger reallocation and the native notification queue.
| BudgetCheck 1.6.1 / local companions through 1.6.1.13 | List workspaces, categories, transactions, members, recurring rules and internal debts. Read native workspace settings and budget targets. Read monthly household totals, commitments, cash records, bank statement coverage, economic documents and linked project reports. | Create and edit household and project workspaces, add or deactivate categories, manage budget targets, members and recurring rules, and record or correct transactions. Link a Nextcloud receipt to a transaction. Workspace managers can record and rectify internal settlements and documentary payments, review consecutive bank statements, file a mixed invoice with a reviewed expense allocation, and close or reopen a reviewed month. A reviewed project month records actual labor bookings and all recorded team hours. CSV or JSON batches show row conflicts and correction differences before confirmation. Finance users who manage a workspace can match a settled ExpenseCheck reimbursement to one existing BudgetCheck expense in the same currency and amount. |
| CareCheck 0.4.3 | Read aggregate counts for daily route coverage within the dispatcher’s native scope. Prepare a task catalogue entry for review. | Staff can add an active entry to the shared task catalogue. |
| ContractCheck 1.0.4 / local companions through 1.0.4.4 | Read visible contracts, costs, counterparties, deadline intervals, Files originals and linked BudgetCheck documents. | Create incomplete or indefinite drafts, apply native lifecycle changes, manage cost or party detail, link authorized document sources and maintain one reviewed renewal task. |
| DefectCheck 1.0.2 | List and read published forms as a native app administrator. Read a linked ticket within TicketCheck helpdesk permissions. | Submit a report without contact fields, locations or attachments. Submission requires the defect intake facade provided by TicketCheck 2.7.0.1. |
| DutyCheck 0.3.16 | Read your published or closed shifts for a date range of up to 90 days. Planners can list open draft periods, employees and locations. | Add a shift to an open draft period within your planning scope.
| ExpenseCheck 1.0.3 / local companions through 1.0.3.2 | Page through your own claims and list your receipt and claim line metadata. With the companion, see approved and settled allocations by project and currency when you can access that ProjectCheck project. | Create your own standard expense claim draft with a title and currency. File your inbox receipt on an exact line of your editable claim. |
| HealthCheck 1.4.5 (logcheck) | Read alert readiness, watcher status and accumulated alert fingerprints with native entitlement and MCP log access. | Mute an exact fingerprint for up to 24 hours with the [native HealthCheck companion](https://github.com/marcjoancr/mcp-for-nextcloud/tree/main/native/logcheck-timed-mutes). |
| HomeCheck 1.1.5 | Read summaries and tiles in your own navigation layout. | Reorder the tiles in your saved layout.
| InventoryCheck 1.6.0 / local companions through 1.6.0.6 | List scoped stock and tracked codes by location, reservations, serialized assets, custody and replenishment estimates. Filter stock movements by an accessible project or maintenance order. | Office users manage items, locations, reviewed counts, stock movements and asset loans. Asset loans preserve property shares and keep their own history. Asset file references identify acquisition invoices and warranties in Files and flag changed originals. |
| KanzleiCheck 0.2.0 | List recent document request statuses and deadlines for one organisation. Staff need a native responsibility assignment. Prepare a document request for an accessible organisation. | Create an open request with its items. The native app publishes it to the organisation and may send configured reminders. |
| MaintenanceCheck 1.3.5 | List visible work orders and read a work order summary, its checklist and photo metadata. | Create a corrective work order draft with the native office role. Record an assigned checklist result or attach a JPEG, PNG or WebP from your Files scope to the assigned order. |
| NachweisCheck 0.4.3 | Read a visible grant project, its work packages, deadlines, active financing positions and dossier readiness. | Record your time on a bookable work package or an ordinary receipt split across active financing positions.
| ProjectCheck 2.0.108 / local companions through 2.0.108.3 | Read customers, project detail, pricing, team, individual rates and authorized team time. | Create a customer and project together or use an existing customer. Manage internal projects, native team roles, dated rates and reviewed individual time billing transitions. |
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
Workspace managers can manage the same records in BudgetCheck and MCP. The updated companion lets current participants read their own debts in both interfaces. Choose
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

### BudgetCheck configuration and budget targets

Workspace and category edits use the native BudgetCheck service and a confirmed change plan. Category deactivation keeps booked history and retires related planned entries. Include inactive categories to look up that history.

Budget targets can be read by month or as workspace defaults. A confirmed change can set exact minor-unit amounts, remove a target with zero, or copy defaults into a chosen month. Copying defaults preserves existing monthly targets unless replacement is explicitly requested. Closed months refuse budget changes.

### BudgetCheck movements, receipts and recurring entries

Read a transaction by its native ID to see its complete authorized booking fields. The transaction list accepts native filters for category, project booking status, payee, text and special entries, within an explicit booking-date interval. The ledger-filter companion also supports an exact external reference, planned or booked status and a visible receipt ID. The receipt filter requires Files access. A confirmed removal uses the current version and the native closed-period rules. Remove managed uploads through BudgetCheck before removing their transaction. Unlinking a Files reference preserves the source document and requires Files access.

Recurring income and expense rules support native due-date preview and explicit generation. In `plan` mode, explicit generation creates planned rows. The native job processes due `book` rules as ledger bookings. Booking a planned recurring transaction uses its ID and current version and changes that row in place. The result records the booking and leaves payment unknown. Native preview starts at the rule's current cursor. Use a smaller date interval when the preview reaches the native occurrence limit.

The native history companion preserves generated, promoted and closed-period outcomes with their IDs and provenance. Legacy history represents the transaction information that existed at migration. Schedules with an effective date apply to future generation. An explicit amount on a particular date takes precedence.

### BudgetCheck partner splits and balances

A manager can review exact minor-unit or basis-point shares for an existing booked expense. The original ledger transaction and receipts keep their identities. An explicit link to a reviewed opening debt can span two workspaces with matching currencies and manager access to both. Newly generated obligations belong to the expense workspace. The balance read uses a civil cutoff date and reports payable and receivable amounts separately by currency. Access to an expense does not grant access to its linked debt.

### ProjectCheck project details

Read a visible project to retrieve its current details, revision, URL and allowed state transitions. Authorized editors can change the name, descriptions, dates, priority, tags and customer through a confirmed change plan. Customer replacement requires access to the selected native customer. The qualified native partial update service requires an existing customer and omits blank descriptions, tags and dates.

### Forms response limits

For `forms_read_responses`, pass the form `id`, `limit` (default 50, maximum 100) and `offset`. Follow `nextOffset` while `hasMore` is true. Each submission includes at most 200 answers, with `answersTruncated` indicating omitted answers. Text longer than 1 KiB has `textTruncated: true`. Uploaded file answers are omitted and reported through `fileAnswersOmitted`. Anonymous submissions omit respondent IDs even when the form's anonymity setting later changes. A submitter's ability to view their own responses does not grant access to the full result set through this tool.

`mcp_status` reports the installed MCP version and Check tool availability for this connection. The result identifies the first unmet permission, app, version, native capability or connection selection gate. Access to an individual resource is still evaluated by the tool. The Tool guide can describe Status directly. Server identity in
protocol, tool, prompt and resource metadata reports the installed app version
from Nextcloud rather than a copied upstream release number.

[Operational guides](../guides/README.md).

English · [Español](../../es/reference/tools.md) · [Català](../../ca/reference/tools.md) · [Português (Brasil)](../../pt-BR/reference/tools.md) · [Português (Portugal)](../../pt-PT/reference/tools.md)

### BudgetCheck treasury and bank statements

Treasury lists cash accounts and dated event history within the workspace and account scope. Balances distinguish the declared opening, calculated amount and dated statement reconciliation. Managers review account creation and completed cash events. Transfers, partner contributions and reimbursements keep separate treasury identities from the commercial ledger. A reimbursement references an existing payment settlement.

Statement import reviews a mapped, authorized CSV before confirming. Identical source bytes and mappings resume the existing import. Reconciliation checks selected matches against the current native state and preserves unmatched differences. The native companions are `budgetcheck-treasury` and `budgetcheck-statement-reconciliation`.

### BudgetCheck economic documents

Search or add scoped native counterparties before recording a received or issued economic document. Review the supplier or customer, dates, lines, taxes, and possible duplicate references. Document readers can request the original Files reference when the connection has Files read and the user still has access to that file.

Record partial payments independently of issue dates and bookings. An existing matching treasury event can prove the effective payment date. Allocate exact document line amounts to an existing booked expense share. The document, allocation and treasury event keep their own native ids.
