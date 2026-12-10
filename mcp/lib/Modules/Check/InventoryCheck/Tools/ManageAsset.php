<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckAssets;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ManageAsset implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InventoryCheckAssets $assets) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck',
            'inventorycheck_manage_asset',
            'edit',
            'Create or update a serialized asset in InventoryCheck. Every action requires office access and confirmation; these records do not change stock counts.',
            [
                'action' => ['type' => 'string', 'enum' => ['create', 'updateDetails', 'setOwners', 'updateCustody', 'changeStatus']],
                'assetKey' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$', 'description' => 'Stable asset key returned by InventoryCheck. Required for updates.'],
                'expectedRevision' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Revision read immediately before preparing the write. Required for updates.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'assetTag' => ['type' => ['string', 'null'], 'maxLength' => 64],
                'description' => ['type' => ['string', 'null'], 'maxLength' => 4000],
                'serialNumber' => ['type' => ['string', 'null'], 'maxLength' => 128],
                'acquiredOn' => ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'warrantyUntil' => ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'owners' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => 20,
                    'items' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                        'ownerKind' => ['type' => 'string', 'enum' => ['person', 'company']],
                        'personId' => InventoryCheckToolDefinition::id('Existing InventoryCheck person record ID; required for a person owner.'),
                        'companyName' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        'shareBps' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10000],
                    ], 'required' => ['ownerKind', 'shareBps']],
                ],
                'custody' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['unassigned', 'person', 'company']],
                        'personId' => InventoryCheckToolDefinition::id('Existing InventoryCheck person record ID; required for person custody.'),
                        'companyName' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        'locationId' => InventoryCheckToolDefinition::id('Active InventoryCheck location visible to the acting office user.'),
                    ],
                    'required' => ['kind'],
                ],
                'status' => ['type' => 'string', 'enum' => ['active', 'lost', 'retired']],
            ],
            ['action'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->assets->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->assets->snapshot(...),
            $this->assets->apply(...),
            $this->assets->authorize(...),
            $this->assets->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
