<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckErrors;
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckResult;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckProjectCustomerLink;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/** Read the shared identity only after both native apps authorize this actor. */
final class ReadProjectCheckCustomerLink implements Tool {
    public function __construct(
        private CustomerCheckAccess $access,
        private CustomerCheckProjectCustomerLink $projectCustomerLink,
    ) {}

    public static function definition(): ToolDefinition {
        $definition = CustomerCheckToolDefinition::build(
            'customercheck_read_projectcheck_customer_link',
            'read',
            Translator::t('Read the ProjectCheck customer linked to this CustomerCheck company. The linked target is returned only when both apps and the target ACL allow it.'),
            CustomerCheckToolDefinition::company(),
            array_keys(CustomerCheckToolDefinition::company()),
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

    public function execute(array $arguments, ToolContext $context): array {
        $uid = $context->userId;
        $workspaceId = $arguments['workspaceId'];
        $this->access->workspace($uid, $workspaceId, 'read');
        return CustomerCheckResult::structured(CustomerCheckErrors::run(function () use ($arguments, $uid, $workspaceId): array {
            $company = $this->access->company($workspaceId, $arguments['companyId']);
            $customerId = (int)($company->getPcCustomerId() ?? 0);
            if ($customerId <= 0) {
                return [
                    'companyId' => (int)$company->getId(),
                    'workspaceId' => $workspaceId,
                    'linkState' => 'not_linked',
                    'projectcheckCustomer' => null,
                ];
            }
            try {
                $customer = $this->projectCustomerLink->visibleCustomer($company, $uid, $customerId);
            } catch (ToolFailure $failure) {
                if ($failure->getMessage() === ToolFailure::NOT_FOUND) {
                    return [
                        'companyId' => (int)$company->getId(),
                        'workspaceId' => $workspaceId,
                        'linkState' => 'not_visible_or_missing',
                        'projectcheckCustomer' => null,
                    ];
                }
                throw $failure;
            }
            return [
                'companyId' => (int)$company->getId(),
                'workspaceId' => $workspaceId,
                'linkState' => 'linked',
                'projectcheckCustomer' => $customer,
            ];
        }));
    }
}
