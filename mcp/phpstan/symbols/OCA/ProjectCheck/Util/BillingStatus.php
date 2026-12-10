<?php
/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
// Analysis-only declarations for the consumed native methods.
// Source: ProjectCheck 2.0.108.3, lib/Util/BillingStatus.php, reproduced with native/build-check-companions.sh.
// SHA-256: 5993d521050c604200fb37a4bc690ae32ba8117f5ab31c6a3c4d293c73cbde57
declare(strict_types=1);

namespace OCA\ProjectCheck\Util;

final class BillingStatus {
    public static function isValid(string $status): bool {}
    public static function isTransitionAllowed(string $from, string $to): bool {}
}
