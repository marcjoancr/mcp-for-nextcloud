<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class AbortUploadTransfer extends UploadTransferTool {
    public static function definition(): ToolDefinition {
        return self::tool('files_upload_abort', 'Cancel an authorized upload and discard its staged chunks. A completed file stays in Nextcloud.', ['upload_id' => self::ID], ['upload_id']);
    }

    protected function transfer(array $arguments, string $user): array {
        return $this->uploads->abort($arguments['upload_id'], $user);
    }
}
