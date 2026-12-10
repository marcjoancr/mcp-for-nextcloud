<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\ProjectWorkspaceLinks;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

/** MCP boundary for the persistent native ProjectCheck/BudgetCheck pair relationship. */
final class BudgetCheckProjectWorkspaceLinks {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function readByProject(array $arguments, string $uid): array {
        $this->access->requireAppAccess($uid);
        return self::nativeResult(fn (): array => $this->links()->readForProject($arguments['projectId'], $uid));
    }

    public function readByWorkspace(array $arguments, string $uid): array {
        $this->access->workspace($arguments['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->links()->readForWorkspace($arguments['workspaceId'], $uid));
    }

    public function linkSnapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->managerWorkspace($arguments['workspaceId'], $uid);
        $target = self::nativeResult(fn (): array => $this->links()->previewLink(
            $arguments['projectId'], $arguments['workspaceId'], $uid,
        ));
        return ['target' => $target + ['projectId' => $arguments['projectId'], 'workspaceId' => $arguments['workspaceId'], 'requestKey' => $arguments['requestKey']], 'after' => $target['after']];
    }

    public function link(array $state, string $uid): array {
        $target = $state['target'];
        return self::nativeResult(fn (): array => $this->links()->linkProjectWorkspace(
            $target['projectId'], $target['workspaceId'], $uid,
            $target['previewHash'], $target['requestKey'],
        ));
    }

    /** Fresh authorization is deliberately separate from preview so request-key replay can authorize. */
    public function authorizeLink(array $arguments, string $uid, array $refs): void {
        $this->access->managerWorkspace($arguments['workspaceId'], $uid);
        // This verifies the current ProjectCheck app and native project read ACL. The native
        // confirmed call enforces the stronger native edit ACL while holding both row locks.
        $this->readByProject(['projectId' => $arguments['projectId']], $uid);
        $this->assertReferenceEndpoints($arguments['projectId'], $arguments['workspaceId'], $uid, $refs, 'link');
    }

    public function detachSnapshot(array $arguments, string $uid, bool $lock): array {
        $reason = trim($arguments['reason']);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw new ToolFailure('A detach reason of 1–255 characters is required.');
        }
        $target = self::nativeResult(fn (): array => $this->links()->previewDetach($arguments['linkId'], $uid));
        $this->access->managerWorkspace($target['before']['workspaceId'], $uid);
        $after = $target['after'] + ['reason' => $reason];
        return ['target' => $target + ['linkId' => $arguments['linkId'], 'requestKey' => $arguments['requestKey'], 'reason' => $reason], 'after' => $after];
    }

    public function detach(array $state, string $uid): array {
        $target = $state['target'];
        return self::nativeResult(fn (): array => $this->links()->detach(
            $target['linkId'], $uid, $target['previewHash'],
            $target['requestKey'], $target['reason'],
        ));
    }

    public function authorizeDetach(array $arguments, string $uid, array $refs): void {
        // This native read permits detached state, but rechecks both live native ACLs. It
        // makes CheckLocalWrite's pre-replay authorization safe after a successful unlink.
        $record = self::nativeResult(fn (): array => $this->links()->readHistoricalLinkForActor($arguments['linkId'], $uid));
        $link = $record['link'] ?? null;
        if (!is_array($link) || !isset($link['projectId'], $link['workspaceId'])) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace((int)$link['workspaceId'], $uid);
        if ($refs !== [] && ($refs['budgetcheck_project_workspace_link_id'] ?? null) !== $arguments['linkId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->assertReferenceEndpoints((int)$link['projectId'], (int)$link['workspaceId'], $uid, $refs, 'detach');
    }

    public static function references(array $result): array {
        $link = $result['link'] ?? null;
        if (!is_array($link) || !isset($link['id'], $link['projectId'], $link['workspaceId'])) { return []; }
        return [
            'budgetcheck_project_workspace_link_id' => (int)$link['id'],
            'budgetcheck_project_id' => (int)$link['projectId'],
            'budgetcheck_workspace_id' => (int)$link['workspaceId'],
        ];
    }

    private function assertReferenceEndpoints(int $projectId, int $workspaceId, string $uid, array $refs, string $mode): void {
        if ($refs === []) { return; }
        if (($refs['budgetcheck_project_id'] ?? null) !== $projectId
            || ($refs['budgetcheck_workspace_id'] ?? null) !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $native = $this->links();
        $linkId = $refs['budgetcheck_project_workspace_link_id'] ?? 0;
        $historical = self::nativeResult(fn (): array => $native->readHistoricalLinkForActor($linkId, $uid, $mode));
        $saved = $historical['link'] ?? null;
        if (!is_array($saved) || (int)$saved['id'] !== $linkId || (int)$saved['projectId'] !== $projectId || (int)$saved['workspaceId'] !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    private function links(): object {
        if (!$this->native->supportsProjectWorkspaceLinks()) {
            throw new ToolFailure('The native project workspace relationship capability is unavailable.');
        }
        return $this->native->projectWorkspaceLinks();
    }

    /** @param Closure():array $effect */
    private static function nativeResult(Closure $effect): array {
        try {
            return $effect();
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')
                || is_a($failure, 'OCA\\ProjectCheck\\Exception\\PermissionDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) {
                throw new ToolFailure($failure->getMessage());
            }
            throw $failure;
        }
    }
}
