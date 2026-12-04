<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ContractCheck;

use OCA\Mcp\Modules\Check\ContractCheck\Tools\CreateReviewTask;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckReviewTaskOperations;
use OCA\Mcp\Mcp\Tools\ToolContext;
use PHPUnit\Framework\TestCase;

final class CreateReviewTaskDefinitionTest extends TestCase {
    public function testCreateReviewTaskRequiresContractRevisionCalendarAndBothAppGrants(): void {
        $definition = CreateReviewTask::definition();
        $tool = $definition->toArray();

        self::assertSame('contractcheck_create_review_task', $definition->name);
        self::assertSame('contractcheck', $definition->module);
        self::assertSame('tasks', $definition->app);
        self::assertSame('create', $definition->operation);
        self::assertSame(['tasks' => ['create']], $definition->grantAllOf);
        self::assertSame(['contractId', 'revision', 'calendar'], $tool['inputSchema']['required']);
        self::assertArrayHasKey('operation_id', $tool['inputSchema']['properties']);
        self::assertArrayHasKey('plan_state', $tool['inputSchema']['properties']);
    }

    public function testPreviewReturnsRootLevelPlanProtocolFieldsWithoutToolEnvelope(): void {
        $plan = ['requiresConfirmation' => true, 'plan_state' => str_repeat('a', 64), 'operation_id' => str_repeat('b', 32) . '.2000.' . str_repeat('c', 64)];
        $writer = new class($plan) implements ContractCheckReviewTaskOperations {
            public function __construct(private array $plan) {}
            public function preview(array $arguments, string $uid): array { return $this->plan; }
            public function execute(array $arguments, string $uid): array { return []; }
        };

        $result = (new CreateReviewTask($writer))->preview([], new ToolContext('alice'));

        self::assertSame($plan, $result);
        self::assertArrayHasKey('plan_state', $result);
        self::assertArrayHasKey('operation_id', $result);
        self::assertArrayNotHasKey('structuredContent', $result);
        self::assertArrayNotHasKey('content', $result);
    }
}
