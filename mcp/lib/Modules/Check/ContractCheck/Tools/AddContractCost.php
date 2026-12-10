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
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckCostOperations;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class AddContractCost implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ContractCheckCostOperations $costs) {}

    public static function definition(): ToolDefinition {
        $date = ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'];
        return ContractCheckDefinitions::build('contractcheck_add_cost', 'edit',
            'Add a cost row to one visible editable ContractCheck contract after confirmation. The native model stores integer cents and an ISO 4217 currency; validity dates may remain unknown.',
            [
                'contractId' => ['type' => 'integer', 'minimum' => 1],
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'amountCents' => ['type' => 'integer', 'minimum' => 0],
                'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                'interval' => ['type' => 'string', 'enum' => ['once', 'monthly', 'quarterly', 'yearly']],
                'validFrom' => $date,
                'validTo' => $date,
            ], ['contractId', 'label', 'amountCents', 'currency', 'interval']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->costs->addSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->costs->addSnapshot(...), $this->costs->add(...),
            $this->costs->authorize(...), ContractCheckCostOperations::references(...),
        ));
    }
}
