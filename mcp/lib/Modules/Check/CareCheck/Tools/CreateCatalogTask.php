<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\CareCheck\Presentation\CareCheckResult;
use OCA\Mcp\Modules\Check\CareCheck\Writing\CareCheckCatalogTasks;
use OCA\Mcp\Modules\Check\CareCheck\Writing\CareCheckCatalogTaskLock;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateCatalogTask implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private CareCheckCatalogTasks $tasks, private CareCheckCatalogTaskLock $locks) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'carecheck', 'carecheck_create_catalog_task', 'create',
            'Create an active global CareCheck task-catalogue entry after confirmation. Native staff access is required. The task becomes available for future care visits; this does not create or change a client visit.',
            [
                'code' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_.-]{1,48}$'],
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 190],
                'requiresQualification' => ['type' => 'string', 'enum' => ['fachkraft', 'hilfskraft', 'betreuer']],
            ],
            ['code', 'label'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->tasks->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return CareCheckResult::structured($this->locks->run($arguments['code'], fn () => $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->tasks->snapshot(...), $this->tasks->apply(...),
            $this->tasks->authorize(...), $this->tasks->references(...),
        )));
    }
}
