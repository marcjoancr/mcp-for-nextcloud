<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# WorkTimeCheck own-entry correction facade

This compatibility patch targets WorkTimeCheck (`arbeitszeitcheck`) 1.13.1.
It adds a versioned `TimeEntryCorrectionService` facade for an authenticated
user's own correction request. The facade checks that the current Nextcloud
session matches the entry owner and that the user is still allowed by native
WorkTimeCheck access groups. Basic-auth callers also pass the same mobile-plan
and assigned-seat gate as `ClientLicenseMiddleware`. It delegates proposal
checking to the existing `validateProposal()` implementation and retains the
native month-closure lock, audit entry, manager notification, and no-manager
auto-approval flow. MCP requests reject entries with either ProjectCheck link
field populated and suppress ProjectCheck billing sync during auto-approval.
The controller and MCP facade share the native persistence, audit, and
notification phase; the controller keeps its HTTP validation and response.

The MCP caller supplies a normalized proposal and never supplies an actor on
behalf of another user. HTTP parameter parsing remains in the native controller.
The controller's existing endpoint is unchanged.

The patch is pinned to these released source file SHA-256 values:

| File | SHA-256 |
| --- | --- |
| `lib/Service/TimeEntryCorrectionService.php` | `0f3e7dcc1c483f740cef54a92641e6901fe78908f38e4dc52dca11bbbf189f44` |
| `lib/Controller/TimeEntryController.php` | `2a7f39f547e088e569dee1eef23bc1f3101e367d17f9f33f8961d7e0e6ee9df8` |

Patch SHA-256: `348edaaf75398570fe7bb81befcfd9ce7b76a0d11792e871a06ae15ae8ccb8ef`.

Apply only to a verified 1.13.1 checkout, with no fuzz:

```sh
patch --dry-run --fuzz=0 -p1 < arbeitszeitcheck-1.13.1.patch
patch --fuzz=0 -p1 < arbeitszeitcheck-1.13.1.patch
php -l lib/Service/TimeEntryCorrectionService.php
php -l lib/Controller/TimeEntryController.php
```

The MCP refuses correction requests unless the native facade advertises its
capability. This source patch does not change the app's reported version and
must be included in the separately managed WorkTimeCheck deployment before
enabling the MCP tool.
