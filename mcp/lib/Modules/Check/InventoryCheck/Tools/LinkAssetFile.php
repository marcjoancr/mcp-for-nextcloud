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
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckAssetFiles;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class LinkAssetFile implements WriteTool {
    private const POSITIVE = ['type' => 'integer', 'minimum' => 1];

    public function __construct(private CheckLocalWrite $writes, private InventoryCheckAssetFiles $files) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck', 'inventorycheck_link_asset_file', 'edit',
            'Review an existing Files original as acquisition invoice or warranty evidence. Confirmation checks the original file generation and the exact native asset revision.',
            ['assetKey' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'], 'expectedRevision' => self::POSITIVE, 'fileId' => self::POSITIVE,
                'role' => ['type' => 'string', 'enum' => ['acquisition_invoice', 'warranty']]],
            ['assetKey', 'expectedRevision', 'fileId', 'role'], ['files' => ['read']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->files->linkSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->files->linkSnapshot(...), $this->files->linkApply(...), $this->files->authorizeLink(...),
            InventoryCheckAssetFiles::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
