<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckBillingBatch;

final class ChangeTimeEntryBillingBatch implements WriteTool {
    private const STATUS = ['type' => 'string', 'enum' => ['open', 'invoiced', 'paid', 'excluded']];
    private const ID = ['type' => 'integer', 'minimum' => 1];

    public function __construct(private CheckLocalWrite $writes, private ProjectCheckBillingBatch $batch) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_change_time_entry_billing_batch', 'edit',
            'Review up to 50 exact native time entries in one project and apply their billing status together. An outdated entry prevents the batch from applying. Billing markers do not record cash.',
            ['projectId' => self::ID, 'entries' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 50,
                'items' => ['type' => 'object', 'additionalProperties' => false,
                    'properties' => ['timeEntryId' => self::ID, 'expectedBillingStatus' => self::STATUS],
                    'required' => ['timeEntryId', 'expectedBillingStatus'],
                ],
            ], 'targetBillingStatus' => self::STATUS],
            ['projectId', 'entries', 'targetBillingStatus'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->batch->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->batch->snapshot(...), $this->batch->apply(...), $this->batch->authorize(...), ProjectCheckBillingBatch::references(...));
        $this->batch->publishCommitted($result, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
