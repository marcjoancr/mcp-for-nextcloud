<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\DutyCheck;

use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\DutyCheck\Access\DutyCheckAccess;
use OCA\Mcp\Modules\Check\DutyCheck\DutyCheckModule;
use OCA\Mcp\Modules\Check\DutyCheck\DutyCheckToolCatalog;
use OCA\Mcp\Modules\Check\DutyCheck\Integration\DutyCheckNativeServices;
use OCA\Mcp\Modules\Check\DutyCheck\Reading\DutyCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class DutyCheckModuleTest extends TestCase {
    public function testItPublishesOnlyTheBoundedOwnPublishedRosterRead(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame(['dutycheck_list_own_shifts'], array_keys($definitions));
        self::assertTrue($definitions['dutycheck_list_own_shifts']['annotations']['readOnlyHint']);
        self::assertSame(['from', 'to'], $definitions['dutycheck_list_own_shifts']['inputSchema']['required']);
        self::assertFalse($definitions['dutycheck_list_own_shifts']['inputSchema']['additionalProperties']);
    }

    public function testItReadsOnlyPublishedOwnShiftsAndReturnsWhitelistedFields(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('dutycheck_list_own_shifts', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ], 'alice')['structuredContent'];

        self::assertSame(['alice', '2026-12-01', '2026-12-31', false], $native->calls['myRoster'][0]);
        self::assertSame([
            'id' => 10,
            'periodStatus' => 'published',
            'dutyDate' => '2026-12-04',
            'startTime' => '09:00',
            'endTime' => '17:00',
            'breakMinutes' => 30,
            'locationName' => 'Office',
        ], $result['items'][0]);
        self::assertSame('2026-12-01', $result['from']);
        self::assertSame('2026-12-31', $result['to']);
        self::assertArrayNotHasKey('note', $result['items'][0]);
        self::assertArrayNotHasKey('employeeId', $result['items'][0]);
        self::assertArrayNotHasKey('acknowledgedBy', $result['items'][0]);
    }

    public function testItRejectsRangesLongerThanNinetyDays(): void {
        [$module, $native] = $this->fixture();

        try {
            $module->call('dutycheck_list_own_shifts', [
                'from' => '2026-01-01',
                'to' => '2026-04-01',
            ], 'alice');
            self::fail('Expected a bounded range validation failure.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('90 days', $exception->getMessage());
        }

        self::assertSame([], $native->calls['myRoster'] ?? []);
    }

    public function testItFiltersRowsOutsideTheCallerRequestedRange(): void {
        [$module] = $this->fixture();

        $result = $module->call('dutycheck_list_own_shifts', [
            'from' => '2026-12-10',
            'to' => '2026-12-20',
        ], 'alice')['structuredContent'];

        self::assertSame([], $result['items']);
    }

    public function testSessionMismatchOrMissingEmployeeAccessStopsTheQuery(): void {
        foreach ([['sessionUid' => 'bob', 'allowed' => true], ['sessionUid' => 'alice', 'allowed' => false]] as $options) {
            [$module, $native] = $this->fixture(...$options);
            try {
                $module->call('dutycheck_list_own_shifts', [
                    'from' => '2026-12-01',
                    'to' => '2026-12-31',
                ], 'alice');
                self::fail('Expected a permission failure.');
            } catch (ToolFailure $failure) {
                self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
            }
            self::assertSame([], $native->calls['myRoster'] ?? []);
        }
    }

    public function testUnsupportedOrAbsentDutyCheckIsHidden(): void {
        [$old] = $this->fixture(version: '0.3.17');
        self::assertFalse($old->permits('alice'));
        [$absent] = $this->fixture(nativeAvailable: false);
        self::assertFalse($absent->permits('alice'));
    }

    /** @return array{DutyCheckModule, DutyCheckFakeServices} */
    private function fixture(
        string $version = '0.3.16',
        bool $nativeAvailable = true,
        bool $allowed = true,
        string $sessionUid = 'alice',
    ): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($version);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn('alice');
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $sessionUser = $this->createStub(IUser::class);
        $sessionUser->method('getUID')->willReturn($sessionUid);
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($sessionUser);
        $native = new DutyCheckFakeServices($allowed);
        $services = new DutyCheckNativeServices(static function (string $class) use ($native, $nativeAvailable): object {
            if (!$nativeAvailable) {
                throw new \RuntimeException('Optional DutyCheck app is absent.');
            }
            return $native->service($class);
        });
        $access = new DutyCheckAccess($apps, $users, $session, $services);
        $reader = new DutyCheckReader($access, $services);
        $factories = [];
        foreach (DutyCheckToolCatalog::classes() as $tool) {
            $factories[$tool::definition()->name] = static fn (): Tool => new $tool($reader);
        }

        return [new DutyCheckModule($factories, $access), $native];
    }
}

final class DutyCheckFakeServices {
    /** @var array<string, list<array<int, mixed>>> */
    public array $calls = [];

    public function __construct(public bool $allowed) {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\DutyCheck\\Service\\AccessControlService' => new class($this) {
                public function __construct(private DutyCheckFakeServices $owner) {}
                public function canUseApp(string $uid): bool { return $this->owner->allowed && $uid === 'alice'; }
                public function requireEmployee(string $uid): void {
                    if (!$this->owner->allowed || $uid !== 'alice') {
                        throw new \RuntimeException('employee access denied');
                    }
                }
            },
            'OCA\\DutyCheck\\Service\\RosterService' => new class($this) {
                public function __construct(private DutyCheckFakeServices $owner) {}
                public function myRoster(string $uid, ?string $from = null, ?string $to = null, bool $includeStandby = true): array {
                    $this->owner->calls['myRoster'][] = [$uid, $from, $to, $includeStandby];
                    return [[
                        'id' => 10,
                        'periodId' => 2,
                        'periodStatus' => 'published',
                        'dutyDate' => '2026-12-04',
                        'startTime' => '09:00',
                        'endTime' => '17:00',
                        'breakMinutes' => 30,
                        'note' => 'private note',
                        'locationName' => 'Office',
                        'acknowledgedBy' => 'alice',
                        'kind' => 'shift',
                    ]];
                }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}
