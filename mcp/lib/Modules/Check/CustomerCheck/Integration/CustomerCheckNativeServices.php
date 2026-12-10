<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Integration;

use Closure;
use OCP\App\IAppManager;
use OCP\IDBConnection;

/** Lazily resolves CustomerCheck's native services and mappers. */
final class CustomerCheckNativeServices {
    public const APP = 'customercheck';
    public const VERSION = '1.6.193';
    public const COMMERCIAL_TERMS_VERSION = '1.7.0.1';
    public const COMMERCIAL_PROPOSALS_VERSION = '1.7.0.2';
    public const COMMERCIAL_PROPOSAL_EVIDENCE_VERSION = '1.7.0.3';
    public const DOSSIER_VERSION = '1.7.0.4';
    public const DOSSIER_UI_VERSION = '1.7.0.5';
    public const SUPPORTED_VERSIONS = [self::VERSION, '1.7.0', self::COMMERCIAL_TERMS_VERSION, self::COMMERCIAL_PROPOSALS_VERSION, self::COMMERCIAL_PROPOSAL_EVIDENCE_VERSION, self::DOSSIER_VERSION, self::DOSSIER_UI_VERSION];
    public const PROJECTCHECK_APP = 'projectcheck';
    public const PROJECTCHECK_VERSION = '2.0.108';
    public const PROJECTCHECK_WRITE_FACADE = 'OCA\\ProjectCheck\\Public\\CrmCustomerWriteFacade';
    public const PROJECTCHECK_WRITE_REQUEST = 'OCA\\ProjectCheck\\Public\\CrmCustomerWriteRequest';

    /**
     * @param Closure(string):object $resolve
     * @param Closure(string):object|null $resolvePublic
     * @param Closure(array):object|null $projectCustomerRequestFactory test seam for the optional sibling DTO
     */
    public function __construct(
        private Closure $resolve,
        private ?Closure $resolvePublic = null,
        private ?Closure $projectCustomerRequestFactory = null,
        private ?IAppManager $apps = null,
        private ?IDBConnection $db = null,
    ) {}

    public function supportsCommercialTerms(): bool {
        try {
            return in_array($this->apps?->getAppVersion(self::APP), [self::COMMERCIAL_TERMS_VERSION, self::COMMERCIAL_PROPOSALS_VERSION, self::COMMERCIAL_PROPOSAL_EVIDENCE_VERSION, self::DOSSIER_VERSION, self::DOSSIER_UI_VERSION], true)
                && $this->db !== null && $this->db->tableExists('crm_comterms') && $this->db->tableExists('crm_comterm_rev');
        } catch (\Throwable) {
            return false;
        }
    }

    public function commercialTerms(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\CommercialTermsService');
    }

    public function supportsCommercialProposals(): bool {
        try {
            return in_array($this->apps?->getAppVersion(self::APP), [self::COMMERCIAL_PROPOSALS_VERSION, self::COMMERCIAL_PROPOSAL_EVIDENCE_VERSION, self::DOSSIER_VERSION, self::DOSSIER_UI_VERSION], true)
                && $this->db !== null
                && $this->db->tableExists('crm_cmp_prop')
                && $this->db->tableExists('crm_cmp_ver')
                && $this->db->tableExists('crm_cmp_acc');
        } catch (\Throwable) {
            return false;
        }
    }

    public function commercialProposals(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\CommercialProposalService');
    }

    public function supportsCommercialProposalEvidence(): bool {
        try {
            return in_array($this->apps?->getAppVersion(self::APP), [self::COMMERCIAL_PROPOSAL_EVIDENCE_VERSION, self::DOSSIER_VERSION, self::DOSSIER_UI_VERSION], true)
                && $this->db !== null
                && $this->db->tableExists('crm_cmp_evd')
                && $this->db->tableExists('crm_cmp_acc_evd')
                && $this->supportsCommercialProposals();
        } catch (\Throwable) {
            return false;
        }
    }

    public function commercialProposalEvidence(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\CommercialProposalEvidenceService');
    }

    public function accessControl(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\AccessControlService');
    }

    public function workspaces(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\WorkspaceAccessService');
    }

    public function companies(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\CompanyService');
    }

    public function contacts(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\PersonService');
    }

    public function deals(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\DealService');
    }

    public function activities(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\ActivityService');
    }

    public function agreements(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\AgreementService');
    }

    public function agreementMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\AgreementMapper');
    }

    public function workspaceMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\WorkspaceMapper');
    }

    public function dealMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\DealMapper');
    }

    public function activityMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\ActivityMapper');
    }

    public function siblingWrites(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\SiblingCustomerWriteService');
    }

    public function acceptedProjectLinks(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\AcceptedProposalProjectLinkService');
    }

    public function supportsAcceptedProjectLinks(): bool {
        try {
            $service = $this->acceptedProjectLinks();
            return method_exists($service, 'supportsAcceptedProjectLinks') && $service->supportsAcceptedProjectLinks();
        } catch (\Throwable) {
            return false;
        }
    }

    public function dossierLinks(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\CommercialDossierLinks');
    }

    public function supportsDossierLinks(): bool {
        try {
            if (!in_array($this->apps?->getAppVersion(self::APP), [self::DOSSIER_VERSION, self::DOSSIER_UI_VERSION], true)) {
                return false;
            }
            return $this->dossierLinks()->supportsDossierLinks();
        } catch (\Throwable) {
            return false;
        }
    }

    public function supportsDossierContracts(): bool {
        return $this->supportsDossierLinks() && $this->apps?->getAppVersion('contractcheck')
            === \OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices::COMMERCIAL_DOSSIER_VERSION;
    }

    public function projectCustomerWriteFacade(): object {
        return ($this->resolvePublic ?? $this->resolve)(self::PROJECTCHECK_WRITE_FACADE);
    }

    public function projectCustomerWriteRequest(array $data): object {
        if ($this->projectCustomerRequestFactory !== null) {
            return ($this->projectCustomerRequestFactory)($data);
        }
        if (!class_exists(self::PROJECTCHECK_WRITE_REQUEST)) {
            throw new \LogicException('The ProjectCheck customer write request DTO is unavailable.');
        }
        $requestClass = self::PROJECTCHECK_WRITE_REQUEST;
        return $requestClass::fromArray($data);
    }

    public function mailReview(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\ReviewService');
    }
}
