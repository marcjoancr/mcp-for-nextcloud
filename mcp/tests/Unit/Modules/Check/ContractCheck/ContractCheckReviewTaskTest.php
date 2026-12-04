<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ContractCheck;

use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class ContractCheckReviewTaskTest extends TestCase {
    public function testPreparesTaskArgumentsWithContractRevisionAndDeadlineWithoutWriting(): void {
        $contract = new class {
            public function toArray(): array {
                return ['id' => 17, 'title' => 'Renewal', 'refNo' => 'C-17', 'revision' => 4];
            }
        };
        $service = new class($contract) {
            public function __construct(private object $contract) {}
            public function hasAppAccess(string $uid): bool { return $uid === 'alice'; }
            public function getForUser(int $id, string $uid): object { return $this->contract; }
            public function serialize(object $contract, string $uid, bool $rollup): array {
                return $contract->toArray() + ['deadline' => ['cancelBy' => '2027-01-15']];
            }
        };
        $native = new ContractCheckNativeServices(static fn (string $class): object => match ($class) {
            'OCA\\ContractCheck\\Service\\AccessService',
            'OCA\\ContractCheck\\Service\\ContractService',
            'OCA\\ContractCheck\\Service\\DeadlineService' => $service,
            default => throw new LogicException('Unexpected service'),
        });
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(ContractCheckNativeServices::VERSION);
        $reader = new ContractCheckReader(new ContractCheckAccess($apps, $users, $native), $native);

        $result = $reader->prepareReviewTask(17, 'work/tasks', 'alice');

        self::assertSame(['id' => 17, 'revision' => 4, 'deadline' => '2027-01-15'], $result['contract']);
        self::assertSame([
            'calendar' => 'work/tasks',
            'summary' => 'Review contract: Renewal',
            'description' => 'Review ContractCheck contract #17 (revision 4). Reference: C-17. Re-read the contract before acting.',
            'categories' => ['contract-review'],
            'due' => '2027-01-15',
        ], $result['tasksCreateTaskArguments']);
        self::assertStringContainsString('tasks_create_task', $result['nextStep']);
    }
}
