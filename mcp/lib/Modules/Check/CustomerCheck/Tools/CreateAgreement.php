<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class CreateAgreement extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_create_agreement',
            'create',
            Translator::t('Create a CustomerCheck agreement after confirmation. The native amount is integer euro cents; zero remains ambiguous and no monthly fee is inferred.'),
            CustomerCheckToolDefinition::company() + self::fields(),
            [...array_keys(CustomerCheckToolDefinition::company()), 'productCode', 'label', 'startsAt'],
        );
    }

    private static function fields(): array {
        return [
            'productCode' => CustomerCheckToolDefinition::text(64),
            'kind' => CustomerCheckToolDefinition::choices(['license', 'partner', 'onetime']),
            'label' => CustomerCheckToolDefinition::text(255),
            'limits' => ['type' => 'object', 'additionalProperties' => true],
            'startsAt' => CustomerCheckToolDefinition::date(),
            'validUntil' => CustomerCheckToolDefinition::date(),
            'amountCents' => ['type' => 'integer', 'minimum' => 0, 'description' => Translator::t('Optional net amount in integer euro cents. The native field defaults to zero, which does not distinguish an unknown price from an explicitly free agreement.')],
        ];
    }

    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planCreateAgreement($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->createAgreement($plan, $userId); }
}
