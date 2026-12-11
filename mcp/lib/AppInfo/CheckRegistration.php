<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\AppInfo;

use OCA\Mcp\Modules\Check\Access\CheckWriteGrants;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;
use OCA\Mcp\Modules\Check\Reading\CustomerPendingWork;
use OCA\Mcp\Modules\Check\Reading\ProjectPendingWork;
use OCA\Mcp\Mcp\Tools\ToolRegistry;
use OCA\Mcp\Modules\Check\CustomerCheck;
use OCA\Mcp\Modules\Check\ProjectCheck;
use OCA\Mcp\Modules\Check\ContractCheck;
use OCA\Mcp\Modules\Check\InventoryCheck;
use OCA\Mcp\Modules\Check\BudgetCheck;
use OCA\Mcp\Modules\Check\CareCheck;
use OCA\Mcp\Modules\Check\SnackCheck;
use OCA\Mcp\Modules\Check\TourCheck;
use OCA\Mcp\Modules\Check\HomeCheck;
use OCA\Mcp\Modules\Check\AudioCheck;
use OCA\Mcp\Modules\Check\SurveyCheck;
use OCA\Mcp\Modules\Check\HealthCheck;
use OCA\Mcp\Modules\Check\KanzleiCheck;
use OCA\Mcp\Modules\Check\BookingCheck;
use OCA\Mcp\Modules\Check\NachweisCheck;
use OCA\Mcp\Modules\Check\DutyCheck;
use OCA\Mcp\Modules\Check\DefectCheck;
use OCA\Mcp\Modules\Check\ExpenseCheck;
use OCA\Mcp\Modules\Check\TicketCheck;
use OCA\Mcp\Modules\Check\WorkTimeCheck;
use OCA\Mcp\Modules\Check\MaintenanceCheck;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCP\App\IAppManager;
use OCP\IDBConnection;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCA\Mcp\Mcp\Tools\Tool;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class CheckRegistration {
    public static function register(IRegistrationContext $context): void {
        $context->registerService(CheckLocalWrite::class, static fn (ContainerInterface $c) => new CheckLocalWrite(
            $c->get(PlanState::class),
            $c->get(OperationJournal::class),
            $c->get(IDBConnection::class),
            $c->get(CheckWriteGrants::class)->allows(...),
        ));
        $context->registerService(CustomerCheck\Integration\CustomerCheckNativeServices::class,
            static fn (ContainerInterface $c) => new CustomerCheck\Integration\CustomerCheckNativeServices(
                static fn (string $service): object => $c->get($service),
                static fn (string $service): object => \OCP\Server::get($service),
                apps: $c->get(\OCP\App\IAppManager::class),
                db: $c->get(IDBConnection::class),
            ));
        $context->registerService(CustomerCheck\Writing\CustomerCheckProjectCustomerLink::class,
            static fn (ContainerInterface $c) => new CustomerCheck\Writing\CustomerCheckProjectCustomerLink(
                $c->get(CustomerCheck\Integration\CustomerCheckNativeServices::class),
                $c->get(ProjectCheck\Access\ProjectCheckAccess::class)->permits(...),
            ));
        $context->registerService(CustomerCheck\Execution\CustomerCheckWriteCoordinator::class, static function (ContainerInterface $c): CustomerCheck\Execution\CustomerCheckWriteCoordinator {
            $grants = $c->get(CheckWriteGrants::class);
            return new CustomerCheck\Execution\CustomerCheckWriteCoordinator(
                $c->get(CustomerCheck\Access\CustomerCheckAccess::class),
                $c->get(\OCA\Mcp\Mcp\Confirmation\PlanState::class),
                $c->get(\OCA\Mcp\Mcp\Operations\OperationJournal::class),
                $c->get(\OCP\IDBConnection::class),
                $grants->allows(...),
            );
        });
        $context->registerService(CheckSourceReader::class,
            static fn (ContainerInterface $c) => new CheckSourceReader(
                static fn (string $name, array $args, string $uid): array => $c->get(ToolRegistry::class)->call($name, $args, $uid),
                static fn (string $uid, string $name): bool => $c->get(ToolRegistry::class)->allowsTool($uid, $name),
            ));
        $context->registerService(ProjectPendingWork::class,
            static fn (ContainerInterface $c) => new ProjectPendingWork(
                $c->get(CheckSourceReader::class), $c->get(\OCP\IURLGenerator::class),
            ));
        $context->registerService(CustomerPendingWork::class,
            static fn (ContainerInterface $c) => new CustomerPendingWork(
                $c->get(CheckSourceReader::class), $c->get(ProjectPendingWork::class),
                $c->get(\OCP\IURLGenerator::class),
            ));
        $context->registerService(CustomerCheck\Reading\CommercialDossier::class,
            static function (ContainerInterface $c): CustomerCheck\Reading\CommercialDossier {
                $reader = $c->get(CheckSourceReader::class);
                $sources = new CustomerCheck\Reading\CommercialDossierSources(
                    $reader, $c->get(CustomerCheck\Writing\CustomerCheckDossierLinks::class),
                );
                return new CustomerCheck\Reading\CommercialDossier($reader->read(...), $sources->links(...));
            });
        $context->registerService(CustomerCheck\CustomerCheckModule::class,
            static fn (ContainerInterface $c) => new CustomerCheck\CustomerCheckModule([
                'customercheck_list_workspaces' => static fn () => $c->get(CustomerCheck\Tools\ListWorkspaces::class),
                'customercheck_search_companies' => static fn () => $c->get(CustomerCheck\Tools\SearchCompanies::class),
                'customercheck_read_company' => static fn () => $c->get(CustomerCheck\Tools\ReadCompany::class),
                'customercheck_read_commercial_dossier' => static fn () => $c->get(CustomerCheck\Tools\ReadCommercialDossier::class),
                'customercheck_read_customer_pending_work' => static fn () => $c->get(CustomerCheck\Tools\ReadCustomerPendingWork::class),
                'customercheck_read_dossier_link_history' => static fn () => $c->get(CustomerCheck\Tools\ReadDossierLinkHistory::class),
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
                'customercheck_link_projectcheck_customer' => static fn () => $c->get(CustomerCheck\Tools\LinkProjectCheckCustomer::class),
                'customercheck_read_projectcheck_customer_link' => static fn () => $c->get(CustomerCheck\Tools\ReadProjectCheckCustomerLink::class),
                'customercheck_unlink_projectcheck_customer' => static fn () => $c->get(CustomerCheck\Tools\UnlinkProjectCheckCustomer::class),
                'customercheck_read_agreement' => static fn () => $c->get(CustomerCheck\Tools\ReadAgreement::class),
                'customercheck_create_agreement' => static fn () => $c->get(CustomerCheck\Tools\CreateAgreement::class),
                'customercheck_update_agreement' => static fn () => $c->get(CustomerCheck\Tools\UpdateAgreement::class),
                'customercheck_set_company_archived' => static fn () => $c->get(CustomerCheck\Tools\SetCompanyArchived::class),
                'customercheck_read_commercial_terms' => static fn () => $c->get(CustomerCheck\Tools\ReadCommercialTerms::class),
                'customercheck_append_commercial_terms' => static fn () => $c->get(CustomerCheck\Tools\AppendCommercialTerms::class),
                'customercheck_list_commercial_proposals' => static fn () => $c->get(CustomerCheck\Tools\ListCommercialProposals::class),
                'customercheck_read_commercial_proposal' => static fn () => $c->get(CustomerCheck\Tools\ReadCommercialProposal::class),
                'customercheck_create_commercial_proposal' => static fn () => $c->get(CustomerCheck\Tools\CreateCommercialProposal::class),
                'customercheck_append_commercial_proposal_version' => static fn () => $c->get(CustomerCheck\Tools\AppendCommercialProposalVersion::class),
                'customercheck_accept_commercial_proposal_version' => static fn () => $c->get(CustomerCheck\Tools\AcceptCommercialProposalVersion::class),
                'customercheck_read_commercial_proposal_evidence' => static fn () => $c->get(CustomerCheck\Tools\ReadCommercialProposalEvidence::class),
                'customercheck_attach_commercial_proposal_evidence' => static fn () => $c->get(CustomerCheck\Tools\AttachCommercialProposalEvidence::class),
                'customercheck_read_accepted_proposal_project' => static fn () => $c->get(CustomerCheck\Tools\ReadAcceptedProposalProject::class),
                'customercheck_link_accepted_proposal_project' => static fn () => $c->get(CustomerCheck\Tools\LinkAcceptedProposalProject::class),
                'customercheck_detach_accepted_proposal_project' => static fn () => $c->get(CustomerCheck\Tools\DetachAcceptedProposalProject::class),
                'customercheck_link_proposal_opportunity' => static fn () => $c->get(CustomerCheck\Tools\LinkProposalOpportunity::class),
                'customercheck_detach_proposal_opportunity' => static fn () => $c->get(CustomerCheck\Tools\DetachProposalOpportunity::class),
                'customercheck_link_accepted_proposal_contract' => static fn () => $c->get(CustomerCheck\Tools\LinkAcceptedProposalContract::class),
                'customercheck_detach_accepted_proposal_contract' => static fn () => $c->get(CustomerCheck\Tools\DetachAcceptedProposalContract::class),
            ],
                $c->get(CustomerCheck\Access\CustomerCheckAccess::class),
                $c->get(LoggerInterface::class),
                $c->get(CustomerCheck\Integration\CustomerCheckNativeServices::class)->supportsCommercialTerms(...),
                $c->get(CustomerCheck\Integration\CustomerCheckNativeServices::class)->supportsCommercialProposals(...),
                $c->get(CustomerCheck\Integration\CustomerCheckNativeServices::class)->supportsCommercialProposalEvidence(...),
                $c->get(CustomerCheck\Integration\CustomerCheckNativeServices::class)->supportsAcceptedProjectLinks(...),
                $c->get(CustomerCheck\Integration\CustomerCheckNativeServices::class)->supportsDossierLinks(...),
                $c->get(CustomerCheck\Integration\CustomerCheckNativeServices::class)->supportsDossierContracts(...),
            ));

        $context->registerService(ProjectCheck\Integration\ProjectCheckNativeServices::class,
            static fn (ContainerInterface $c) => new ProjectCheck\Integration\ProjectCheckNativeServices(
                $c->get(...), $c->get(\OCP\App\IAppManager::class), $c->get(\OCP\IDBConnection::class),
            ));
        $context->registerService(ProjectCheck\Writing\ProjectCheckTimeEntries::class,
            static fn (ContainerInterface $c) => new ProjectCheck\Writing\ProjectCheckTimeEntries(
                $c->get(ProjectCheck\Access\ProjectCheckAccess::class),
                $c->get(ProjectCheck\Integration\ProjectCheckNativeServices::class),
                $c->get(ProjectCheck\Integration\ProjectCheckTimeEntryLock::class)->acquire(...),
            ));
        $context->registerService(ProjectCheck\Writing\ProjectCheckBillingTransitions::class,
            static fn (ContainerInterface $c) => new ProjectCheck\Writing\ProjectCheckBillingTransitions(
                $c->get(ProjectCheck\Access\ProjectCheckAccess::class),
                $c->get(ProjectCheck\Integration\ProjectCheckNativeServices::class),
                $c->get(ProjectCheck\Integration\ProjectCheckTimeEntryLock::class)->acquire(...),
            ));
        $context->registerService(ProjectCheck\ProjectCheckModule::class,
            static fn (ContainerInterface $c) => new ProjectCheck\ProjectCheckModule(
                self::factories($c, ProjectCheck\ProjectCheckToolCatalog::classes()),
                $c->get(ProjectCheck\Access\ProjectCheckAccess::class),
                $c->get(LoggerInterface::class),
                $c->get(ProjectCheck\Integration\ProjectCheckNativeServices::class)->supportsProjectDetails(...),
                $c->get(ProjectCheck\Integration\ProjectCheckNativeServices::class)->supportsBillingTransitions(...),
                $c->get(ProjectCheck\Integration\ProjectCheckNativeServices::class)->supportsMissingPriceReport(...),
            ));
        $context->registerService(ContractCheck\Integration\ContractCheckNativeServices::class,
            static fn (ContainerInterface $c) => new ContractCheck\Integration\ContractCheckNativeServices($c->get(...)));
        $context->registerService(ContractCheck\Writing\ContractCheckReviewTaskWriter::class,
            static fn (ContainerInterface $c) => new ContractCheck\Writing\ContractCheckReviewTaskWriter(
                $c->get(ContractCheck\Access\ContractCheckAccess::class),
                $c->get(ContractCheck\Reading\ContractCheckReader::class),
                $c->get(\OCA\Mcp\Modules\Tasks\Creation\TaskCreator::class),
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(ContractCheck\Tools\CreateReviewTask::class,
            static fn (ContainerInterface $c) => new ContractCheck\Tools\CreateReviewTask(
                $c->get(ContractCheck\Writing\ContractCheckReviewTaskWriter::class),
            ));
        $context->registerService(ContractCheck\Writing\ContractCheckRenewalTaskWriter::class,
            static fn (ContainerInterface $c) => new ContractCheck\Writing\ContractCheckRenewalTaskWriter(
                $c->get(ContractCheck\Access\ContractCheckAccess::class),
                $c->get(ContractCheck\Writing\StableRenewalTaskDav::class),
                $c->get(ContractCheck\Db\RenewalTaskBindingStore::class),
                $c->get(\OCA\Mcp\Mcp\Confirmation\SharedCollectionNotice::class),
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(IDBConnection::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(ContractCheck\Tools\ManageRenewalTask::class,
            static fn (ContainerInterface $c) => new ContractCheck\Tools\ManageRenewalTask(
                $c->get(ContractCheck\Writing\ContractCheckRenewalTaskWriter::class),
            ));
        $context->registerService(ContractCheck\ContractCheckModule::class,
            static fn (ContainerInterface $c) => new ContractCheck\ContractCheckModule(
                self::factories($c, ContractCheck\ContractCheckToolCatalog::classes()),
                $c->get(ContractCheck\Access\ContractCheckAccess::class),
                $c->get(LoggerInterface::class),
                static fn (): bool => in_array($c->get(IAppManager::class)->getAppVersion(ContractCheck\Integration\ContractCheckNativeServices::APP), [
                    ContractCheck\Integration\ContractCheckNativeServices::COST_PARTY_VERSION,
                    ContractCheck\Integration\ContractCheckNativeServices::BUDGET_DOCUMENT_LINK_VERSION,
                    ContractCheck\Integration\ContractCheckNativeServices::COMMERCIAL_DOSSIER_VERSION,
                ], true),
                static fn (): bool => $c->get(IDBConnection::class)->tableExists('mcp_cc_renewal_tasks'),
                static fn (): bool => in_array($c->get(IAppManager::class)->getAppVersion(BudgetCheck\Integration\BudgetCheckNativeServices::APP), [
                    BudgetCheck\Integration\BudgetCheckNativeServices::CONTRACT_DOCUMENT_LINK_COMPANION_VERSION,
                    BudgetCheck\Integration\BudgetCheckNativeServices::PROCUREMENT_RECEIPT_UI_VERSION,
                    BudgetCheck\Integration\BudgetCheckNativeServices::PROJECT_MARGIN_COMPANION_VERSION,
                    BudgetCheck\Integration\BudgetCheckNativeServices::TRANSACTION_IMPORT_COMPANION_VERSION,
                    BudgetCheck\Integration\BudgetCheckNativeServices::EXPENSE_REIMBURSEMENT_COMPANION_VERSION,
                ], true)
                    && $c->get(IDBConnection::class)->tableExists('cc_budget_doc_links')
                    && $c->get(ContractCheck\Integration\ContractCheckNativeServices::class)->supportsBudgetDocumentLinks(),
            ));
        $context->registerService(InventoryCheck\Integration\InventoryCheckNativeServices::class,
            static fn (ContainerInterface $c) => new InventoryCheck\Integration\InventoryCheckNativeServices($c->get(...)));
        $context->registerService(InventoryCheck\Integration\InventoryCheckDestinationAccess::class,
            static fn (ContainerInterface $c) => new InventoryCheck\Integration\InventoryCheckDestinationAccess(
                static function (string $uid, int $id) use ($c): array {
                    $project = $c->get(ProjectCheck\Access\ProjectCheckAccess::class)->project($uid, $id);
                    return ['id' => (int)$project->getId(), 'label' => (string)$project->getName()];
                },
                static function (string $uid, int $id) use ($c): array {
                    $workOrder = $c->get(MaintenanceCheck\Reading\MaintenanceCheckReader::class)
                        ->readWorkOrder(['workOrderId' => $id], $uid)['workOrder'];
                    return ['id' => (int)$workOrder['id'], 'label' => (string)$workOrder['number']];
                },
            ));
        $context->registerService(InventoryCheck\Tools\ListMovementHistory::class,
            static fn (ContainerInterface $c) => new InventoryCheck\Tools\ListMovementHistory(
                $c->get(InventoryCheck\Reading\InventoryCheckReader::class),
                $c->get(InventoryCheck\Integration\InventoryCheckDestinationAccess::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(InventoryCheck\InventoryCheckModule::class,
            static fn (ContainerInterface $c) => new InventoryCheck\InventoryCheckModule(
                self::factories($c, InventoryCheck\InventoryCheckToolCatalog::classes()),
                $c->get(InventoryCheck\Access\InventoryCheckAccess::class),
                $c->get(LoggerInterface::class),
                static function () use ($c): string {
                    $apps = $c->get(IAppManager::class);
                    if (!in_array($apps->getAppVersion(InventoryCheck\Integration\InventoryCheckNativeServices::APP),
                        [InventoryCheck\Integration\InventoryCheckNativeServices::CYCLE_COUNT_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::ASSETS_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::TRACKED_MOVEMENT_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::TRACKED_STOCK_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::ASSET_LOANS_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::ASSET_FILES_VERSION], true)) {
                        return 'native_extension_required';
                    }
                    return $c->get(InventoryCheck\Integration\InventoryCheckNativeServices::class)->cycleCountStatus();
                },
                static function () use ($c): string {
                    $apps = $c->get(IAppManager::class);
                    if (!in_array($apps->getAppVersion(InventoryCheck\Integration\InventoryCheckNativeServices::APP),
                        [InventoryCheck\Integration\InventoryCheckNativeServices::ASSETS_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::TRACKED_MOVEMENT_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::TRACKED_STOCK_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::ASSET_LOANS_VERSION,
                            InventoryCheck\Integration\InventoryCheckNativeServices::ASSET_FILES_VERSION], true)) {
                        return 'native_extension_required';
                    }
                    return $c->get(InventoryCheck\Integration\InventoryCheckNativeServices::class)->assetStatus();
                },
                $c->get(InventoryCheck\Integration\InventoryCheckNativeServices::class)->trackedStockPageStatus(...),
                $c->get(InventoryCheck\Integration\InventoryCheckNativeServices::class)->assetLoanStatus(...),
                $c->get(InventoryCheck\Integration\InventoryCheckNativeServices::class)->assetFileStatus(...),
            ));
        $context->registerService(BudgetCheck\Integration\BudgetCheckNativeServices::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Integration\BudgetCheckNativeServices($c->get(...)));
        $context->registerService(BudgetCheck\Writing\BudgetCheckWorkspaceSettings::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Writing\BudgetCheckWorkspaceSettings(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(BudgetCheck\Presentation\WorkspaceRecord::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Writing\BudgetCheckCategories::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Writing\BudgetCheckCategories(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Budgets\BudgetCheckTargetManagement::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Budgets\BudgetCheckTargetManagement(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Writing\BudgetCheckRecurringRules::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Writing\BudgetCheckRecurringRules(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Writing\BudgetCheckTargets::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Writing\BudgetCheckTargets(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Debts\InternalDebtOperations::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Debts\InternalDebtOperations(
                $c->get(BudgetCheck\Access\BudgetCheckDebtAccess::class),
                $c->get(BudgetCheck\Debts\InternalDebtStore::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Receipts\BudgetCheckReceiptLinks::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Receipts\BudgetCheckReceiptLinks(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(BudgetCheck\Receipts\BudgetCheckReceiptFiles::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Tools\ListTransactions::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Tools\ListTransactions(
                $c->get(BudgetCheck\Reading\BudgetCheckReader::class),
                $c->get(BudgetCheck\Receipts\BudgetCheckReceiptLinks::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(BudgetCheck\Tools\ListTransactionReceipts::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Tools\ListTransactionReceipts(
                $c->get(BudgetCheck\Receipts\BudgetCheckReceiptLinks::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(BudgetCheck\Tools\ReadProjectOperations::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Tools\ReadProjectOperations(
                $c->get(BudgetCheck\Reading\BudgetCheckReader::class),
                static fn (string $uid, int $id): array => $c->get(ProjectCheck\Reading\ProjectCheckReader::class)->readProject(['projectId' => $id], $uid),
                $c->get(BudgetCheck\Reports\LinkedProjectPeriod::class),
            ));
        $context->registerService(BudgetCheck\Reports\ProjectMarginReview::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Reports\ProjectMarginReview(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(BudgetCheck\ProjectWorkspaceLinks\BudgetCheckProjectWorkspaceLinks::class),
                $c->get(BudgetCheck\Reading\BudgetCheckReader::class),
                $c->get(BudgetCheck\Reports\ProjectMarginSources::class),
                $c->get(\OCP\AppFramework\Utility\ITimeFactory::class),
                $c->get(ProjectCheck\Access\ProjectCheckAccess::class)->requireProjectEditor(...),
            ));
        $context->registerService(BudgetCheck\Reports\LinkedProjectPeriod::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Reports\LinkedProjectPeriod(
                $c->get(BudgetCheck\ProjectWorkspaceLinks\BudgetCheckProjectWorkspaceLinks::class),
                $c->get(BudgetCheck\Reading\BudgetCheckReader::class),
                static fn (array $scope, string $uid): array => $c->get(ProjectCheck\Reading\ProjectCheckReader::class)->listProjectTimeEntries($scope, $uid),
                $c->get(BudgetCheck\Reports\ProjectDocumentEvidence::class),
                $c->get(BudgetCheck\Reports\ProjectMarginReview::class),
            ));
        $context->registerService(BudgetCheck\Treasury\BudgetCheckTreasury::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Treasury\BudgetCheckTreasury(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Treasury\StatementSourceFile::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Treasury\StatementSourceFile(
                $c->get(\OCP\Files\IRootFolder::class),
                $c->get(\OCA\Mcp\Access\ResourceScope\FilesAccessGuard::class),
            ));
        $context->registerService(BudgetCheck\Treasury\BudgetCheckStatements::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Treasury\BudgetCheckStatements(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(BudgetCheck\Treasury\StatementSourceFile::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Documents\BudgetCheckEconomicDocuments::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Documents\BudgetCheckEconomicDocuments(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(BudgetCheck\Receipts\BudgetCheckReceiptFiles::class),
                $c->get(IDBConnection::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(BudgetCheck\Documents\BudgetCheckCounterparties::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Documents\BudgetCheckCounterparties(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\AnnualPlans\BudgetCheckAnnualPlans::class,
            static fn (ContainerInterface $c) => new BudgetCheck\AnnualPlans\BudgetCheckAnnualPlans(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(IDBConnection::class),
            ));
        $context->registerService(BudgetCheck\Reports\BudgetCheckPendingWork::class,
            static fn (ContainerInterface $c) => new BudgetCheck\Reports\BudgetCheckPendingWork(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
                $c->get(BudgetCheck\Debts\InternalDebtOperations::class),
                $c->get(BudgetCheck\Documents\BudgetCheckEconomicDocuments::class),
                $c->get(BudgetCheck\Reading\BudgetCheckReader::class),
                $c->get(BudgetCheck\Receipts\BudgetCheckReceiptLinks::class),
                $c->get(BudgetCheck\AnnualPlans\BudgetCheckAnnualPlans::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(BudgetCheck\ProjectWorkspaceLinks\BudgetCheckProjectWorkspaceLinks::class,
            static fn (ContainerInterface $c) => new BudgetCheck\ProjectWorkspaceLinks\BudgetCheckProjectWorkspaceLinks(
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class),
            ));
        $context->registerService(BudgetCheck\BudgetCheckModule::class,
            static fn (ContainerInterface $c) => new BudgetCheck\BudgetCheckModule(
                self::factories($c, BudgetCheck\BudgetCheckToolCatalog::classes()),
                $c->get(BudgetCheck\Access\BudgetCheckAccess::class),
                $c->get(LoggerInterface::class),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->supportsFileReferences(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->supportsInternalDebts(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->internalDebtStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->fileReferenceStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->partnerBalanceStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->expenseSplitStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->amountRevisionStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->occurrenceHistoryStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->treasuryStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->statementStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->economicDocumentStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->annualPlanStatus(...),
                static function () use ($c): string {
                    $apps = $c->get(IAppManager::class);
                    if (!in_array($apps->getAppVersion(BudgetCheck\Integration\BudgetCheckNativeServices::APP), [
                        BudgetCheck\Integration\BudgetCheckNativeServices::PROJECT_LINKS_COMPANION_VERSION,
                        BudgetCheck\Integration\BudgetCheckNativeServices::MONTH_CLOSE_COMPANION_VERSION,
                        BudgetCheck\Integration\BudgetCheckNativeServices::CONTRACT_DOCUMENT_LINK_COMPANION_VERSION,
                        BudgetCheck\Integration\BudgetCheckNativeServices::PROCUREMENT_RECEIPT_UI_VERSION,
                        BudgetCheck\Integration\BudgetCheckNativeServices::PROJECT_MARGIN_COMPANION_VERSION,
                        BudgetCheck\Integration\BudgetCheckNativeServices::TRANSACTION_IMPORT_COMPANION_VERSION,
                        BudgetCheck\Integration\BudgetCheckNativeServices::EXPENSE_REIMBURSEMENT_COMPANION_VERSION,
                    ], true)
                        || !in_array($apps->getAppVersion(ProjectCheck\Integration\ProjectCheckNativeServices::APP), [
                        ProjectCheck\Integration\ProjectCheckNativeServices::PROJECT_LINKS_VERSION,
                        ProjectCheck\Integration\ProjectCheckNativeServices::BILLING_TRANSITION_VERSION,
                    ], true)) {
                        return 'native_extension_required';
                    }
                    return $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->projectWorkspaceLinkStatus();
                },
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->monthlyCloseStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->economicIntakeStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->statementChainStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->cashCommitmentStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->procurementLinkStatus(...),
                $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->projectMarginStatus(...),
                $c->get(BudgetCheck\Import\BudgetCheckTransactionImport::class)->nativeStatus(...),
                static fn (): string => $c->get(BudgetCheck\Integration\BudgetCheckNativeServices::class)->reimbursementLinkStatus(
                    $c->get(IAppManager::class)->getAppVersion(ExpenseCheck\Integration\ExpenseCheckNativeServices::APP),
                ),
            ));
        $context->registerService(MaintenanceCheck\Integration\MaintenanceCheckNativeServices::class,
            static fn (ContainerInterface $c) => new MaintenanceCheck\Integration\MaintenanceCheckNativeServices($c->get(...)));
        $context->registerService(MaintenanceCheck\Writing\MaintenanceCheckPhotoAttachment::class,
            static fn (ContainerInterface $c) => new MaintenanceCheck\Writing\MaintenanceCheckPhotoAttachment(
                $c->get(MaintenanceCheck\Access\MaintenanceCheckAccess::class),
                $c->get(MaintenanceCheck\Integration\MaintenanceCheckNativeServices::class),
                $c->get(\OCP\Files\IRootFolder::class),
                $c->get(\OCA\Mcp\Access\ResourceScope\FilesAccessGuard::class),
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(MaintenanceCheck\MaintenanceCheckModule::class,
            static fn (ContainerInterface $c) => new MaintenanceCheck\MaintenanceCheckModule(
                self::factories($c, MaintenanceCheck\MaintenanceCheckToolCatalog::classes()),
                $c->get(MaintenanceCheck\Access\MaintenanceCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(WorkTimeCheck\Integration\WorkTimeCheckNativeServices::class,
            static fn (ContainerInterface $c) => new WorkTimeCheck\Integration\WorkTimeCheckNativeServices($c->get(...)));
        $context->registerService(WorkTimeCheck\Writing\WorkTimeCheckAbsenceRequests::class,
            static fn (ContainerInterface $c) => new WorkTimeCheck\Writing\WorkTimeCheckAbsenceRequests(
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(WorkTimeCheck\Access\WorkTimeCheckAccess::class),
                $c->get(WorkTimeCheck\Integration\WorkTimeCheckNativeServices::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(WorkTimeCheck\Writing\WorkTimeCheckCorrections::class,
            static fn (ContainerInterface $c) => new WorkTimeCheck\Writing\WorkTimeCheckCorrections(
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(WorkTimeCheck\Access\WorkTimeCheckAccess::class),
                $c->get(WorkTimeCheck\Integration\WorkTimeCheckNativeServices::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(WorkTimeCheck\WorkTimeCheckModule::class,
            static fn (ContainerInterface $c) => new WorkTimeCheck\WorkTimeCheckModule(
                self::factories($c, WorkTimeCheck\WorkTimeCheckToolCatalog::classes()),
                $c->get(WorkTimeCheck\Access\WorkTimeCheckAccess::class),
                $c->get(LoggerInterface::class),
                $c->get(WorkTimeCheck\Access\WorkTimeCheckAccess::class)->supportsOwnCorrectionRequests(...),
            ));
        $context->registerService(TicketCheck\Integration\TicketCheckNativeServices::class,
            static fn (ContainerInterface $c) => new TicketCheck\Integration\TicketCheckNativeServices($c->get(...)));
        $context->registerService(TicketCheck\Writing\TicketCheckAssignments::class,
            static fn (ContainerInterface $c) => new TicketCheck\Writing\TicketCheckAssignments(
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(TicketCheck\Access\TicketCheckAccess::class),
                $c->get(TicketCheck\Integration\TicketCheckNativeServices::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(TicketCheck\TicketCheckModule::class,
            static fn (ContainerInterface $c) => new TicketCheck\TicketCheckModule(
                self::factories($c, TicketCheck\TicketCheckToolCatalog::classes()),
                $c->get(TicketCheck\Access\TicketCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(DefectCheck\Integration\DefectCheckNativeServices::class,
            static fn (ContainerInterface $c) => new DefectCheck\Integration\DefectCheckNativeServices($c->get(...)));
        $context->registerService(DefectCheck\Writing\DefectCheckSubmissions::class,
            static fn (ContainerInterface $c) => new DefectCheck\Writing\DefectCheckSubmissions(
                $c->get(DefectCheck\Access\DefectCheckAccess::class),
                $c->get(TicketCheck\Access\TicketCheckAccess::class),
                $c->get(DefectCheck\Reading\DefectCheckReader::class),
                $c->get(DefectCheck\Integration\DefectCheckNativeServices::class),
                $c->get(\OCP\IRequest::class),
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(DefectCheck\DefectCheckModule::class,
            static fn (ContainerInterface $c) => new DefectCheck\DefectCheckModule(
                self::factories($c, DefectCheck\DefectCheckToolCatalog::classes()),
                $c->get(DefectCheck\Access\DefectCheckAccess::class),
                $c->get(LoggerInterface::class),
                $c->get(DefectCheck\Integration\DefectCheckNativeServices::class)->canSubmit(...),
            ));
        $context->registerService(ExpenseCheck\Integration\ExpenseCheckNativeServices::class,
            static fn (ContainerInterface $c) => new ExpenseCheck\Integration\ExpenseCheckNativeServices($c->get(...)));
        $context->registerService(ExpenseCheck\Reading\ProjectExpenseTotalsReader::class,
            static fn (ContainerInterface $c) => new ExpenseCheck\Reading\ProjectExpenseTotalsReader(
                $c->get(ExpenseCheck\Access\ExpenseCheckAccess::class),
                $c->get(ProjectCheck\Access\ProjectCheckAccess::class),
                $c->get(ExpenseCheck\Integration\ExpenseCheckNativeServices::class),
            ));
        $context->registerService(ExpenseCheck\Writing\ExpenseCheckReceiptFiling::class,
            static fn (ContainerInterface $c) => new ExpenseCheck\Writing\ExpenseCheckReceiptFiling(
                $c->get(ExpenseCheck\Access\ExpenseCheckAccess::class),
                $c->get(ExpenseCheck\Integration\ExpenseCheckNativeServices::class),
                $c->get(\OCP\Files\IRootFolder::class),
                $c->get(\OCA\Mcp\Access\ResourceScope\FilesAccessGuard::class),
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(ExpenseCheck\ExpenseCheckModule::class,
            static fn (ContainerInterface $c) => new ExpenseCheck\ExpenseCheckModule(
                self::factories($c, ExpenseCheck\ExpenseCheckToolCatalog::classes()),
                $c->get(ExpenseCheck\Access\ExpenseCheckAccess::class),
                $c->get(LoggerInterface::class),
                $c->get(ExpenseCheck\Integration\ExpenseCheckNativeServices::class)->projectTotalsStatus(...),
            ));
        $context->registerService(DutyCheck\Integration\DutyCheckNativeServices::class,
            static fn (ContainerInterface $c) => new DutyCheck\Integration\DutyCheckNativeServices($c->get(...)));
        $context->registerService(DutyCheck\DutyCheckModule::class,
            static fn (ContainerInterface $c) => new DutyCheck\DutyCheckModule(
                self::factories($c, DutyCheck\DutyCheckToolCatalog::classes()),
                $c->get(DutyCheck\Access\DutyCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(NachweisCheck\Integration\NachweisCheckNativeServices::class,
            static fn (ContainerInterface $c) => new NachweisCheck\Integration\NachweisCheckNativeServices($c->get(...)));
        $context->registerService(NachweisCheck\NachweisCheckModule::class,
            static fn (ContainerInterface $c) => new NachweisCheck\NachweisCheckModule(
                self::factories($c, NachweisCheck\NachweisCheckToolCatalog::classes()),
                $c->get(NachweisCheck\Access\NachweisCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(BookingCheck\Integration\BookingCheckNativeServices::class,
            static fn (ContainerInterface $c) => new BookingCheck\Integration\BookingCheckNativeServices($c->get(...)));
        $context->registerService(BookingCheck\BookingCheckModule::class,
            static fn (ContainerInterface $c) => new BookingCheck\BookingCheckModule(
                self::factories($c, BookingCheck\BookingCheckToolCatalog::classes()),
                $c->get(BookingCheck\Access\BookingCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(KanzleiCheck\Integration\KanzleiCheckNativeServices::class,
            static fn (ContainerInterface $c) => new KanzleiCheck\Integration\KanzleiCheckNativeServices($c->get(...)));
        $context->registerService(KanzleiCheck\KanzleiCheckModule::class,
            static fn (ContainerInterface $c) => new KanzleiCheck\KanzleiCheckModule(
                self::factories($c, KanzleiCheck\KanzleiCheckToolCatalog::classes()),
                $c->get(KanzleiCheck\Access\KanzleiCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(HealthCheck\Integration\HealthCheckNativeServices::class,
            static fn (ContainerInterface $c) => new HealthCheck\Integration\HealthCheckNativeServices($c->get(...)));
        $context->registerService(HealthCheck\HealthCheckModule::class,
            static fn (ContainerInterface $c) => new HealthCheck\HealthCheckModule(
                self::factories($c, HealthCheck\HealthCheckToolCatalog::classes()),
                $c->get(HealthCheck\Access\HealthCheckAccess::class),
                $c->get(LoggerInterface::class),
                $c->get(HealthCheck\Integration\HealthCheckNativeServices::class)->supportsTimedMutes(...),
            ));
        $context->registerService(SurveyCheck\Integration\SurveyCheckNativeServices::class,
            static fn (ContainerInterface $c) => new SurveyCheck\Integration\SurveyCheckNativeServices($c->get(...)));
        $context->registerService(SurveyCheck\SurveyCheckModule::class,
            static fn (ContainerInterface $c) => new SurveyCheck\SurveyCheckModule(
                self::factories($c, SurveyCheck\SurveyCheckToolCatalog::classes()),
                $c->get(SurveyCheck\Access\SurveyCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(AudioCheck\Integration\AudioCheckNativeServices::class,
            static fn (ContainerInterface $c) => new AudioCheck\Integration\AudioCheckNativeServices($c->get(...)));
        $context->registerService(AudioCheck\AudioCheckModule::class,
            static fn (ContainerInterface $c) => new AudioCheck\AudioCheckModule(
                self::factories($c, AudioCheck\AudioCheckToolCatalog::classes()),
                $c->get(AudioCheck\Access\AudioCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(HomeCheck\Integration\HomeCheckNativeServices::class,
            static fn (ContainerInterface $c) => new HomeCheck\Integration\HomeCheckNativeServices($c->get(...)));
        $context->registerService(HomeCheck\HomeCheckModule::class,
            static fn (ContainerInterface $c) => new HomeCheck\HomeCheckModule(
                self::factories($c, HomeCheck\HomeCheckToolCatalog::classes()),
                $c->get(HomeCheck\Access\HomeCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(TourCheck\Integration\TourCheckNativeServices::class,
            static fn (ContainerInterface $c) => new TourCheck\Integration\TourCheckNativeServices($c->get(...)));
        $context->registerService(TourCheck\Writing\TourCheckIncidentSubmission::class,
            static fn (ContainerInterface $c) => new TourCheck\Writing\TourCheckIncidentSubmission(
                $c->get(TourCheck\Access\TourCheckAccess::class),
                $c->get(TourCheck\Integration\TourCheckNativeServices::class),
                $c->get(PlanState::class),
                $c->get(OperationJournal::class),
                $c->get(CheckWriteGrants::class)->allows(...),
            ));
        $context->registerService(TourCheck\TourCheckModule::class,
            static fn (ContainerInterface $c) => new TourCheck\TourCheckModule(
                self::factories($c, TourCheck\TourCheckToolCatalog::classes()),
                $c->get(TourCheck\Access\TourCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(SnackCheck\Integration\SnackCheckNativeServices::class,
            static fn (ContainerInterface $c) => new SnackCheck\Integration\SnackCheckNativeServices($c->get(...)));
        $context->registerService(SnackCheck\SnackCheckModule::class,
            static fn (ContainerInterface $c) => new SnackCheck\SnackCheckModule(
                self::factories($c, SnackCheck\SnackCheckToolCatalog::classes()),
                $c->get(SnackCheck\Access\SnackCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
        $context->registerService(CareCheck\Integration\CareCheckNativeServices::class,
            static fn (ContainerInterface $c) => new CareCheck\Integration\CareCheckNativeServices($c->get(...)));
        $context->registerService(CareCheck\CareCheckModule::class,
            static fn (ContainerInterface $c) => new CareCheck\CareCheckModule(
                self::factories($c, CareCheck\CareCheckToolCatalog::classes()),
                $c->get(CareCheck\Access\CareCheckAccess::class),
                $c->get(LoggerInterface::class),
            ));
    }

    /** @param list<class-string<Tool>> $classes
     * @return array<string, \Closure():Tool>
     */
    private static function factories(ContainerInterface $services, array $classes): array {
        $factories = [];
        foreach ($classes as $class) {
            $factories[$class::definition()->name] = static fn (): Tool => $services->get($class);
        }
        return $factories;
    }
}
