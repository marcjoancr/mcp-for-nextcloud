<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# ProjectCheck price follow-up

The native project service returns eligible client projects in ID order using the actor’s native project access. It filters for the explicit unknown price state, excluding internal projects and recorded gratuity. The MCP response provides a native project link and page coverage. The `project-price` rehearsal verifies cursor continuity and that a confirmed price removes the project from the list.
