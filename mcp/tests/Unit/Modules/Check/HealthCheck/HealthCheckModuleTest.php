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
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class HealthCheckModuleTest extends TestCase {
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
        [$module] = $this->fixture();
        self::assertSame(['healthcheck_read_alert_status'], array_column($module->definitions(), 'name'));
        $definition = $module->definitions()[0];
        self::assertSame('healthcheck', $definition['module']);
        self::assertSame('logcheck', $definition['app']);
        self::assertSame('read', $definition['operation']);
        self::assertFalse(GrantPolicy::defaultGranted('healthcheck', 'read'));
    }

    /** @return array{HealthCheckModule, HealthCheckTestServices, LogsAccess&\PHPUnit\Framework\MockObject\MockObject} */
    private function fixture(bool $nativeEntitled = true, string $appVersion = HealthCheckNativeServices::VERSION): array {
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn($appVersion);
        $logs = $this->createMock(LogsAccess::class);
        $native = new HealthCheckTestServices($nativeEntitled);
        $services = new HealthCheckNativeServices($native->resolve(...));
        $access = new HealthCheckAccess($apps, $users, $logs, $services);
        $reader = new HealthCheckReader($access, $services);
        $factories = [];
        foreach (HealthCheckToolCatalog::classes() as $toolClass) {
            $factories[$toolClass::definition()->name] = static fn () => new $toolClass($reader);
        }
        return [new HealthCheckModule($factories, $access), $native, $logs];
    }
}

final class HealthCheckTestServices {
    public array $resolvedClasses = [];
    public object $access;
    public object $status;
    public function __construct(bool $entitled) {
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
    public function resolve(string $class): object {
        $this->resolvedClasses[] = $class;
        return match ($class) {
            'OCA\\LogCheck\\Service\\AccessService' => $this->access,
            'OCA\\LogCheck\\Service\\StatusService' => $this->status,
            default => throw new \LogicException('Unexpected HealthCheck service: ' . $class),
        };
    }
}
