<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Execution;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCP\IDBConnection;

/** Coordinates writes whose native effects and receipt checkpoint share the Nextcloud database transaction. */
final class CheckLocalWrite {
    /** @param Closure(array, string):bool $freshGrant */
    public function __construct(
        private PlanState $states,
        private OperationJournal $journal,
        private IDBConnection $db,
        private Closure $freshGrant,
    ) {}

    /** @param Closure(array, string, bool):array $snapshot checks resource access before reading */
    public function preview(ToolDefinition $tool, array $arguments, string $uid, Closure $snapshot): array {
        $this->assertGrant($tool, $uid);
        return $this->plan($tool, $arguments, $uid, $snapshot($arguments, $uid, false));
    }

    /**
     * @param Closure(array, string, bool):array $snapshot authorized state, optionally locked
     * @param Closure(array, string):array $apply commits neither this transaction nor an external effect
     * @param Closure(array, string, array):void $authorize checks the target and any recorded resource references
     * @param Closure(array):array<string, int> $references result identities prefixed by the tool's module ID
     */
    public function execute(
        ToolDefinition $tool,
        array $arguments,
        string $uid,
        Closure $snapshot,
        Closure $apply,
        Closure $authorize,
        Closure $references,
    ): array {
        PlanState::require($arguments);
        $this->assertGrant($tool, $uid);
        $authorize($arguments, $uid, []);
        $prefix = $tool->module . '_';
        $result = $this->journal->execute($tool->name, $uid, $arguments, function () use (
            $tool, $arguments, $uid, $snapshot, $apply, $authorize, $references, $prefix
        ): array {
            $refs = [];
            return $this->journal->atomicLocal($this->db, function () use (
                $tool, $arguments, $uid, $snapshot, $apply, $references, $prefix, &$refs
            ): array {
                $this->assertGrant($tool, $uid);
                $state = ['action' => $tool->name] + $snapshot($arguments, $uid, true);
                if (!PlanState::matches($this->states->of($tool->name, $uid, $state), $arguments)) {
                    throw new PlanChanged($this->plan($tool, $arguments, $uid, $state));
                }
                $result = $apply($state, $uid);
                $refs = self::ownedReferences($references($result), $prefix);
                $this->journal->checkpoint($refs + ['check_effect_committed' => true]);
                return $result;
            }, function () use ($tool, $arguments, $uid, $authorize, &$refs): void {
                $this->assertGrant($tool, $uid);
                $authorize($arguments, $uid, $refs);
            });
        });

        if (isset($result['operation']['operation_id'])) {
            $refs = self::ownedReferences($this->journal->privateResources($uid, $result['operation']['operation_id']), $prefix);
            $this->assertGrant($tool, $uid);
            $authorize($arguments, $uid, $refs);
            $public = [];
            foreach ($refs as $key => $id) {
                $public[substr($key, strlen($prefix))] = $id;
            }
            $result['operation']['resource_refs'] = $public;
        }
        return $result;
    }

    private function plan(ToolDefinition $tool, array $arguments, string $uid, array $snapshot): array {
        $plan = ['action' => $tool->name] + $snapshot;
        $plan[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $plan);
        return $this->journal->plan($tool->name, $uid, $arguments, $plan);
    }

    private function assertGrant(ToolDefinition $tool, string $uid): void {
        if (!($this->freshGrant)($tool->toArray(), $uid)) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
    }

    private static function ownedReferences(array $refs, string $prefix): array {
        return array_filter(
            $refs,
            static fn (mixed $id, mixed $key): bool => is_string($key) && str_starts_with($key, $prefix)
                && is_int($id) && $id > 0,
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
