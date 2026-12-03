<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\ExpenseCheck\Presentation\ExpenseCheckResult;
use OCA\Mcp\Modules\Check\ExpenseCheck\Reading\ExpenseCheckReader;

final class ListOwnExpenses implements Tool {
    public function __construct(private ExpenseCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return ExpenseCheckToolDefinition::listOwnExpenses();
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ExpenseCheckResult::structured($this->reader->listOwnExpenses($arguments, $context->userId));
    }
}
