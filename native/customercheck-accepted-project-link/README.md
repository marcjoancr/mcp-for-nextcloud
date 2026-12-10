<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# Accepted proposal to project relationship

CustomerCheck migration 1026 owns the association from one immutable proposal acceptance to an existing ProjectCheck project. The project must belong to the exact customer currently linked to the CRM company. The transaction locks the native project and company before rechecking the reviewed fields. Detaching preserves the proposal, acceptance, project and audit events.

The native read requires CustomerCheck company access and checks the current ProjectCheck scope. The audit history survives a change to the CRM customer pointer or an inaccessible project. Project identifiers are hidden in that case. The confirmed lifecycle is available through MCP for the paired companion packages. The `accepted-project` rehearsal covers separate native roles, exact revision identity and the retained detach history.
