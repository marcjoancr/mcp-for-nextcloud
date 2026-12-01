<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Files\Upload\UploadBytes;

final class InitUploadTransfer extends StartUploadTransfer {
    public static function definition(): ToolDefinition {
        return self::tool('files_upload_init', 'Authorize a resumable binary upload through MCP. Confirm with the returned plan_state. After confirmation, send the original bytes with files_upload_chunk.',
            self::startProperties(UploadBytes::MAX_FILE), ['path', 'size', 'sha256', 'request_id']);
    }

    protected function transfer(array $arguments, string $user): array {
        return $this->uploads->start(self::definition()->name, $user, $arguments);
    }
}
