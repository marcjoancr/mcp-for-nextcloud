<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Contract;

use OCA\Mcp\Mcp\Confirmation\ConfirmationMessages;

use OCA\Mcp\AppInfo\Application;
use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Mcp\Tools\Validation\ArgumentValidator;
use OCA\Mcp\Mcp\Confirmation\PreviewsWrites;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPresentation;
use OCA\Mcp\Mcp\Tools\ToolRegistry;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Confirmation\WriteGate;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class WriteGateContractTest extends TestCase {
    public function testAnalysisAndAvailabilityReadsNeverNeedWriteConfirmationButExportDoes(): void {
        foreach ([['forms', 'summarize_responses'], ['deck', 'search'], ['calendar', 'availability'], ['mail', 'read_identities'], ['mail', 'read_tags']] as [$module, $operation]) {
            self::assertFalse(WriteGate::isWrite(['module' => $module, 'operation' => $operation]));
        }
        self::assertTrue(WriteGate::isWrite(['module' => 'forms', 'operation' => 'export_responses']));
    }

    /** Builds a concrete app class with real app collaborators and mocks for everything else. */
    private function build(string $class): object {
        if ($class === \OCA\Mcp\Modules\Forms\FormsModule::class) {
            return \OCA\Mcp\Modules\Forms\FormsModule::withReader($this->createStub(\OCA\Mcp\Modules\Forms\FormsReader::class));
        }
        if ($class === \OCA\Mcp\Modules\Mail\MailModule::class) {
            return new \OCA\Mcp\Modules\Mail\MailModule(array_fill_keys(array_keys(\OCA\Mcp\Modules\Mail\MailToolCatalog::definitions()), static fn () => throw new \LogicException('Metadata only')), new \OCA\Mcp\Modules\Mail\Access\MailAccessGuard(new \OCA\Mcp\Tests\Support\Dav\ScopeStub()));
        }

        if ($class === \OCA\Mcp\Modules\Logs\LogsModule::class) {
            return new \OCA\Mcp\Modules\Logs\LogsModule([
                'logs_list' => fn () => $this->build(\OCA\Mcp\Modules\Logs\Tools\ListLogs::class),
                'logs_analyze' => fn () => $this->build(\OCA\Mcp\Modules\Logs\Tools\AnalyzeLogs::class),
            ], fn () => $this->build(\OCA\Mcp\Access\Logs\LogsAccess::class), fn () => $this->build(\OCA\Mcp\Modules\Logs\Audit\LogAudit::class));
        }
        if ($class === \OCA\Mcp\Modules\People\PeopleModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\People\PeopleToolCatalog::classes(true) as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\People\PeopleModule($factories, circlesAvailable: true);
        }
        if ($class === \OCA\Mcp\Modules\Notes\NotesModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\Notes\NotesToolCatalog::classes() as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\Notes\NotesModule($factories);
        }
        if ($class === \OCA\Mcp\Modules\Files\FilesModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\Files\FilesToolCatalog::classes() as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\Files\FilesModule($factories, (\OCA\Mcp\Tests\Support\Files\FilesGuards::unrestricted($this))->assertScopeReadable(...));
        }
        if ($class === \OCA\Mcp\Modules\Deck\DeckModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\Deck\DeckToolCatalog::classes() as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\Deck\DeckModule($factories, $this->createMock(\OCA\Mcp\Modules\Deck\Access\DeckAvailability::class));
        }
        if ($class === \OCA\Mcp\Modules\Talk\TalkModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\Talk\TalkToolCatalog::classes() as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\Talk\TalkModule($factories, $this->build(\OCA\Mcp\Modules\Talk\Execution\ResultBoundary::class), $this->build(\OCA\Mcp\Modules\Talk\Execution\PreviewBoundary::class));
        }
        if ($class === \OCA\Mcp\Modules\Contacts\ContactsModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\Contacts\ContactsToolCatalog::classes() as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\Contacts\ContactsModule($factories);
        }
        if ($class === \OCA\Mcp\Modules\Tasks\TasksModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\Tasks\TasksToolCatalog::classes() as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\Tasks\TasksModule($factories, (\OCA\Mcp\Tests\Support\Platform\FileAccess\References\OutputReferenceFilters::inactive($this))->assertAvailable(...));
        }
        if ($class === \OCA\Mcp\Modules\Calendar\CalendarModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\Calendar\CalendarToolCatalog::classes() as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\Calendar\CalendarModule($factories, (\OCA\Mcp\Tests\Support\Platform\FileAccess\References\OutputReferenceFilters::inactive($this))->assertAvailable(...), static fn (): bool => true);
        }
        if ($class === \OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckModule::class) {
            $factories = [];
            foreach (\OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckToolCatalog::classes() as $tool) {
                $factories[$tool::definition()->name] = fn () => $this->build($tool);
            }
            return new \OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckModule(
                $factories,
                $this->build(\OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess::class),
            );
        }
        if ($class === \OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess::class) {
            $apps = $this->createStub(IAppManager::class);
            $apps->method('isEnabledForUser')->willReturn(true);
            $apps->method('getAppVersion')->willReturn(\OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices::VERSION);
            $user = $this->createStub(IUser::class);
            $user->method('isEnabled')->willReturn(true);
            $users = $this->createStub(IUserManager::class);
            $users->method('get')->willReturn($user);
            $services = new \OCA\Mcp\Tests\Unit\Modules\Check\CustomerCheck\CustomerCheckTestServices(true, 'member');
            return new \OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess(
                $apps, $users, new \OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices($services->service(...)),
            );
        }
        if (in_array($class, \OCA\Mcp\Modules\Check\CheckModuleCatalog::MODULES, true)) {
            return \OCA\Mcp\Tests\Support\Check\CheckCatalogFixture::build($class, static fn (string $type): object => self::createStub($type));
        }
        if ($class === \Closure::class) { return static fn () => null; }
        if ($class === \OCA\Mcp\Db\LogsGroupsMapper::class) {
            $db = new \OCA\Mcp\Tests\Unit\SqliteDatabase($this, [new \OCA\Mcp\Migration\Version001002Date20261008000000()]);
            return new \OCA\Mcp\Db\LogsGroupsMapper($db->connection(), (new \OCA\Mcp\Tests\Unit\InMemoryAppConfig())->worker($this));
        }
        $constructor = (new \ReflectionClass($class))->getConstructor();
        $args = [];
        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $name = $type instanceof \ReflectionNamedType ? $type->getName() : null;
            if ($name === null || $type->isBuiltin()) {
                $args[] = $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : ($name === 'string' ? 'mcp' : null);
                continue;
            }
            if ($name === \OCA\Mcp\Modules\Deck\CommentAccess::class) {
                $access = $this->createMock($name);
                $access->expects(self::never())->method('createComment');
                $access->method('commentContext')->willReturn([
                    'card' => ['id' => 1, 'boardId' => 1, 'stackId' => 1, 'title' => 'Card', 'url' => null],
                    'board' => ['owner' => 'alice', 'ownerDisplayName' => 'Alice', 'name' => 'Board', 'shared' => false],
                    'recipientHash' => 'test-audience', 'commentIds' => [],
                ]);
                $args[] = $access;
                continue;
            }
            $reflection = new \ReflectionClass($name);
            $args[] = $name === \Closure::class ? static fn () => null : (str_starts_with($name, 'OCA\\Mcp\\') && $reflection->isInstantiable() ? $this->build($name) : $this->createMock($name));
        }
        return new $class(...$args);
    }

    private function registry(array $modules): ToolRegistry {
        $config = new InMemoryConfig();
        $configuration = $config->mock($this);
        $policy = InMemoryConfig::policy($configuration, new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore());
        foreach ($modules as $module) {
            foreach ($module->definitions() as $definition) {
                if (!\OCA\Mcp\Access\Grants\LegacyToolCatalog::contains($definition['name'])) {
                    InMemoryConfig::storeToolPolicy($configuration, 'user', 'alice', $definition['name'], 'allow');
                }
            }
        }
        foreach (GrantPolicy::CATALOG as $module => $operations) {
            foreach ($operations as $operation) {
                $policy->setGrant('alice', $module, $operation, true);
            }
        }
        $apps = $this->createMock(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturnCallback(static fn (string $app): string =>
            $app === 'calendar' ? '6.6.2' : (\OCA\Mcp\Access\AppAvailability\AppEnablement::MINIMUM_VERSIONS[$app] ?? '1.0.0'));
        $users = $this->createMock(IUserManager::class);
        $users->method('get')->willReturn($this->createMock(IUser::class));

        $availability = new \OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability($policy, $apps, $users);
        return new ToolRegistry($modules, $availability, new \OCA\Mcp\Mcp\Tools\Execution\ToolExecutor($availability, $this->createMock(LoggerInterface::class)));
    }

    /**
     * Synthesizes minimal arguments satisfying required properties in the schema.
     */
    private function dummyArguments(array $schema): array {
        $args = [];
        $required = (array)($schema['required'] ?? []);
        $properties = (array)($schema['properties'] ?? []);
        foreach ($required as $propName) {
            if ($propName === WriteGate::CONFIRM) {
                continue;
            }
            $prop = (array)($properties[$propName] ?? []);
            $args[$propName] = $this->dummyValue($prop);
        }
        return $args;
    }

    private function dummyValue(array $rule): mixed {
        if (isset($rule['enum']) && is_array($rule['enum']) && $rule['enum'] !== []) {
            return $rule['enum'][0];
        }
        $type = $rule['type'] ?? 'string';
        if (is_array($type)) {
            $type = $type[0];
        }
        return match ($type) {
            'integer', 'number' => $rule['minimum'] ?? 1,
            'boolean' => false,
            'array' => ($rule['minItems'] ?? 0) > 0 && isset($rule['items'])
                ? array_fill(0, $rule['minItems'], $this->dummyValue((array)$rule['items']))
                : [],
            'object' => $this->dummyArguments($rule),
            default => substr(str_pad('dummy', max(5, (int)($rule['minLength'] ?? 0)), 'x'), 0, (int)($rule['maxLength'] ?? PHP_INT_MAX)),
        };
    }

    public function testMailAttachmentsAndDraftsSeparateReadsFromConfirmedWrites(): void {
        foreach (['read_attachment', 'read_drafts', 'read_operations'] as $operation) {
            self::assertFalse(WriteGate::isWrite(['module' => 'mail', 'operation' => $operation]));
        }
        foreach (['save_attachment', 'write_drafts', 'delete_drafts'] as $operation) {
            self::assertTrue(WriteGate::isWrite(['module' => 'mail', 'operation' => $operation]));
        }
    }

    public function testEveryWritingToolAcrossAllRegisteredModulesIsGatedWithConsistentSchemaAndAnnotations(): void {
        $modules = array_map(fn (string $class) => $this->build($class), Application::MODULES);
        $registry = $this->registry($modules);
        $listed = array_column($registry->list('alice'), null, 'name');

        $totalChecked = 0;
        $writesChecked = 0;

        foreach ($modules as $module) {
            $this->assertInstanceOf(ToolModule::class, $module);
            foreach ($module->definitions() as $definition) {
                $totalChecked++;
                $name = $definition['name'];
                $isWrite = WriteGate::isWrite($definition);

                if (!$isWrite) {
                    $this->assertContains($definition['operation'], ['read', 'read_snooze', 'read_filters', 'read_absence', 'read_sieve_status', 'search', 'search_drafts', 'search_indexed_body', 'read_message', 'read_outbox', 'read_delivery', 'read_comments', 'read_responses', 'read_attachment', 'read_drafts', 'read_operations', 'read_settings', 'read_signatures', 'read_connection', 'read_identities', 'read_tags', 'summarize_responses', 'availability', 'description_read', 'tags_read'], "$name is marked as non-write but has operation {$definition['operation']}");
                    continue;
                }

                $writesChecked++;
                $this->assertArrayHasKey($name, $listed, "Writing tool $name must be listed");
                $listedTool = $listed[$name];
                $properties = (array)($listedTool['inputSchema']['properties'] ?? []);

                // 1. Confirm property in schema
                $this->assertArrayHasKey(WriteGate::CONFIRM, $properties, "$name must have 'confirm' in properties");
                $confirm = $properties[WriteGate::CONFIRM];
                $this->assertSame('boolean', $confirm['type'], "$name: confirm must be boolean");
                $this->assertSame(ConfirmationMessages::confirmParameter(), $confirm['description'], "$name: confirm must have standard message");
                $this->assertArrayNotHasKey('const', $confirm, "$name: confirm must not have const");
                $this->assertNotContains(WriteGate::CONFIRM, $listedTool['inputSchema']['required'] ?? [], "$name: confirm must never be required");

                // 2. Annotations
                $annotations = $listedTool['annotations'];
                $this->assertFalse($annotations['readOnlyHint'], "$name: readOnlyHint must be false for write tools");
                $this->assertSame(in_array($name,['mail_send','mail_schedule'],true),$annotations['openWorldHint'],"$name: SMTP release can affect external recipients");
                $expectedDestructive = in_array($definition['operation'], ['delete', 'restore', 'transfer', 'move', 'edit', 'replace', 'reply', 'attach', 'quote', 'comment', 'publish_summary', 'write_drafts', 'delete_drafts', 'send', 'schedule', 'cancel_delivery', 'repair_sent'], true)
                    || in_array($name, ['talk_create_group'], true)
                    || ($definition['destructiveHint'] ?? false) === true;
                $this->assertSame($expectedDestructive, $annotations['destructiveHint'], "$name: destructiveHint mismatch");
                $this->assertSame($definition['operation'] === 'restore', $annotations['idempotentHint'], "$name: idempotentHint mismatch");
            }
        }

        $this->assertGreaterThan(20, $totalChecked, 'Total tools should be greater than 20');
        $this->assertGreaterThan(10, $writesChecked, 'Write tools should be greater than 10');
    }

    /**
     * Every module of the app writes something, so every one describes its own plan and none falls back to the
     * generic one. Read from the class, because Calendar only lists its writes after the selftest.
     */
    public function testContactsAndTasksWritesAreRegisteredWithCorrectGrantOperations(): void {
        $definitions=[];
        foreach(Application::MODULES as $class) {
            foreach($this->build($class)->definitions() as $definition) { $definitions[$definition['name']]=$definition; }
        }
        foreach([
            'contacts_create_contact'=>'create','contacts_edit_contact'=>'edit','contacts_delete_contact'=>'delete',
            'tasks_create_task'=>'create','tasks_edit_task'=>'edit','tasks_complete_task'=>'edit','tasks_delete_task'=>'delete',
        ] as $name=>$operation) {
            self::assertArrayHasKey($name,$definitions);
            self::assertSame($operation,$definitions[$name]['operation']);
            self::assertTrue(WriteGate::isWrite($definitions[$name]));
        }
    }

    public function testEveryModuleDescribesItsOwnPlan(): void {
        foreach (Application::MODULES as $moduleClass) {
            // A module whose tools only read (people search) has no plan to describe.
            $writes = array_filter($this->build($moduleClass)->definitions(), static fn (array $definition) => WriteGate::isWrite($definition));
            if ($writes === []) {
                continue;
            }
            $this->assertTrue(is_subclass_of($moduleClass, PreviewsWrites::class), "$moduleClass must implement PreviewsWrites");
        }
    }

    public function testCallingEveryWritingToolWithoutConfirmNeverExecutesAndReturnsRequiresConfirmation(): void {
        foreach (Application::MODULES as $moduleClass) {
            $realModule = $this->build($moduleClass);
            $this->assertInstanceOf(ToolModule::class, $realModule);

            foreach ($realModule->definitions() as $definition) {
                if (!WriteGate::isWrite($definition)) {
                    continue;
                }

                $name = $definition['name'];
                $calledSpy = false;

                // Create a spy wrapper for the module that intercepts call()
                if ($realModule instanceof PreviewsWrites) {
                    $spyModule = new class($realModule, $calledSpy) implements ToolModule, PreviewsWrites {
                        public function __construct(private ToolModule $inner, private bool &$called) {}
                        public function definitions(): array { return $this->inner->definitions(); }
                        public function call(string $name, array $arguments, string $userId): array {
                            $this->called = true;
                            return $this->inner->call($name, $arguments, $userId);
                        }
                        public function preview(string $name, array $arguments, string $userId): array {
                            /** @var PreviewsWrites $inner */
                            $inner = $this->inner;
                            try {
                                return $inner->preview($name, $arguments, $userId);
                            } catch (\Throwable) {
                                return ['action' => $name, 'previewed' => true];
                            }
                        }
                    };
                } else {
                    $spyModule = new class($realModule, $calledSpy) implements ToolModule {
                        public function __construct(private ToolModule $inner, private bool &$called) {}
                        public function definitions(): array { return $this->inner->definitions(); }
                        public function call(string $name, array $arguments, string $userId): array {
                            $this->called = true;
                            return $this->inner->call($name, $arguments, $userId);
                        }
                    };
                }

                $registry = $this->registry([$spyModule]);
                $published = WriteGate::publish($definition);
                $dummyArgs = $this->dummyArguments($published['inputSchema']);

                // Call without confirm
                $result = $registry->call($name, $dummyArgs, 'alice');
                $this->assertFalse($calledSpy, "Tool $name must NOT invoke module call() without confirm: true");
                $this->assertArrayNotHasKey('isError', $result, "Tool $name plan must not be an error");

                $body = $result['structuredContent'];
                $this->assertNull(json_decode($result['content'][0]['text'], true), $name . ' plan text must not be JSON');
                $this->assertTrue($body['requiresConfirmation'] ?? false, "Tool $name response must contain requiresConfirmation: true");
                $this->assertSame($name, $body['tool'] ?? $body['action'] ?? null, "Tool $name response must identify the tool");

                // Call with confirm => false
                $resultFalse = $registry->call($name, $dummyArgs + ['confirm' => false], 'alice');
                $this->assertFalse($calledSpy, "Tool $name must NOT invoke module call() with confirm: false");
                $bodyFalse = $resultFalse['structuredContent'];
                $this->assertTrue($bodyFalse['requiresConfirmation'] ?? false, "Tool $name response with confirm: false must contain requiresConfirmation: true");
            }
        }
    }

    public function testCatalogWritingToolAddedToRegistryStillRequiresConfirmation(): void {
        $executed = false;
        $fakeModule = new class($executed) implements ToolModule {
            public function __construct(public bool &$executed) {}

            public function definitions(): array {
                return [[
                    'name' => 'files_create',
                    'description' => 'A fictitious write tool to test automatic gating',
                    'module' => 'files',
                    'operation' => 'create',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'item' => ['type' => 'string'],
                        ],
                        'required' => ['item'],
                        'additionalProperties' => false,
                    ],
                ]];
            }

            public function call(string $name, array $arguments, string $userId): array {
                $this->executed = true;
                return ToolResult::json(['created' => $arguments['item']]);
            }
        };

        $registry = $this->registry([$fakeModule]);

        // 1. Check listed schema and annotations
        $listed = array_column($registry->list('alice'), null, 'name');
        $this->assertArrayHasKey('files_create', $listed);
        $tool = $listed['files_create'];
        $this->assertArrayHasKey('confirm', $tool['inputSchema']['properties']);
        $this->assertSame('boolean', $tool['inputSchema']['properties']['confirm']['type']);
        $this->assertNotContains('confirm', $tool['inputSchema']['required'] ?? []);
        $this->assertFalse($tool['annotations']['readOnlyHint']);

        // 2. Call without confirm: should NOT execute and should return plan
        $result = $registry->call('files_create', ['item' => 'test-item'], 'alice');
        $this->assertFalse($executed, 'Execution must not happen without confirm: true');
        $body = $result['structuredContent'];
        $this->assertTrue($body['requiresConfirmation']);
        $this->assertSame('files_create', $body['tool']);
        $this->assertSame('test-item', $body['arguments']['item']);
        $this->assertSame(ConfirmationMessages::planNothingChanged(), $body['message']);

        // 3. Call with confirm: false: should NOT execute
        $resultFalse = $registry->call('files_create', ['item' => 'test-item', 'confirm' => false], 'alice');
        $this->assertFalse($executed, 'Execution must not happen with confirm: false');
        $bodyFalse = $resultFalse['structuredContent'];
        $this->assertTrue($bodyFalse['requiresConfirmation']);

        // 4. Call with confirm: true: should execute!
        $resultConfirmed = $registry->call('files_create', ['item' => 'test-item', 'confirm' => true], 'alice');
        $this->assertTrue($executed, 'Execution MUST happen with confirm: true');
        $bodyConfirmed = json_decode($resultConfirmed['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('test-item', $bodyConfirmed['created']);
    }
}
