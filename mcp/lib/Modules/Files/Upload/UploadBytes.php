<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Upload;

final class UploadBytes {
    public const CHUNK = 262144;
    public const MAX_FILE = 67108864;
    public const BASE64_LENGTH = 349528;

    public static function decode(string $encoded, int $size): string {
        if ($size < 0 || $size > self::CHUNK || strlen($encoded) !== 4 * intdiv($size + 2, 3)) {
            throw new UploadFailure('size_mismatch', 'The decoded payload must match the declared byte count.');
        }
        $bytes = base64_decode($encoded, true);
        if ($bytes === false || base64_encode($bytes) !== $encoded) {
            throw new UploadFailure('invalid_base64', 'Use canonical standard Base64 with padding.');
        }
        if (strlen($bytes) !== $size) {
            throw new UploadFailure('size_mismatch', 'The decoded payload must match the declared byte count.');
        }
        return $bytes;
    }

    public static function matches(string $bytes, int $size, string $sha256): bool {
        return strlen($bytes) === $size && hash_equals($sha256, hash('sha256', $bytes));
    }

    public static function digest(string $value): string {
        if (preg_match('/\A[a-fA-F0-9]{64}\z/', $value) !== 1) {
            throw new UploadFailure('invalid_sha256', 'Supply a SHA-256 digest as 64 hexadecimal characters.');
        }
        return strtolower($value);
    }
}
