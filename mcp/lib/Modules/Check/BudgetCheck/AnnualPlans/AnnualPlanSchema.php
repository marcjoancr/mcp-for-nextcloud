<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\AnnualPlans;

final class AnnualPlanSchema {
    public const ID = ['type' => 'integer', 'minimum' => 1];
    public const PAGE = ['afterId' => ['type' => 'integer', 'minimum' => 0], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]];
    public const REVISION_PAGE = ['afterRevisionNo' => ['type' => 'integer', 'minimum' => 0], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]];
    public const MINOR = [
        'type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 9_999_999_999_999,
        'description' => 'Exact amount in the workspace currency minor units. Null means unknown; zero means known zero.',
    ];
    public const MONTH = [
        'type' => 'object', 'properties' => [
            'month' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12],
            'plannedMinor' => self::MINOR,
            'reserveMinor' => self::MINOR,
        ], 'required' => ['month', 'plannedMinor', 'reserveMinor'], 'additionalProperties' => false,
    ];
    public const REVISION = [
        'type' => 'object', 'properties' => [
            'knownAnnualPriceMinor' => self::MINOR,
            'months' => ['type' => 'array', 'minItems' => 12, 'maxItems' => 12, 'items' => self::MONTH],
        ], 'required' => ['knownAnnualPriceMinor', 'months'], 'additionalProperties' => false,
    ];
    public const LIST = ['workspaceId' => self::ID, 'calendarYear' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => 9999]] + self::PAGE;
    public const TARGET = ['workspaceId' => self::ID, 'planId' => self::ID];
    public const READ = self::TARGET + ['revisionId' => self::ID];
    public const CREATE = [
        'workspaceId' => self::ID,
        'requestKey' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]*$', 'minLength' => 16, 'maxLength' => 64],
        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
        'calendarYear' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => 9999],
        'categoryId' => self::ID,
        'payerId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
        'revision' => self::REVISION,
    ];
    public const APPEND_REVISION = self::TARGET + [
        'requestKey' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]*$', 'minLength' => 16, 'maxLength' => 64],
        'revision' => self::REVISION,
    ];
    public const ACTUAL = self::TARGET + [
        'transactionId' => self::ID,
        'payerId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
        'requestKey' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]*$', 'minLength' => 16, 'maxLength' => 64],
    ];
}
