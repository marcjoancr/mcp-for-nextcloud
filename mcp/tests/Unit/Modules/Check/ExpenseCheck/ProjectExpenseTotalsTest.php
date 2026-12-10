<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ExpenseCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Modules\Check\ExpenseCheck\Reading\ProjectExpenseTotalsReader;
use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class ProjectExpenseTotalsTest extends TestCase {
    public function testReturnsOnlyApprovedTotalsForAnAccessibleProject(): void {
        [$reader, $expense] = $this->fixture();

        $result = $reader->read(['projectId' => 73, 'from' => '2026-01-01', 'to' => '2026-03-31'], 'alice');

        self::assertSame([73, '2026-01-01', '2026-03-31'], $expense->facadeArguments);
        self::assertSame(['items' => [
            ['projectId' => 73, 'period' => '2026-01-01/2026-03-31', 'approvedTotalMinor' => 12500, 'currency' => 'EUR'],
        ]], $result);
    }

    public function testDoesNotCallExpenseFacadeForAnInaccessibleProject(): void {
        [$reader, $expense] = $this->fixture(projectVisible: false);

        $this->expectException(ToolFailure::class);
        try {
            $reader->read(['projectId' => 73], 'alice');
        } finally {
            self::assertNull($expense->facadeArguments);
        }
    }

    public function testRejectsInvalidPeriodBeforeCallingNativeFacade(): void {
        [$reader, $expense] = $this->fixture();

        try {
            $reader->read(['projectId' => 73, 'from' => '2026-02-31'], 'alice');
            self::fail('Invalid ISO calendar dates must be rejected.');
        } catch (\InvalidArgumentException) {
            self::assertNull($expense->facadeArguments);
        }
    }

    /** @return array{ProjectExpenseTotalsReader, ProjectExpenseTotalsFake} */
    private function fixture(bool $projectVisible = true): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturnMap([
            ['expensecheck', '1.0.3.1'], ['projectcheck', '2.0.108'],
        ]);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);

        $expenseNative = new ProjectExpenseTotalsFake();
        $expenseServices = new ExpenseCheckNativeServices(static function (string $class) use ($expenseNative): object {
            return match ($class) {
                'OCA\\ExpenseCheck\\Service\\AccessControlService' => new class {
                    public function canUseApp(string $uid): bool { return $uid === 'alice'; }
                },
                'OCA\\ExpenseCheck\\Public\\ExpProjectAllocationTotalsReadFacade' => $expenseNative,
                default => throw new \LogicException('Unexpected ExpenseCheck service: ' . $class),
            };
        });
        $projectServices = new ProjectCheckNativeServices(static function (string $class) use ($projectVisible): object {
            return match ($class) {
                'OCA\\ProjectCheck\\Service\\AccessControlService' => new class {
                    public function canUseApp(string $uid): bool { return $uid === 'alice'; }
                },
                'OCA\\ProjectCheck\\Service\\ProjectService' => new class($projectVisible) {
                    public function __construct(private bool $visible) {}
                    public function canUserAccessProject(string $uid, int $id): bool { return $uid === 'alice' && $id === 73 && $this->visible; }
                    public function getProject(int $id): ?object {
                        if ($id !== 73) {
                            return null;
                        }
                        $project = new class extends \OCP\AppFramework\Db\Entity {};
                        $project->setId($id);
                        return $project;
                    }
                },
                default => throw new \LogicException('Unexpected ProjectCheck service: ' . $class),
            };
        });

        return [new ProjectExpenseTotalsReader(
            new ExpenseCheckAccess($apps, $users, $expenseServices),
            new ProjectCheckAccess($apps, $users, $projectServices),
            $expenseServices,
        ), $expenseNative];
    }
}

final class ProjectExpenseTotalsFake {
    public ?array $facadeArguments = null;

    public const FACADE_VERSION = 1;

    public function totalsForProject(int $projectId, ?string $from = null, ?string $to = null): array {
        $this->facadeArguments = [$projectId, $from, $to];
        return [['pc_project_id' => $projectId, 'period' => ($from ?? '…') . '/' . ($to ?? '…'), 'approved_total_minor' => 12500, 'currency' => 'EUR']];
    }
}
