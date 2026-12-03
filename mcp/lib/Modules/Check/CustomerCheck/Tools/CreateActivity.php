<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class CreateActivity extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_create_activity',
            'create',
            Translator::t('Add a follow-up to a company after confirmation. An email activity records a follow-up.'),
            CustomerCheckToolDefinition::company() + [
                'type' => CustomerCheckToolDefinition::choices(['call', 'email', 'meeting', 'todo']),
                'title' => CustomerCheckToolDefinition::text(255),
                'details' => CustomerCheckToolDefinition::text(4000, true),
                'dueDate' => CustomerCheckToolDefinition::date(),
                'dealId' => CustomerCheckToolDefinition::id(Translator::t('Optional opportunity ID belonging to the company.')),
            ],
            [...array_keys(CustomerCheckToolDefinition::company()), 'type', 'title', 'dueDate'],
        );
    }
    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planCreateActivity($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->createActivity($plan, $userId); }
}
