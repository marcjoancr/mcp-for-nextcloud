<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Files\Upload;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Files\FilesToolCatalog;
use OCA\Mcp\Modules\Files\Upload\UploadBytes;
use PHPUnit\Framework\TestCase;

final class BinaryUploadTest extends TestCase {
    public function testTransfersAreAdvertisedWithoutChangingTheLegacyUploadSchema(): void {
        $tools = FilesToolCatalog::definitions();
        self::assertSame(['path', 'size', 'confirm_shared'], array_keys($tools['files_upload']['inputSchema']['properties']));
        self::assertSame([], array_values(array_diff([
            'files_upload_binary', 'files_upload_init', 'files_upload_chunk',
            'files_upload_status', 'files_upload_complete', 'files_upload_abort',
        ], array_keys($tools))));
    }

    public function testVerifiedDecodingPreservesArbitraryBytes(): void {
        $bytes = "\x89PNG\r\n\x1a\n\0\xff";
        self::assertSame($bytes, UploadBytes::decode(base64_encode($bytes), 10));
        self::assertTrue(UploadBytes::matches($bytes, 10, hash('sha256', $bytes)));
        self::assertFalse(UploadBytes::matches($bytes, 9, hash('sha256', $bytes)));
        self::assertFalse(UploadBytes::matches($bytes, 10, str_repeat('0', 64)));
    }

    public function testRejectsNonCanonicalBase64(): void {
        $this->expectException(ToolFailure::class);
        UploadBytes::decode('Zh==', 1);
    }
}
