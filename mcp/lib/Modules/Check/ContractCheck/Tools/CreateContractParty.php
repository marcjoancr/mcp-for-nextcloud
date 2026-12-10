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

final class CreateContractParty implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ContractCheckPartyOperations $parties) {}

    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::build('contractcheck_create_party', 'create',
            'Create an organization-shared ContractCheck party after confirmation. Only native managers may write; the native service validates contact email and any linked Nextcloud user.',
            self::properties(), ['name']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->parties->createSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->parties->createSnapshot(...), $this->parties->create(...),
            $this->parties->authorize(...), ContractCheckPartyOperations::references(...),
        ));
    }

    private static function properties(): array {
        return [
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
