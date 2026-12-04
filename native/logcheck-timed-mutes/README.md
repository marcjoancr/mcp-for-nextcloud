<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# HealthCheck timed fingerprint mutes

This companion source patch targets the published HealthCheck app `logcheck`
1.4.5 from [its GitHub release](https://github.com/aSoftwareByDesignRepository/nextcloud-logcheck/releases/tag/v1.4.5).
It adds a settings compare-and-swap for one fingerprint and checks expiry
inside the native filter. The rule becomes inactive at the stored expiry even
when the job runner is delayed. Entries already waiting for delivery retain
that delivery state.

The published archive has SHA-256
`2844ebdc0c293b0702aaf66edfb4641f4059daa895f1ef619927a09a04ae0c9d`.
The two pristine files have these SHA-256 values.

| File | SHA-256 |
| --- | --- |
| `lib/Service/FilterService.php` | `3361e50d2622c3df63de36dfbe8ffc11fda9385bf64e38ff42c5ce2c32e855b5` |
| `lib/Service/SettingsService.php` | `4a985bedf8aa40a96f14fb850f806c372a7d414920ae096ad65c3cd72a73c39f` |

Apply the patch with `patch --fuzz=0 -p1` to an extracted, verified copy.
The modified app requires its own integrity provenance. Keep the upstream
archive for recovery. Production installation follows the deployment process
for this Nextcloud instance. The MCP publishes the timed mute tool only when
the native settings service and filter both advertise the companion contract.

Test the native filter against the patched source directory.

```sh
php native/logcheck-timed-mutes/tests/timed-filter.php /path/to/patched/logcheck
```
