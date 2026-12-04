<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\TourCheck;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\TourCheck\Access\TourCheckAccess;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckNativeServices;
use OCA\Mcp\Modules\Check\TourCheck\Reading\TourCheckReader;
use OCA\Mcp\Modules\Check\TourCheck\TourCheckModule;
use OCA\Mcp\Modules\Check\TourCheck\TourCheckToolCatalog;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class TourCheckModuleTest extends TestCase {
    public function testPreparesIncidentOnlyForRoundAtTheVisibleSite(): void {
        [$module, $native] = $this->fixture();
        $tool = 'tourcheck_prepare_incident';
        $arguments = ['siteId' => 4, 'roundId' => 12, 'category' => 'maintenance', 'severity' => 'low', 'note' => ' Broken light '];
        $result = $module->call($tool, $arguments, 'alice')['structuredContent'];
        self::assertSame(['site_id' => 4, 'round_id' => 12, 'category' => 'maintenance', 'severity' => 'low', 'note' => 'Broken light'], $result['draft']);
        self::assertSame(['assertAppAccess', ['getSiteVisible', 4], ['getVisible', 12]], $native->calls);
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $module->call($tool, array_replace($arguments, ['siteId' => 5]), 'alice');
    }

    public function testRoundSummaryUsesNativeAppAndSiteAclBeforeReadingRoundFields(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('tourcheck_read_round_summary', ['roundId' => 12], 'alice')['structuredContent'];

        self::assertSame(['round' => [
            'id' => 12,
            'siteId' => 4,
            'status' => 'active',
            'scheduledStart' => '2026-12-04T10:00:00+00:00',
            'windowEnd' => '2026-12-04T12:00:00+00:00',
            'startedAt' => '2026-12-04T10:05:00+00:00',
            'completedAt' => null,
        ]], $result);
        self::assertSame(['assertAppAccess', ['getVisible', 12]], $native->calls);
        self::assertSame(['OCA\TourCheck\Service\AccessControlService', 'OCA\TourCheck\Service\RoundService'], $native->resolvedClasses);
    }

    public function testSessionIdentityMismatchDoesNotResolveOrReadNativeRound(): void {
        [$module, $native] = $this->fixture(sessionUid: 'bob');

        self::assertFalse($module->permits('alice'));
        self::assertSame([], $native->resolvedClasses);
        self::assertSame([], $native->calls);
    }

    public function testRoundOutsideNativeSiteAclIsNotProjected(): void {
        [$module, $native] = $this->fixture(visible: false);

        try {
            $module->call('tourcheck_read_round_summary', ['roundId' => 99], 'alice');
            self::fail('A round outside native site scope must not be read.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::NOT_FOUND, $failure->getMessage());
        }
        self::assertSame(['assertAppAccess', ['getVisible', 99]], $native->calls);
    }

    public function testToolIsAppQualifiedAndDefaultDenied(): void {
        [$module] = $this->fixture();
        self::assertSame(['tourcheck_read_round_summary', 'tourcheck_prepare_incident', 'tourcheck_create_incident'], array_column($module->definitions(), 'name'));
        $definition = $module->definitions()[0];
        self::assertSame('tourcheck', $definition['module']);
        self::assertSame('tourcheck', $definition['app']);
        self::assertFalse(GrantPolicy::defaultGranted('tourcheck', 'read'));
    }

    /** @return array{TourCheckModule, TourCheckTestServices} */
    private function fixture(bool $visible = true, string $sessionUid = 'alice'): array {
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $sessionUser = $this->createStub(IUser::class);
        $sessionUser->method('getUID')->willReturn($sessionUid);
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($sessionUser);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(TourCheckNativeServices::VERSION);

        $native = new TourCheckTestServices($visible);
        $services = new TourCheckNativeServices($native->resolve(...));
        $access = new TourCheckAccess($apps, $users, $session, $services);
        $reader = new TourCheckReader($access, $services);
        $factories = [];
        foreach (TourCheckToolCatalog::classes() as $toolClass) {
            $factories[$toolClass::definition()->name] = $toolClass === \OCA\Mcp\Modules\Check\TourCheck\Tools\CreateIncident::class
				? static fn () => throw new \LogicException('Incident creation is covered by its dedicated writer tests.')
				: static fn () => new $toolClass($reader);
        }
        return [new TourCheckModule($factories, $access), $native];
    }
}

final class TourCheckTestServices {
    public array $resolvedClasses = [];
    public array $calls = [];
    private object $access;
    private object $rounds;

    public function __construct(bool $visible) {
        $this->access = new class($this) {
            public function __construct(private TourCheckTestServices $owner) {}
            public function assertAppAccess(): string {
                $this->owner->calls[] = 'assertAppAccess';
                return 'alice';
            }
        };
        $this->rounds = new class($this, $visible) {
            public function __construct(private TourCheckTestServices $owner, private bool $visible) {}
            public function getVisible(int $roundId): object {
                $this->owner->calls[] = ['getVisible', $roundId];
                if (!$this->visible || $roundId !== 12) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                return new TourCheckTestRound();
            }
        };
    }

    public function resolve(string $class): object {
        $this->resolvedClasses[] = $class;
        return match ($class) {
            'OCA\TourCheck\Service\AccessControlService' => $this->access,
            'OCA\TourCheck\Service\RoundService' => $this->rounds,
            'OCA\TourCheck\Service\SiteService' => new class($this) {
                public function __construct(private TourCheckTestServices $owner) {}
                public function getVisible(int $siteId): object {
                    $this->owner->calls[] = ['getSiteVisible', $siteId];
                    return new \stdClass();
                }
            },
            default => throw new \LogicException('Unexpected TourCheck service: ' . $class),
        };
    }
}

final class TourCheckTestRound {
    public function getId(): int { return 12; }
    public function getSiteId(): int { return 4; }
    public function getStatus(): string { return 'active'; }
    public function getScheduledStart(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-04T10:00:00+00:00'); }
    public function getWindowEnd(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-04T12:00:00+00:00'); }
    public function getStartedAt(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-04T10:05:00+00:00'); }
    public function getCompletedAt(): ?\DateTimeImmutable { return null; }
    public function getSnapshotJson(): string { throw new \LogicException('Round snapshots are not projected.'); }
    public function getStartedBy(): string { throw new \LogicException('People are not projected.'); }
}
