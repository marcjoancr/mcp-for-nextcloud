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
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckUpdates;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class UpdateContract implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ContractCheckUpdates $updates) {}

    public static function definition(): ToolDefinition {
        $nullableDate = ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'];
        return ContractCheckDefinitions::build('contractcheck_update_contract', 'edit', 'Update a visible ContractCheck contract with manager and contract ACL checks plus the expected native revision. Clear a fixed-term end date only together with a coherent indefinite term.', [
            'id' => ['type' => 'integer', 'minimum' => 1],
            'revision' => ['type' => 'integer', 'minimum' => 0],
            'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            'refNo' => ['type' => ['string', 'null'], 'maxLength' => 64],
            'type' => ['type' => 'string', 'enum' => ContractCheckDefinitions::TYPES],
            'partnerId' => ['type' => ['integer', 'null'], 'minimum' => 1],
            'ownerUid' => ['type' => ['string', 'null'], 'maxLength' => 64],
            'scope' => ['type' => 'string', 'enum' => ['org', 'dept', 'restricted']],
            'signedAt' => $nullableDate,
            'startDate' => $nullableDate,
            'endDate' => $nullableDate,
            'termKind' => ['type' => 'string', 'enum' => ['fixed', 'auto_renew', 'indefinite']],
            'renewalValue' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 600],
            'renewalUnit' => ['type' => ['string', 'null'], 'enum' => ['months', 'years', null]],
            'noticeValue' => ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 36500],
            'noticeUnit' => ['type' => ['string', 'null'], 'enum' => ['days', 'months', null]],
            'noticeAnchor' => ['type' => 'string', 'enum' => ['contract_end', 'month_end', 'quarter_end', 'year_end', 'anytime']],
            'leadDays' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650]],
            'costCenter' => ['type' => ['string', 'null'], 'maxLength' => 64],
            'tags' => ['type' => 'array', 'maxItems' => 20, 'items' => ['type' => 'string', 'maxLength' => 40]],
            'notes' => ['type' => ['string', 'null'], 'maxLength' => 10000],
        ], ['id', 'revision']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->updates->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->updates->snapshot(...), $this->updates->apply(...),
            $this->updates->authorize(...), $this->updates->references(...),
        ));
    }
}
