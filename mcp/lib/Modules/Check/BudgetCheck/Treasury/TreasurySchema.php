<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Treasury;

use OCA\Mcp\Modules\Check\BudgetCheck\Tools\InternalDebtSchema;

final class TreasurySchema {
    public const ID = ['type' => 'integer', 'minimum' => 1];
    public const ACCOUNT = ['workspaceId' => self::ID, 'accountId' => self::ID];
    public const PAGE = [
        'afterId' => ['type' => 'integer', 'minimum' => 0],
        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
    ];
    public const IDENTITY = ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]*$', 'maxLength' => 100];
    public const OPENING = [
        'workspaceId' => self::ID,
        'accountIdentity' => self::IDENTITY,
        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
        'scope' => ['type' => 'string', 'enum' => ['common', 'personal']],
        'currencyCode' => ['type' => 'string', 'pattern' => '^[A-Za-z]{3}$'],
        'openingBalanceMinor' => ['type' => 'integer', 'minimum' => -9_999_999_999_999, 'maximum' => 9_999_999_999_999],
        'openingEffectiveDate' => InternalDebtSchema::DATE,
    ];
    public const EVENT = [
        'workspaceId' => self::ID,
        'eventIdentity' => self::IDENTITY,
        'eventKind' => ['type' => 'string', 'enum' => [
            'payment', 'receipt', 'partner_contribution', 'partner_withdrawal', 'partner_reimbursement',
            'internal_transfer', 'personal_advance',
        ]],
        'eventDate' => InternalDebtSchema::DATE,
        'amountMinor' => InternalDebtSchema::AMOUNT,
        'fromAccountId' => self::ID,
        'toAccountId' => self::ID,
        'partnerUid' => InternalDebtSchema::MEMBER,
        'concept' => ['type' => 'string', 'maxLength' => 500],
        'linkedDebtId' => self::ID,
        'linkedSettlementId' => self::ID,
    ];
}
