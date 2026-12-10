<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Workflows;

use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Confirmation\WriteGate;
use OCA\Mcp\Mcp\Operations\ActorRetired;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;

/** Each effect still has its own native confirmation and durable receipt. */
final class WorkflowSteps {
    public function __construct(private CheckSourceReader $source, private OperationJournal $journal) {}

    public static function input(ToolDefinition $tool, array $exclude = []): array {
        $schema = $tool->inputSchema;
        $exclude = [...$exclude, 'confirm', PlanState::ARGUMENT, 'operation_id'];
        $schema['properties'] = array_diff_key($schema['properties'], array_fill_keys($exclude, true));
        $schema['required'] = array_values(array_diff($schema['required'] ?? [], $exclude));
        return $schema;
    }

    public static function operationId(): array {
        return ['type' => 'string', 'pattern' => '^[0-9a-f]{32}\\.[0-9]{1,12}\\.[0-9a-f]{64}$', 'maxLength' => 110];
    }

    public function preview(ToolDefinition $tool, array $args, string $uid): array {
        if (!WriteGate::isWrite($tool->toArray())) {
            throw new \LogicException('A workflow effect must use a tool with a confirmation plan.');
        }
        $args = array_intersect_key($args, self::input($tool)['properties']);
        $plan = $this->source->read($tool->name, $args, $uid);
        if (($plan['requiresConfirmation'] ?? false) !== true) {
            return ['state' => 'unavailable'];
        }
        return ['state' => 'awaiting_confirmation', 'tool' => $tool->name, 'arguments' => $args, 'plan' => $plan];
    }

    /** The caller must re-authorize the native records before showing a completed effect. */
    public function localReceipt(string $tool, string $id, string $uid): array {
        if (!$this->source->allows($uid, $tool)) {
            return ['state' => 'unavailable'];
        }
        try {
            $receipt = $this->journal->get($uid, $id);
            if (($receipt['tool'] ?? null) !== $tool) {
                return ['state' => 'unavailable'];
            }
            $refs = $this->journal->privateResources($uid, $id);
        } catch (ActorRetired) {
            return ['state' => 'unavailable'];
        }
        if (($refs['check_effect_committed'] ?? false) === true) {
            return ['state' => 'applied', 'privateReferences' => $refs];
        }
        return ['state' => match ($receipt['state']) {
            'running', 'awaiting_user' => 'pending',
            'failed_before_effect' => 'rejected_before_effect',
            default => 'indeterminate',
        }];
    }
}
