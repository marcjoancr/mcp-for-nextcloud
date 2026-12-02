<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Upload;

use OCP\Http\Client\IClientService;

/** Reads the verified bytes of a temporary OpenAI file reference. */
final class ChatGptFileDownload {
    private const FILE_URL = '~\Ahttps://(?:files|sdmntprnortheu|sdmntprdenmarkeast)\.oaiusercontent\.com/.~';
    private const TIMEOUT_SECONDS = 30;

    public function __construct(private IClientService $clients) {}

    public static function checkUrl(#[\SensitiveParameter] string $url): void {
        if (strlen($url) > 8192 || preg_match(self::FILE_URL, $url) !== 1 || strpbrk($url, "\\#") !== false
            || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            throw new UploadFailure('reference_origin_unsupported', 'Use a temporary HTTPS file reference from a supported OpenAI file host.');
        }
    }

    /** @return resource A verified temporary stream positioned at the beginning. Caller closes it. */
    public function open(#[\SensitiveParameter] string $url, int $size, string $expectedDigest) {
        self::checkUrl($url);
        if ($size < 0 || $size > UploadBytes::MAX_FILE) {
            throw new UploadFailure('size_mismatch', 'The declared file size exceeds the reference upload limit.');
        }
        $file = tmpfile();
        if ($file === false) {
            throw new UploadFailure('spool_write_failed', 'Could not open temporary storage for the file reference.');
        }
        $body = null;
        $verified = false;
        $deadline = hrtime(true) + self::TIMEOUT_SECONDS * 1000000000;
        try {
            $response = $this->clients->newClient()->get($url, [
                'allow_redirects' => false,
                'stream' => true,
                'decode_content' => false,
                'timeout' => self::TIMEOUT_SECONDS,
                'connect_timeout' => 5,
                'read_timeout' => 5,
                'headers' => ['Accept-Encoding' => 'identity'],
            ]);
            $body = $response->getBody();
            $encoding = strtolower(trim($response->getHeader('Content-Encoding')));
            if ($response->getStatusCode() !== 200 || !is_resource($body) || !in_array($encoding, ['', 'identity'], true)) {
                throw self::unavailable();
            }
            $length = trim($response->getHeader('Content-Length'));
            if ($length !== '' && (!ctype_digit($length) || (int)$length !== $size)) {
                throw self::sizeMismatch();
            }
            $digest = hash_init('sha256');
            $remaining = $size;
            while ($remaining >= 0 && !feof($body)) {
                if (hrtime(true) > $deadline) {
                    throw self::unavailable();
                }
                $bytes = fread($body, min(65536, $remaining + 1));
                if ($bytes === false || ($bytes === '' && !feof($body))) {
                    throw self::unavailable();
                }
                $remaining -= strlen($bytes);
                if ($remaining < 0) {
                    throw self::sizeMismatch();
                }
                if (fwrite($file, $bytes) !== strlen($bytes)) {
                    throw new UploadFailure('spool_write_failed', 'Could not stage the file reference.');
                }
                hash_update($digest, $bytes);
            }
            if (hrtime(true) > $deadline) {
                throw self::unavailable();
            }
            if ($remaining !== 0) {
                throw self::sizeMismatch();
            }
            if (!hash_equals($expectedDigest, hash_final($digest))) {
                throw new UploadFailure('integrity_mismatch', 'The downloaded bytes do not match the declared SHA-256.');
            }
            if (!rewind($file)) {
                throw new UploadFailure('spool_read_failed', 'Could not rewind the staged file reference.');
            }
            $verified = true;
            return $file;
        } catch (UploadFailure $error) {
            throw $error;
        } catch (\Throwable) {
            // HTTP exceptions can include the signed download URL.
            throw self::unavailable();
        } finally {
            if (is_resource($body)) {
                fclose($body);
            }
            if (!$verified) {
                fclose($file);
            }
        }
    }

    private static function sizeMismatch(): UploadFailure {
        return new UploadFailure('size_mismatch', 'The downloaded bytes do not match the declared file size.');
    }

    private static function unavailable(): UploadFailure {
        return new UploadFailure('reference_unavailable', 'Could not read the file reference. Ask ChatGPT for a fresh reference and retry.');
    }
}
