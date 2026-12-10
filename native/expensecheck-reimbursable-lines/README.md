<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# ExpenseCheck reimbursable line defaults

ExpenseCheck 1.0.3.2 aligns the claim line entity default with the database default. Nextcloud's entity mapper inserts only changed fields. With an entity default of `0` and a database default of `1`, explicitly setting `0` on a new line omitted the field from the insert and the database stored `1`.

The companion preserves the database default and makes explicit non-reimbursable lines persist their intended value on creation. There is no data migration. The reimbursement rehearsal creates a claim with a EUR 25 reimbursable line and a EUR 5 non-reimbursable line, then checks the two native persisted amounts through settlement and MCP link confirmation.
