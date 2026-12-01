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
use OCA\Mcp\Modules\Files\Upload\UploadFailure;

final class UploadBinaryFile extends StartUploadTransfer {
    public static function definition(): ToolDefinition {
        return self::tool('files_upload_binary', 'Create a new binary file up to 256 KiB through MCP. Preview using metadata, then confirm with the plan_state and original Base64. Never overwrite an existing file.',
            self::startProperties(UploadBytes::CHUNK) + ['content_base64' => self::PAYLOAD], ['path', 'size', 'sha256']);
    }

    protected function transfer(array $arguments, string $user): array {
        if (!isset($arguments['content_base64'])) {
            throw new UploadFailure('payload_required', 'Supply content_base64 when confirming the upload.');
        }
        $bytes = UploadBytes::decode($arguments['content_base64'], $arguments['size']);
        if (!UploadBytes::matches($bytes, $arguments['size'], UploadBytes::digest($arguments['sha256']))) {
            throw new UploadFailure('integrity_mismatch', 'The decoded bytes do not match the declared SHA-256.');
        }
        return $this->uploads->start(self::definition()->name, $user, $arguments, $bytes);
    }
}
