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

final class CompleteActivity extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_complete_activity',
            'edit',
            Translator::t('Mark a CustomerCheck follow-up as complete after confirmation.'),
            CustomerCheckToolDefinition::activity(),
            array_keys(CustomerCheckToolDefinition::activity()),
        );
    }
    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planCompleteActivity($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->completeActivity($plan, $userId); }
}
