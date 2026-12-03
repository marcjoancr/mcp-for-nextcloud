<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\KanzleiCheck\Reading;

use OCA\Mcp\Modules\Check\KanzleiCheck\Access\KanzleiCheckAccess;
use OCA\Mcp\Modules\Check\KanzleiCheck\Integration\KanzleiCheckNativeServices;
use OCA\Mcp\Modules\Check\KanzleiCheck\Presentation\KanzleiCheckResult;

final class KanzleiCheckReader {
    public function __construct(
        private KanzleiCheckAccess $access,
        private KanzleiCheckNativeServices $native,
    ) {}

    public function listRequests(array $arguments, string $uid): array {
        $id = $arguments['organisationId'];
        $this->access->assertOrganisationAccess($id, $uid);
        $limit = max(1, min(50, $arguments['limit'] ?? 20));
        $requests = $this->native->requests()->findByOrg($id, $arguments['state'] ?? '', $limit + 1);

        return [
            'organisationId' => $id,
            'requests' => array_map(KanzleiCheckResult::request(...), array_slice($requests, 0, $limit)),
            'truncated' => count($requests) > $limit,
        ];
    }
}
