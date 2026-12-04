<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckUpdates;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class UpdateContract implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ContractCheckUpdates $updates) {}

    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::build('contractcheck_update_contract', 'edit', 'Update an existing ContractCheck contract with revision protection after reviewing the confirmation plan.', [
            'id' => ['type' => 'integer', 'minimum' => 1],
            'revision' => ['type' => 'integer', 'minimum' => 0],
            'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            'refNo' => ['type' => ['string', 'null'], 'maxLength' => 64],
            'endDate' => ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
            'notes' => ['type' => ['string', 'null'], 'maxLength' => 65536],
        ], ['id', 'revision']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->updates->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->updates->snapshot(...), $this->updates->apply(...),
            $this->updates->authorize(...), $this->updates->references(...),
        ));
    }
}
