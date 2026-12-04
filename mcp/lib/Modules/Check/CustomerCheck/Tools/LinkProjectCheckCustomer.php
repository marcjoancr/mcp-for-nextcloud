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
use Closure;

final class LinkProjectCheckCustomer extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        $definition = CustomerCheckToolDefinition::build(
            'customercheck_link_projectcheck_customer',
            'edit',
            Translator::t('Link this CustomerCheck company to an existing ProjectCheck customer after confirmation.'),
            CustomerCheckToolDefinition::company() + [
                'existingPcCustomerId' => CustomerCheckToolDefinition::id(Translator::t('Existing ProjectCheck customer ID.')),
            ],
            ['workspaceId', 'companyId', 'existingPcCustomerId'],
        );

        return new ToolDefinition(
            $definition->name,
            $definition->module,
            $definition->operation,
            $definition->description,
            $definition->inputSchema,
            app: 'projectcheck',
            grantAllOf: ['projectcheck' => ['link_customer']],
        );
    }

    protected function snapshot(array $arguments, string $userId, bool $lock): array {
        return $this->writes->planLinkProjectCheckCustomer($arguments, $userId, $lock);
    }

    protected function apply(array $plan, string $userId): array {
        return $this->writes->linkProjectCheckCustomer($plan, $userId);
    }

    protected function authorizationRecheck(): ?Closure {
        return $this->writes->verifyProjectCheckCustomerLink(...);
    }
}
