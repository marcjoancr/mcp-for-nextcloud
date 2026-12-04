<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\NachweisCheck\Presentation\NachweisCheckResult;
use OCA\Mcp\Modules\Check\NachweisCheck\Writing\NachweisCheckTimeEntries;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class RecordOwnTime implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private NachweisCheckTimeEntries $entries) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'nachweischeck',
            'nachweischeck_record_own_time',
            'create',
            'Record your own time on an authorized NachweisCheck work package after confirmation. The native app resolves any applicable rates.',
            [
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'workPackageId' => ['type' => 'integer', 'minimum' => 1],
                'date' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'],
                'minutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                'note' => ['type' => 'string', 'maxLength' => 1000],
            ],
            ['projectId', 'workPackageId', 'date', 'minutes'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->entries->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return NachweisCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->entries->snapshot(...), $this->entries->apply(...),
            $this->entries->authorize(...), $this->entries->references(...),
        ));
    }
}
