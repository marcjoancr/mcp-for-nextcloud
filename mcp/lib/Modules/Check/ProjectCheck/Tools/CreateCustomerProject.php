<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckCustomerProjectOnboarding;

/** Confirmed one-step onboarding for a native customer plus its client project. */
final class CreateCustomerProject implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckCustomerProjectOnboarding $onboarding) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_onboard_customer_project',
            'create',
            'Create a ProjectCheck client project for an explicitly selected existing customer, or create a new ProjectCheck customer and linked project after one confirmation.',
            [
                'customerId' => ['type' => 'integer', 'minimum' => 1],
                'newCustomerName' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'email' => ['type' => 'string', 'maxLength' => 254],
                'phone' => ['type' => 'string', 'maxLength' => 50],
                'address' => ['type' => 'string', 'maxLength' => 500],
                'contactPerson' => ['type' => 'string', 'maxLength' => 100],
                'projectName' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'description' => ['type' => 'string', 'maxLength' => 255],
                'detailedDescription' => ['type' => 'string', 'maxLength' => 65535],
                'totalBudget' => ['type' => 'number', 'minimum' => 0],
                'hourlyRate' => ['type' => 'number', 'minimum' => 0],
                'costRateMode' => ['type' => 'string', 'enum' => ['project', 'employee', 'project_member']],
            ],
            ['projectName'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->onboarding->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->onboarding->snapshot(...),
            $this->onboarding->create(...),
            $this->onboarding->authorize(...),
            $this->onboarding->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
