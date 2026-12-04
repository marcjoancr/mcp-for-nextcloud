<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\SnackCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\SnackCheck\Access\SnackCheckAccess;
use OCA\Mcp\Modules\Check\SnackCheck\SnackCheckModule;
use OCA\Mcp\Modules\Check\SnackCheck\SnackCheckToolCatalog;
use OCA\Mcp\Modules\Check\SnackCheck\Integration\SnackCheckNativeServices;
use OCA\Mcp\Modules\Check\SnackCheck\Tools\RecordOwnConsumption;
use OCA\Mcp\Modules\Check\SnackCheck\Writing\SnackCheckConsumption;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class SnackCheckConsumptionTest extends TestCase {
    use AssertsReadablePlans;

    public function testOnlyConfirmationRecordsTheDisplayedPersonalChargeOnce(): void {
        $service = new SnackWriteNativeFixture();
        $module = $this->build($service);
        $tool = 'snackcheck_record_own_consumption';
        $arguments = ['itemId' => 6, 'quantity' => 2];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
        self::assertSame(250, $plan['after']['lineTotalCents']);
        self::assertSame([], $service->writes);

        $confirmed = $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['id' => 41, 'itemId' => 6, 'quantity' => 2, 'lineTotalCents' => 250, 'currency' => 'EUR'], $result['consumption']);
        self::assertSame(['consumption_id' => 41], $result['operation']['resource_refs']);
        self::assertSame('self', $service->writes[0]['mode']);
        self::assertSame('alice', $service->writes[0]['actorUserId']);
        self::assertSame(['period', 'item', 'rate', 'create'], $service->events);

        $replay = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($replay['operation']['replayed']);
        self::assertCount(1, $service->writes);
        $service->owner = 'bob';
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $module->call($tool, $confirmed, 'alice');
    }

    public function testAChangedPriceRequiresARevisedPlanBeforeRecording(): void {
        $service = new SnackWriteNativeFixture();
        $module = $this->build($service);
        $tool = 'snackcheck_record_own_consumption';
        $arguments = ['itemId' => 6, 'quantity' => 2];
        $plan = $module->preview($tool, $arguments, 'alice');
        $service->price = 150;
        try {
            $module->call($tool, $arguments + [
                'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
            ], 'alice');
            self::fail('Changing the item price must invalidate the plan.');
        } catch (\OCA\Mcp\Mcp\Confirmation\PlanChanged) {
            self::assertSame([], $service->writes);
        }
    }

    private function build(SnackWriteNativeFixture $service): SnackCheckModule {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(SnackCheckNativeServices::VERSION);
        $users = $this->createStub(IUserManager::class);
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users->method('get')->willReturn($user);
        $native = new SnackCheckNativeServices(static fn (): object => $service);
        $access = new SnackCheckAccess($apps, $users, $native);

        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $factories = array_fill_keys(array_keys(SnackCheckToolCatalog::definitions()), static fn () => throw new \LogicException('Read factory unused'));
        $factories['snackcheck_record_own_consumption'] = static fn () => new RecordOwnConsumption($writer, new SnackCheckConsumption($access, $native));
        return new SnackCheckModule($factories, $access);
    }
}

final class SnackWriteNativeFixture {
    public int $price = 125;
    public string $owner = 'alice';
    public array $writes = [];
    public array $events = [];

    public function canAccessApp(string $uid): bool {
        return $uid === 'alice';
    }

    public function findByCode(string $code): ?object {
        return $code === 'DEFAULT' ? new class {
            public function getId(): int { return 11; }
            public function getActive(): int { return 1; }
            public function getName(): string { return 'Main kitchen'; }
        } : null;
    }

    public function findOpen(): object {
        return $this;
    }

    public function lockRow(int $id): ?object {
        $this->events[] = 'period';
        return $id === 41 ? $this : null;
    }

    public function get(int $id): object {
        return $this;
    }

    public function getForUpdate(int $id): object {
        $this->events[] = 'item';
        return $this;
    }

    public function assertUserLog(string $uid): void {
        $this->events[] = 'rate';
    }

    public function create(array $data): array {
        $this->events[] = 'create';
        $this->writes[] = $data;
        return ['log' => $this, 'replay' => false];
    }

    public function find(int $id): ?object {
        return $id === 41 ? $this : null;
    }

    public function getId(): int { return 41; }
    public function getSiteId(): int { return 11; }
    public function getItemId(): int { return 6; }
    public function getPeriodId(): int { return 41; }
    public function getActive(): int { return 1; }
    public function getLabel(): string { return '2026-12'; }
    public function getState(): string { return 'open'; }
    public function getName(): string { return 'Synthetic coffee'; }
    public function getPriceCents(): int { return $this->price; }
    public function getCurrency(): string { return 'EUR'; }
    public function getQty(): int { return 2; }
    public function getLineTotalCents(): int { return 250; }
    public function getUserId(): string { return $this->owner; }
    public function getLoggedBy(): string { return 'alice'; }
    public function getBillingBucket(): string { return 'personal'; }
    public function getVoidedAt(): ?object { return null; }
}
