<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class ExpenseCheckToolDefinition {
    public static function listOwnReceiptItems(): ToolDefinition {
        return new ToolDefinition(
            'expensecheck_list_own_receipt_items',
            'expensecheck',
            'read',
            'List your own receipt inbox metadata, or the receipt attachments and lines of a claim you own. File bytes and storage IDs are never returned.',
            [
                'type' => 'object',
                'properties' => [
                    'claimId' => ['type' => 'integer', 'minimum' => 1],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                ],
                'additionalProperties' => false,
            ],
            'expensecheck',
        );
    }

    public static function listOwnExpenses(): ToolDefinition {
        return new ToolDefinition(
            'expensecheck_list_own_expenses',
            'expensecheck',
            'read',
            'List a bounded page of your own ExpenseCheck claims with status, creation date, currency, and total. Claim titles, receipts, and payee details are omitted.',
            [
                'type' => 'object',
                'properties' => [
                    'limit' => [
                        'type' => 'integer',
                        'minimum' => 1,
                        'maximum' => 50,
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'minimum' => 0,
                        'maximum' => 10000,
                    ],
                ],
                'additionalProperties' => false,
            ],
            'expensecheck',
        );
    }
}
