<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ExpenseCheck;

use DateTimeImmutable;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckModule;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckToolCatalog;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Modules\Check\ExpenseCheck\Reading\ExpenseCheckReader;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\ListOwnExpenses;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class ExpenseCheckModuleTest extends TestCase {
    public function testItPublishesTheOwnExpenseReadAndDraft(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame(['expensecheck_list_own_expenses', 'expensecheck_create_own_expense_draft'], array_keys($definitions));
        self::assertTrue($definitions['expensecheck_list_own_expenses']['annotations']['readOnlyHint']);
        self::assertFalse($definitions['expensecheck_list_own_expenses']['annotations']['destructiveHint']);
        self::assertTrue($definitions['expensecheck_list_own_expenses']['annotations']['idempotentHint']);
        self::assertSame(50, $definitions['expensecheck_list_own_expenses']['inputSchema']['properties']['limit']['maximum']);
        self::assertSame(10000, $definitions['expensecheck_list_own_expenses']['inputSchema']['properties']['offset']['maximum']);
        self::assertArrayNotHasKey('status', $definitions['expensecheck_list_own_expenses']['inputSchema']['properties']);
        self::assertArrayNotHasKey('required', $definitions['expensecheck_list_own_expenses']['inputSchema']);
    }

    public function testListIsRestrictedToTheActorAndReturnsMinimalExpenseFields(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('expensecheck_list_own_expenses', ['limit' => 999, 'offset' => 7], 'alice')['structuredContent'];

        self::assertSame([null, 'alice', null, 51, 7], $native->calls['findFiltered'][0]);
        self::assertSame([
            'id' => 91,
            'claimNumber' => 'EX-00091',
            'status' => 'submitted',
            'createdAt' => '2026-12-01T10:00:00+00:00',
            'currency' => 'EUR',
            'totalMinor' => 12345,
        ], $result['items'][0]);
        self::assertSame(57, $result['nextOffset']);
        self::assertArrayNotHasKey('title', $result['items'][0]);
        self::assertArrayNotHasKey('owner', $result['items'][0]);
        self::assertArrayNotHasKey('lines', $result['items'][0]);
        self::assertArrayNotHasKey('attachments', $result['items'][0]);
    }

    public function testMissingLimitUsesTheBoundedDefault(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('expensecheck_list_own_expenses', [], 'alice')['structuredContent'];

        self::assertSame([null, 'alice', null, 21, 0], $native->calls['findFiltered'][0]);
        self::assertSame(20, $result['limit']);
        self::assertSame(0, $result['offset']);
        self::assertSame(20, $result['nextOffset']);
        self::assertCount(20, $result['items']);
    }

    public function testNativeAppDenialStopsTheQuery(): void {
        [$module, $native] = $this->fixture(allowed: false);

        try {
            $module->call('expensecheck_list_own_expenses', ['limit' => 10], 'alice');
            self::fail('Expected a permission failure.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }

        self::assertSame([], $native->calls['findFiltered'] ?? []);
    }

    public function testUnsupportedAbsentOrDeniedAppIsHidden(): void {
        [$old] = $this->fixture(version: '1.0.4');
        self::assertFalse($old->permits('alice'));
        [$absent] = $this->fixture(nativeAvailable: false);
        self::assertFalse($absent->permits('alice'));
        [$denied] = $this->fixture(allowed: false);
        self::assertFalse($denied->permits('alice'));
    }

    /** @return array{ExpenseCheckModule, ExpenseCheckFakeServices} */
    private function fixture(
        string $version = '1.0.3',
        bool $nativeAvailable = true,
        bool $allowed = true,
    ): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($version);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn('alice');
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $native = new ExpenseCheckFakeServices('alice', $allowed);
        $services = new ExpenseCheckNativeServices(static function (string $class) use ($native, $nativeAvailable): object {
            if (!$nativeAvailable) {
                throw new \RuntimeException('Optional ExpenseCheck app is absent.');
            }
            return $native->service($class);
        });
        $access = new ExpenseCheckAccess($apps, $users, $services);
        $reader = new ExpenseCheckReader($access, $services);
        $factories = [];
        $factories = array_fill_keys(array_keys(ExpenseCheckToolCatalog::definitions()), static fn (): Tool => throw new \LogicException('Draft factory unused'));
        $factories['expensecheck_list_own_expenses'] = static fn (): Tool => new ListOwnExpenses($reader);

        return [new ExpenseCheckModule($factories, $access), $native];
    }
}

final class ExpenseCheckFakeServices {
    /** @var array<string, list<array<int, mixed>>> */
    public array $calls = [];

    public function __construct(public string $uid, public bool $allowed) {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\ExpenseCheck\\Service\\AccessControlService' => new class($this) {
                public function __construct(private ExpenseCheckFakeServices $owner) {}
                public function currentUserId(): string { return $this->owner->uid; }
                public function canUseApp(string $uid): bool {
                    return $this->owner->allowed && $uid === $this->owner->uid;
                }
            },
            'OCA\\ExpenseCheck\\Db\\ClaimMapper' => new class($this) {
                public function __construct(private ExpenseCheckFakeServices $owner) {}
                public function findFiltered(?string $status, ?string $uid, ?int $periodId, int $limit = 500, int $offset = 0): array {
                    $this->owner->calls['findFiltered'][] = [$status, $uid, $periodId, $limit, $offset];
                    $rows = [];
                    for ($i = 0; $i < $limit; $i++) {
                        $rows[] = new ExpenseCheckFakeClaim($i === 0 ? 91 : 100 + $i);
                    }
                    return $rows;
                }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}

final class ExpenseCheckFakeClaim {
    public function __construct(private int $id) {}
    public function getId(): int { return $this->id; }
    public function getClaimNo(): string { return 'EX-' . str_pad((string)$this->id, 5, '0', STR_PAD_LEFT); }
    public function getStatus(): string { return 'submitted'; }
    public function getCreatedAt(): DateTimeImmutable { return new DateTimeImmutable('2026-12-01T10:00:00+00:00'); }
    public function getCurrency(): string { return 'EUR'; }
    public function getTotalMinor(): int { return 12345; }
    public function getTitle(): string { return 'Private claim title'; }
    public function getUserId(): string { return 'alice'; }
    public function getLines(): array { return [['merchant' => 'private']]; }
}
