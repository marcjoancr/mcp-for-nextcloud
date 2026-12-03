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
        return ContractCheckDefinitions::build(
            'contractcheck_create_contract_draft',
            'create',
            'Create a ContractCheck contract draft owned by the authenticated manager after confirmation. The default scope is restricted.',
            [
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'type' => ['type' => 'string', 'enum' => ContractCheckDefinitions::TYPES],
                'endDate' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                'noticeValue' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 36500],
                'noticeUnit' => ['type' => 'string', 'enum' => ['days', 'months']],
                'noticeAnchor' => ['type' => 'string', 'enum' => ['contract_end', 'month_end', 'quarter_end', 'year_end']],
                'scope' => ['type' => 'string', 'enum' => ['org', 'dept', 'restricted']],
                'refNo' => ['type' => 'string', 'maxLength' => 64],
            ],
            ['title', 'endDate', 'noticeValue', 'noticeUnit'],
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
