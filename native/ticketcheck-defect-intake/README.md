<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# TicketCheck anonymous DefectCheck intake bridge

This version-pinned backport adds the public `DefectReportWriteFacade` and
`DefectReportWriteRequest` required by DefectCheck 1.0.2, registers the facade
in `AppInfo\Application`, and adds the narrow TicketService and guest actor
hooks used by that facade.

- Target TicketCheck app version: `2.7.0.1`
- Upstream archive: `ticketcheck-2.7.0.tar.gz`
- Expected archive SHA-256: `685466d50811176e81d42cf14b5dc8786b26bfb50bf470e083f65ada9fa6d444`
- Publisher source: `aSoftwareByDesignRepository/nextcloud-ticketcheck`
- Base publisher commit: `13368bd4bf3d099bd7191413e835ad714b174684`
- Text conversion behavior follows the relevant `MailToText` change from
  `39793396ef82b4973a48c6f5d4b4b55fb4cd9b09`; the helper is local to the
  facade so this patch does not import unrelated geo support or migrations.

The facade is a server-side public API for DefectCheck's existing submission
service. It does not add a controller, route, or anonymous HTTP capability.
DefectCheck continues to own abuse protections, validation, and staged uploads.
TicketCheck sanitizes and converts the server-provided description, reuses
native ticket/category/attachment validation, records the report reference,
and relies on TicketCheck's durable idempotency service for safe retry. The
anonymous submission never sends customer mail. Reporter tracking remains a
separate explicit `linkReporter()` call, which sends the existing portal invite
only after the caller requests that opt-in action. `GuestInviteService` owns
that invite; the facade has no notification-dispatcher dependency.

Apply `ticketcheck-2.7.0.patch` to the exact pinned archive with `patch -p1`.
The patch includes a focused `DefectReportWriteFacadeTest`. The disposable
Nextcloud `specialist-defect` rehearsal exercised the server-side facade through
MCP, confirmed the same native report and ticket on replay, and denied linked
ticket reads once the supplemental TicketCheck grant was removed.
