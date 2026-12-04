<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckReader;

final class ReadContract implements Tool {
    public function __construct(private ContractCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::build(
            'contractcheck_read_contract',
            'read',
            "Read one visible ContractCheck contract including notice and deadline details.",
            ['id' => ['type' => 'integer', 'minimum' => 1]],
            ['id'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->reader->read($arguments['id'], $context->userId));
    }
}
