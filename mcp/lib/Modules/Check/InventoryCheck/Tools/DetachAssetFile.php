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

final class DetachAssetFile implements WriteTool {
    private const POSITIVE = ['type' => 'integer', 'minimum' => 1];

    public function __construct(private CheckLocalWrite $writes, private InventoryCheckAssetFiles $files) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck', 'inventorycheck_detach_asset_file', 'edit',
            'Detach one reviewed file reference while preserving the original file and native asset history.',
            ['assetKey' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'], 'expectedRevision' => self::POSITIVE, 'fileLinkId' => self::POSITIVE,
                'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500]],
            ['assetKey', 'expectedRevision', 'fileLinkId', 'reason'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->files->detachSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->files->detachSnapshot(...), $this->files->detachApply(...), $this->files->authorizeDetach(...),
            InventoryCheckAssetFiles::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
