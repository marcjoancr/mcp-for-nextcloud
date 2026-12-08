<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebt;

final class InternalDebtSchema {
    public const TARGET = [
        'workspaceId' => ['type' => 'integer', 'minimum' => 1],
        'debtId' => ['type' => 'integer', 'minimum' => 1],
    ];
    public const PAGE = [
        'afterId' => ['type' => 'integer', 'minimum' => 0],
        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
    ];
    public const AMOUNT = [
        'type' => 'integer', 'minimum' => 1, 'maximum' => InternalDebt::MAX_AMOUNT,
        'description' => 'Amount in the debt currency minor units. For EUR, use cents.',
    ];
    public const DATE = ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'];
    public const TEXT = ['type' => 'string', 'minLength' => 1, 'maxLength' => 200];
    public const MEMBER = ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Nextcloud user ID of a BudgetCheck workspace member.'];
    public const SETTLEMENT_ID = ['type' => 'integer', 'minimum' => 1];
}
