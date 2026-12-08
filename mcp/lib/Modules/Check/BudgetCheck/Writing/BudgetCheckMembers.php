<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

/** Performs manager-authorized membership changes through BudgetCheck's native service. */
final class BudgetCheckMembers {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function list(array $arguments, string $uid): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->native->workspaces()->getForUser($workspaceId, $uid);
        $members = $this->native->workspaces()->listMembers($workspaceId, $uid);
        return [
            'workspaceId' => $workspaceId,
            'workspaceName' => (string)$workspace['name'],
            'members' => array_map(static fn (array $member): array => array_intersect_key($member, array_flip([
                'id', 'type', 'userId', 'displayName', 'role', 'groupId', 'exists', 'memberCount', 'enabled',
            ])), $members),
        ];
    }

    public function addSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->access->managerWorkspace((int)$arguments['workspaceId'], $uid);
        $memberUid = trim((string)$arguments['userId']);
        if ($memberUid === '' || $memberUid === $uid) {
            throw new \InvalidArgumentException('Choose another existing Nextcloud user.');
        }
        if (!in_array($arguments['role'], ['manager', 'contributor', 'viewer'], true)) {
            throw new \InvalidArgumentException('Choose a supported BudgetCheck role.');
        }
        return [
            'target' => ['workspaceId' => (int)$workspace['id'], 'workspaceName' => (string)$workspace['name']],
            'after' => ['userId' => $memberUid, 'role' => $arguments['role']],
        ];
    }

    public function add(array $state, string $uid): array {
        $workspaceId = (int)$state['target']['workspaceId'];
        $members = $this->native->workspaces()->addMember($workspaceId, $uid, $state['after']);
        $member = $this->findUserMember($workspaceId, $uid, (string)$state['after']['userId'], $members);
        return ['workspaceId' => $workspaceId, 'member' => [
            'id' => (int)$member['id'],
            'userId' => (string)$member['userId'],
            'role' => (string)$member['role'],
        ]];
    }

    public function updateSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $memberId = (int)$arguments['memberId'];
        $member = $this->findUserMember($workspaceId, $uid, $memberId);
        if (!in_array($arguments['role'], ['manager', 'contributor', 'viewer'], true)) {
            throw new \InvalidArgumentException('Choose a supported BudgetCheck role.');
        }
        if ($member['userId'] === $uid && $arguments['role'] !== 'manager') {
            throw new \InvalidArgumentException('A manager cannot demote their own membership through the MCP.');
        }
        return [
            'target' => ['workspaceId' => $workspaceId, 'workspaceName' => (string)$workspace['name'], 'memberId' => $memberId],
            'before' => ['userId' => (string)$member['userId'], 'role' => (string)$member['role']],
            'after' => ['role' => $arguments['role']],
        ];
    }

    public function update(array $state, string $uid): array {
        $memberId = (int)$state['target']['memberId'];
        $members = $this->native->workspaces()->updateMember($memberId, $uid, ['role' => $state['after']['role']]);
        $member = $this->findUserMember((int)$state['target']['workspaceId'], $uid, (string)$state['before']['userId'], $members);
        return ['workspaceId' => (int)$state['target']['workspaceId'], 'member' => [
            'id' => $memberId,
            'userId' => (string)$member['userId'],
            'role' => (string)$member['role'],
        ]];
    }

    public function removeSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $memberId = (int)$arguments['memberId'];
        $member = $this->findUserMember($workspaceId, $uid, $memberId);
        if ($member['userId'] === $uid) {
            throw new \InvalidArgumentException('A manager cannot remove their own membership through the MCP.');
        }
        return [
            'target' => ['workspaceId' => $workspaceId, 'workspaceName' => (string)$workspace['name'], 'memberId' => $memberId],
            'before' => ['userId' => (string)$member['userId'], 'role' => (string)$member['role']],
        ];
    }

    public function remove(array $state, string $uid): array {
        $memberId = (int)$state['target']['memberId'];
        $this->native->workspaces()->removeMember($memberId, $uid);
        return ['workspaceId' => (int)$state['target']['workspaceId'], 'removedMemberId' => $memberId, 'removedType' => 'user'];
    }

    public function addGroupSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->access->managerWorkspace((int)$arguments['workspaceId'], $uid);
        $groupId = trim((string)$arguments['groupId']);
        if ($groupId === '') {
            throw new \InvalidArgumentException('Choose an existing Nextcloud group.');
        }
        if (!in_array($arguments['role'], ['contributor', 'viewer'], true)) {
            throw new \InvalidArgumentException('Groups can receive the contributor or viewer role.');
        }
        return [
            'target' => ['workspaceId' => (int)$workspace['id'], 'workspaceName' => (string)$workspace['name']],
            'after' => ['groupId' => $groupId, 'role' => $arguments['role']],
        ];
    }

    public function addGroup(array $state, string $uid): array {
        $workspaceId = (int)$state['target']['workspaceId'];
        $groupId = (string)$state['after']['groupId'];
        $members = $this->native->workspaces()->addGroupMember($workspaceId, $uid, $state['after']);
        $member = $this->findGroupMember($workspaceId, $uid, $groupId, $members);
        return ['workspaceId' => $workspaceId, 'member' => [
            'id' => (int)$member['id'], 'type' => 'group', 'groupId' => $groupId, 'role' => (string)$member['role'],
        ]];
    }

    public function updateGroupSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $memberId = (int)$arguments['memberId'];
        $member = $this->findGroupMember($workspaceId, $uid, $memberId);
        if (!in_array($arguments['role'], ['contributor', 'viewer'], true)) {
            throw new \InvalidArgumentException('Groups can receive the contributor or viewer role.');
        }
        return [
            'target' => ['workspaceId' => $workspaceId, 'workspaceName' => (string)$workspace['name'], 'memberId' => $memberId],
            'before' => ['groupId' => (string)$member['groupId'], 'role' => (string)$member['role']],
            'after' => ['role' => $arguments['role']],
        ];
    }

    public function updateGroup(array $state, string $uid): array {
        $memberId = (int)$state['target']['memberId'];
        $members = $this->native->workspaces()->updateGroupMember($memberId, $uid, $state['after']);
        $member = $this->findGroupMember((int)$state['target']['workspaceId'], $uid, $memberId, $members);
        return ['workspaceId' => (int)$state['target']['workspaceId'], 'member' => [
            'id' => $memberId, 'type' => 'group', 'groupId' => (string)$member['groupId'], 'role' => (string)$member['role'],
        ]];
    }

    public function removeGroupSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $memberId = (int)$arguments['memberId'];
        $member = $this->findGroupMember($workspaceId, $uid, $memberId);
        return [
            'target' => ['workspaceId' => $workspaceId, 'workspaceName' => (string)$workspace['name'], 'memberId' => $memberId],
            'before' => ['groupId' => (string)$member['groupId'], 'role' => (string)$member['role']],
        ];
    }

    public function removeGroup(array $state, string $uid): array {
        $memberId = (int)$state['target']['memberId'];
        $this->native->workspaces()->removeGroupMember($memberId, $uid);
        return ['workspaceId' => (int)$state['target']['workspaceId'], 'removedMemberId' => $memberId, 'removedType' => 'group'];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $workspaceId = (int)($privateRefs['budgetcheck_workspace_id'] ?? $arguments['workspaceId']);
        if ($workspaceId !== (int)$arguments['workspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
        if (isset($privateRefs['budgetcheck_member_id'])) {
            $this->findUserMember($workspaceId, $uid, $privateRefs['budgetcheck_member_id']);
        }
        if (isset($privateRefs['budgetcheck_group_member_id'])) {
            $this->findGroupMember($workspaceId, $uid, $privateRefs['budgetcheck_group_member_id']);
        }
    }

    public function references(array $result): array {
        $workspaceId = $result['workspaceId'] ?? null;
        $memberId = $result['member']['id'] ?? $result['removedMemberId'] ?? null;
        if (!is_int($workspaceId) || $workspaceId < 1) {
            throw new \LogicException('BudgetCheck did not return valid member references.');
        }
        if (isset($result['removedType'])) {
            return ['budgetcheck_workspace_id' => $workspaceId];
        }
        if (!is_int($memberId) || $memberId < 1) {
            throw new \LogicException('BudgetCheck did not return valid member references.');
        }
        $type = $result['member']['type'] ?? $result['removedType'] ?? 'user';
        return ['budgetcheck_workspace_id' => $workspaceId, $type === 'group' ? 'budgetcheck_group_member_id' : 'budgetcheck_member_id' => $memberId];
    }

    private function findUserMember(int $workspaceId, string $uid, int|string $identity, ?array $knownMembers = null): array {
        foreach ($knownMembers ?? $this->native->workspaces()->listMembers($workspaceId, $uid) as $member) {
            if (($member['type'] ?? 'user') === 'user'
                && ((int)($member['id'] ?? 0) === $identity || (string)($member['userId'] ?? '') === (string)$identity)) {
                return $member;
            }
        }
        throw new ToolFailure(ToolFailure::NOT_FOUND);
    }

    private function findGroupMember(int $workspaceId, string $uid, int|string $identity, ?array $knownMembers = null): array {
        foreach ($knownMembers ?? $this->native->workspaces()->listMembers($workspaceId, $uid) as $member) {
            if (($member['type'] ?? null) === 'group'
                && ((int)($member['id'] ?? 0) === $identity || (string)($member['groupId'] ?? '') === (string)$identity)) {
                return $member;
            }
        }
        throw new ToolFailure(ToolFailure::NOT_FOUND);
    }
}
