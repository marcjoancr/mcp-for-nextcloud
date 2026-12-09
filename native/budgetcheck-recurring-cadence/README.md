<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# BudgetCheck recurring cadence

The released BudgetCheck 1.6.1 advances interval rules from the most recent
due date. Clamping a rule anchored on January 31 to February 28 therefore
also moves its March occurrence to the 28th. This patch makes monthly,
quarterly, yearly and custom-month intervals retain the day of the rule's
start date. An explicitly edited next due date is used for the next
occurrence. Subsequent occurrences use the start date's day again.

The background job passes an explicit book-only option. The native service
rechecks that mode under the recurring-rule row lock, so a change to plan
mode during a sweep cannot materialize the rule. Manual planning still uses
the app's existing path. The patch changes no existing bookings or stored
next due dates. Realigning a previously drifted next due date can be done
through native edit controls with supervision.

Apply this patch only to the 1.6.1 release, along with the receipt companion
when qualifying local BudgetCheck 1.6.1.1. The input
`lib/Service/RecurringRuleService.php` SHA-256 is
`07d2265ef469ed30dfc72a70b311412f84b7d9ed8e038302b76bf20488333f0d`.
The patch SHA-256 is
`85c2da28a0edb3de457ae948d6dc273fd81c350a3e096aa148d6a8e331c1eebe`.

    patch --dry-run --fuzz=0 -p1 < budgetcheck-1.6.1.patch
    patch --fuzz=0 -p1 < budgetcheck-1.6.1.patch

`tests/lifecycle.php` exercises the service and registered job in a disposable
Nextcloud 35/PostgreSQL environment with an `audit-admin` account. It checks
formulas across short months and leap years, the plan and book modes, repeated
runs, pauses, reactivation, promotion of a single planned occurrence, and
closed months. Run it as the web-server user inside the fixture.

    php -d memory_limit=1G /tmp/lifecycle.php
