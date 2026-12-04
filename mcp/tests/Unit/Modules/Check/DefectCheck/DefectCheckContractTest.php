<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\DefectCheck;

use OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability;
use OCA\Mcp\Modules\Check\DefectCheck\DefectCheckToolCatalog;
use PHPUnit\Framework\TestCase;

final class DefectCheckContractTest extends TestCase {
    public function testSubmissionNeedsTheTicketWriteGrantAndDoesNotAcceptTrackingCredentials(): void {
        $tool = DefectCheckToolCatalog::definitions()['defectcheck_submit_report'];
        self::assertSame(['defectcheck', 'ticketcheck'], ToolAvailability::requiredApps($tool));
        self::assertSame(['ticketcheck' => ['create']], $tool['grantAllOf']);
        self::assertArrayNotHasKey('trackingToken', $tool['inputSchema']['properties']);
        self::assertArrayNotHasKey('reporterEmail', $tool['inputSchema']['properties']);
    }
}
