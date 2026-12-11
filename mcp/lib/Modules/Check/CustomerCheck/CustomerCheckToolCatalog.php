<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck;

use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ListWorkspaces;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\SearchCompanies;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadCompany;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadCommercialDossier;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadCustomerPendingWork;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadDossierLinkHistory;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ListContacts;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ListDeals;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ListActivities;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ListAgreements;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\CreateCompany;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\UpdateCompany;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\CreateContact;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\UpdateContact;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\CreateDeal;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ChangeDealStage;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\CreateActivity;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\CompleteActivity;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\LinkProjectCheckCustomer;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadProjectCheckCustomerLink;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\UnlinkProjectCheckCustomer;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadAgreement;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\CreateAgreement;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\UpdateAgreement;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\SetCompanyArchived;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadCommercialTerms;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\AppendCommercialTerms;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ListCommercialProposals;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadCommercialProposal;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\CreateCommercialProposal;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\AppendCommercialProposalVersion;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\AcceptCommercialProposalVersion;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadCommercialProposalEvidence;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\AttachCommercialProposalEvidence;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\ReadAcceptedProposalProject;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\LinkAcceptedProposalProject;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\DetachAcceptedProposalProject;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\LinkProposalOpportunity;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\DetachProposalOpportunity;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\LinkAcceptedProposalContract;
use OCA\Mcp\Modules\Check\CustomerCheck\Tools\DetachAcceptedProposalContract;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\WriteTool;

final class CustomerCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [
            ListWorkspaces::class,
            SearchCompanies::class,
            ReadCompany::class,
            ReadCommercialDossier::class,
            ReadCustomerPendingWork::class,
            ReadDossierLinkHistory::class,
            ListContacts::class,
            ListDeals::class,
            ListActivities::class,
            ListAgreements::class,
            CreateCompany::class,
            UpdateCompany::class,
            CreateContact::class,
            UpdateContact::class,
            CreateDeal::class,
            ChangeDealStage::class,
            CreateActivity::class,
            CompleteActivity::class,
            LinkProjectCheckCustomer::class,
            ReadProjectCheckCustomerLink::class,
            UnlinkProjectCheckCustomer::class,
            ReadAgreement::class,
            CreateAgreement::class,
            UpdateAgreement::class,
            SetCompanyArchived::class,
            ReadCommercialTerms::class,
            AppendCommercialTerms::class,
            ListCommercialProposals::class,
            ReadCommercialProposal::class,
            CreateCommercialProposal::class,
            AppendCommercialProposalVersion::class,
            AcceptCommercialProposalVersion::class,
            ReadCommercialProposalEvidence::class,
            AttachCommercialProposalEvidence::class,
            ReadAcceptedProposalProject::class,
            LinkAcceptedProposalProject::class,
            DetachAcceptedProposalProject::class,
            LinkProposalOpportunity::class,
            DetachProposalOpportunity::class,
            LinkAcceptedProposalContract::class,
            DetachAcceptedProposalContract::class,
        ];
    }
    /** @return array<string, array<string, mixed>> */
    public static function definitions(?array $classes = null): array {
        $result = [];
        foreach ($classes ?? self::classes() as $class) {
            if (!is_a($class, Tool::class, true)) {
                throw new \LogicException('Catalog entries must implement Tool');
            }
            $definition = $class::definition();
            if ($definition->operation !== 'read' && !is_a($class, WriteTool::class, true)) {
                throw new \LogicException('Writes must implement WriteTool');
            }
            if (isset($result[$definition->name])) {
                throw new \LogicException('Duplicate tool: ' . $definition->name);
            }
            $result[$definition->name] = $definition->toArray();
        }
        return $result;
    }
}
