<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckCompanyArchive;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class SetCompanyArchived implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private CustomerCheckCompanyArchive $companies) {}

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_set_company_archived',
            'edit',
            'Review whether to archive or restore a CustomerCheck company. The native operation preserves its identity and history.',
            CustomerCheckToolDefinition::company() + ['archived' => ['type' => 'boolean']],
            ['workspaceId', 'companyId', 'archived'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->companies->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->companies->snapshot(...),
            $this->companies->apply(...), $this->companies->authorize(...), $this->companies->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
