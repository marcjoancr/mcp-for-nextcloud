<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Documents;

use Closure;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

final class BudgetCheckProcurementLinks {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function list(array $args, string $uid): array {
        $this->access->managerWorkspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->procurementLinks()->readForDocument(
            $args['workspaceId'], $args['documentId'], $uid, $args['afterId'] ?? 0, $args['limit'] ?? 25,
        ));
    }

    public function linkSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->managerWorkspace($args['workspaceId'], $uid);
        $target = self::target($args);
        $review = self::nativeResult(fn (): array => $this->native->procurementLinks()->previewLink(
            $target['workspaceId'], $target['documentId'], $target['lineId'], $target['allocationId'],
            $uid, $target['orderSheetId'], $target['movementId'],
        ));
        return ['target' => $target, 'requestKey' => $args['requestKey']] + $review;
    }

    public function linkApply(array $state, string $uid): array {
        $target = $state['target'];
        return self::nativeResult(fn (): array => $this->native->procurementLinks()->link(
            $target['workspaceId'], $target['documentId'], $target['lineId'], $target['allocationId'],
            $uid, $target['orderSheetId'], $target['movementId'], $state['previewHash'], $state['requestKey'],
        ));
    }

    public function detachSnapshot(array $args, string $uid, bool $lock): array {
        $this->authorizeDetach($args, $uid, []);
        $review = self::nativeResult(fn (): array => $this->native->procurementLinks()->previewDetach($args['linkId'], $uid));
        return ['target' => ['workspaceId' => $args['workspaceId'], 'linkId' => $args['linkId']],
            'reason' => $args['reason'], 'requestKey' => $args['requestKey']] + $review;
    }

    public function detachApply(array $state, string $uid): array {
        return self::nativeResult(fn (): array => $this->native->procurementLinks()->detach(
            $state['target']['linkId'], $uid, $state['previewHash'], $state['requestKey'], $state['reason'],
        ));
    }

    public function authorizeLink(array $args, string $uid, array $refs): void {
        $this->authorizeWorkspace($args['workspaceId'], $uid, $refs);
        if (isset($refs['budgetcheck_procurement_link_id'])) {
            $current = $this->link($args['workspaceId'], $refs['budgetcheck_procurement_link_id'], $uid);
            foreach (self::target($args) as $key => $value) {
                if (($current[$key] ?? null) !== $value) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
        }
    }

    public function authorizeDetach(array $args, string $uid, array $refs): void {
        $this->authorizeWorkspace($args['workspaceId'], $uid, $refs);
        if (($refs['budgetcheck_procurement_link_id'] ?? $args['linkId']) !== $args['linkId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->link($args['workspaceId'], $args['linkId'], $uid);
    }

    public static function references(array $result): array {
        return ['budgetcheck_workspace_id' => $result['link']['workspaceId'],
            'budgetcheck_procurement_link_id' => $result['link']['id']];
    }

    private function authorizeWorkspace(int $workspaceId, string $uid, array $refs): void {
        $this->access->managerWorkspace($workspaceId, $uid);
        if (($refs['budgetcheck_workspace_id'] ?? $workspaceId) !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    private function link(int $workspaceId, int $linkId, string $uid): array {
        return self::nativeResult(fn (): array => $this->native->procurementLinks()->readLinkForWorkspace($workspaceId, $linkId, $uid))['link'];
    }

    private static function target(array $args): array {
        return array_intersect_key($args, array_fill_keys(['workspaceId', 'documentId', 'lineId', 'allocationId', 'orderSheetId', 'movementId'], true));
    }

    private static function nativeResult(Closure $operation): array {
        try {
            return $operation();
        } catch (\InvalidArgumentException $failure) {
            throw new BeforeEffectFailure($failure->getMessage());
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) {
                throw new BeforeEffectFailure($failure->getMessage());
            }
            throw $failure;
        }
    }
}
