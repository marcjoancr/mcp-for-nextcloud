<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class CompleteUploadTransfer extends UploadTransferTool {
    public static function definition(): ToolDefinition {
        return self::tool('files_upload_complete', 'Verify the byte count and SHA-256 of an authorized upload, then publish the new file without replacing any existing file.', ['upload_id' => self::ID], ['upload_id']);
    }

    protected function transfer(array $arguments, string $user): array {
        return $this->uploads->complete($arguments['upload_id'], $user);
    }
}
