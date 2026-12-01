<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class CheckUploadStatus extends UploadTransferTool {
    public static function definition(): ToolDefinition {
        return new ToolDefinition(
            'files_upload_status', 'files', 'read', 'Read an authorized upload status and its next byte offset or completed receipt.',
            self::schema(['upload_id' => self::ID], ['upload_id']),
        );
    }

    protected function transfer(array $arguments, string $user): array {
        return $this->uploads->status($arguments['upload_id'], $user);
    }
}
