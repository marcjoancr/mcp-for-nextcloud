<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck cash commitments

Migration 1038 stores explicit common-account expectations for cash receipts and payments. Each expectation has an actor, an identity, exact minor units and currency, an optional expected date and a native history. A reviewed cancellation records the reason. A reviewed resolution references one pre-existing cash event in the same account, currency and direction, preserving the expected date and the posted date.

Read the current recorded position separately from projected cash. A bounded full page of known future commitments can be projected over that recorded position. Leave the projected balance unavailable when dates, account coverage or page coverage are incomplete, or when an existing matching event awaits review. Personal accounts and ledger forecasts are outside the projection.

MCP reads require native workspace access. Confirmed edits require native manager access and the MCP action grant. Use the `cash-outlook` rehearsal and the pinned companion assembler. Follow the [deployment and recovery guide](../README.md) for the corresponding schema and database backup.
