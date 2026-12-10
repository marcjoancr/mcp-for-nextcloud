<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ListContracts;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ReadContract;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\CreateContractDraft;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\PrepareContractReviewTask;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\CreateReviewTask;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ManageRenewalTask;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\PlanContractReminder;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ReadBudgetDocumentLink;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\LinkBudgetDocument;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\DetachBudgetDocumentLink;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\UpdateContract;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\LinkContractDocument;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ListContractDocuments;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ActivateContract;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\TerminateContract;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ArchiveContract;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ReopenContract;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\UnlinkContractDocument;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ReadContractCosts;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\AddContractCost;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\UpdateContractCost;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ListContractParties;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ReadContractParty;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\CreateContractParty;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\UpdateContractParty;

final class ContractCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [
            ListContracts::class,
            ReadContract::class,
            ListContractDocuments::class,
            CreateContractDraft::class,
            PrepareContractReviewTask::class,
            CreateReviewTask::class,
            ManageRenewalTask::class,
            PlanContractReminder::class,
            ReadBudgetDocumentLink::class,
            LinkBudgetDocument::class,
            DetachBudgetDocumentLink::class,
            UpdateContract::class,
            LinkContractDocument::class,
            ActivateContract::class,
            TerminateContract::class,
            ArchiveContract::class,
            ReopenContract::class,
            UnlinkContractDocument::class,
            ReadContractCosts::class,
            AddContractCost::class,
            UpdateContractCost::class,
            ListContractParties::class,
            ReadContractParty::class,
            CreateContractParty::class,
            UpdateContractParty::class,
        ];
    }
    /** @return array<string,array<string,mixed>> */
    public static function definitions(): array {
        $result = [];
        foreach (self::classes() as $class) {
            $d = $class::definition();
            if ($d->operation !== 'read' && !is_a($class, WriteTool::class, true)) { throw new \LogicException('Writes must implement WriteTool'); }
            if (isset($result[$d->name])) { throw new \LogicException('Duplicate tool: ' . $d->name); }
            $result[$d->name] = $d->toArray();
        }
        return $result;
    }
}
