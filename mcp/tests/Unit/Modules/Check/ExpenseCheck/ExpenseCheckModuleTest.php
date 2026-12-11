<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ExpenseCheck;

use DateTimeImmutable;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Validation\UnknownToolException;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckModule;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckToolCatalog;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Modules\Check\ExpenseCheck\Reading\ExpenseCheckReader;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\ListOwnExpenses;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\ListOwnReceiptItems;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Closure;
use PHPUnit\Framework\TestCase;

final class ExpenseCheckModuleTest extends TestCase {
    public function testItPublishesTheOwnExpenseReadAndDraft(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame(['expensecheck_list_own_expenses', 'expensecheck_list_own_receipt_items',
            'expensecheck_create_own_expense_draft', 'expensecheck_file_own_inbox_receipt',
            'expensecheck_read_project_expense_totals'], array_keys($definitions));
        self::assertTrue($definitions['expensecheck_list_own_expenses']['annotations']['readOnlyHint']);
        self::assertFalse($definitions['expensecheck_list_own_expenses']['annotations']['destructiveHint']);
        self::assertTrue($definitions['expensecheck_list_own_expenses']['annotations']['idempotentHint']);
        self::assertSame(50, $definitions['expensecheck_list_own_expenses']['inputSchema']['properties']['limit']['maximum']);
        self::assertSame(10000, $definitions['expensecheck_list_own_expenses']['inputSchema']['properties']['offset']['maximum']);
        self::assertArrayNotHasKey('status', $definitions['expensecheck_list_own_expenses']['inputSchema']['properties']);
        self::assertArrayNotHasKey('required', $definitions['expensecheck_list_own_expenses']['inputSchema']);
        self::assertSame(['claimId', 'limit', 'offset'], array_keys($definitions['expensecheck_list_own_receipt_items']['inputSchema']['properties']));
        self::assertTrue($definitions['expensecheck_list_own_receipt_items']['annotations']['readOnlyHint']);
        self::assertFalse($definitions['expensecheck_file_own_inbox_receipt']['annotations']['readOnlyHint']);
        self::assertSame(['files' => ['read']], \OCA\Mcp\Modules\Check\ExpenseCheck\Tools\FileOwnInboxReceipt::definition()->grantAllOf);
        self::assertSame(['projectcheck' => ['read']], \OCA\Mcp\Modules\Check\ExpenseCheck\Tools\ReadProjectExpenseTotals::definition()->grantAllOf);
    }

    public function testListIsRestrictedToTheActorAndReturnsMinimalExpenseFields(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('expensecheck_list_own_expenses', ['limit' => 999, 'offset' => 7], 'alice')['structuredContent'];

        self::assertSame([null, 'alice', null, 51, 7], $native->calls['findFiltered'][0]);
        self::assertSame([
            'id' => 91,
            'claimNumber' => 'EX-00091',
            'status' => 'submitted',
            'createdAt' => '2026-12-01T10:00:00+00:00',
            'currency' => 'EUR',
            'totalMinor' => 12345,
        ], $result['items'][0]);
        self::assertSame(57, $result['nextOffset']);
        self::assertArrayNotHasKey('title', $result['items'][0]);
        self::assertArrayNotHasKey('owner', $result['items'][0]);
        self::assertArrayNotHasKey('lines', $result['items'][0]);
        self::assertArrayNotHasKey('attachments', $result['items'][0]);
    }

    public function testMissingLimitUsesTheBoundedDefault(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('expensecheck_list_own_expenses', [], 'alice')['structuredContent'];

        self::assertSame([null, 'alice', null, 21, 0], $native->calls['findFiltered'][0]);
        self::assertSame(20, $result['limit']);
        self::assertSame(0, $result['offset']);
        self::assertSame(20, $result['nextOffset']);
        self::assertCount(20, $result['items']);
    }

    public function testNativeAppDenialStopsTheQuery(): void {
        [$module, $native] = $this->fixture(allowed: false);

        try {
            $module->call('expensecheck_list_own_expenses', ['limit' => 10], 'alice');
            self::fail('Expected a permission failure.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }

        self::assertSame([], $native->calls['findFiltered'] ?? []);
    }

    public function testInboxReadReturnsOnlyCurrentUsersBoundedReceiptMetadata(): void {
        [$module, , $sqlite] = $this->fixture();
        $sqlite->dbal->insert('exp_attachments', ['id' => 1, 'claim_id' => null, 'line_id' => null, 'inbox' => 1,
            'file_id' => 8001, 'name' => 'receipt one.pdf', 'mime' => 'application/pdf', 'size' => 123,
            'sha256' => str_repeat('a', 64), 'uploaded_by' => 'alice']);
        $sqlite->dbal->insert('exp_attachments', ['id' => 2, 'claim_id' => null, 'line_id' => null, 'inbox' => 1,
            'file_id' => 8002, 'name' => 'receipt two.jpg', 'mime' => 'image/jpeg', 'size' => 456,
            'sha256' => str_repeat('b', 64), 'uploaded_by' => 'alice']);
        $sqlite->dbal->insert('exp_attachments', ['id' => 3, 'claim_id' => null, 'line_id' => null, 'inbox' => 1,
            'file_id' => 8003, 'name' => 'other user.pdf', 'mime' => 'application/pdf', 'size' => 789,
            'sha256' => str_repeat('c', 64), 'uploaded_by' => 'bob']);

        $result = $module->call('expensecheck_list_own_receipt_items', ['limit' => 1], 'alice')['structuredContent'];
        self::assertSame([['id' => 2, 'name' => 'receipt two.jpg', 'size' => 456, 'mime' => 'image/jpeg', 'claimId' => null, 'lineId' => null]], $result['attachments']);
        self::assertSame(1, $result['nextOffset']);
        self::assertArrayNotHasKey('fileId', $result['attachments'][0]);
        self::assertArrayNotHasKey('sha256', $result['attachments'][0]);
        self::assertArrayNotHasKey('bytes', $result['attachments'][0]);
    }

    public function testClaimReceiptReadChecksOwnerAndReturnsOwnLinesOnly(): void {
        [$module, , $sqlite] = $this->fixture();
        $sqlite->dbal->insert('exp_attachments', ['id' => 10, 'claim_id' => 91, 'line_id' => 501, 'inbox' => 0,
            'file_id' => 8001, 'name' => 'claim receipt.pdf', 'mime' => 'application/pdf', 'size' => 123,
            'sha256' => str_repeat('a', 64), 'uploaded_by' => 'alice']);
        $sqlite->dbal->insert('exp_attachments', ['id' => 11, 'claim_id' => 92, 'line_id' => 502, 'inbox' => 0,
            'file_id' => 8002, 'name' => 'other claim.pdf', 'mime' => 'application/pdf', 'size' => 456,
            'sha256' => str_repeat('b', 64), 'uploaded_by' => 'bob']);
        $sqlite->dbal->insert('exp_claim_lines', ['id' => 501, 'claim_id' => 91, 'line_type' => 'receipt',
            'occurred_on' => '2026-12-01', 'merchant' => 'Cafe', 'amount_minor' => 900, 'sort' => 1, 'reimbursable' => 1]);
        $sqlite->dbal->insert('exp_claim_lines', ['id' => 502, 'claim_id' => 92, 'line_type' => 'receipt',
            'occurred_on' => '2026-12-02', 'merchant' => 'Other', 'amount_minor' => 1200, 'sort' => 1, 'reimbursable' => 1]);

        $result = $module->call('expensecheck_list_own_receipt_items', ['claimId' => 91], 'alice')['structuredContent'];
        self::assertSame(91, $result['claimId']);
        self::assertSame(10, $result['attachments'][0]['id']);
        self::assertSame([['id' => 501, 'type' => 'receipt', 'date' => '2026-12-01', 'merchant' => 'Cafe',
            'amountMinor' => 900, 'reimbursable' => true]], $result['lines']);

        try {
            $module->call('expensecheck_list_own_receipt_items', ['claimId' => 92], 'alice');
            self::fail('A user must not read receipt data from another user’s claim.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::NOT_FOUND, $failure->getMessage());
        }
    }

    public function testVersion104ExposesOwnOperationsWithoutTheAllocationFacade(): void {
        [$module, $native] = $this->fixture(version: '1.0.4', projectTotalsAvailable: false);
        self::assertTrue($module->permits('alice'));
        self::assertSame([
            'expensecheck_list_own_expenses', 'expensecheck_list_own_receipt_items',
            'expensecheck_create_own_expense_draft', 'expensecheck_file_own_inbox_receipt',
        ], array_column($module->definitions(), 'name'));
        $module->call('expensecheck_list_own_expenses', ['limit' => 1], 'alice');
        self::assertSame([null, 'alice', null, 2, 0], $native->calls['findFiltered'][0]);

        [$denied] = $this->fixture(version: '1.0.4', allowed: false);
        self::assertFalse($denied->permits('alice'));
    }

    public function testUnsupportedAbsentOrDeniedAppIsHidden(): void {
        [$old] = $this->fixture(version: '1.0.5');
        self::assertFalse($old->permits('alice'));
        [$absent] = $this->fixture(nativeAvailable: false);
        self::assertFalse($absent->permits('alice'));
        [$denied] = $this->fixture(allowed: false);
        self::assertFalse($denied->permits('alice'));
    }

    public function testProjectTotalsToolIsHiddenWhenItsNativeFacadeIsUnavailable(): void {
        [$module] = $this->fixture(projectTotalsAvailable: false);

        self::assertNotContains('expensecheck_read_project_expense_totals', array_column($module->definitions(), 'name'));
        $this->expectException(UnknownToolException::class);
        $module->call('expensecheck_read_project_expense_totals', ['projectId' => 73], 'alice');
    }

    public function testProjectTotalsToolIsHiddenWhenNoNativeAvailabilityProbeWasWired(): void {
        [$module] = $this->fixture(projectTotalsAvailable: null);

        self::assertNotContains('expensecheck_read_project_expense_totals', array_column($module->definitions(), 'name'));
        self::assertSame('native_extension_required', $module->diagnosticNativeState('expensecheck_read_project_expense_totals'));
        self::assertContains('expensecheck_list_own_expenses', array_column($module->definitions(), 'name'));
    }

    /** @return array{ExpenseCheckModule, ExpenseCheckFakeServices, SqliteDatabase} */
    private function fixture(
        string $version = '1.0.3',
        bool $nativeAvailable = true,
        bool $allowed = true,
        ?bool $projectTotalsAvailable = true,
    ): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($version);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn('alice');
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $sqlite = new SqliteDatabase($this, [new ExpenseReceiptTestSchema()]);
        $db = $sqlite->connection();
        $native = new ExpenseCheckFakeServices('alice', $allowed);
        $services = new ExpenseCheckNativeServices(static function (string $class) use ($native, $nativeAvailable): object {
            if (!$nativeAvailable) {
                throw new \RuntimeException('Optional ExpenseCheck app is absent.');
            }
            return $native->service($class);
        });
        $access = new ExpenseCheckAccess($apps, $users, $services);
        $reader = new ExpenseCheckReader($access, $services, $db);
        $factories = [];
        $factories = array_fill_keys(array_keys(ExpenseCheckToolCatalog::definitions()), static fn (): Tool => throw new \LogicException('Draft factory unused'));
        $factories['expensecheck_list_own_expenses'] = static fn (): Tool => new ListOwnExpenses($reader);
        $factories['expensecheck_list_own_receipt_items'] = static fn (): Tool => new ListOwnReceiptItems($reader);

        $status = match ($projectTotalsAvailable) {
            true => static fn (): string => 'available',
            false => static fn (): string => 'native_extension_required',
            null => null,
        };

        return [new ExpenseCheckModule($factories, $access, null, $status), $native, $sqlite];
    }
}

final class ExpenseCheckFakeServices {
    /** @var array<string, list<array<int, mixed>>> */
    public array $calls = [];

    public function __construct(public string $uid, public bool $allowed) {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\ExpenseCheck\\Service\\AccessControlService' => new class($this) {
                public function __construct(private ExpenseCheckFakeServices $owner) {}
                public function currentUserId(): string { return $this->owner->uid; }
                public function canUseApp(string $uid): bool {
                    return $this->owner->allowed && $uid === $this->owner->uid;
                }
            },
            'OCA\\ExpenseCheck\\Db\\ClaimMapper' => new class($this) {
                public function __construct(private ExpenseCheckFakeServices $owner) {}
                public function findFiltered(?string $status, ?string $uid, ?int $periodId, int $limit = 500, int $offset = 0): array {
                    $this->owner->calls['findFiltered'][] = [$status, $uid, $periodId, $limit, $offset];
                    $rows = [];
                    for ($i = 0; $i < $limit; $i++) {
                        $rows[] = new ExpenseCheckFakeClaim($i === 0 ? 91 : 100 + $i);
                    }
                    return $rows;
                }
                public function findByIdRaw(int $id): ?ExpenseCheckFakeClaim {
                    return in_array($id, [91, 92], true) ? new ExpenseCheckFakeClaim($id, $id === 91 ? 'alice' : 'bob') : null;
                }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}

final class ExpenseCheckFakeClaim {
    public function __construct(private int $id, private string $owner = 'alice') {}
    public function getId(): int { return $this->id; }
    public function getClaimNo(): string { return 'EX-' . str_pad((string)$this->id, 5, '0', STR_PAD_LEFT); }
    public function getStatus(): string { return 'submitted'; }
    public function getCreatedAt(): DateTimeImmutable { return new DateTimeImmutable('2026-12-01T10:00:00+00:00'); }
    public function getCurrency(): string { return 'EUR'; }
    public function getTotalMinor(): int { return 12345; }
    public function getTitle(): string { return 'Private claim title'; }
    public function getUserId(): string { return $this->owner; }
    public function getLines(): array { return [['merchant' => 'private']]; }
}

final class ExpenseReceiptTestSchema extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if (!$schema->hasTable('exp_attachments')) {
            $table = $schema->createTable('exp_attachments');
            $table->addColumn('id', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('claim_id', Types::BIGINT, ['notnull' => false]);
            $table->addColumn('line_id', Types::BIGINT, ['notnull' => false]);
            $table->addColumn('inbox', Types::SMALLINT, ['notnull' => true]);
            $table->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('name', Types::STRING, ['length' => 191, 'notnull' => true]);
            $table->addColumn('mime', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('size', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('sha256', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('uploaded_by', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->setPrimaryKey(['id']);
        }
        if (!$schema->hasTable('exp_claim_lines')) {
            $table = $schema->createTable('exp_claim_lines');
            $table->addColumn('id', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('claim_id', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('line_type', Types::STRING, ['length' => 16, 'notnull' => true]);
            $table->addColumn('occurred_on', Types::DATE, ['notnull' => true]);
            $table->addColumn('merchant', Types::STRING, ['length' => 191, 'notnull' => false]);
            $table->addColumn('amount_minor', Types::BIGINT, ['notnull' => true]);
            $table->addColumn('sort', Types::SMALLINT, ['notnull' => true]);
            $table->addColumn('reimbursable', Types::SMALLINT, ['notnull' => true]);
            $table->setPrimaryKey(['id']);
        }
        return $schema;
    }
}
