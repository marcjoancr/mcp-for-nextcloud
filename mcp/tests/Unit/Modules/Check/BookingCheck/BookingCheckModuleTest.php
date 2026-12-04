<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BookingCheck;

use DateTimeImmutable;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BookingCheck\Access\BookingCheckAccess;
use OCA\Mcp\Modules\Check\BookingCheck\BookingCheckModule;
use OCA\Mcp\Modules\Check\BookingCheck\Integration\BookingCheckNativeServices;
use OCA\Mcp\Modules\Check\BookingCheck\Reading\BookingCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class BookingCheckModuleTest extends TestCase {
    use \OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;

    public function testCreatesOneUnlistedOfferingDraftWithoutBookingOrPublishing(): void {
        [$module, $native] = $this->fixture();
        $tool = 'bookingcheck_create_offering_draft';
        $arguments = ['title' => ' Open day ', 'type' => 'event', 'priceCents' => 1750, 'currency' => 'EUR', 'vatBasisPoints' => 1000];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $waitlistPlan = $module->call('bookingcheck_decline_waitlist_entry', ['waitlistEntryId' => 4], 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            $tool => $plan,
            'bookingcheck_decline_waitlist_entry' => $waitlistPlan,
        ]);
        self::assertSame([], $native->drafts);
        $confirmed = $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(62, $result['offering']['id']);
        self::assertSame('draft', $result['offering']['status']);
        self::assertSame(0, $native->drafts[62]->fields['listInDirectory']);
        self::assertSame(1750, $native->drafts[62]->fields['priceCents']);
        self::assertSame([[62, 'alice', 'draft']], $native->calls['audit']);
        self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
        self::assertCount(1, $native->drafts);

        $native->allowed = false;
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $module->call($tool, $confirmed, 'alice');
    }

    public function testWaitlistPagesOnlyTheAuthorizedTargetAndReturnsOperationalFields(): void {
        [$module, $native] = $this->fixture();
        $tool = 'bookingcheck_list_waitlist';
        $args = ['targetType' => 'event', 'targetId' => 50, 'limit' => 1];
        $page = $module->call($tool, $args, 'alice')['structuredContent'];
        self::assertSame([['id' => 1, 'state' => 'waiting', 'offerExpiresAt' => null]], $page['items']);
        self::assertSame(1, $page['nextOffset']);
        $next = $module->call($tool, $args + ['offset' => 1], 'alice')['structuredContent'];
        self::assertSame([['id' => 4, 'state' => 'offered', 'offerExpiresAt' => '2026-12-10T09:00:00+00:00']], $next['items']);
        self::assertNull($next['nextOffset']);

        $native->admin = false;
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $module->call($tool, $args, 'alice');
    }

    public function testConfirmedWaitlistDeclineUsesOneNativeMutationAndReplaysWithoutRepeatingIt(): void {
        [$module, $native] = $this->fixture();
        $tool = 'bookingcheck_decline_waitlist_entry';
        $arguments = ['waitlistEntryId' => 4];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];

        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['waitlistEntryId' => 4, 'state' => 'declined'], array_intersect_key($result, array_flip(['waitlistEntryId', 'state'])));
        self::assertSame([4], $native->calls['decline']);
        self::assertSame(4, $result['operation']['resource_refs']['waitlist_entry_id']);
        self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
        self::assertCount(1, $native->calls['decline']);
    }

    public function testItPublishesOnlyTheBoundedUpcomingEventCapacityRead(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame(['bookingcheck_list_upcoming_events', 'bookingcheck_create_offering_draft', 'bookingcheck_list_waitlist', 'bookingcheck_decline_waitlist_entry'], array_keys($definitions));
        $definition = $definitions['bookingcheck_list_upcoming_events'];
        self::assertTrue($definition['annotations']['readOnlyHint']);
        self::assertFalse($definition['annotations']['destructiveHint']);
        self::assertSame(50, $definition['inputSchema']['properties']['limit']['maximum']);
        self::assertSame(500, $definition['inputSchema']['properties']['offset']['maximum']);
        self::assertFalse($definition['inputSchema']['additionalProperties']);
        self::assertArrayNotHasKey('confirm', $definition['inputSchema']['properties']);
    }

    public function testItReturnsBoundedUpcomingEventCapacityWithoutBuyerDetails(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('bookingcheck_list_upcoming_events', [
            'offeringId' => 17,
            'limit' => 2,
        ], 'alice')['structuredContent'];

        self::assertSame([17, 3], $native->calls['events'][0]);
        self::assertSame([
            'id' => 50,
            'offeringId' => 17,
            'startsAt' => '2026-12-10T09:00:00+00:00',
            'endsAt' => '2026-12-10T10:00:00+00:00',
            'capacity' => 20,
            'availableSeats' => 14,
        ], $result['items'][0]);
        self::assertSame(['event', 50], $native->calls['available'][0]);
        self::assertSame(6, $result['items'][0]['capacity'] - $result['items'][0]['availableSeats']);
        self::assertSame(2, count($result['items']));
        self::assertTrue($result['hasMore']);
        self::assertArrayNotHasKey('buyerEmail', $result['items'][0]);
        self::assertArrayNotHasKey('attendeeName', $result['items'][0]);
        self::assertArrayNotHasKey('sold', $result['items'][0]);
        self::assertArrayNotHasKey('held', $result['items'][0]);
    }

    public function testMissingLimitUsesTheBoundedDefaultAndUnknownOfferDoesNotQueryEvents(): void {
        [$module, $native] = $this->fixture();
        $result = $module->call('bookingcheck_list_upcoming_events', ['offeringId' => 17], 'alice')['structuredContent'];
        self::assertSame([17, 21], $native->calls['events'][0]);
        self::assertSame(20, $result['limit']);

        [$missingModule, $missingNative] = $this->fixture(offeringExists: false);
        try {
            $missingModule->call('bookingcheck_list_upcoming_events', ['offeringId' => 404], 'alice');
            self::fail('Expected an unknown offering to be hidden.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::NOT_FOUND, $failure->getMessage());
        }
        self::assertSame([], $missingNative->calls['events'] ?? []);
    }

    public function testOffsetUsesBoundedNativeOverfetchAndReturnsTheNextPage(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('bookingcheck_list_upcoming_events', [
            'offeringId' => 17,
            'limit' => 1,
            'offset' => 1,
        ], 'alice')['structuredContent'];

        self::assertSame([17, 3], $native->calls['events'][0]);
        self::assertSame(1, $result['offset']);
        self::assertSame(2, $result['nextOffset']);
        self::assertTrue($result['hasMore']);
        self::assertSame(51, $result['items'][0]['id']);
    }

    public function testAppDoorSessionOrVersionDenialStopsNativeReads(): void {
        foreach ([
            ['allowed' => false],
            ['sessionUid' => 'bob'],
            ['version' => '0.10.6'],
            ['nativeAvailable' => false],
        ] as $options) {
            [$module, $native] = $this->fixture(...$options);
            try {
                $module->call('bookingcheck_list_upcoming_events', ['offeringId' => 17], 'alice');
                self::fail('Expected the BookingCheck native access gate to deny this call.');
            } catch (ToolFailure $failure) {
                self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
            }
            self::assertSame([], $native->calls['events'] ?? []);
        }
    }

    /** @return array{BookingCheckModule, BookingCheckFakeServices} */
    private function fixture(
        string $version = '0.10.5',
        bool $nativeAvailable = true,
        bool $allowed = true,
        bool $offeringExists = true,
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

        $native = new BookingCheckFakeServices($allowed, $offeringExists);
        $services = new BookingCheckNativeServices(static function (string $class) use ($native, $nativeAvailable): object {
            if (!$nativeAvailable) {
                throw new \RuntimeException('Optional BookingCheck app is absent.');
            }
            return $native->service($class);
        }, static fn (array $fields): object => new BookingCheckFakeOffering($fields));
        $access = new BookingCheckAccess($apps, $users, $session, $services);
        $reader = new BookingCheckReader($access, $services);
        $clock = $this->createStub(\OCP\AppFramework\Utility\ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new \OCA\Mcp\Mcp\Confirmation\PlanState((new \OCA\Mcp\Tests\Unit\InMemoryConfig())->mock($this));
        $sqlite = new \OCA\Mcp\Tests\Unit\SqliteDatabase($this, [new \OCA\Mcp\Migration\Version002700Date20261107000000()]);
        $sqlite->dbal->executeStatement('CREATE TABLE bc_waitlist (id INTEGER, target_type TEXT, target_id INTEGER, state TEXT, offer_expires_at TEXT, email TEXT, claim_token_hash TEXT)');
        foreach ([[1, 'event', 50], [2, 'series', 50], [3, 'event', 51], [4, 'event', 50]] as [$id, $type, $target]) {
            $sqlite->dbal->insert('bc_waitlist', ['id' => $id, 'target_type' => $type, 'target_id' => $target,
                'state' => $id === 4 ? 'offered' : 'waiting', 'offer_expires_at' => $id === 4 ? '2026-12-10 09:00:00' : null,
                'email' => 'synthetic@example.test', 'claim_token_hash' => 'synthetic-secret']);
        }
        $db = $sqlite->connection();
        $journal = new \OCA\Mcp\Mcp\Operations\OperationJournal(new \OCA\Mcp\Db\OperationsMapper($db), $states, new \OCA\Mcp\OAuth\ConnectionContext(), $clock, new \OCA\Mcp\Tests\Support\OperationActors());
        $writer = new \OCA\Mcp\Modules\Check\Execution\CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $drafts = new \OCA\Mcp\Modules\Check\BookingCheck\Writing\BookingCheckOfferingDrafts($access, $services);
        $waitlist = new \OCA\Mcp\Modules\Check\BookingCheck\Reading\BookingCheckWaitlistReader($access, $services, $db);
        $removal = new \OCA\Mcp\Modules\Check\BookingCheck\Writing\BookingCheckWaitlistRemoval($access, $services);
        $factories = [
            'bookingcheck_list_waitlist' => static fn () => new \OCA\Mcp\Modules\Check\BookingCheck\Tools\ListWaitlist($waitlist),
            'bookingcheck_list_upcoming_events' => static fn () => new \OCA\Mcp\Modules\Check\BookingCheck\Tools\ListUpcomingEvents($reader),
            'bookingcheck_create_offering_draft' => static fn () => new \OCA\Mcp\Modules\Check\BookingCheck\Tools\CreateOfferingDraft($writer, $drafts),
            'bookingcheck_decline_waitlist_entry' => static fn () => new \OCA\Mcp\Modules\Check\BookingCheck\Tools\DeclineWaitlistEntry($writer, $removal),
        ];

        return [new BookingCheckModule($factories, $access), $native];
    }
}

final class BookingCheckFakeServices {
    public bool $admin = true;
    /** @var array<string, list<array<int, mixed>>> */
    public array $calls = [];
    /** @var array<int, BookingCheckFakeOffering> */
    public array $drafts = [];
    /** @var array<int, BookingCheckFakeWaitlistEntry> */
    public array $waitlistRows = [];

    public function __construct(
        public bool $allowed,
        public bool $offeringExists,
    ) {
        $this->waitlistRows[1] = new BookingCheckFakeWaitlistEntry(1, 'waiting');
        $this->waitlistRows[4] = new BookingCheckFakeWaitlistEntry(4, 'offered');
    }

    public function service(string $class): object {
        return match ($class) {
            'OCA\BookingCheck\Service\AccessControlService' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function canManageAppConfiguration(string $uid): bool { return $this->owner->admin && $uid === 'alice'; }
                public function canUseApp(string $uid): bool {
                    return $this->owner->allowed && $uid === 'alice';
                }
            },
            'OCA\BookingCheck\Db\OfferingMapper' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function find(int $id): ?object {
                    $this->owner->calls['offering'][] = [$id];
                    return $this->owner->drafts[$id] ?? ($this->owner->offeringExists ? new \stdClass() : null);
                }
                public function insert(BookingCheckFakeOffering $offering): BookingCheckFakeOffering {
                    return $this->owner->drafts[$offering->getId()] = $offering;
                }
            },
            'OCA\BookingCheck\Service\AuditService' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function log(?int $orderId, int $id, string $uid, string $action, ?string $before, string $after): void {
                    $this->owner->calls['audit'][] = [$id, $uid, $after];
                }
            },
            'OCA\BookingCheck\Db\EventMapper' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function findUpcoming(int $offeringId, int $limit = 50): array {
                    $this->owner->calls['events'][] = [$offeringId, $limit];
                    return [
                        new BookingCheckFakeEvent(50, $offeringId, '2026-12-10T09:00:00+00:00'),
                        new BookingCheckFakeEvent(51, $offeringId, '2026-12-11T09:00:00+00:00'),
                        new BookingCheckFakeEvent(52, $offeringId, '2026-12-12T09:00:00+00:00'),
                    ];
                }
            },
            'OCA\BookingCheck\Service\LicenseService' => new class {
                public function hasFeature(string $feature): bool { return $feature === 'waitlist'; }
            },
            'OCA\BookingCheck\Service\WaitlistService' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function offeringForTarget(string $type, int $id): ?int { return $type === 'event' && $id === 50 ? 17 : null; }
                public function decline(int $id): bool {
                    $this->owner->calls['decline'][] = $id;
                    if (!isset($this->owner->waitlistRows[$id])) return false;
                    $this->owner->waitlistRows[$id]->setState('declined');
                    return true;
                }
            },
            'OCA\BookingCheck\Db\WaitlistEntryMapper' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function find(int $id): ?BookingCheckFakeWaitlistEntry { return $this->owner->waitlistRows[$id] ?? null; }
                public function findForUpdate(int $id): ?BookingCheckFakeWaitlistEntry { return $this->find($id); }
            },
            'OCA\BookingCheck\Service\ReservationService' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function available(string $targetType, int $targetId): int {
                    $this->owner->calls['available'][] = [$targetType, $targetId];
                    return 14;
                }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}

final class BookingCheckFakeEvent {
    public function __construct(
        private int $id,
        private int $offeringId,
        private string $startsAt,
    ) {}

    public function getId(): int { return $this->id; }
    public function getOfferingId(): int { return $this->offeringId; }
    public function getStartsAt(): DateTimeImmutable { return new DateTimeImmutable($this->startsAt); }
    public function getEndsAt(): DateTimeImmutable { return $this->getStartsAt()->modify('+1 hour'); }
    public function getCapacity(): int { return 20; }
}

final class BookingCheckFakeOffering {
    public function __construct(public array $fields) {}
    public function getId(): int { return 62; }
    public function getStatus(): string { return $this->fields['status']; }
    public function getCreatedBy(): string { return $this->fields['createdBy']; }
}

final class BookingCheckFakeWaitlistEntry {
    public function __construct(private int $id, private string $state) {}
    public function getId(): int { return $this->id; }
    public function getState(): string { return $this->state; }
    public function setState(string $state): void { $this->state = $state; }
}
