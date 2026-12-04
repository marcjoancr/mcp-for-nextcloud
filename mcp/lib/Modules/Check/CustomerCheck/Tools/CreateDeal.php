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

final class CreateDeal extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_create_deal',
            'create',
            Translator::t('Open an opportunity in the lead stage after confirmation. Use the existing company and, optionally, one of its contacts.'),
            CustomerCheckToolDefinition::company() + [
                'title' => CustomerCheckToolDefinition::text(255),
                'valueCents' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2147483647, 'description' => Translator::t('Opportunity value in integer cents.')],
                'personId' => CustomerCheckToolDefinition::id(Translator::t('Optional contact ID belonging to the company.')),
                'expectedClose' => CustomerCheckToolDefinition::date(),
                'notes' => CustomerCheckToolDefinition::text(4000, true),
            ],
            [...array_keys(CustomerCheckToolDefinition::company()), 'title'],
        );
    }
    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planCreateDeal($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->createDeal($plan, $userId); }
}
