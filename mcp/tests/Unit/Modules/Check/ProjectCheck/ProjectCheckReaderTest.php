<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ProjectCheck;

use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\Reading\ProjectCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class ProjectCheckReaderTest extends TestCase {
    public function testSearchUsesAuthenticatedUserAndReturnsOnlyProjectSummaryFields(): void {
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(ProjectCheckNativeServices::VERSION);

        $projectService = new class {
            public array $call = [];

            public function searchProjects(string $query, ?string $userId = null, ?int $limit = null): array {
                $this->call = [$query, $userId, $limit];
                return [new ProjectCheckReaderProject()];
            }
        };
        $native = new ProjectCheckNativeServices(static fn (string $service): object => match ($service) {
            'OCA\\ProjectCheck\\Service\\AccessControlService' => new class {
                public function canUseApp(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\ProjectCheck\\Service\\ProjectService' => $projectService,
            default => throw new \LogicException('Unexpected ProjectCheck service: ' . $service),
        });
        $reader = new ProjectCheckReader(new ProjectCheckAccess($apps, $users, $native), $native, $this->createStub(\OCP\IURLGenerator::class));

        $result = $reader->searchProjects(['query' => '  delivery  ', 'limit' => 5], 'alice');

        self::assertSame(['delivery', 'alice', 6], $projectService->call);
        self::assertSame([[
            'id' => 17,
            'name' => 'Delivery refresh',
            'status' => 'Active',
            'projectType' => 'client',
        ]], $result['items']);
    }

    public function testOwnTimeEntryPageUsesBoundedNativeMapperQueryAndDoesNotExposeSensitiveFields(): void {
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(ProjectCheckNativeServices::VERSION);

        $entries = new class {
            public array $filters = [];

            public function findAll(array $filters = []): array {
                $this->filters = $filters;
                return [new ProjectCheckReaderTimeEntry(), new ProjectCheckReaderTimeEntry(), new ProjectCheckReaderTimeEntry(), new ProjectCheckReaderTimeEntry()];
            }
        };
        $native = new ProjectCheckNativeServices(static fn (string $service): object => match ($service) {
            'OCA\\ProjectCheck\\Service\\AccessControlService' => new class {
                public function canUseApp(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\ProjectCheck\\Db\\TimeEntryMapper' => $entries,
            default => throw new \LogicException('Unexpected ProjectCheck service: ' . $service),
        });
        $reader = new ProjectCheckReader(new ProjectCheckAccess($apps, $users, $native), $native, $this->createStub(\OCP\IURLGenerator::class));

        $result = $reader->listOwnTimeEntries(['limit' => 3, 'offset' => 6], 'alice');

        self::assertSame(['user_id' => 'alice', 'limit' => 4, 'offset' => 6], $entries->filters);
        self::assertSame(9, $result['nextOffset']);
        self::assertCount(3, $result['items']);
        self::assertSame([
            'id' => 41,
            'projectId' => 17,
            'date' => '2026-12-01',
            'hours' => 2.5,
            'description' => 'Review',
        ], $result['items'][0]);
    }

    public function testEmptyUidDoesNotTurnMapperReadIntoUnscopedQuery(): void {
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn(null);
        $apps = $this->createStub(IAppManager::class);
        $mapper = new class {
            public bool $called = false;
            public function findAll(array $filters = []): array { $this->called = true; return []; }
        };
        $native = new ProjectCheckNativeServices(static fn (string $service): object => match ($service) {
            'OCA\\ProjectCheck\\Db\\TimeEntryMapper' => $mapper,
            default => throw new \LogicException('Unexpected ProjectCheck service: ' . $service),
        });
        $reader = new ProjectCheckReader(new ProjectCheckAccess($apps, $users, $native), $native, $this->createStub(\OCP\IURLGenerator::class));

        try {
            $reader->listOwnTimeEntries([], '');
            self::fail('An empty uid must be denied.');
        } catch (\OCA\Mcp\Mcp\Tools\Results\ToolFailure) {
            self::assertFalse($mapper->called);
        }
    }
}

final class ProjectCheckReaderProject {
    public function getId(): int { return 17; }
    public function getName(): string { return 'Delivery refresh'; }
    public function getStatus(): string { return 'Active'; }
    public function getProjectType(): string { return 'client'; }
    public function getShortDescription(): string { return 'Sensitive details'; }
}

final class ProjectCheckReaderTimeEntry {
    public function getId(): int { return 41; }
    public function getProjectId(): int { return 17; }
    public function getFormattedDate(): string { return '2026-12-01'; }
    public function getHours(): float { return 2.5; }
    public function getDescription(): string { return 'Review'; }
    public function getHourlyRate(): float { return 125.0; }
    public function getBillingStatus(): string { return 'open'; }
    public function getCost(): float { return 312.5; }
}
