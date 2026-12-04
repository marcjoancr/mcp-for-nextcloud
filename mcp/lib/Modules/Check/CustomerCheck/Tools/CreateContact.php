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

final class CreateContact extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_create_contact',
            'create',
            Translator::t('Add a contact to a company in CustomerCheck after confirmation.'),
            CustomerCheckToolDefinition::company() + CustomerCheckToolDefinition::contactFields(),
            [...array_keys(CustomerCheckToolDefinition::company()), 'name'],
        );
    }
    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planCreateContact($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->createContact($plan, $userId); }
}
