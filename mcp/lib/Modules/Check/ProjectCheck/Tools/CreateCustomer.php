<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\{ToolContext, ToolDefinition, WriteTool};
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckCustomers;

final class CreateCustomer implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckCustomers $customers) {}
    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build('projectcheck_create_customer', 'create', 'Create a ProjectCheck customer using native permissions and validation after confirmation.', [
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
            'email' => ['type' => 'string', 'maxLength' => 254],
            'phone' => ['type' => 'string', 'maxLength' => 50],
            'address' => ['type' => 'string', 'maxLength' => 500],
            'contactPerson' => ['type' => 'string', 'maxLength' => 100],
        ], ['name']);
    }
    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->customers->snapshot(...));
    }
    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->customers->snapshot(...), $this->customers->create(...), $this->customers->authorize(...), $this->customers->references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
