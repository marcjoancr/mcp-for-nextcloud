<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckCommercialTerms;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class AppendCommercialTerms implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private CustomerCheckCommercialTerms $terms) {}

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_append_commercial_terms',
            'edit',
            'Review and append a commercial commitment revision for a CustomerCheck company. The revision records EUR price intent, cadence, start-date certainty and billing responsibility.',
            CustomerCheckToolDefinition::company() + [
                'expectedRevision' => ['type' => 'integer', 'minimum' => 0],
                'priceStatus' => CustomerCheckToolDefinition::choices(['unknown', 'pending', 'estimated', 'agreed', 'free']),
                'billingCadence' => CustomerCheckToolDefinition::choices(['unknown', 'monthly', 'annual', 'one_time']),
                'effectiveDateStatus' => CustomerCheckToolDefinition::choices(['unknown', 'provisional', 'confirmed']),
                'amountCents' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9007199254740991],
                'effectiveDate' => CustomerCheckToolDefinition::date(),
                'billingResponsibleUid' => CustomerCheckToolDefinition::text(64),
            ],
            ['workspaceId', 'companyId', 'expectedRevision', 'priceStatus', 'billingCadence', 'effectiveDateStatus'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->terms->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->terms->snapshot(...),
            $this->terms->append(...), $this->terms->authorize(...), $this->terms->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
