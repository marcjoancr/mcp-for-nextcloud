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
    public function prepareRequest(array $args, string $uid): array {
        $orgId = $args['organisationId'];
        $this->access->assertOrganisationAccess($orgId, $uid);
        if ($this->native->organisations()->find($orgId) === null) {
            throw new \OCA\Mcp\Mcp\Tools\Results\ToolFailure(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::NOT_FOUND);
        }
        $title = trim($args['title']);
        if ($title === '') {
            throw new \InvalidArgumentException('Use a title for the document request.');
        }
        $draft = ['orgId' => $orgId, 'title' => $title, 'items' => []];
        foreach ($args['items'] as $item) {
            $label = trim($item['label']);
            if ($label === '') {
                throw new \InvalidArgumentException('Use a label for every requested document.');
            }
            $draft['items'][] = ['label' => $label, 'kind' => $item['kind']];
        }
        if (isset($args['deadline'])) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $args['deadline']);
            if ($date === false || $date->format('Y-m-d') !== $args['deadline'] || $date < new \DateTimeImmutable('today')) {
                throw new \InvalidArgumentException('Choose a valid document deadline from today onward.');
            }
            $draft['deadline'] = $date->format('Y-m-d');
        }
        return ['draft' => $draft];
    }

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
