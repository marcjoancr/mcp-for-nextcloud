<?php
/* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Files\Upload;

use OCA\Mcp\Modules\Files\Upload\ChatGptFileDownload;
use OCA\Mcp\Modules\Files\Upload\UploadFailure;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChatGptFileDownloadTest extends TestCase {
    private const URL = 'https://files.oaiusercontent.com/file-example?sig=temporary';

    public static function supportedOrigins(): array {
        return [
            'files' => [self::URL],
            'north europe' => ['https://sdmntprnortheu.oaiusercontent.com/files/file-example?sig=temporary'],
            'denmark east' => ['https://sdmntprdenmarkeast.oaiusercontent.com/files/file-example?sig=temporary'],
        ];
    }

    #[DataProvider('supportedOrigins')]
    public function testDownloadsMultiMegabyteBinaryWithRedirectsDisabled(string $url): void {
        $bytes = str_repeat("%PDF-1.7\0\xff", 350000);
        $service = $this->service($bytes, strlen($bytes), url: $url);
        $file = (new ChatGptFileDownload($service))->open($url, strlen($bytes), hash('sha256', $bytes));
        try {
            self::assertSame($bytes, stream_get_contents($file));
        } finally {
            fclose($file);
        }
    }

    public static function invalidTransfers(): array {
        return [
            'extra bytes without Content-Length' => ['over', 3, '', 'size_mismatch'],
            'short body' => ['a', 2, '', 'size_mismatch'],
            'incorrect digest' => ['bad', 3, '3', 'integrity_mismatch'],
            'redirect' => ['', 0, '0', 'reference_unavailable', 302],
        ];
    }

    #[DataProvider('invalidTransfers')]
    public function testRejectsUnverifiedResponse(string $bytes, int $size, string $length, string $reason, int $status = 200): void {
        try {
            (new ChatGptFileDownload($this->service($bytes, $length, $status)))
                ->open(self::URL, $size, str_repeat('0', 64));
            self::fail('An unverified download was accepted');
        } catch (UploadFailure $error) {
            self::assertSame($reason, $error->reason);
        }
    }

    public function testDisallowedOriginsNeverReachTheHttpClient(): void {
        $service = $this->createMock(IClientService::class);
        $service->expects(self::never())->method('newClient');
        $download = new ChatGptFileDownload($service);
        foreach (['http://files.oaiusercontent.com/test', 'https://example.test/test', 'https://files.oaiusercontent.com.example.test/test',
            'https://files.oaiusercontent.com@localhost/test', 'https://files.oaiusercontent.com:444/test', 'https://files.oaiusercontent.com/test#fragment',
            'https://unverified.oaiusercontent.com/test', 'https://sdmntprnortheu.oaiusercontent.com.example.test/test',
            'https://sdmntprnortheu.oaiusercontent.com@localhost/test'] as $url) {
            try {
                $download->open($url, 0, hash('sha256', ''));
                self::fail('A disallowed origin was accepted');
            } catch (UploadFailure $error) {
                self::assertSame('reference_origin_unsupported', $error->reason);
            }
        }
    }

    private function service(string $bytes, int|string $length, int $status = 200, string $url = self::URL): IClientService {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $bytes);
        rewind($stream);
        $response = $this->createMock(IResponse::class);
        $response->method('getStatusCode')->willReturn($status);
        $response->method('getHeader')->willReturnCallback(fn (string $name): string => $name === 'Content-Length' ? (string)$length : '');
        $response->method('getBody')->willReturn($stream);
        $client = $this->createMock(IClient::class);
        $client->expects(self::once())->method('get')->with($url, self::callback(static fn (array $options): bool =>
            $options['allow_redirects'] === false && $options['stream'] === true && $options['decode_content'] === false))->willReturn($response);
        $service = $this->createMock(IClientService::class);
        $service->expects(self::once())->method('newClient')->willReturn($client);
        return $service;
    }
}
