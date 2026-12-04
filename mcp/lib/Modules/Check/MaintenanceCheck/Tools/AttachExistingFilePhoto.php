<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Presentation\MaintenanceCheckResult;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Writing\MaintenanceCheckPhotoAttachment;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class AttachExistingFilePhoto implements WriteTool {
    public function __construct(private MaintenanceCheckPhotoAttachment $attachment) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('maintenancecheck', 'maintenancecheck_attach_existing_file_photo', 'edit',
            'Attach an existing JPEG, PNG, or WebP file you can read in Nextcloud to an accessible, open work order after review.', [
                'workOrderId' => ['type' => 'integer', 'minimum' => 1],
                'fileId' => ['type' => 'integer', 'minimum' => 1],
            ], ['workOrderId', 'fileId'], grantAllOf: ['files' => ['read']]);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->attachment->preview(self::definition(), $arguments, $context->userId);
    }

    public function execute(array $arguments, ToolContext $context): array {
        return MaintenanceCheckResult::structured($this->attachment->execute(self::definition(), $arguments, $context->userId));
    }
}
