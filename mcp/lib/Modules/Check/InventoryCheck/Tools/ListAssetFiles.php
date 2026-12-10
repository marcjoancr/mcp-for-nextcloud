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
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckAssetFiles;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListAssetFiles implements Tool {
    private const POSITIVE = ['type' => 'integer', 'minimum' => 1];

    public function __construct(private InventoryCheckAssetFiles $files) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck', 'inventorycheck_list_asset_files', 'read',
            'List visible acquisition and warranty file references and their freshness for one asset. Continue from the native cursor even if a page has no visible files.',
            ['assetKey' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'], 'afterId' => self::POSITIVE, 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
            ['assetKey'], ['files' => ['read']],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->files->list($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
