<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckDrafts;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class CreateContractDraft implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ContractCheckDrafts $drafts) {}

    public static function definition(): ToolDefinition {
        $nullableDate = ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'];
        return ContractCheckDefinitions::build(
            'contractcheck_create_contract_draft',
            'create',
            'Create a ContractCheck draft after confirmation. Omitted termKind retains the legacy fixed-term behavior. Use an explicit indefinite term and null endDate when the agreement has no end date.',
            [
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'type' => ['type' => 'string', 'enum' => ContractCheckDefinitions::TYPES],
                'partnerId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                'ownerUid' => ['type' => ['string', 'null'], 'maxLength' => 64],
                'scope' => ['type' => 'string', 'enum' => ['org', 'dept', 'restricted']],
                'refNo' => ['type' => ['string', 'null'], 'maxLength' => 64],
                'signedAt' => $nullableDate,
                'startDate' => $nullableDate,
                'endDate' => $nullableDate,
                'termKind' => ['type' => 'string', 'enum' => ['fixed', 'auto_renew', 'indefinite']],
                'renewalValue' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 600],
                'renewalUnit' => ['type' => ['string', 'null'], 'enum' => ['months', 'years', null]],
                'noticeValue' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 36500],
                'noticeUnit' => ['type' => 'string', 'enum' => ['days', 'months']],
                'noticeAnchor' => ['type' => 'string', 'enum' => ['contract_end', 'month_end', 'quarter_end', 'year_end', 'anytime']],
                'costCenter' => ['type' => ['string', 'null'], 'maxLength' => 64],
                'tags' => ['type' => 'array', 'maxItems' => 20, 'items' => ['type' => 'string', 'maxLength' => 40]],
                'notes' => ['type' => ['string', 'null'], 'maxLength' => 10000],
            ],
            ['title'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...), $this->drafts->apply(...),
            $this->drafts->authorize(...), $this->drafts->references(...),
        ));
    }
}
