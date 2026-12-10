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
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckPartyOperations;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class UpdateContractParty implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ContractCheckPartyOperations $parties) {}

    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::build('contractcheck_update_party', 'edit',
            'Replace the editable fields of one exact organization-shared ContractCheck party after confirmation. All editable fields are required; submit null explicitly to clear an optional field. The qualified native service rechecks the reviewed row before updating.',
            self::properties(), ['partyId', 'name', 'contactName', 'contactEmail', 'contactPhone', 'contactUid', 'address', 'notes']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->parties->updateSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->parties->updateSnapshot(...), $this->parties->update(...),
            $this->parties->authorize(...), ContractCheckPartyOperations::references(...),
        ));
    }

    private static function properties(): array {
        return [
            'partyId' => ['type' => 'integer', 'minimum' => 1],
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            'contactName' => ['type' => ['string', 'null'], 'maxLength' => 255],
            'contactEmail' => ['type' => ['string', 'null'], 'maxLength' => 255],
            'contactPhone' => ['type' => ['string', 'null'], 'maxLength' => 64],
            'contactUid' => ['type' => ['string', 'null'], 'maxLength' => 64],
            'address' => ['type' => ['string', 'null'], 'maxLength' => 4000],
            'notes' => ['type' => ['string', 'null'], 'maxLength' => 10000],
        ];
    }
}
