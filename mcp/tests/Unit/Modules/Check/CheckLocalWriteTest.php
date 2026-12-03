<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

final class CheckLocalWriteTest extends TestCase {
    public function testRetryUsesTheOriginalReceiptAndRechecksAccess(): void {
        $database = new SqliteDatabase($this, [new Version002700Date20261107000000()]);
        $db = $database->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $canAccess = true;
        $revision = 1;
        $effects = 0;
        $execution = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $tool = new ToolDefinition('contractcheck_create_contract_draft', 'contractcheck', 'create', '', []);
        $args = ['title' => 'Draft'];
        $snapshot = static function () use (&$revision): array { return ['title' => 'Draft', 'rev' => $revision]; };
        $apply = static function () use (&$effects): array { ++$effects; return ['contract' => ['id' => 135]]; };
        $authorize = static function () use (&$canAccess): void {
            if (!$canAccess) { throw new ToolFailure(ToolFailure::FORBIDDEN); }
        };
        $references = static fn (array $result): array => ['contractcheck_contract_id' => $result['contract']['id']];
        $plan = $execution->preview($tool, $args, 'alice', $snapshot);
        ++$revision;
        try {
            $execution->execute($tool, $args + array_intersect_key($plan, array_fill_keys(['plan_state', 'operation_id'], true)) + ['confirm' => true], 'alice', $snapshot, $apply, $authorize, $references);
            self::fail('A stale plan must be confirmed again.');
        } catch (PlanChanged $changed) {
            $plan = $changed->plan;
        }
        self::assertSame(0, $effects);
        $confirmed = $args + array_intersect_key($plan, array_fill_keys(['plan_state', 'operation_id'], true)) + ['confirm' => true];
        $result = $execution->execute($tool, $confirmed, 'alice', $snapshot, $apply, $authorize, $references);
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(['contract_id' => 135], $result['operation']['resource_refs']);
        $replay = $execution->execute($tool, $confirmed, 'alice', $snapshot, $apply, $authorize, $references);
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame(1, $effects);
        $canAccess = false;
        $this->expectException(ToolFailure::class);
        $execution->execute($tool, $confirmed, 'alice', $snapshot, $apply, $authorize, $references);
    }
}
