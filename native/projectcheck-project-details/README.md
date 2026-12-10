<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# ProjectCheck project details

This companion applies to ProjectCheck 2.0.108. The archive used for qualification has SHA-256 `cd988e951cba6f78e51d6f59f176612a71ba57318f7d7c0453893bbba09dfe63`. Apply the patch with zero fuzz. The candidate version is 2.0.108.1 and migrations 2017 and 2018 add commercial price intent and an optional customer on internal projects.

Commercial price carries explicit unknown, estimated, agreed or free intent. Fixed and hourly prices store a decimal string with two places and an explicit currency. Internal budgets and native time rates retain separate fields. An internal project may have a null customer. Its hours remain in ordinary project time views. A customer settlement continues to require a linked customer.

In the rehearsal on Nextcloud 35.0.2 with Postgres, MCP created a customerless project, logged hours, added and updated the team role and confirmed a dated hourly rate. The native browser read an agreed EUR 920.00 price and saved explicit gratuity. MCP read the browser change, and an obsolete estimate could not overwrite the agreement. Keep the prior app package and aligned database snapshot for recovery. Requalify before applying the patch to a different upstream version.
