<!-- SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech> -->
<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# Nextcloud MCP

### Your Nextcloud, in the conversation.

Search your files, prepare a meeting, update a task or catch up on Talk from an MCP assistant. A native Nextcloud app connects your client to the data and permissions you already manage.

[![Tests](https://github.com/marcjoancr/mcp-for-nextcloud/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/marcjoancr/mcp-for-nextcloud/actions/workflows/tests.yml?query=branch%3Amain)
[![Quality](https://github.com/marcjoancr/mcp-for-nextcloud/actions/workflows/quality.yml/badge.svg?branch=main)](https://github.com/marcjoancr/mcp-for-nextcloud/actions/workflows/quality.yml?query=branch%3Amain)
[![Packaging](https://github.com/marcjoancr/mcp-for-nextcloud/actions/workflows/package.yml/badge.svg?branch=main)](https://github.com/marcjoancr/mcp-for-nextcloud/actions/workflows/package.yml?query=branch%3Amain)
[![Nextcloud 33–35](https://img.shields.io/badge/Nextcloud-33%E2%80%9335-0082C9?logo=nextcloud&logoColor=white)](docs/en/installation.md#requirements)
[![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)](mcp/appinfo/info.xml)
[![AGPL-3.0-or-later](https://img.shields.io/badge/license-AGPL--3.0--or--later-2E7D32)](LICENSE)

**[Get started](docs/en/installation.md)** · **[Connect your assistant](docs/en/guides/clients.md)** · **[Explore the tools](docs/en/reference/tools.md)** · [Documentation](docs/en/README.md)

**English** · [Español](README.es.md) · [Català](README.ca.md) · [Português (Brasil)](README.pt-BR.md) · [Português (Portugal)](README.pt-PT.md)

![An MCP client connects over HTTPS to Nextcloud MCP, which applies user permissions and exposes tools through the native Nextcloud apps.](docs/assets/overview.svg)

## See what you can do

These are example requests, not recorded client transcripts. Available actions depend on enabled apps, administrator grants and your own Nextcloud permissions.

| Ask your assistant… | What Nextcloud MCP provides |
| --- | --- |
| “Find the project proposal and summarize it.” | Search by filename or content; read text, PDF, DOCX and ODT; preview images. |
| “Prepare me for tomorrow's meetings.” | Read calendar events and notes, then draft or update a note after confirmation. |
| “Which tasks and Deck cards need my attention?” | List tasks and subtasks, inspect boards and follow up on overdue cards. |
| “Catch me up on unread Talk conversations.” | List conversations and read messages; send a reply after confirmation. |
| “Replace this paragraph in the report.” | Preview the text change; apply the confirmed edit with the configured backup safeguards. |
| “Find the email thread about the proposal and prepare a reply.” | Search cached headers, read owned messages without marking them read, then prepare a local unsent draft after confirmation. |
| “Summarize these form responses and export this page to CSV.” | Read permitted results, count answers by question and preview a bounded CSV export to Files. |

## Nextcloud tools and the Check suite

The catalogs cover eleven core and groupware modules and 21 optional Check modules. The Guide lists what your connection can call. Status reports the MCP version and the Check capability gates for your account. Three Deck dependency tools additionally require compatible Nextcloud 34/35 and Deck APIs; qualified Mail and Forms companions enable their extended workflows.

| Module | Capabilities |
| --- | --- |
| [Files](docs/en/reference/tools/files.md) | Search filenames, content and saved descriptions; read, edit, tag, upload, organize, share and restore versions. Includes password-protected upload-only links. No file deletion tool. |
| [Notes](docs/en/reference/tools/notes.md) | Find, create and edit notes, including partial text changes. |
| [Calendar](docs/en/reference/tools/calendar.md) | Read and manage events through native CalDAV, including explicit invitations; check busy times and common free intervals across accessible calendars. |
| [Contacts](docs/en/reference/tools/contacts.md) | Search and manage contacts while preserving unfamiliar vCard fields. |
| [Tasks](docs/en/reference/tools/tasks.md) | Create, update and complete tasks; manage subtasks within a task list. |
| [Deck](docs/en/reference/tools/deck.md) | Search and manage cards, comments, completion, assignees, labels, native file links and supported dependencies. |
| [Talk](docs/en/reference/tools/talk.md) | Read, search and inspect message context; send messages or caller-prepared summaries, share files and create group conversations. |
| [People](docs/en/reference/tools/people.md) | Look up people and groups before sharing or messaging. |
| [Mail](docs/en/reference/tools/mail.md) | Search owned mail, read messages/threads/attachments without marking them read, save attachments to Files and manage local unsent drafts. Qualified sending requires its separate permissions and the operator switch. |
| [Forms](docs/en/reference/tools/forms.md) | Manage forms, questions, sharing, responses, files, complete exports and recoverable operations through a qualified native companion; legacy page reads and CSV export retain their contracts. |
| [Server logs](docs/en/reference/tools/logs.md) | Bounded, read-only diagnostics for administrators and authorized IT groups; disabled by default. |

See the [Check suite tool catalog](docs/en/reference/tools.md#check-suite-integrations) for native integrations including BudgetCheck, CustomerCheck, ProjectCheck, InventoryCheck and ContractCheck.

## Built into your Nextcloud

- **A native PHP app.** Runs inside Nextcloud with one HTTPS endpoint. No separate MCP service or Node.js runtime to operate.
- **Your permissions on every request.** Native Nextcloud access checks combine with individual tool assignments, group rules, connection-specific selections, resource restrictions and exclusion tags.
- **Preview before changing data.** Write calls return a plan unless explicitly confirmed. The assistant must show it and obtain approval; the server does not store conversational approval.
- **An administration interface.** Inspect effective access, assign tools and resource restrictions, manage OAuth clients and revoke connections.
- **OAuth or app passwords.** Published client identities, a native local client and administrator-registered clients are supported. Other compatible clients can use HTTP Basic with a Nextcloud app password.

The connector runs on your server. Data returned by tools is sent to your chosen AI client, whose own processing and retention policies apply. Start with [permissions](docs/en/guides/permissions.md) and [file protection](docs/en/guides/file-protection.md) to choose what it can access.

## Get connected

1. **Install the fork** on Nextcloud **33–35** with PHP **8.4+**, using a package built from the reviewed source. Follow [installation and upgrades](docs/en/installation.md).
2. **Enable access** in *Administration → Nextcloud MCP*: turn on the service, allow the user to connect and assign the tools they may use. Writes start denied. Mail, Forms and server-log access require explicit grants; newly added tools start unassigned.
3. **Connect the user** in *Personal settings → Nextcloud MCP*, select the permitted tools for that client, then add this server URL to the MCP client:

   ```text
   https://cloud.example.com/apps/mcp/
   ```

4. **Ask for the Tool guide**, then try a request from the examples above. Follow [client setup](docs/en/guides/clients.md) for OAuth, native and app-password configurations. See [troubleshooting](docs/en/guides/troubleshooting.md) if discovery or sign-in fails.

Replace the example origin with your own Nextcloud URL, including any installation subdirectory.

## Project and development

This is the independently maintained fork of [MCP for Cloud](https://github.com/sintax-tech/mcp-for-nextcloud) by Sintax (Jhonatan Jaworski). The application manifest declares **2.19.0** and retains app ID **`mcp`**. The Nextcloud App Store edition belongs to the original project; `occ app:install mcp` installs that edition. Use this fork's source and installation procedure when choosing this implementation.

Develop on `main` and target pull requests at this fork. Start with [Contributing](CONTRIBUTING.md), [development setup](docs/en/development/setup.md) and the [architecture](docs/en/development/architecture-specification.md). Runtime requirements above differ from the PHP 8.2–8.5 contributor test matrix. Release acceptance applies to the exact tested artifact and environment.

[Changelog](CHANGELOG.md) · [Report an issue](https://github.com/marcjoancr/mcp-for-nextcloud/issues) · [Build a package](docs/en/development/packaging.md)

## License

AGPL-3.0-or-later, with the additional section 7(b) attribution term in [NOTICE](NOTICE). The complete license is in [LICENSES/AGPL-3.0-or-later.txt](LICENSES/AGPL-3.0-or-later.txt). Preserve the Sintax attribution in the administration page, documentation and copyright notices when redistributing or making modified versions available over a network.

## Credits

The package includes Smalot PdfParser, Symfony Polyfill Mbstring and the Composer autoloader. See versions, licenses, copyright and development dependencies in [THIRD-PARTY-NOTICES.md](mcp/THIRD-PARTY-NOTICES.md).

**Contributors.** Thanks to @NightDragon1 ([#5](https://github.com/sintax-tech/mcp-for-nextcloud/issues/5)) for the root visibility check and to @matt-ek ([#4](https://github.com/sintax-tech/mcp-for-nextcloud/issues/4)) for the report behind the hidden-tags audit. Thanks also to @matt-ek for the German UI translation ([#10](https://github.com/sintax-tech/mcp-for-nextcloud/issues/10)) and @Zegorax for administrator-registered OAuth clients ([#8](https://github.com/sintax-tech/mcp-for-nextcloud/issues/8), [#7](https://github.com/sintax-tech/mcp-for-nextcloud/issues/7)), and @mturgeonferland for the original Tasks
subtask contribution ([#18](https://github.com/sintax-tech/mcp-for-nextcloud/pull/18)).

The upstream documentation also credits Sintax/Jhonatan Jaworski's contribution
to [XERJ Corpus Hub](https://hub.xerj.org/contributors/jhowjaw). This historical
credit is retained without implying that XERJ reviewed this fork.

Developed by Sintax — https://sintax.tech
