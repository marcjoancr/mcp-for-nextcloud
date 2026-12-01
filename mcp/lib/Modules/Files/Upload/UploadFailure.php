<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Upload;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

final class UploadFailure extends ToolFailure {
    public function __construct(public readonly string $reason, string $message, public readonly ?int $nextOffset = null) {
        parent::__construct($message);
    }

    public function result(): array {
        return [
            'isError' => true,
            'content' => [['type' => 'text', 'text' => $this->getMessage()]],
            'structuredContent' => ['code' => $this->reason, 'message' => $this->getMessage()]
                + ($this->nextOffset === null ? [] : ['nextOffset' => $this->nextOffset]),
        ];
    }
}
