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
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\BookingCheck\Access\BookingCheckAccess;
use OCA\Mcp\Modules\Check\BookingCheck\BookingCheckModule;
use OCA\Mcp\Modules\Check\BookingCheck\BookingCheckToolCatalog;
use OCA\Mcp\Modules\Check\BookingCheck\Integration\BookingCheckNativeServices;
use OCA\Mcp\Modules\Check\BookingCheck\Reading\BookingCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class BookingCheckModuleTest extends TestCase {
    public function testItPublishesOnlyTheBoundedUpcomingEventCapacityRead(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame(['bookingcheck_list_upcoming_events'], array_keys($definitions));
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
        });
        $access = new BookingCheckAccess($apps, $users, $session, $services);
        $reader = new BookingCheckReader($access, $services);
        $factories = [];
        foreach (BookingCheckToolCatalog::classes() as $tool) {
            $factories[$tool::definition()->name] = static fn (): Tool => new $tool($reader);
        }

        return [new BookingCheckModule($factories, $access), $native];
    }
}

final class BookingCheckFakeServices {
    /** @var array<string, list<array<int, mixed>>> */
    public array $calls = [];

    public function __construct(
        public bool $allowed,
        public bool $offeringExists,
    ) {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\BookingCheck\\Service\\AccessControlService' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function canUseApp(string $uid): bool {
                    return $this->owner->allowed && $uid === 'alice';
                }
            },
            'OCA\\BookingCheck\\Db\\OfferingMapper' => new class($this) {
                public function __construct(private BookingCheckFakeServices $owner) {}
                public function find(int $id): ?object {
                    $this->owner->calls['offering'][] = [$id];
                    return $this->owner->offeringExists ? new \stdClass() : null;
                }
            },
            'OCA\\BookingCheck\\Db\\EventMapper' => new class($this) {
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
            'OCA\\BookingCheck\\Service\\ReservationService' => new class($this) {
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
