<?php
/*
 * SPDX-FileCopyrightText: 2026 Alexander Mäule <info@software-by-design.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
// Analysis-only declarations for the consumed native methods.
// Source: ContractCheck 1.0.4.4, lib/Domain/DateMath.php, reproduced with native/build-check-companions.sh.
// SHA-256: aa2a4d95aff10c8f87aa564d9cb7ae55479d90503f58cf62d3c0886549a0ea8a
declare(strict_types=1);

namespace OCA\ContractCheck\Domain;

final class DateMath {
    private function __construct() {}
    public static function isValid(string $date): bool {}
}
