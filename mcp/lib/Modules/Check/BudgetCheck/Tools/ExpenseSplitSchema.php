<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

final class ExpenseSplitSchema {
    public const TRANSACTION = [
        'workspaceId' => ['type' => 'integer', 'minimum' => 1],
        'transactionId' => ['type' => 'integer', 'minimum' => 1],
    ];

    public const ALLOCATIONS = [
        'type' => 'array',
        'minItems' => 1,
        'maxItems' => 30,
        'items' => [
            'type' => 'object',
            'properties' => [
                'beneficiaryId' => InternalDebtSchema::MEMBER,
                'kind' => ['type' => 'string', 'enum' => ['common', 'personal']],
                'basisPoints' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10000],
                'amountMinor' => InternalDebtSchema::AMOUNT,
                'debtWorkspaceId' => ['type' => 'integer', 'minimum' => 1],
                'includedInExistingDebtId' => ['type' => 'integer', 'minimum' => 1],
            ],
            'required' => ['beneficiaryId', 'kind'],
            'additionalProperties' => false,
        ],
    ];
}
