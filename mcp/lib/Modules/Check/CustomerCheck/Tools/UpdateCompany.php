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

final class UpdateCompany extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_update_company',
            'edit',
            Translator::t('Update the supplied company fields in CustomerCheck after confirmation.'),
            CustomerCheckToolDefinition::company() + CustomerCheckToolDefinition::companyFields(),
            array_keys(CustomerCheckToolDefinition::company()),
        );
    }
    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planUpdateCompany($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->updateCompany($plan, $userId); }
    protected function afterWrite(array $plan, array $result, string $userId): array { return $this->writes->afterCompanyUpdate($plan, $result, $userId); }
}
