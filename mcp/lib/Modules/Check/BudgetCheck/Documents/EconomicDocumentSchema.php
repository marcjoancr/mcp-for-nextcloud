<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Documents;

use OCA\Mcp\Modules\Check\BudgetCheck\Tools\InternalDebtSchema;

final class EconomicDocumentSchema {
    public const ID = ['type' => 'integer', 'minimum' => 1];
    public const PAGE = ['afterId' => ['type' => 'integer', 'minimum' => 0], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]];
    private const ZERO_OR_MORE = ['type' => 'integer', 'minimum' => 0, 'maximum' => 9_999_999_999_999];
    private const REQUEST_KEY = ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]*$', 'maxLength' => 64];
    public const DOCUMENT = ['workspaceId' => self::ID, 'documentId' => self::ID];
    public const CREATE = [
        'workspaceId' => self::ID,
        'requestKey' => self::REQUEST_KEY,
        'direction' => ['type' => 'string', 'enum' => ['expense', 'income']],
        'counterpartyPayeeId' => self::ID,
        'collectorPayeeId' => self::ID,
        'payerId' => InternalDebtSchema::MEMBER,
        'reference' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
        'issueDate' => InternalDebtSchema::DATE,
        'servicePeriodStart' => InternalDebtSchema::DATE,
        'servicePeriodEnd' => InternalDebtSchema::DATE,
        'dueDate' => InternalDebtSchema::DATE,
        'sourceFileId' => self::ID + ['description' => 'Existing original in Files, if available. Requires Files read and access to that file.'],
        'duplicateDocumentId' => self::ID,
        'duplicateReason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
        'lines' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100,
            'items' => ['type' => 'object', 'properties' => [
                'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'baseMinor' => InternalDebtSchema::AMOUNT, 'taxMinor' => self::ZERO_OR_MORE,
            ], 'required' => ['description', 'baseMinor', 'taxMinor'], 'additionalProperties' => false],
        ],
    ];
    public const PAYMENT = self::DOCUMENT + [
        'requestKey' => self::REQUEST_KEY,
        'amountMinor' => InternalDebtSchema::AMOUNT,
        'paidOn' => InternalDebtSchema::DATE + ['description' => 'Actual payment date, if known. Omit when unknown.'],
        'payerId' => InternalDebtSchema::MEMBER,
        'treasuryEventId' => self::ID,
    ];
    public const ALLOCATION = self::DOCUMENT + [
        'requestKey' => self::REQUEST_KEY,
        'lineId' => self::ID,
        'expenseWorkspaceId' => self::ID,
        'transactionId' => self::ID,
        'splitId' => self::ID,
        'splitAllocationId' => self::ID,
        'amountMinor' => InternalDebtSchema::AMOUNT,
    ];
    public const INTAKE_ALLOCATION = [
        'linePosition' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
        'expenseWorkspaceId' => self::ID,
        'transactionId' => self::ID,
        'splitId' => self::ID,
        'splitAllocationId' => self::ID,
        'amountMinor' => InternalDebtSchema::AMOUNT,
        'allocationRequestKey' => self::REQUEST_KEY,
    ];
}
