<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\KanzleiCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\KanzleiCheck\Access\KanzleiCheckAccess;
use OCA\Mcp\Modules\Check\KanzleiCheck\Integration\KanzleiCheckNativeServices;

/** Creates open requests through KanzleiCheck's transactional native service. */
final class KanzleiCheckDocumentRequests {
    public function __construct(private KanzleiCheckAccess $access, private KanzleiCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $orgId = $arguments['organisationId'];
        $this->access->assertOrganisationAccess($orgId, $uid);
        if ($this->native->organisations()->find($orgId) === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $items = [];
        foreach ($arguments['items'] as $item) {
            if (!in_array($item['kind'], ['upload', 'confirm'], true) || trim($item['label']) === '') {
                throw new \InvalidArgumentException('Use upload or confirmation items with non-empty labels.');
            }
            $items[] = ['label' => trim($item['label']), 'kind' => $item['kind']];
        }
        $deadline = $arguments['deadline'] ?? null;
        if ($deadline !== null) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $deadline);
            if ($date === false || $date->format('Y-m-d') !== $deadline || $date < new \DateTimeImmutable('today')) {
                throw new \InvalidArgumentException('Choose a valid document deadline from today onward.');
            }
        }
        return ['organisationId' => $orgId, 'title' => trim($arguments['title']), 'items' => $items, 'deadline' => $deadline];
    }

    public function apply(array $state, string $uid): array {
        $data = ['title' => $state['title'], 'items' => $state['items']];
        if ($state['deadline'] !== null) {
            $data['deadline'] = $state['deadline'];
        }
        $request = $this->native->requestService()->create($uid, $state['organisationId'], $data);
        return ['requestId' => (int)$request->getId(), 'organisationId' => $state['organisationId'], 'title' => $state['title']];
    }

    public function authorize(array $arguments, string $uid, array $references): void {
        $this->access->assertOrganisationAccess($arguments['organisationId'], $uid);
        if (isset($references['kanzleicheck_request_id'])) {
            $request = $this->native->requests()->find($references['kanzleicheck_request_id']);
            if ($request === null || (int)$request->getOrgId() !== $arguments['organisationId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function references(array $result): array {
        return ['kanzleicheck_request_id' => $result['requestId']];
    }
}
