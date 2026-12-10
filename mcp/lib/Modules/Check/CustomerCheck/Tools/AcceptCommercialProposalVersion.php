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

final class AcceptCommercialProposalVersion implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private CustomerCheckProposals $proposals) {}

    private static function toolDescription(): string {
        return Translator::t('Record explicit acceptance of one exact agreed or free commercial proposal version. This is evidence of acceptance, not an invoice, contract activation, or receipt of money.');
    }
    private static function properties(): array {
        return CustomerCheckToolDefinition::company() + [
            'proposalId' => CustomerCheckToolDefinition::id(Translator::t('CustomerCheck commercial proposal ID.')),
            'revision' => ['type' => 'integer', 'minimum' => 1],
            'evidenceId' => CustomerCheckToolDefinition::id(Translator::t('Optional Files evidence identity on this exact revision.')),
        ];
    }
    private static function required(): array {
        return [...array_keys(CustomerCheckToolDefinition::company()), 'proposalId', 'revision'];
    }

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_accept_commercial_proposal_version',
            'edit',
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
            $this->proposals->snapshotAccept(...),
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->proposals->snapshotAccept(...),
            $this->proposals->accept(...),
            $this->proposals->authorize(...),
            $this->proposals->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
