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

/** Confirmed, exact-target detach. It never deletes or edits the ProjectCheck customer. */
final class UnlinkProjectCheckCustomer extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        $definition = CustomerCheckToolDefinition::build(
            'customercheck_unlink_projectcheck_customer',
            'edit',
            Translator::t('Review and detach the exact ProjectCheck customer currently linked to this CustomerCheck company. The ProjectCheck customer is retained.'),
            CustomerCheckToolDefinition::company() + [
                'expectedPcCustomerId' => CustomerCheckToolDefinition::id(Translator::t('Exact ProjectCheck customer ID shown in the reviewed link.')),
            ],
            [...array_keys(CustomerCheckToolDefinition::company()), 'expectedPcCustomerId'],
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
        return $this->writes->planUnlinkProjectCheckCustomer($arguments, $userId, $lock);
    }

    protected function apply(array $plan, string $userId): array {
        return $this->writes->unlinkProjectCheckCustomer($plan, $userId);
    }

    protected function authorizationRecheck(): ?Closure {
        return $this->writes->verifyProjectCheckCustomerUnlink(...);
    }
}
