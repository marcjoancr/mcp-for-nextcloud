<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\HealthCheck;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Access\Logs\LogsAccess;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\HealthCheck\Access\HealthCheckAccess;
use OCA\Mcp\Modules\Check\HealthCheck\HealthCheckModule;
use OCA\Mcp\Modules\Check\HealthCheck\HealthCheckToolCatalog;
use OCA\Mcp\Modules\Check\HealthCheck\Integration\HealthCheckNativeServices;
use OCA\Mcp\Modules\Check\HealthCheck\Reading\HealthCheckReader;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class HealthCheckModuleTest extends TestCase {
    use AssertsReadablePlans;
    public function testAlertStatusRequiresBothEntitlementGatesAndReturnsOnlyWhitelistedStatus(): void {
        [$module, $native, $logs] = $this->fixture();
        $logs->expects(self::once())->method('permits')->with('alice')->willReturn(true);
        $result = $module->call('healthcheck_read_alert_status', [], 'alice')['structuredContent'];
        self::assertSame(['status' => [
            'state' => 'degraded', 'watch_enabled' => true, 'backend_supported' => true,
            'topology_ok' => false, 'stale' => true, 'alerts_ready' => false, 'last_check_at' => 1764000000,
        ]], $result);
        self::assertSame(['OCA\\LogCheck\\Service\\AccessService', 'OCA\\LogCheck\\Service\\StatusService'], $native->resolvedClasses);
        self::assertSame(1, $native->access->checks);
        self::assertSame(1, $native->status->reads);
    }

    public function testLogsAccessDenialDoesNotResolveOptionalNativeServices(): void {
        [$module, $native, $logs] = $this->fixture();
        $logs->expects(self::once())->method('permits')->with('alice')->willReturn(false);
        self::assertFalse($module->permits('alice'));
        self::assertSame([], $native->resolvedClasses);
    }

    public function testNativeEntitlementDenialDoesNotReadStatus(): void {
        [$module, $native, $logs] = $this->fixture(nativeEntitled: false);
        $logs->expects(self::once())->method('permits')->with('alice')->willReturn(true);
        try {
            $module->call('healthcheck_read_alert_status', [], 'alice');
            self::fail('Native entitlement is required before reading status.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }
        self::assertSame(0, $native->status->reads);
    }

    public function testUnsupportedOptionalAppIsDeniedWithoutResolvingNativeServices(): void {
        [$module, $native] = $this->fixture(appVersion: '1.4.4');
        self::assertFalse($module->permits('alice'));
        self::assertSame([], $native->resolvedClasses);
    }

    public function testCatalogIsHealthcheckScopedAndDefaultDenied(): void {
        [$module] = $this->fixture(companion: false);
        self::assertSame(['healthcheck_read_alert_status', 'healthcheck_list_alert_fingerprints'], array_column($module->definitions(), 'name'));
        $definition = $module->definitions()[0];
        self::assertSame('healthcheck', $definition['module']);
        self::assertSame('logcheck', $definition['app']);
        self::assertSame('read', $definition['operation']);
        self::assertFalse(GrantPolicy::defaultGranted('healthcheck', 'read'));
    }

    public function testFingerprintsExcludeSampleLogMessages(): void {
        [$module, , $logs] = $this->fixture(companion: false);
        $logs->method('permits')->willReturn(true);
        self::assertSame(['firstMatchAt' => 999, 'items' => [
            ['fingerprint' => str_repeat('b', 64), 'app' => 'example', 'level' => 3, 'occurrences' => 2],
        ]], $module->call('healthcheck_list_alert_fingerprints', [], 'alice')['structuredContent']);
    }

    public function testTimedMutePreservesTheConfirmedExpiryAcrossReplay(): void {
        [$module, $native, $logs] = $this->fixture();
        $logs->method('permits')->willReturn(true);
        $tool = 'healthcheck_mute_alert_temporarily';
        $args = ['fingerprint' => str_repeat('a', 64), 'durationMinutes' => 15, 'reason' => 'Scheduled maintenance'];
        $plan = $module->call($tool, $args, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
        self::assertTrue($plan['requiresConfirmation']);
        self::assertSame(0, $native->writes);
        $confirmed = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $receipt = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(1900, $receipt['operation']['resource_refs']['expires_at']);
        $again = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame($receipt['operation']['resource_refs'], $again['operation']['resource_refs']);
        self::assertTrue($again['operation']['replayed']);
        self::assertSame(1, $native->writes);
    }

    /** @return array{HealthCheckModule, HealthCheckTestServices, LogsAccess&\PHPUnit\Framework\MockObject\MockObject} */
    private function fixture(bool $nativeEntitled = true, string $appVersion = HealthCheckNativeServices::VERSION, bool $companion = true): array {
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn($appVersion);
        $logs = $this->createMock(LogsAccess::class);
        $native = new HealthCheckTestServices($nativeEntitled, $companion);
        $services = new HealthCheckNativeServices($native->resolve(...));
        $access = new HealthCheckAccess($apps, $users, $logs, $services);
        $reader = new HealthCheckReader($access, $services);
        $factories = [];
        $database = new \OCA\Mcp\Tests\Unit\SqliteDatabase($this, [new \OCA\Mcp\Migration\Version002700Date20261107000000()]);
        $db = $database->connection();
        $states = new \OCA\Mcp\Mcp\Confirmation\PlanState((new \OCA\Mcp\Tests\Unit\InMemoryConfig())->mock($this));
        $clock = $this->createStub(\OCP\AppFramework\Utility\ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new \OCA\Mcp\Mcp\Operations\OperationJournal(new \OCA\Mcp\Db\OperationsMapper($db),
            $states, new \OCA\Mcp\OAuth\ConnectionContext(), $clock, new \OCA\Mcp\Tests\Support\OperationActors());
        $writes = new \OCA\Mcp\Modules\Check\Execution\CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $mutes = new \OCA\Mcp\Modules\Check\HealthCheck\Writing\HealthCheckTimedMutes($access, $services);
        foreach (HealthCheckToolCatalog::classes() as $toolClass) {
            $factories[$toolClass::definition()->name] = $toolClass::definition()->operation === 'read'
                ? static fn () => new $toolClass($reader)
                : static fn () => new $toolClass($writes, $mutes);
        }
        return [new HealthCheckModule($factories, $access, canMute: $services->supportsTimedMutes(...)), $native, $logs];
    }
}

final class HealthCheckTestServices {
    public array $resolvedClasses = [];
    public object $access;
    public object $status;
    public int $writes = 0;
    private int $version = 1;
    private ?int $expires = null;

    public function __construct(bool $entitled, private bool $companion) {
        $this->access = new class($entitled) {
            public int $checks = 0;
            public function __construct(private bool $entitled) {}
            public function isEntitled(string $uid): bool { $this->checks++; return $uid === 'alice' && $this->entitled; }
        };
        $this->status = new class {
            public int $reads = 0;
            public function getStatus(): array {
                $this->reads++;
                return [
                    'state' => 'degraded', 'watch_enabled' => true, 'backend_supported' => true,
                    'topology_ok' => false, 'stale' => true, 'alerts_ready' => false, 'last_check_at' => 1764000000,
                    'label' => 'secret label', 'log_type' => 'private log type', 'error' => 'raw log diagnostics',
                    'secrets_readable' => false, 'channels' => ['webhook' => ['last_error' => 'secret']], 'settings_version' => 'private',
                ];
            }
        };
    }
    public function get(): array {
        return ['first_match_at' => 999, 'fingerprints' => [
            str_repeat('b', 64) => ['count' => 2, 'level' => 3, 'app' => 'example', 'sample_message' => 'Confidential sample'],
            'invalid' => ['sample_message' => 'Confidential sample'],
        ]];
    }

    public function supportsMcpTimedFingerprintMutes(): bool {
        return $this->companion;
    }

    public function mcpTimedMuteState(string $fingerprint, string $uid): array {
        return ['version' => $this->version, 'expiresAt' => $this->expires];
    }

    public function putMcpTimedMute(string $fingerprint, int $minutes, string $reason, int $version, string $uid): array {
        TestCase::assertSame([$this->version, 'alice'], [$version, $uid]);
        $this->writes++;
        $this->version++;
        $this->expires = 1000 + $minutes * 60;
        return ['expiresAt' => $this->expires];
    }

    public function resolve(string $class): object {
        $this->resolvedClasses[] = $class;
        return match ($class) {
            'OCA\\LogCheck\\Service\\AccessService' => $this->access,
            'OCA\\LogCheck\\Service\\StatusService' => $this->status,
            'OCA\\LogCheck\\Service\\SettingsService' => $this,
            'OCA\\LogCheck\\Service\\AccumulatorStore' => $this,
            default => throw new \LogicException('Unexpected HealthCheck service: ' . $class),
        };
    }
}
