<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ContractCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ContractCheck\ContractCheckToolCatalog;
use PHPUnit\Framework\TestCase;

final class ContractCheckCatalogTest extends TestCase {
    public function testCatalogPublishesBoundedContractReadsAndDraftCreation(): void {
        $classes = ContractCheckToolCatalog::classes();
        self::assertCount(8, $classes);
        foreach ($classes as $class) {
            self::assertTrue(is_a($class, Tool::class, true));
        }

        $definitions = ContractCheckToolCatalog::definitions();
        self::assertSame([
            'contractcheck_list_contracts',
            'contractcheck_read_contract',
            'contractcheck_list_documents',
            'contractcheck_create_contract_draft',
            'contractcheck_prepare_review_task',
            'contractcheck_create_review_task',
            'contractcheck_update_contract',
            'contractcheck_link_document',
        ], array_keys($definitions));
        self::assertSame('read', $definitions['contractcheck_list_contracts']['operation']);
        self::assertSame('read', $definitions['contractcheck_read_contract']['operation']);
        self::assertSame('create', $definitions['contractcheck_create_contract_draft']['operation']);
        self::assertSame('read', $definitions['contractcheck_prepare_review_task']['operation']);
        self::assertSame(['tasks' => ['create']], $definitions['contractcheck_prepare_review_task']['grantAllOf']);
        self::assertSame('tasks', $definitions['contractcheck_prepare_review_task']['app']);
        self::assertSame('create', $definitions['contractcheck_create_review_task']['operation']);
        self::assertSame(['tasks' => ['create']], $definitions['contractcheck_create_review_task']['grantAllOf']);
        self::assertSame('tasks', $definitions['contractcheck_create_review_task']['app']);
        self::assertSame('edit', $definitions['contractcheck_update_contract']['operation']);
        self::assertSame('edit', $definitions['contractcheck_link_document']['operation']);
        self::assertSame(['files' => ['read']], $definitions['contractcheck_link_document']['grantAllOf']);
        self::assertSame('read', $definitions['contractcheck_list_documents']['operation']);
        self::assertSame(['files' => ['read']], $definitions['contractcheck_list_documents']['grantAllOf']);
        self::assertTrue(is_a($classes[3], WriteTool::class, true));
        self::assertSame(100, $definitions['contractcheck_list_contracts']['inputSchema']['properties']['limit']['maximum']);
        self::assertSame(10000, $definitions['contractcheck_list_contracts']['inputSchema']['properties']['offset']['maximum']);
    }
}
