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

final class ContractCheckDrafts {
    public function __construct(
        private ContractCheckAccess $access,
        private ContractCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireManager($uid);
        $title = trim($arguments['title']);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $arguments['endDate'], new \DateTimeZone('UTC'));
        $notice = $arguments['noticeValue'];
        $unit = $arguments['noticeUnit'];
        if ($title === '' || $date === false || $date->format('Y-m-d') !== $arguments['endDate']
            || (int)$date->format('Y') < 1 || ($unit === 'months' && $notice > 600)) {
            throw new \InvalidArgumentException('Use a title, a valid end date, and a notice period within the supported range.');
        }

        return ['after' => [
            'title' => $title,
            'type' => $arguments['type'] ?? 'other',
            'endDate' => $arguments['endDate'],
            'noticeValue' => $notice,
            'noticeUnit' => $unit,
            'noticeAnchor' => $arguments['noticeAnchor'] ?? 'contract_end',
            'scope' => $arguments['scope'] ?? 'restricted',
            'ownerUid' => $uid,
            'refNo' => $arguments['refNo'] ?? null,
        ]];
    }

    public function apply(array $state, string $uid): array {
        $contract = $this->native->contracts()->create($state['after'], $uid);
        return ['contract' => ContractCheckResult::contract($contract->toArray())];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->requireManager($uid);
        if (isset($privateRefs['contractcheck_contract_id'])) {
            try {
                $this->native->contracts()->getForUser($privateRefs['contractcheck_contract_id'], $uid);
            } catch (\Throwable $failure) {
                if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                throw $failure;
            }
        }
    }

    public function references(array $result): array {
        $id = $result['contract']['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('ContractCheck did not return a valid contract ID.');
        }
        return ['contractcheck_contract_id' => $id];
    }
}
