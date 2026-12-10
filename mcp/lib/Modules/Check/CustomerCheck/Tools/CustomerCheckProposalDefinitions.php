<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;

final class CustomerCheckProposalDefinitions {
    public static function terms(): array {
        $nullableDate = ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'];
        $minor = ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 9999999999999];
        return [
            'priceStatus' => CustomerCheckToolDefinition::choices(['pending', 'estimated', 'agreed', 'free']),
            'pricingModel' => CustomerCheckToolDefinition::choices(['fixed', 'recurring', 'time_materials']),
            'amountMinor' => $minor,
            'setupAmountMinor' => $minor,
            'currencyCode' => ['type' => ['string', 'null'], 'pattern' => '^[A-Za-z]{3}$'],
            'currencyDecimals' => ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 4],
            'cadence' => ['type' => ['string', 'null'], 'enum' => ['monthly', 'annual', null]],
            'taxTreatment' => CustomerCheckToolDefinition::choices(['unknown', 'included', 'excluded', 'not_applicable']),
            'basisDate' => $nullableDate,
            'startsOn' => $nullableDate,
            'startStatus' => CustomerCheckToolDefinition::choices(['unknown', 'provisional', 'confirmed']),
            'validUntil' => $nullableDate,
            'scope' => ['type' => ['string', 'null'], 'maxLength' => 5000],
            'billingResponsibleUid' => ['type' => ['string', 'null'], 'maxLength' => 64],
            'lines' => [
                'type' => 'array',
                'maxItems' => 100,
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'label' => CustomerCheckToolDefinition::text(200),
                        'kind' => CustomerCheckToolDefinition::choices(['base', 'setup', 'extra']),
                        'optional' => ['type' => 'boolean'],
                        'amountMinor' => $minor,
                    ],
                    'required' => ['label'],
                    'additionalProperties' => false,
                ],
                'description' => Translator::t('Optional exact line breakdown. Lines do not create invoices or cash and are not summed automatically.'),
            ],
        ];
    }
}
