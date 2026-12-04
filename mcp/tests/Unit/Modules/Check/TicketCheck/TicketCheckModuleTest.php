<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\TicketCheck;

use DateTimeImmutable;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;
use OCA\Mcp\Modules\Check\TicketCheck\Reading\TicketCheckReader;
use OCA\Mcp\Modules\Check\TicketCheck\TicketCheckModule;
use OCA\Mcp\Modules\Check\TicketCheck\TicketCheckToolCatalog;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class TicketCheckModuleTest extends TestCase {
    public function testItPublishesBoundedReadAndConfirmedWriteTools(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame([
            'ticketcheck_list_tickets',
            'ticketcheck_list_ticket_activity',
            'ticketcheck_add_internal_note',
            'ticketcheck_assign_ticket',
            'ticketcheck_create_ticket',
            'ticketcheck_create_customer_support_ticket',
        ], array_keys($definitions));
        self::assertTrue($definitions['ticketcheck_list_tickets']['annotations']['readOnlyHint']);
        self::assertFalse($definitions['ticketcheck_list_tickets']['annotations']['destructiveHint']);
        self::assertTrue($definitions['ticketcheck_list_tickets']['annotations']['idempotentHint']);
        self::assertSame(50, $definitions['ticketcheck_list_tickets']['inputSchema']['properties']['limit']['maximum']);
        self::assertSame(10000, $definitions['ticketcheck_list_tickets']['inputSchema']['properties']['offset']['maximum']);
        self::assertArrayNotHasKey('required', $definitions['ticketcheck_list_tickets']['inputSchema']);
        $note = $definitions['ticketcheck_add_internal_note'];
        self::assertSame('create', $note['operation']);
        self::assertSame(['ticketId', 'content', 'plan_state', 'operation_id', 'confirm'], array_keys($note['inputSchema']['properties']));
        self::assertSame(['ticketId', 'content'], $note['inputSchema']['required']);
        self::assertArrayNotHasKey('is_internal', $note['inputSchema']['properties']);
        self::assertArrayNotHasKey('visibility', $note['inputSchema']['properties']);
        $activity = $definitions['ticketcheck_list_ticket_activity'];
        self::assertTrue($activity['annotations']['readOnlyHint']);
        self::assertSame(['ticketId'], $activity['inputSchema']['required']);
        $create = $definitions['ticketcheck_create_ticket'];
        self::assertSame('create', $create['operation']);
        self::assertSame(['title', 'description', 'priority'], $create['inputSchema']['required']);
        self::assertArrayNotHasKey('notifyCustomer', $create['inputSchema']['properties']);
        $cross = $definitions['ticketcheck_create_customer_support_ticket'];
        self::assertSame('create', $cross['operation']);
        self::assertSame(['workspaceId', 'companyId', 'title', 'description', 'priority'], $cross['inputSchema']['required']);
        $crossDefinition = \OCA\Mcp\Modules\Check\TicketCheck\Tools\TicketCheckToolDefinition::createCustomerSupportTicket()->toArray();
        self::assertSame(['customercheck' => ['read']], $crossDefinition['grantAllOf']);
        self::assertSame('customercheck', $crossDefinition['app']);
    }

    public function testReadUsesExplicitActorAndReturnsOnlyApprovedFields(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('ticketcheck_list_tickets', ['limit' => 999, 'offset' => 20], 'alice')['structuredContent'];

        self::assertSame([51, 20], $native->calls['findAll'][0]);
        self::assertSame([
            'id' => 12,
            'number' => 'TC-00012',
            'title' => 'Cannot sign in',
            'status' => 'new',
            'priority' => 'high',
            'updatedAt' => '2026-12-03T10:00:00+00:00',
        ], $result['items'][0]);
        self::assertSame(70, $result['nextOffset']);
        self::assertArrayNotHasKey('customerEmail', $result['items'][0]);
        self::assertArrayNotHasKey('description', $result['items'][0]);
        self::assertArrayNotHasKey('projectId', $result['items'][0]);
    }

    public function testMismatchedSessionActorIsDeniedBeforeReading(): void {
        [$module, $native] = $this->fixture(sessionUid: 'bob');

        try {
            $module->call('ticketcheck_list_tickets', ['limit' => 20], 'alice');
            self::fail('Expected a permission failure.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }

        self::assertSame([], $native->calls['findAll'] ?? []);
    }

    public function testMissingLimitUsesThePublishedDefault(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('ticketcheck_list_tickets', [], 'alice')['structuredContent'];

        self::assertSame([21, 0], $native->calls['findAll'][0]);
        self::assertSame(20, $result['limit']);
        self::assertSame(0, $result['offset']);
        self::assertSame(20, $result['nextOffset']);
        self::assertCount(20, $result['items']);
    }

    public function testNativeGuestAndUnsupportedOrAbsentAppAreDenied(): void {
        [$guest] = $this->fixture(isGuest: true);
        self::assertFalse($guest->permits('alice'));
        [$old] = $this->fixture(version: '2.7.1');
        self::assertFalse($old->permits('alice'));
        [$absent] = $this->fixture(nativeAvailable: false);
        self::assertFalse($absent->permits('alice'));
    }

    public function testEveryReadRechecksNativeOverviewPermission(): void {
        [$module, $native] = $this->fixture();
        $native->allowed = false;

        $this->expectException(ToolFailure::class);
        $module->call('ticketcheck_list_tickets', ['limit' => 10], 'alice');
    }

    /** @return array{TicketCheckModule, TicketCheckFakeServices} */
    private function fixture(
        string $version = '2.7.0',
        string $sessionUid = 'alice',
        bool $nativeAvailable = true,
        bool $isGuest = false,
    ): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($version);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn($sessionUid);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($user);

        $native = new TicketCheckFakeServices($isGuest);
        $services = new TicketCheckNativeServices(static function (string $class) use ($native, $nativeAvailable): object {
            if (!$nativeAvailable) {
                throw new \RuntimeException('Optional TicketCheck app is absent.');
            }
            return $native->service($class);
        });
        $access = new TicketCheckAccess($apps, $users, $session, $services);
        $reader = new TicketCheckReader($access, $services);
        $factories = [];
        foreach (TicketCheckToolCatalog::classes() as $tool) {
            $factories[$tool::definition()->name] = $tool::definition()->operation === 'read'
                ? static fn (): Tool => new $tool($reader)
                : static fn (): Tool => throw new \LogicException('Write factory unused in this read fixture.');
        }

        return [new TicketCheckModule($factories, $access), $native];
    }
}

final class TicketCheckFakeServices {
    /** @var array<string, list<array<int, mixed>>> */
    public array $calls = [];
    public bool $allowed = true;

    public function __construct(public bool $guest) {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\Ticketcheck\\Service\\PermissionService' => new class($this) {
                public function __construct(private TicketCheckFakeServices $owner) {}
                public function isGuest(): bool { return $this->owner->guest; }
                public function canViewHelpdeskOverview(string $uid): bool {
                    return $this->owner->allowed && $uid === 'alice';
                }
            },
            'OCA\\Ticketcheck\\Db\\TicketMapper' => new class($this) {
                public function __construct(private TicketCheckFakeServices $owner) {}
                public function findAll(int $limit, int $offset): array {
                    $this->owner->calls['findAll'][] = [$limit, $offset];
                    $rows = [];
                    for ($i = 0; $i < $limit; $i++) {
                        $rows[] = new TicketCheckFakeTicket($i === 0 ? 12 : 100 + $i);
                    }
                    return $rows;
                }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}

final class TicketCheckFakeTicket {
    public function __construct(private int $id) {}
    public function getId(): int { return $this->id; }
    public function getTicketNumber(): string { return 'TC-' . str_pad((string)$this->id, 5, '0', STR_PAD_LEFT); }
    public function getTitle(): string { return 'Cannot sign in'; }
    public function getStatus(): string { return 'new'; }
    public function getPriority(): string { return 'high'; }
    public function getUpdatedAt(): DateTimeImmutable { return new DateTimeImmutable('2026-12-03T10:00:00+00:00'); }
    public function getCustomerEmail(): string { return 'private@example.test'; }
    public function getDescription(): string { return 'private details'; }
    public function getProjectId(): int { return 7; }
}
