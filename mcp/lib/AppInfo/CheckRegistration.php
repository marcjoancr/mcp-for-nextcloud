<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\AppInfo;

use OCA\Mcp\Modules\Check\CustomerCheck;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class CheckRegistration {
    public static function register(IRegistrationContext $context): void {
        $context->registerService(CustomerCheck\Integration\CustomerCheckNativeServices::class,
            static fn (ContainerInterface $c) => new CustomerCheck\Integration\CustomerCheckNativeServices(
                static fn (string $service): object => $c->get($service),
            ));
        $context->registerService(CustomerCheck\Execution\CustomerCheckWriteCoordinator::class, static function (ContainerInterface $c): CustomerCheck\Execution\CustomerCheckWriteCoordinator {
            $grants = $c->get(CustomerCheck\Access\CustomerCheckGrants::class);
            return new CustomerCheck\Execution\CustomerCheckWriteCoordinator(
                $c->get(CustomerCheck\Access\CustomerCheckAccess::class),
                $c->get(\OCA\Mcp\Mcp\Confirmation\PlanState::class),
                $c->get(\OCA\Mcp\Mcp\Operations\OperationJournal::class),
                $c->get(\OCP\IDBConnection::class),
                $grants->allows(...),
            );
        });
        $context->registerService(CustomerCheck\CustomerCheckModule::class,
            static fn (ContainerInterface $c) => new CustomerCheck\CustomerCheckModule([
                'customercheck_list_workspaces' => static fn () => $c->get(CustomerCheck\Tools\ListWorkspaces::class),
                'customercheck_search_companies' => static fn () => $c->get(CustomerCheck\Tools\SearchCompanies::class),
                'customercheck_read_company' => static fn () => $c->get(CustomerCheck\Tools\ReadCompany::class),
                'customercheck_list_contacts' => static fn () => $c->get(CustomerCheck\Tools\ListContacts::class),
                'customercheck_list_deals' => static fn () => $c->get(CustomerCheck\Tools\ListDeals::class),
                'customercheck_list_activities' => static fn () => $c->get(CustomerCheck\Tools\ListActivities::class),
                'customercheck_list_agreements' => static fn () => $c->get(CustomerCheck\Tools\ListAgreements::class),
                'customercheck_create_company' => static fn () => $c->get(CustomerCheck\Tools\CreateCompany::class),
                'customercheck_update_company' => static fn () => $c->get(CustomerCheck\Tools\UpdateCompany::class),
                'customercheck_create_contact' => static fn () => $c->get(CustomerCheck\Tools\CreateContact::class),
                'customercheck_update_contact' => static fn () => $c->get(CustomerCheck\Tools\UpdateContact::class),
                'customercheck_create_deal' => static fn () => $c->get(CustomerCheck\Tools\CreateDeal::class),
                'customercheck_change_deal_stage' => static fn () => $c->get(CustomerCheck\Tools\ChangeDealStage::class),
                'customercheck_create_activity' => static fn () => $c->get(CustomerCheck\Tools\CreateActivity::class),
                'customercheck_complete_activity' => static fn () => $c->get(CustomerCheck\Tools\CompleteActivity::class),
            ], $c->get(CustomerCheck\Access\CustomerCheckAccess::class), $c->get(LoggerInterface::class)));
    }
}
