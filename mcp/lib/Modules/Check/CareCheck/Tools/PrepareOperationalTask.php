<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CareCheck\Presentation\CareCheckResult;
use OCA\Mcp\Modules\Check\CareCheck\Reading\CareCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class PrepareOperationalTask implements Tool {
    public function __construct(private CareCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'carecheck', 'carecheck_prepare_operational_task', 'read',
            'Prepare an unassigned CareCheck operational catalogue task for review by native staff.',
            [
                'code' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_.-]{1,48}$'],
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 190],
            ],
            ['code', 'label'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return CareCheckResult::structured($this->reader->prepareTask($arguments, $context->userId));
    }
}
