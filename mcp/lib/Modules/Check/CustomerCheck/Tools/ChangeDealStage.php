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

final class ChangeDealStage extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_change_deal_stage',
            'edit',
            Translator::t('Change an opportunity stage after confirmation. CustomerCheck may create automatic follow-ups or cancel open checklist items.'),
            CustomerCheckToolDefinition::deal() + [
                'stage' => CustomerCheckToolDefinition::stage(),
                'lostReasonCode' => CustomerCheckToolDefinition::choices(['price', 'competitor', 'timing', 'no_decision', 'requirements', 'technical', 'internal', 'other']),
                'lostReason' => CustomerCheckToolDefinition::text(4000, true),
            ],
            [...array_keys(CustomerCheckToolDefinition::deal()), 'stage'],
        );
    }
    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planChangeDealStage($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->changeDealStage($plan, $userId); }
}
