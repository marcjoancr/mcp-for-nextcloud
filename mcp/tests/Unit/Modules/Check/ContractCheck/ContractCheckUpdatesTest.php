<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ContractCheck;

use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckUpdates;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class ContractCheckUpdatesTest extends TestCase {
    public function testSnapshotKeepsUneditedFieldsAndTargetsCurrentRevision(): void {
        $contract = new class {
            public function toArray(): array {
                return ['id' => 17, 'title' => 'Original', 'refNo' => 'R-1', 'type' => 'service', 'partnerId' => 9,
                    'ownerUid' => 'alice', 'scope' => 'restricted', 'endDate' => '2027-01-15', 'notes' => 'private note', 'revision' => 3,
                    'termKind' => 'fixed', 'noticeValue' => 5, 'noticeUnit' => 'days', 'noticeAnchor' => 'contract_end', 'leadDays' => [60, 30]];
            }
        };
        $native = new ContractCheckNativeServices(static fn (string $class): object => match ($class) {
            'OCA\\ContractCheck\\Service\\AccessService' => new class {
                public function hasAppAccess(string $uid): bool { return $uid === 'alice'; }
                public function canEdit(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\ContractCheck\\Service\\ContractService' => new class($contract) {
                public function __construct(private object $contract) {}
                public function getForUser(int $id, string $uid): object { return $this->contract; }
            },
            default => throw new \LogicException('Unexpected service'),
        });
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(ContractCheckNativeServices::VERSION);
        $updates = new ContractCheckUpdates(new ContractCheckAccess($apps, $users, $native), $native);

        $plan = $updates->snapshot(['id' => 17, 'revision' => 3, 'title' => 'Changed'], 'alice', false);

        self::assertSame(['id' => 17, 'revision' => 3, 'title' => 'Original'], $plan['target']);
        self::assertSame('Original', $plan['before']['title']);
        self::assertSame('Changed', $plan['after']['title']);
        self::assertSame('R-1', $plan['after']['refNo']);
        self::assertSame('private note', $plan['after']['notes']);
    }
}
