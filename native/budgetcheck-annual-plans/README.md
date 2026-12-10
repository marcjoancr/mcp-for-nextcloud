<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck annual plans and result forecast

Apply this companion after the economic documents companion to the exact BudgetCheck 1.6.1 source. The combined app version is 1.6.1.6. Native migration 1035 creates the plan, immutable revisions, monthly distribution and links to the booked ledger. Apply with zero patch fuzz and qualify the resulting package before replacing an installed app. Preserve the previous package and its aligned database snapshot for recovery.

Annual price, monthly reserve and the whole-year planning average are independent. An unknown price has a null value. A known zero can have twelve zero planned amounts and retain separate reserves. Booking links retain their reviewed amount and the native transaction ID. An edited or deleted source makes the current total and comparison unknown until reviewed. Cash payment evidence remains unknown on a booking link. An annual plan does not create a transaction, reserve cash, or add a commitment to the recurring forecast.

The monthly result forecast reports booked amounts, known commitments, estimated variable remainder and gaps as of the workspace's civil date. A closed month has a known booked result, including zero on an empty side. Cash shows opening and calculated balances by currency from Treasury. The future cash balance stays null because the data model contains completed cash events and has no separate confirmed future cash schedule.

The isolated rehearsal used Nextcloud 35.0.2 and Postgres 18.4. It passed creation and mutation through MCP, a native API read and browser revision, known zero and unknown price, a reserve independent of price, stable confirmed replay, a closed month with zero income and a correction to a linked transaction.
