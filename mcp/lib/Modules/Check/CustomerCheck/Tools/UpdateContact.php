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

final class UpdateContact extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_update_contact',
            'edit',
            Translator::t('Update the supplied contact fields in CustomerCheck after confirmation.'),
            CustomerCheckToolDefinition::contact() + CustomerCheckToolDefinition::contactFields(),
            array_keys(CustomerCheckToolDefinition::contact()),
        );
    }
    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planUpdateContact($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->updateContact($plan, $userId); }
    protected function afterWrite(array $plan, array $result, string $userId): array { return $this->writes->afterContactWrite($plan, $result, $userId); }
}
