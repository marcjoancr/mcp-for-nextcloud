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

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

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
}
