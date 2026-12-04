<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\SnackCheck\Presentation\SnackCheckResult;
use OCA\Mcp\Modules\Check\SnackCheck\Writing\SnackCheckConsumption;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class RecordOwnConsumption implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private SnackCheckConsumption $consumption) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'snackcheck',
            'snackcheck_record_own_consumption',
            'create',
            'Record your own SnackCheck consumption at the default site after confirmation. The plan includes the item, quantity, and charge.',
            [
                'itemId' => ['type' => 'integer', 'minimum' => 1],
                'quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            ['itemId', 'quantity'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->consumption->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return SnackCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->consumption->snapshot(...), $this->consumption->apply(...),
            $this->consumption->authorize(...), $this->consumption->references(...),
        ));
    }
}
