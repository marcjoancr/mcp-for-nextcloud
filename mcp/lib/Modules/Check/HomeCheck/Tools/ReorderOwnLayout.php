<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HomeCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\HomeCheck\Presentation\HomeCheckResult;
use OCA\Mcp\Modules\Check\HomeCheck\Writing\HomeCheckLayoutOrder;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReorderOwnLayout implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private HomeCheckLayoutOrder $layout) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'homecheck', 'homecheck_reorder_own_layout', 'edit',
            'Reorder your saved HomeCheck tiles and synchronize your Nextcloud app menu after confirmation. Use every existing top-level tile ID once.',
            ['tileIds' => [
                'type' => 'array', 'minItems' => 1, 'maxItems' => 100,
                'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 128],
            ]],
            ['tileIds'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->layout->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return HomeCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->layout->snapshot(...), $this->layout->apply(...),
            $this->layout->authorize(...), static fn (): array => [],
        ));
    }
}
