<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\KanzleiCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\KanzleiCheck\Access\KanzleiCheckAccess;
use OCA\Mcp\Modules\Check\KanzleiCheck\Integration\KanzleiCheckNativeServices;
use OCA\Mcp\Modules\Check\KanzleiCheck\Reading\KanzleiCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class KanzleiCheckReaderTest extends TestCase {
    public function testPreparesOnlyARequestForTheAssignedOrganisation(): void {
        $service = new KanzleiReadNativeFixture();
        $reader = $this->build($service);
        $args = ['organisationId' => 17, 'title' => ' Records ', 'items' => [['label' => 'Bank statement', 'kind' => 'upload']]];
        $proposal = $reader->prepareRequest($args, 'alice');
        self::assertSame(['orgId' => 17, 'title' => 'Records', 'items' => $args['items']], $proposal['draft']);
        self::assertSame([], $service->queries);
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $reader->prepareRequest(array_replace($args, ['organisationId' => 18]), 'alice');
    }

    public function testListsOnlyStatusFieldsForAnAssignedOrganisation(): void {
        $service = new KanzleiReadNativeFixture();
        $reader = $this->build($service);
        $result = $reader->listRequests(['organisationId' => 17, 'state' => 'open', 'limit' => 1], 'alice');
        self::assertSame([[17, 'open', 2]], $service->queries);
        self::assertSame([
            'id' => 26, 'state' => 'open', 'deadline' => '2027-01-15',
        ], $result['requests'][0]);
        self::assertTrue($result['truncated']);
    }

    public function testDeniesForeignOrganisationBeforeQueryingPrivateRequests(): void {
        $service = new KanzleiReadNativeFixture();
        $reader = $this->build($service);
        try {
            $reader->listRequests(['organisationId' => 18], 'alice');
            self::fail('Expected a missing or inaccessible organisation.');
        } catch (ToolFailure $error) {
            self::assertSame(ToolFailure::NOT_FOUND, $error->getMessage());
        }
        self::assertSame([], $service->queries);
    }

    public function testStaffDoorRevocationWinsOverOrganisationAssignment(): void {
        $service = new KanzleiReadNativeFixture();
        $service->staff = false;
        $reader = $this->build($service);
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $reader->listRequests(['organisationId' => 17], 'alice');
    }

    private function build(KanzleiReadNativeFixture $service): KanzleiCheckReader {
        $app = $this->createStub(IAppManager::class);
        $app->method('getAppVersion')->willReturn('0.2.0');
        $app->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $native = new KanzleiCheckNativeServices(static fn (): object => $service);
        return new KanzleiCheckReader(new KanzleiCheckAccess($app, $users, $native), $native);
    }
}

final class KanzleiReadNativeFixture {
    public bool $staff = true;
    public array $queries = [];

    public function isStaff(string $uid): bool {
        return $this->staff && $uid === 'alice';
    }

    public function isAppAdmin(string $uid): bool {
        return false;
    }

    public function orgsForUser(string $uid): array {
        return $uid === 'alice' ? [17] : [];
    }

    public function find(int $id): ?object {
        return $id === 17 ? $this : null;
    }

    public function findByOrg(int $id, string $state, int $limit): array {
        $this->queries[] = [$id, $state, $limit];
        return [$this, $this];
    }

    public function getId(): int { return 26; }
    public function getState(): string { return 'open'; }
    public function getDeadline(): \DateTimeImmutable { return new \DateTimeImmutable('2027-01-15'); }
}
