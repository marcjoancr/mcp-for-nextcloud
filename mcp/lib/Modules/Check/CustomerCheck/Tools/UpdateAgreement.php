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
use Closure;

final class UpdateAgreement extends CustomerCheckWriteTool {
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_update_agreement',
            'edit',
            Translator::t('Update the supplied CustomerCheck agreement fields after confirmation. The native revision and company scope are checked; the amount is integer euro cents and zero remains ambiguous.'),
            CustomerCheckToolDefinition::company() + [
                'agreementId' => CustomerCheckToolDefinition::id(Translator::t('Agreement ID belonging to this company.')),
                'productCode' => CustomerCheckToolDefinition::text(64),
                'kind' => CustomerCheckToolDefinition::choices(['license', 'partner', 'onetime']),
                'label' => CustomerCheckToolDefinition::text(255),
                'limits' => ['type' => 'object', 'additionalProperties' => true],
                'startsAt' => CustomerCheckToolDefinition::date(),
                'validUntil' => CustomerCheckToolDefinition::date(),
                'amountCents' => ['type' => 'integer', 'minimum' => 0, 'description' => Translator::t('Net amount in integer euro cents. The native field does not distinguish unknown from explicitly free.')],
            ],
            [...array_keys(CustomerCheckToolDefinition::company()), 'agreementId'],
        );
    }

    protected function snapshot(array $arguments, string $userId, bool $lock): array { return $this->writes->planUpdateAgreement($arguments, $userId, $lock); }
    protected function apply(array $plan, string $userId): array { return $this->writes->updateAgreement($plan, $userId); }
    protected function authorizationRecheck(): ?Closure { return $this->writes->verifyAgreement(...); }
}
