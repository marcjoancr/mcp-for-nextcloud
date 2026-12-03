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

final class ContractCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array { return [ListContracts::class, ReadContract::class, CreateContractDraft::class]; }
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
