<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Files\Upload\BinaryUploads;
use OCA\Mcp\Modules\Files\Upload\ChatGptFileDownload;
use OCA\Mcp\Modules\Files\Upload\UploadBytes;

final class UploadFileReference extends StartUploadTransfer {
    public function __construct(BinaryUploads $uploads, private ChatGptFileDownload $downloads) {
        parent::__construct($uploads);
    }

    public static function definition(): ToolDefinition {
        $file = [
            'type' => 'object',
            'description' => 'The native file reference supplied by ChatGPT for the original file.',
            'properties' => [
                'download_url' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8192],
                'file_id' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 256],
                'mime_type' => ['type' => 'string', 'maxLength' => 255],
                'file_name' => ['type' => 'string', 'maxLength' => 512],
            ],
            'required' => ['download_url', 'file_id'],
            'additionalProperties' => false,
        ];
        return new ToolDefinition(
            'files_upload_reference', 'files', 'create',
            'Create a new file from a native ChatGPT file reference up to 64 MiB or the server limit. Supply the original byte count and SHA-256 from the file client. Preview and confirm using the same path, size, hash and request ID. A refreshed reference may have a different file ID. The server downloads the bytes after confirmation. A client with filesystem access can use a resumable upload when it has no native file reference.',
            self::schema(self::startProperties(UploadBytes::MAX_FILE) + ['file' => $file], ['path', 'size', 'sha256', 'file']),
            openaiFileParameters: ['file'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        ChatGptFileDownload::checkUrl($arguments['file']['download_url']);
        return parent::preview($arguments, $context);
    }

    protected function transfer(array $arguments, string $user): array {
        ChatGptFileDownload::checkUrl($arguments['file']['download_url']);
        return $this->uploads->start(self::definition()->name, $user, $arguments, openSource: fn () => $this->downloads->open(
            $arguments['file']['download_url'], $arguments['size'], UploadBytes::digest($arguments['sha256']),
        ));
    }
}
