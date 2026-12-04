<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Presentation\MaintenanceCheckResult;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Writing\MaintenanceCheckChecklist;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class SetChecklistResult implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private MaintenanceCheckChecklist $checklist) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('maintenancecheck', 'maintenancecheck_set_checklist_result', 'edit',
            'Record one checklist result on an accessible in-progress MaintenanceCheck work order after review; native visibility and executor permissions apply.', [
                'workOrderId' => ['type' => 'integer', 'minimum' => 1],
                'itemCode' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 96],
                'result' => ['type' => 'string', 'enum' => ['ok', 'fail', 'na']],
                'note' => ['type' => 'string', 'maxLength' => 1024],
            ], ['workOrderId', 'itemCode', 'result']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->checklist->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return MaintenanceCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->checklist->snapshot(...), $this->checklist->apply(...), $this->checklist->authorize(...), $this->checklist->references(...),
        ));
    }
}
