<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;

final class ContractCheckUpdates {
    public function __construct(private ContractCheckAccess $access, private ContractCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireManager($uid);
        $current = $this->readContract($arguments['id'], $uid)->toArray();
        $fields = ['title', 'refNo', 'type', 'partnerId', 'ownerUid', 'scope', 'signedAt', 'startDate', 'endDate', 'termKind', 'renewalValue', 'renewalUnit', 'noticeValue', 'noticeUnit', 'noticeAnchor', 'leadDays', 'reminderChannel', 'costCenter', 'tags', 'notes'];
        $editable = array_intersect_key($arguments, array_flip($fields));
        if ($editable === []) {
            throw new \InvalidArgumentException('Provide at least one contract field to update.');
        }
        $after = array_replace($current, $editable);
        if ($current['revision'] !== $arguments['revision']) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return ['target' => ['id' => $current['id'], 'revision' => $current['revision'], 'title' => $current['title']], 'before' => $current, 'after' => $after];
    }

    public function apply(array $state, string $uid): array {
        $after = $state['after'];
        $data = array_intersect_key($after, array_flip(['title', 'refNo', 'type', 'partnerId', 'ownerUid', 'scope', 'signedAt', 'startDate', 'endDate', 'termKind', 'renewalValue', 'renewalUnit', 'noticeValue', 'noticeUnit', 'noticeAnchor', 'leadDays', 'reminderChannel', 'costCenter', 'tags', 'notes']));
        $contract = $this->native->contracts()->update($after['id'], $data, $after['revision'], $uid);
        return ['contract' => ContractCheckResult::contract($contract->toArray())];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->requireManager($uid);
        $id = $privateRefs['contractcheck_contract_id'] ?? $arguments['id'];
        $this->readContract($id, $uid);
    }

    public function references(array $result): array {
        $id = $result['contract']['id'] ?? null;
        if (!is_int($id) || $id < 1) { throw new \LogicException('ContractCheck returned an invalid contract identity.'); }
        return ['contractcheck_contract_id' => $id];
    }

    private function readContract(int $id, string $uid): object {
        try { return $this->native->contracts()->getForUser($id, $uid); }
        catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
            throw $failure;
        }
    }
}
