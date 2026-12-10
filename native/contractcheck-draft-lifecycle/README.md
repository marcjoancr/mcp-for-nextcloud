<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# ContractCheck draft and lifecycle companion

Apply the patch with zero fuzz to ContractCheck 1.0.4. The upstream archive SHA-256 is `24a541451a069f06651ff557198b305f26a704eb92c3f502892dcac128460de9`. The rehearsal package advertises version 1.0.4.1 and has SHA-256 `b92a9fe29f4a6cad3b496fcbd5570a4ba8fa52bd1c41c382fd1dc5d0380d2aa2`. The existing native date and notice columns are nullable, so the companion requires no new migration.

Native drafts accept incomplete term and notice fields. Activation and reopening require a complete, validated policy. An indefinite agreement may have separate notice settings. A pending date stays null and the app omits a calculated deadline until the relevant dates and policy are known.

Nextcloud 35.0.2 and PostgreSQL 18.4 rehearsed the same draft through MCP, native editor and native API. Premature activation retained the original state and revision. Activation, termination, archive and reopen retained the native contract ID. Releasing a Files reference required current authorization and kept the original bytes. An exact operation replay retained its receipt.

Keep the prior native package and a matching database backup before upgrading. Qualify against the new upstream source before moving this patch to any other version.
