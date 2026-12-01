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

final class AppendUploadChunk extends UploadTransferTool {
    public static function definition(): ToolDefinition {
        return self::tool('files_upload_chunk', 'Send the next fixed-size Base64 chunk of an authorized upload. The final chunk can be shorter. Retry an identical chunk at the same offset after a lost response.',
            [
                'upload_id' => self::ID,
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => UploadBytes::MAX_FILE, 'description' => 'Zero-based byte offset.'],
                'content_base64' => ['type' => 'string', 'minLength' => 4, 'maxLength' => UploadBytes::BASE64_LENGTH, 'description' => 'Canonical standard Base64 of the chunk.'],
            ], ['upload_id', 'offset', 'content_base64']);
    }

    protected function transfer(array $arguments, string $user): array {
        return $this->uploads->chunk($arguments['upload_id'], $user, $arguments);
    }
}
