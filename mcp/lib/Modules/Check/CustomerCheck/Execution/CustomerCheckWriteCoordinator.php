<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Execution;

use Closure;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckRecords;
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckResult;
use OCP\IDBConnection;

final class CustomerCheckWriteCoordinator {
    /** @param Closure(array, string):bool $freshGrant */
    public function __construct(
        private CustomerCheckAccess $access,
        private PlanState $states,
        private OperationJournal $journal,
        private IDBConnection $db,
        private Closure $freshGrant,
    ) {}

    /** @param Closure(array, string, bool):array $snapshot */
    public function preview(ToolDefinition $tool, array $arguments, string $userId, Closure $snapshot): array {
        $this->assertGrant($tool->toArray(), $userId);
        $plan = ['action' => $tool->name] + $snapshot($arguments, $userId, false);
        return $this->previewPlan($tool->name, $arguments, $userId, $plan);
    }

    /**
     * @param Closure(array, string, bool):array $snapshot
     * @param Closure(array, string):array $apply
     * @param Closure(array, array, string):array $afterWrite
     * @param Closure(array, string):void|null $authorizationRecheck
     */
    public function execute(
        ToolDefinition $tool,
        array $arguments,
        string $userId,
        Closure $snapshot,
        Closure $apply,
        Closure $afterWrite,
        ?Closure $authorizationRecheck = null,
    ): array {
        $name = $tool->name;
        $definition = $tool->toArray();
        PlanState::require($arguments);
        $this->assertGrant($definition, $userId);
        $workspaceId = $arguments['workspaceId'];
        $this->access->verifyReceipt($userId, $workspaceId, $arguments['companyId'] ?? null);
        $result = $this->journal->execute($name, $userId, $arguments, function () use ($name, $definition, $arguments, $userId, $snapshot, $apply, $afterWrite, $authorizationRecheck): array {
            $plan = [];
            $result = $this->journal->atomicLocal($this->db, function () use ($name, $definition, $arguments, $userId, $snapshot, $apply, &$plan): array {
                $this->assertGrant($definition, $userId);
                try {
                    $plan = ['action' => $name] + $snapshot($arguments, $userId, true);
                    if (!PlanState::matches($this->states->of($name, $userId, $plan), $arguments)) {
                        throw new PlanChanged($this->previewPlan($name, $arguments, $userId, $plan, changed: true));
                    }
                    $result = $apply($plan, $userId);
                } catch (ToolFailure|\InvalidArgumentException $exception) {
                    // atomicLocal rolls back the native transaction before releasing the journal reservation.
                    throw new BeforeEffectFailure($exception->getMessage());
                }

                $companyId = $result['company']['id'] ?? $plan['company']['id'] ?? null;
                $this->journal->checkpoint(array_filter([
                    'customercheck_company_id' => $companyId,
                    'customercheck_contact_id' => $result['contact']['id'] ?? null,
                    'customercheck_deal_id' => $result['deal']['id'] ?? null,
                    'customercheck_activity_id' => $result['activity']['id'] ?? null,
                    'customercheck_agreement_id' => $result['agreement']['id'] ?? null,
                    'customercheck_projectcheck_customer_id' => $result['projectcheckCustomerId'] ?? null,
                ], static fn (?int $id): bool => $id !== null));
                return $result;
            }, function () use ($definition, $arguments, $userId, $authorizationRecheck): void {
                $this->assertGrant($definition, $userId);
                $this->access->verifyReceipt($userId, $arguments['workspaceId'], $arguments['companyId'] ?? null);
                $authorizationRecheck?->__invoke($arguments, $userId);
            });

            $result += $afterWrite($plan, $result, $userId);
            foreach (['company', 'contact', 'deal', 'activity', 'agreement'] as $kind) {
                if (isset($result[$kind])) {
                    $result[$kind] = CustomerCheckRecords::changeView($result[$kind], $plan['after']);
                }
            }
            return $result;
        });

        if (($result['operation']['replayed'] ?? false)
            && ($result['operation']['state'] ?? null) === 'succeeded'
            && $authorizationRecheck !== null
        ) {
            $this->assertGrant($definition, $userId);
            $this->access->verifyReceipt($userId, $workspaceId, $arguments['companyId'] ?? null);
            $authorizationRecheck($arguments, $userId);
        }

        if (isset($result['operation']['operation_id'])) {
            $refs = $this->journal->privateResources($userId, $result['operation']['operation_id']);
            $companyId = $refs['customercheck_company_id'] ?? $arguments['companyId'] ?? null;
            $this->assertGrant($definition, $userId);
            $this->access->verifyReceipt($userId, $workspaceId, $companyId);
            $result['operation']['resource_refs'] = array_filter([
                'company_id' => $companyId,
                'contact_id' => $refs['customercheck_contact_id'] ?? null,
                'deal_id' => $refs['customercheck_deal_id'] ?? null,
                'activity_id' => $refs['customercheck_activity_id'] ?? null,
                'agreement_id' => $refs['customercheck_agreement_id'] ?? null,
                'projectcheck_customer_id' => $refs['customercheck_projectcheck_customer_id'] ?? null,
            ], static fn (mixed $id): bool => is_int($id) && $id > 0);
        }

        return CustomerCheckResult::structured($result);
    }

    private function previewPlan(string $name, array $args, string $uid, array $plan, bool $changed = false): array {
        $plan[PlanState::ARGUMENT] = $this->states->of($name, $uid, $plan);
        if ($changed) {
            $plan['warnings'] = [['message' => Translator::t('CustomerCheck changed since the previous preview. Review this plan before confirming again.')]];
        }
        if ($name === 'customercheck_change_deal_stage') {
            $plan['warnings'][] = ['message' => Translator::t('CustomerCheck may create automatic follow-ups or cancel open checklist items.')];
        }
        return $this->journal->plan($name, $uid, $args, $plan);
    }

    private function assertGrant(array $definition, string $uid): void {
        if (!($this->freshGrant)($definition, $uid)) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
    }
}
