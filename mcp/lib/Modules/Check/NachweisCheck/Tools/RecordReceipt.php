<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\NachweisCheck\Presentation\NachweisCheckResult;
use OCA\Mcp\Modules\Check\NachweisCheck\Writing\NachweisCheckReceipts;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class RecordReceipt implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private NachweisCheckReceipts $receipts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('nachweischeck', 'nachweischeck_record_receipt', 'create',
            'Record an ordinary, non-salary receipt in a project with an active financing plan. Every split must exactly match an active plan position and the receipt total. Possible duplicates are retained and flagged by NachweisCheck.', [
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'vendor' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'invoiceNo' => ['type' => ['string', 'null'], 'maxLength' => 128],
                'invoiceDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'paymentDate' => ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                'fxRateMilli' => ['type' => ['integer', 'null'], 'minimum' => 1],
                'totalMinor' => ['type' => 'integer', 'minimum' => 1],
                'taxMinor' => ['type' => 'integer', 'minimum' => 0],
                'purpose' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000],
                'splits' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => 50,
                    'items' => ['type' => 'object', 'properties' => [
                        'positionId' => ['type' => 'integer', 'minimum' => 1],
                        'amountMinor' => ['type' => 'integer', 'minimum' => 1],
                        'note' => ['type' => 'string', 'maxLength' => 1000],
                    ], 'required' => ['positionId', 'amountMinor'], 'additionalProperties' => false],
                ],
            ], ['projectId', 'vendor', 'invoiceDate', 'currency', 'totalMinor', 'taxMinor', 'purpose', 'splits']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->receipts->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return NachweisCheckResult::structured($this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->receipts->snapshot(...), $this->receipts->apply(...), $this->receipts->authorize(...), $this->receipts->references(...)));
    }
}
