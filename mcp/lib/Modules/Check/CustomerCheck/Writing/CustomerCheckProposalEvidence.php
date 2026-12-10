<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\Access\CheckWriteGrants;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckEvidenceFiles;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\AcceptCommercialProposalVersion;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckErrors;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;

/** MCP authorization and plan adapter for immutable proposal Files evidence. */
final class CustomerCheckProposalEvidence {
    public function __construct(
        private CustomerCheckAccess $access,
        private CustomerCheckNativeServices $native,
        private CustomerCheckEvidenceFiles $files,
        private CheckWriteGrants $grants,
    ) {}

    public function read(array $args, string $uid): array {
        $this->workspace((int)$args['workspaceId'], $uid, 'read');
        return CustomerCheckErrors::run(function () use ($args, $uid): array {
            $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            $exact = $this->native->commercialProposals()->readRevisionForCompany((int)$args['proposalId'], (int)$args['revision'], $uid);
            if ((int)$exact['companyId'] !== (int)$args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $this->files->refresh();
            $view = $this->native->commercialProposalEvidence()->readRevisionEvidence((int)$args['proposalId'], (int)$args['revision'], $uid);
            $view['items'] = array_map(fn (array $item): array => $this->files->filter($item, $uid), $view['items']);
            if ($view['acceptanceEvidence'] !== null) {
                $view['acceptanceEvidence'] = $this->files->filter($view['acceptanceEvidence'], $uid);
            }
            return $view;
        });
    }

    public function snapshotAttach(array $args, string $uid, bool $lock): array {
        $workspace = $this->workspace((int)$args['workspaceId'], $uid, 'write');
        return CustomerCheckErrors::run(function () use ($args, $uid, $workspace, $lock): array {
            $company = $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            if ($lock) {
                $this->native->companies()->lockRow((int)$args['companyId']);
                $this->workspace((int)$args['workspaceId'], $uid, 'write');
                $company = $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            }
            $exact = $this->native->commercialProposals()->readRevisionForCompany((int)$args['proposalId'], (int)$args['revision'], $uid);
            if ((int)$exact['companyId'] !== (int)$args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $this->files->requireReadable($uid, $args['fileId'], $args['expectedEtag']);
            $after = $this->native->commercialProposalEvidence()->previewAttachment(
                (int)$args['proposalId'], (int)$args['revision'], (int)$args['fileId'], (string)$args['expectedEtag'], $uid,
            );
            return [
                'workspace' => $workspace,
                'company' => ['id' => (int)$company->getId(), 'name' => (string)$company->getName()],
                'target' => ['proposalId' => (int)$args['proposalId'], 'revisionId' => (int)$exact['version']['id'], 'revision' => (int)$args['revision']],
                'before' => null,
                'after' => $after,
            ];
        });
    }

    public function attach(array $plan, string $uid): array {
        $this->files->requireReadable($uid, $plan['after']['fileId'], $plan['after']['expectedEtag']);
        return CustomerCheckErrors::run(fn (): array => $this->native->commercialProposalEvidence()->attachFileToVersion(
            (int)$plan['target']['proposalId'], (int)$plan['target']['revision'], (int)$plan['after']['fileId'],
            (string)$plan['after']['expectedEtag'], $uid,
        ) + ['companyId' => (int)$plan['company']['id']]);
    }

    public function authorize(array $args, string $uid, array $refs): void {
        $this->workspace((int)$args['workspaceId'], $uid, 'write');
        $this->files->requireReadable($uid, $args['fileId'], $args['expectedEtag']);
        CustomerCheckErrors::run(function () use ($args, $uid, $refs): void {
            $this->access->company((int)$args['workspaceId'], (int)$args['companyId']);
            $proposalId = (int)($refs['customercheck_commercial_proposal_id'] ?? $args['proposalId'] ?? 0);
            $revision = (int)($refs['customercheck_commercial_proposal_revision'] ?? $args['revision'] ?? 0);
            if ($proposalId < 1 || $revision < 1) {
                return;
            }
            $exact = $this->native->commercialProposals()->readRevisionForCompany($proposalId, $revision, $uid);
            if ((int)$exact['companyId'] !== (int)$args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (isset($refs['customercheck_commercial_proposal_revision_id'])
                && (int)$exact['version']['id'] !== (int)$refs['customercheck_commercial_proposal_revision_id']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (isset($refs['customercheck_commercial_proposal_evidence_id'])) {
                $view = $this->native->commercialProposalEvidence()->readRevisionEvidence($proposalId, $revision, $uid);
                $matches = array_filter($view['items'], static fn (array $item): bool => ($item['available'] ?? false) === true
                    && (int)$item['id'] === (int)$refs['customercheck_commercial_proposal_evidence_id']);
                if ($matches === []) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
        });
    }

    public function selection(int $proposalId, int $revision, int $evidenceId, string $uid): array {
        $definition = AcceptCommercialProposalVersion::definition()->toArray() + ['grantAllOf' => ['files' => ['read']]];
        if (!$this->native->supportsCommercialProposalEvidence() || !$this->grants->allows($definition, $uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $this->files->refresh();
        return CustomerCheckErrors::run(function () use ($proposalId, $revision, $evidenceId, $uid): array {
            $record = $this->native->commercialProposalEvidence()->previewAcceptanceEvidence($proposalId, $revision, $evidenceId, $uid);
            $this->files->requireReadable($uid, $record['fileId'], $record['etag']);
            return $record;
        });
    }

    public function references(array $result): array {
        foreach (['id', 'proposalId', 'revision', 'versionId', 'fileId', 'companyId'] as $required) {
            if (!is_int($result[$required] ?? null) || $result[$required] < 1) {
                throw new \LogicException('CustomerCheck did not return stable proposal evidence identities.');
            }
        }
        return [
            'customercheck_company_id' => $result['companyId'],
            'customercheck_commercial_proposal_id' => $result['proposalId'],
            'customercheck_commercial_proposal_revision_id' => $result['versionId'],
            'customercheck_commercial_proposal_revision' => $result['revision'],
            'customercheck_commercial_proposal_evidence_id' => $result['id'],
        ];
    }

    private function workspace(int $id, string $uid, string $capability): array {
        $workspace = $this->access->workspace($uid, $id, $capability);
        if (!$this->native->supportsCommercialProposalEvidence()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $workspace;
    }
}
