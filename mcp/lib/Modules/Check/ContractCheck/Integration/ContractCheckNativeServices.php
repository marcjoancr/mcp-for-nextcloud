<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Integration;

use Closure;

final class ContractCheckNativeServices {
    public const APP = 'contractcheck';
    public const VERSION = '1.0.4';
    public const DRAFT_COMPANION_VERSION = '1.0.4.1';
    public const COST_PARTY_VERSION = '1.0.4.2';
    public const BUDGET_DOCUMENT_LINK_VERSION = '1.0.4.3';
    public const COMMERCIAL_DOSSIER_VERSION = '1.0.4.4';
    public const QUALIFIED_VERSIONS = [self::VERSION, self::DRAFT_COMPANION_VERSION, self::COST_PARTY_VERSION, self::BUDGET_DOCUMENT_LINK_VERSION, self::COMMERCIAL_DOSSIER_VERSION];

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function costs(): object {
        return ($this->resolve)('OCA\\ContractCheck\\Service\\CostService');
    }

    public function parties(): object {
        return ($this->resolve)('OCA\\ContractCheck\\Service\\PartyService');
    }

    public function access(): object {
        return ($this->resolve)('OCA\\ContractCheck\\Service\\AccessService');
    }

    public function contracts(): object {
        return ($this->resolve)('OCA\\ContractCheck\\Service\\ContractService');
    }

    public function deadlines(): object {
        return ($this->resolve)('OCA\\ContractCheck\\Service\\DeadlineService');
    }

    public function documents(): object {
        return ($this->resolve)('OCA\\ContractCheck\\Service\\DocumentService');
    }

    public function documentMapper(): object {
        return ($this->resolve)('OCA\\ContractCheck\\Db\\ContractDocumentMapper');
    }

    public function budgetDocumentLinks(): object {
        return ($this->resolve)('OCA\\ContractCheck\\Service\\ContractBudgetDocumentLinkService');
    }

    public function supportsBudgetDocumentLinks(): bool {
        try {
            return method_exists($this->budgetDocumentLinks(), 'confirmLink')
                && method_exists($this->budgetDocumentLinks(), 'readLink')
                && method_exists($this->budgetDocumentLinks(), 'sourceFileIdForActor')
                && method_exists($this->budgetDocumentLinks(), 'detach');
        } catch (\Throwable) {
            return false;
        }
    }
}
