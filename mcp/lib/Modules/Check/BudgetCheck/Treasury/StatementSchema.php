<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Treasury;

final class StatementSchema {
    private const COLUMN = ['type' => 'string', 'minLength' => 1, 'maxLength' => 200];
    public const IMPORT_TARGET = ['workspaceId' => TreasurySchema::ID, 'importId' => TreasurySchema::ID];
    public const IMPORT = TreasurySchema::ACCOUNT + [
        'fileId' => TreasurySchema::ID,
        'mapping' => [
            'type' => 'object',
            'properties' => [
                'dateColumn' => self::COLUMN,
                'amountColumn' => self::COLUMN,
                'descriptionColumn' => self::COLUMN,
                'referenceColumn' => self::COLUMN,
                'dateFormat' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20],
                'decimalSeparator' => ['type' => 'string', 'enum' => [',', '.']],
                'groupSeparator' => ['type' => 'string', 'maxLength' => 1],
                'delimiter' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1],
                'enclosure' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1],
            ],
            'required' => ['dateColumn', 'amountColumn', 'descriptionColumn', 'dateFormat', 'decimalSeparator'],
            'additionalProperties' => false,
        ],
        'closingBalance' => [
            'type' => 'object',
            'properties' => [
                'date' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20],
                'amount' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 40],
            ],
            'required' => ['date', 'amount'],
            'additionalProperties' => false,
        ],
    ];
    public const SELECTIONS = [
        'type' => 'array', 'minItems' => 1, 'maxItems' => 100,
        'items' => [
            'type' => 'object',
            'properties' => ['rowId' => TreasurySchema::ID, 'eventId' => TreasurySchema::ID],
            'required' => ['rowId', 'eventId'],
            'additionalProperties' => false,
        ],
    ];
}
