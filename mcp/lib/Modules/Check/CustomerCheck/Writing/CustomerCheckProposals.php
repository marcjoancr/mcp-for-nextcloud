<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckErrors;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;

/** MCP plans and journal-backed local writes for native commercial proposals. */
final class CustomerCheckProposals {
    private const TERM_FIELDS = [
        'priceStatus' => true, 'pricingModel' => true, 'amountMinor' => true,
        'setupAmountMinor' => true, 'currencyCode' => true, 'currencyDecimals' => true,
        'cadence' => true, 'taxTreatment' => true, 'basisDate' => true,
        'startsOn' => true, 'startStatus' => true, 'validUntil' => true,
        'scope' => true, 'billingResponsibleUid' => true, 'lines' => true,
    ];

    public function __construct(
        private CustomerCheckAccess $access,
        private CustomerCheckNativeServices $native,
        private CustomerCheckProposalEvidence $evidence,
    ) {}

    public function list(array $args, string $uid): array {
        $this->workspace((int)$args['workspaceId'], $uid, 'read');
        return CustomerCheckErrors::run(function () use ($args, $uid): array {
            $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            return $this->native->commercialProposals()->listForCompany(
                (int)$args['companyId'], $uid, $args['beforeId'] ?? null, $args['limit'] ?? 20,
            );
        });
    }

    public function read(array $args, string $uid): array {
        $this->workspace((int)$args['workspaceId'], $uid, 'read');
        return CustomerCheckErrors::run(function () use ($args, $uid): array {
            $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            $proposal = $this->native->commercialProposals()->readForCompany(
                (int)$args['proposalId'], $uid, $args['beforeRevision'] ?? null, $args['limit'] ?? 50,
            );
            if ((int)$proposal['companyId'] !== (int)$args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            return $proposal;
        });
    }

    public function snapshotCreate(array $args, string $uid, bool $lock): array {
        $workspace = $this->workspace((int)$args['workspaceId'], $uid, 'write');
        return CustomerCheckErrors::run(function () use ($args, $uid, $workspace, $lock): array {
            $company = $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            if ($lock) {
                $this->native->companies()->lockRow((int)$args['companyId']);
                $this->workspace((int)$args['workspaceId'], $uid, 'write');
                $company = $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            }
            $after = $this->native->commercialProposals()->previewForCompany(
                (int)$args['companyId'],
                array_intersect_key($args, self::TERM_FIELDS),
                $uid,
            );
            return [
                'workspace' => $workspace,
                'company' => ['id' => (int)$company->getId(), 'name' => (string)$company->getName()],
                'target' => ['stableKey' => (string)$args['stableKey']],
                'before' => null,
                'after' => $after,
            ];
        });
    }

    public function snapshotAppend(array $args, string $uid, bool $lock): array {
        $workspace = $this->workspace((int)$args['workspaceId'], $uid, 'write');
        return CustomerCheckErrors::run(function () use ($args, $uid, $workspace, $lock): array {
            $company = $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            if ($lock) {
                $this->native->companies()->lockRow((int)$args['companyId']);
                $this->workspace((int)$args['workspaceId'], $uid, 'write');
                $company = $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            }
            $service = $this->native->commercialProposals();
            $existing = $service->readForCompany((int)$args['proposalId'], $uid, null, 1);
            if ((int)$existing['companyId'] !== (int)$args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if ((int)$existing['currentRevision'] !== (int)$args['expectedRevision']) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
            $after = $service->previewForCompany((int)$args['companyId'], array_intersect_key($args, self::TERM_FIELDS), $uid);
            return [
                'workspace' => $workspace,
                'company' => ['id' => (int)$company->getId(), 'name' => (string)$company->getName()],
                'target' => ['id' => (int)$existing['id'], 'currentRevision' => (int)$existing['currentRevision']],
                'before' => $existing['current'] ?? null,
                'after' => $after,
            ];
        });
    }

    public function snapshotAccept(array $args, string $uid, bool $lock): array {
        $workspace = $this->workspace((int)$args['workspaceId'], $uid, 'write');
        return CustomerCheckErrors::run(function () use ($args, $uid, $workspace, $lock): array {
            $company = $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            if ($lock) {
                $this->native->companies()->lockRow((int)$args['companyId']);
                $this->workspace((int)$args['workspaceId'], $uid, 'write');
                $company = $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            }
            $service = $this->native->commercialProposals();
            $existing = $service->readForCompany((int)$args['proposalId'], $uid, null, 1);
            if ((int)$existing['companyId'] !== (int)$args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $revision = (int)$args['revision'];
            $exact = $service->readRevisionForCompany((int)$args['proposalId'], $revision, $uid);
            if ((int)$exact['companyId'] !== (int)$args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (!in_array($exact['version']['priceStatus'] ?? null, ['agreed', 'free'], true)) {
                throw new \InvalidArgumentException('Only an agreed or free proposal version can be accepted.');
            }
            $priorAcceptance = $exact['version']['acceptance'] ?? null;
            if (is_array($priorAcceptance) && (string)$priorAcceptance['acceptedBy'] !== $uid) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
            $selected = isset($args['evidenceId'])
                ? $this->evidence->selection((int)$args['proposalId'], $revision, (int)$args['evidenceId'], $uid)
                : null;
            return [
                'workspace' => $workspace,
                'company' => ['id' => (int)$company->getId(), 'name' => (string)$company->getName()],
                'target' => ['id' => (int)$existing['id'], 'revision' => $revision, 'currentRevision' => (int)$existing['currentRevision']],
                'before' => ['version' => $exact['version'], 'currentRevision' => (int)$existing['currentRevision']],
                'after' => ['revision' => $revision, 'acceptedBy' => $uid, 'evidence' => $selected],
            ];
        });
    }

    public function create(array $plan, string $uid): array {
        return CustomerCheckErrors::run(fn (): array => $this->native->commercialProposals()->createForCompany(
            (int)$plan['company']['id'],
            (string)$plan['target']['stableKey'],
            $plan['after'],
            $uid,
        ));
    }

    public function append(array $plan, string $uid): array {
        return CustomerCheckErrors::run(fn (): array => $this->native->commercialProposals()->appendVersion(
            (int)$plan['target']['id'],
            (int)$plan['target']['currentRevision'],
            $plan['after'],
            $uid,
        ));
    }

    public function accept(array $plan, string $uid): array {
        $id = (int)$plan['target']['id'];
        $revision = (int)$plan['target']['revision'];
        $evidenceId = $plan['after']['evidence']['id'] ?? null;
        if ($evidenceId !== null) {
            $this->evidence->selection($id, $revision, $evidenceId, $uid);
        }
        $result = CustomerCheckErrors::run(fn (): array => $evidenceId === null
            ? $this->native->commercialProposals()->acceptVersion($id, $revision, $uid)
            : $this->native->commercialProposalEvidence()->acceptVersionWithEvidence($id, $revision, $evidenceId, $uid));
        unset($result['accepted']['evidence']);
        $result['acceptedRevision'] = (int)$plan['target']['revision'];
        return $result;
    }

    public function authorize(array $args, string $uid, array $refs): void {
        $this->workspace((int)$args['workspaceId'], $uid, 'write');
        CustomerCheckErrors::run(function () use ($args, $uid, $refs): void {
            $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            $proposalId = (int)($refs['customercheck_commercial_proposal_id'] ?? $args['proposalId'] ?? 0);
            if ($proposalId < 1) {
                return;
            }
            $service = $this->native->commercialProposals();
            $record = $service->readForCompany($proposalId, $uid, null, 1);
            if ((int)$record['companyId'] !== (int)$args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (isset($args['stableKey']) && (string)$record['stableKey'] !== (string)$args['stableKey']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (isset($args['evidenceId'])) {
                $this->evidence->selection($proposalId, (int)$args['revision'], (int)$args['evidenceId'], $uid);
            }
            $revisionId = $refs['customercheck_commercial_proposal_revision_id'] ?? null;
            if ($revisionId !== null) {
                $revision = (int)($refs['customercheck_commercial_proposal_revision'] ?? 0);
                if ($revision < 1) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                $exact = $service->readRevisionForCompany($proposalId, $revision, $uid);
                if ((int)$exact['version']['id'] !== (int)$revisionId) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                if (isset($args['revision'])) {
                    $accepted = $exact['version']['acceptance'] ?? null;
                    if (!is_array($accepted)
                        || (int)$accepted['revision'] !== (int)$args['revision']
                        || (string)$accepted['acceptedBy'] !== $uid) {
                        throw new ToolFailure(ToolFailure::NOT_FOUND);
                    }
                }
            }
        });
    }

    public function references(array $result): array {
        $current = $result['current'] ?? null;
        $revisionId = is_array($current) ? ($current['id'] ?? null) : null;
        $revisionNo = is_array($current) ? ($current['revision'] ?? null) : null;
        if (isset($result['acceptedRevision'])) {
            $revisionId = $result['accepted']['versionId'] ?? null;
            $revisionNo = $result['accepted']['revision'] ?? $result['acceptedRevision'];
        }
        if (!is_int($result['id'] ?? null) || $result['id'] < 1 || !is_int($revisionId) || $revisionId < 1 || !is_int($revisionNo) || $revisionNo < 1) {
            throw new \LogicException('CustomerCheck did not return a proposal and revision identity.');
        }
        return [
            'customercheck_company_id' => (int)$result['companyId'],
            'customercheck_commercial_proposal_id' => (int)$result['id'],
            'customercheck_commercial_proposal_revision_id' => $revisionId,
            'customercheck_commercial_proposal_revision' => $revisionNo,
        ];
    }

    private function workspace(int $id, string $uid, string $capability): array {
        $workspace = $this->access->workspace($uid, $id, $capability);
        if (!$this->native->supportsCommercialProposals()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $workspace;
    }
}
