<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckProposals;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class CreateCommercialProposal implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private CustomerCheckProposals $proposals) {}

    private static function toolDescription(): string {
        return Translator::t('Create a versioned commercial proposal after confirmation. This records the first version of the proposed commercial terms.');
    }
    private static function properties(): array {
        return CustomerCheckToolDefinition::company() + [
            'stableKey' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 96],
        ] + CustomerCheckProposalDefinitions::terms();
    }
    private static function required(): array {
        return [...array_keys(CustomerCheckToolDefinition::company()), 'stableKey', 'priceStatus', 'pricingModel'];
    }

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_create_commercial_proposal',
            'create',
            self::toolDescription(),
            self::properties(),
            self::required(),
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(
            self::definition(),
            $arguments,
            $context->userId,
            $this->proposals->snapshotCreate(...),
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->proposals->snapshotCreate(...),
            $this->proposals->create(...),
            $this->proposals->authorize(...),
            $this->proposals->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
