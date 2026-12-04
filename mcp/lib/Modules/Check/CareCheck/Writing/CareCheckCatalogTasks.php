<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CareCheck\Access\CareCheckAccess;
use OCA\Mcp\Modules\Check\CareCheck\Integration\CareCheckNativeServices;

/** Adds a global, active task-catalogue entry through CareCheck's native mapper. */
final class CareCheckCatalogTasks {
    public function __construct(private CareCheckAccess $access, private CareCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->assertStaff($uid);
        $code = $arguments['code'];
        $label = trim($arguments['label']);
        if (preg_match('/^[A-Za-z0-9_.-]{1,48}$/D', $code) !== 1 || $label === '' || mb_strlen($label) > 190) {
            throw new \InvalidArgumentException('Use a valid task code and a non-empty task label.');
        }
        foreach ($this->native->taskCatalog()->findAll() as $existing) {
            if ($existing->getCode() === $code) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
        }
        return ['code' => $code, 'label' => $label, 'requiresQualification' => $arguments['requiresQualification'] ?? null];
    }

    public function apply(array $state, string $uid): array {
        $task = $this->native->newTaskCatalog();
        $task->setCode($state['code']);
        $task->setLabel($state['label']);
        $task->setIcon(null);
        $task->setKind('fixed');
        $task->setActive(1);
        $task->setRequiresQual($state['requiresQualification']);
        $task = $this->native->taskCatalog()->insert($task);
        return ['taskCatalogId' => (int)$task->getId(), 'code' => $state['code'], 'label' => $state['label']];
    }

    public function authorize(array $arguments, string $uid, array $references): void {
        $this->assertStaff($uid);
        if (isset($references['carecheck_task_catalog_id'])) {
            $task = $this->native->taskCatalog()->find($references['carecheck_task_catalog_id']);
            if ($task === null || $task->getCode() !== $arguments['code']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function references(array $result): array {
        return ['carecheck_task_catalog_id' => $result['taskCatalogId']];
    }

    private function assertStaff(string $uid): void {
        $actor = $this->access->assertReadAccess($uid);
        try {
            $this->native->acl()->assertStaff($actor);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }
}
