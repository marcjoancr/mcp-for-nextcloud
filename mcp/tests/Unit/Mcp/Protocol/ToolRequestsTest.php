<?php
/* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later */
declare(strict_types=1);
namespace OCA\Mcp\Tests\Unit\Mcp\Protocol;
use PHPUnit\Framework\TestCase;

use OCA\Mcp\Mcp\Protocol\ToolRequests;
use OCA\Mcp\Mcp\Guide\ToolGuide;
use OCA\Mcp\Mcp\Tools\ToolRegistry;
final class ToolRequestsTest extends TestCase {
    public function testGuideDescribesTheBuiltInStatusTool(): void {
        $detail = (new ToolGuide([]))->result([], ['tool' => 'mcp_status']);
        self::assertSame('mcp_status', $detail['structuredContent']['name']);
        $parameters = $detail['structuredContent']['tool']['parameters'];
        self::assertCount(1, $parameters);
        self::assertSame('check_operation_id', $parameters[0]['name']);
        self::assertSame('string', $parameters[0]['type']);
        self::assertFalse($parameters[0]['required']);
    }

    public function testDiagnosticAndValidationEnvelopesMatchBothEras(): void {
        $registry = $this->createMock(ToolRegistry::class);
        $registry->expects(self::never())->method('call');
        $registry->method('checkCapabilities')->with('alice')->willReturn([
            'customercheck' => ['customercheck_read_company' => ['state' => 'connection_selection_required']],
        ]);
        $requests = new ToolRequests(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), $registry);
        self::assertSame('mcp_status', $requests->list('alice')[0]['name']);
        foreach ([false, true] as $modern) {
            $result = $requests->call('id', ['name' => 'mcp_status'], 'alice', $modern);
            self::assertSame('MCP endpoint available', $result['body']['result']['content'][0]['text']);
            self::assertNotSame('', $result['body']['result']['structuredContent']['serverVersion']);
            self::assertSame('connection_selection_required',
                $result['body']['result']['structuredContent']['check']['customercheck']['customercheck_read_company']['state']);
            self::assertSame($modern, isset($result['body']['result']['resultType']));
            self::assertSame(['status' => 200, 'body' => ['jsonrpc' => '2.0', 'id' => 4, 'error' => ['code' => -32602, 'message' => 'Invalid arguments']]],
                $requests->call(4, ['name' => 'mcp_status', 'arguments' => ['private' => 'secret']], 'alice', $modern));
        }
    }
}
