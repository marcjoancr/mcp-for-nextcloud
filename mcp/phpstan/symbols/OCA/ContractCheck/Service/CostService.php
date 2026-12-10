<?php
/*
 * SPDX-FileCopyrightText: 2026 Alexander Mäule <info@software-by-design.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
// Analysis-only declarations for the consumed native methods.
// Source: ContractCheck 1.0.4.4, lib/Service/CostService.php, reproduced with native/build-check-companions.sh.
// SHA-256: fa2c6544a474ed8d96325d76898d8d72de7a0b09abfe8eb18aa492692108433b
declare(strict_types=1);

namespace OCA\ContractCheck\Service;

class CostService {
    /**
     * @param array<string, mixed> $in
     * @return array{label:string,amountCents:int,currency:string,interval:string,validFrom:?string,validTo:?string}
     */
    public static function validate(array $in): array {}
}
