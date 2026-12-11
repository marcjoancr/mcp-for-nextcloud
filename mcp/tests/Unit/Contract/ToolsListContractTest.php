<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Contract;

use OCA\Mcp\AppInfo\Application;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Access\Logs\LogsAccess;
use OCA\Mcp\Mcp\Protocol\McpProtocol;
use OCA\Mcp\Mcp\Prompts\PromptCatalog;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\L10n\JsonL10n;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPresentation;
use OCA\Mcp\Mcp\Tools\ToolRegistry;
use OCA\Mcp\Modules\Check\CustomerCheck;
use OCA\Mcp\Tests\Unit\Modules\Check\CustomerCheck\CustomerCheckTestServices;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The exact tools/list JSON of every registered module, with every grant and app enabled, must be a
 * valid MCP tool list: clients such as claude.ai reject a list whose schemas are malformed.
 */
final class ToolsListContractTest extends TestCase {
    private const JSON_TYPES = ['object', 'array', 'string', 'number', 'integer', 'boolean', 'null'];

    /** Builds a concrete app class with real app collaborators and mocks for everything else. */
    private function build(string $class): object {
        if ($class === \OCA\Mcp\Modules\Forms\FormsModule::class) {
            return \OCA\Mcp\Modules\Forms\FormsModule::withReader($this->createStub(\OCA\Mcp\Modules\Forms\FormsReader::class));
        }
        if ($class === \OCA\Mcp\Modules\Mail\MailModule::class) {
            return new \OCA\Mcp\Modules\Mail\MailModule(array_fill_keys(array_keys(\OCA\Mcp\Modules\Mail\MailToolCatalog::definitions()), static fn () => throw new \LogicException('Metadata only')), new \OCA\Mcp\Modules\Mail\Access\MailAccessGuard(new \OCA\Mcp\Tests\Support\Dav\ScopeStub()));
        }

        if ($class === \OCA\Mcp\Modules\Logs\LogsModule::class) {
            $access = $this->createMock(\OCA\Mcp\Access\Logs\LogsAccess::class);
            $access->method('permits')->willReturn(true);
            return new \OCA\Mcp\Modules\Logs\LogsModule([
                'logs_list' => fn () => $this->build(\OCA\Mcp\Modules\Logs\Tools\ListLogs::class),
                'logs_analyze' => fn () => $this->build(\OCA\Mcp\Modules\Logs\Tools\AnalyzeLogs::class),
            ], static fn () => $access, fn () => $this->build(\OCA\Mcp\Modules\Logs\Audit\LogAudit::class));
        }
        if ($class === \OCA\Mcp\Modules\People\PeopleModule::class) {
            return new \OCA\Mcp\Modules\People\PeopleModule([
                'users_search' => fn () => $this->build(\OCA\Mcp\Modules\People\Tools\SearchUsers::class),
                'users_resolve' => fn () => $this->build(\OCA\Mcp\Modules\People\Tools\ResolveUsers::class),
            ]);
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
            return new \OCA\Mcp\Modules\Calendar\CalendarModule($factories, (\OCA\Mcp\Tests\Support\Platform\FileAccess\References\OutputReferenceFilters::inactive($this))->assertAvailable(...));
        }
        if ($class === CustomerCheck\CustomerCheckModule::class) {
            $apps = $this->createStub(IAppManager::class);
            $apps->method('isEnabledForUser')->willReturn(true);
            $apps->method('getAppVersion')->willReturn(CustomerCheck\Integration\CustomerCheckNativeServices::VERSION);
            $user = $this->createStub(IUser::class);
            $user->method('isEnabled')->willReturn(true);
            $users = $this->createStub(IUserManager::class);
            $users->method('get')->willReturn($user);
            $native = new CustomerCheckTestServices(true, 'member');
            return new CustomerCheck\CustomerCheckModule(
                array_fill_keys(array_keys(CustomerCheck\CustomerCheckToolCatalog::definitions()), static fn () => throw new \LogicException('Metadata only')),
                new CustomerCheck\Access\CustomerCheckAccess($apps, $users, new CustomerCheck\Integration\CustomerCheckNativeServices($native->service(...))),
                proposalsAvailable: static fn (): bool => true,
                evidenceAvailable: static fn (): bool => true,
                acceptedProjectLinksAvailable: static fn (): bool => true,
                dossierLinksAvailable: static fn (): bool => true,
                dossierContractsAvailable: static fn (): bool => true,
            );
        }
        if (in_array($class, \OCA\Mcp\Modules\Check\CheckModuleCatalog::MODULES, true)) {
            return \OCA\Mcp\Tests\Support\Check\CheckCatalogFixture::build($class, static fn (string $type): object => self::createStub($type));
        }
        if ($class === \Closure::class) { return static fn () => null; }
        $constructor = (new \ReflectionClass($class))->getConstructor();
        $args = [];
        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $name = $type instanceof \ReflectionNamedType ? $type->getName() : null;
            if ($name === null || $type->isBuiltin()) {
                $args[] = $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : ($name === 'string' ? 'mcp' : null);
                continue;
            }
            $reflection = new \ReflectionClass($name);
            if ($name === LogsAccess::class) {
                // The role gate of the logs module lets this account in, so its tools are listed and checked like the others.
                $access = $this->createMock(LogsAccess::class);
                $access->method('permits')->willReturn(true);
                $args[] = $access;
                continue;
            }
            $args[] = $name === \Closure::class ? static fn () => null : (str_starts_with($name, 'OCA\\Mcp\\') && $reflection->isInstantiable() ? $this->build($name) : $this->createMock($name));
        }
        return new $class(...$args);
    }

    /** @return string tools/list response body exactly as the endpoint encodes it */
    private function toolsListJson(bool $optionalAppsEnabled = true): string {
        return $this->handle('{"jsonrpc":"2.0","id":1,"method":"tools/list"}', \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION, '{}', $optionalAppsEnabled);
    }

    /** @return string initialize result body of the legacy era */
    private function initializeJson(bool $optionalAppsEnabled = true): string {
        return $this->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'Claude-User', 'version' => '1.0'],
        ]]), '', '{"method":"","name":""}', $optionalAppsEnabled);
    }

    /** @return string server/discover result body of the modern era */
    private function discoverJson(): string {
        return $this->handle('{"jsonrpc":"2.0","id":"discover-1","method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28"}}}',
            \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::MODERN_VERSION, '{"method":"server/discover","name":""}');
    }

    /**
     * Runs one request against the real modules with every grant granted and every app enabled, unless the
     * caller turns the optional apps off or narrows the grants.
     *
     * @return string response body exactly as the endpoint encodes it
     */
    private function handle(string $request, string $version, string $headers = '{}', bool $optionalAppsEnabled = true, ?callable $grants = null, ?array $toolDecisions = null): string {
        $config = new InMemoryConfig();
        $configuration = $config->mock($this);
        $policy = InMemoryConfig::policy($configuration, new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore());
        foreach (GrantPolicy::CATALOG as $module => $operations) {
            foreach ($operations as $operation) {
                $config->grant('alice', $module, $operation, $grants === null || $grants($module, $operation));
            }
        }
        $apps = $this->createMock(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn($optionalAppsEnabled);
        $apps->method('getAppVersion')->willReturnCallback(static fn (string $id): string => ['mail' => '5.12.5', 'forms' => '5.4.1'][$id] ?? '');
        $users = $this->createMock(IUserManager::class);
        $users->method('get')->willReturn($this->createMock(IUser::class));
        $modules = array_map(fn (string $class) => $this->build($class), Application::MODULES);
        foreach ($modules as $module) {
            foreach ($module->definitions() as $definition) {
                if (\OCA\Mcp\Access\Grants\LegacyToolCatalog::contains($definition['name'])) { continue; }
                if ($toolDecisions !== null && !array_key_exists($definition['name'], $toolDecisions)) { continue; }
                $allowed = $toolDecisions === null
                    ? ($grants === null || $grants($definition['module'], $definition['operation']))
                    : ($toolDecisions[$definition['name']] ?? false);
                InMemoryConfig::storeToolPolicy($configuration, 'user', 'alice', $definition['name'], $allowed ? 'allow' : 'deny');
            }
        }
        $availability = new \OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability($policy, $apps, $users);
        $protocol = new McpProtocol(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), new \OCA\Mcp\Mcp\Protocol\ToolRequests(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), new ToolRegistry($modules, $availability, new \OCA\Mcp\Mcp\Tools\Execution\ToolExecutor($availability, $this->createMock(LoggerInterface::class)))),
            new \OCA\Mcp\Mcp\Protocol\PromptRequests(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), new PromptCatalog(), $policy),
            new \OCA\Mcp\Mcp\Protocol\ResourceRequests(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), null), $this->createMock(LoggerInterface::class));
        $out = $protocol->handle($request, $version, 'alice', json_decode($headers, true));
        return json_encode($out['body'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function testEveryToolIsAValidMcpTool(): void {
        $tools = json_decode($this->toolsListJson(), false, 512, JSON_THROW_ON_ERROR)->result->tools;
        $this->assertGreaterThan(20, count($tools));
        $names = [];
        foreach ($tools as $tool) {
            $this->assertMatchesRegularExpression('/^[a-zA-Z0-9_-]{1,64}$/', $tool->name);
            $names[] = $tool->name;
            $this->assertIsString($tool->description);
            $this->assertNotSame('', trim($tool->description), $tool->name);
            $schema = $tool->inputSchema;
            $this->assertIsObject($schema, $tool->name);
            $this->assertSame('object', $schema->type, $tool->name);
            $this->assertIsObject($schema->properties, "$tool->name: properties must encode as {} not []");
            if (isset($schema->required)) {
                $this->assertIsArray($schema->required, $tool->name);
                $this->assertNotEmpty($schema->required, "$tool->name: required must be absent or non-empty");
                foreach ($schema->required as $required) {
                    $this->assertTrue(property_exists($schema->properties, $required), "$tool->name: required $required is not a property");
                }
            }
            foreach (get_object_vars($schema->properties) as $property => $rule) {
                $this->assertSchema("$tool->name.$property", $rule);
            }
        }
        $this->assertSame(count($names), count(array_unique($names)), 'tool names must be unique');
        $this->assertContains('logs_list', $names);
        $this->assertContains('logs_analyze', $names);
        $this->assertContains('customercheck_read_customer_pending_work', $names);
        $this->assertContains('projectcheck_read_project_pending_work', $names);
        foreach (['customercheck' => 41, 'projectcheck' => 23, 'contractcheck' => 25, 'inventorycheck' => 38, 'budgetcheck' => 97, 'maintenancecheck' => 7, 'worktimecheck' => 6, 'defectcheck' => 4, 'ticketcheck' => 6, 'expensecheck' => 5, 'dutycheck' => 3, 'nachweischeck' => 7, 'bookingcheck' => 4, 'kanzleicheck' => 3, 'healthcheck' => 3, 'surveycheck' => 2, 'audiocheck' => 5, 'homecheck' => 3, 'tourcheck' => 3, 'snackcheck' => 3, 'carecheck' => 3] as $app => $count) {
            $this->assertCount($count, array_filter($names, static fn (string $name): bool => str_starts_with($name, $app . '_')), $app);
        }
    }

    public function testAppInitializesAndListsFilesWhenOptionalAppsAreUnavailable(): void {
        $tools = json_decode($this->toolsListJson(false), false, 512, JSON_THROW_ON_ERROR)->result->tools;

        $this->assertNotEmpty($tools);
        $names = array_column($tools, 'name');
        $this->assertContains('files_list', $names);
        $this->assertContains('mcp_status', $names);
        $this->assertSame([], array_values(array_filter($names, static fn (string $name) => preg_match('/^(notes|calendar|deck|talk|customercheck|projectcheck|contractcheck|inventorycheck|budgetcheck|maintenancecheck|worktimecheck|ticketcheck|defectcheck|expensecheck|dutycheck|nachweischeck|bookingcheck|kanzleicheck|healthcheck|surveycheck|audiocheck|homecheck|tourcheck|snackcheck|carecheck)_/', $name) === 1)));
        $initialize = json_decode($this->initializeJson(false), false, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(ToolPresentation::INSTRUCTIONS . "\n\nSource delivery is unavailable. Contact your administrator.", $initialize->result->instructions);
    }

    /**
     * Clients show Tool.title and annotations.title instead of the technical name, so every tool must
     * carry both, and the hints must be present and consistent (a read tool is idempotent, a
     * destructive operation is flagged, and no tool reaches outside the caller's Nextcloud).
     */
    public function testEveryToolHasAFriendlyTitleAndValidAnnotations(): void {
        $tools = json_decode($this->toolsListJson(), false, 512, JSON_THROW_ON_ERROR)->result->tools;
        foreach ($tools as $tool) {
            $this->assertIsString($tool->title ?? null, "$tool->name: title must be a string");
            $this->assertNotSame('', trim($tool->title), "$tool->name: title must not be empty");
            $this->assertNotSame($tool->name, $tool->title, "$tool->name: title must not repeat the technical name");
            $this->assertSame($tool->title, $tool->annotations->title ?? null, "$tool->name: annotations.title must match title");
            foreach (['readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint'] as $hint) {
                $this->assertIsBool($tool->annotations->$hint ?? null, "$tool->name: annotations.$hint must be a boolean");
            }
            $this->assertSame(in_array($tool->name,['mail_send','mail_schedule'],true),$tool->annotations->openWorldHint,"$tool->name: explicit SMTP may affect external recipients");
            if ($tool->annotations->readOnlyHint) {
                $this->assertTrue($tool->annotations->idempotentHint, "$tool->name: a read-only tool is idempotent");
                $this->assertFalse($tool->annotations->destructiveHint, "$tool->name: a read-only tool cannot be destructive");
            }
        }
    }

    /**
     * The title is what the client shows to the person reading the conversation, the description is what the
     * model reads: in tools/list of one account the titles come out in the language of that account, while the
     * descriptions of the translated modules stay the same English text in every one of them.
     */
    public function testTitlesFollowTheUsersLanguageAndDescriptionsStayEnglish(): void {
        $expectedTitles = [
            'en' => ['notes_list' => 'List notes', 'deck_read_card' => 'Read Deck card', 'talk_reply' => 'Reply in Talk', 'mail_read_message_metadata' => 'Read mail message metadata', 'mail_read_outbox' => 'Read local mail outbox', 'mail_send'=>'Send mail', 'mail_schedule'=>'Schedule mail', 'mail_cancel_delivery'=>'Cancel queued mail', 'mail_read_delivery'=>'Read mail delivery status', 'mail_sent_repair'=>'Repair Sent copy'],
            'pt_BR' => ['notes_list' => 'Listar notas', 'deck_read_card' => 'Ler card do Deck', 'talk_reply' => 'Responder no Talk', 'mail_read_message_metadata' => 'Ler metadados da mensagem de e-mail', 'mail_read_outbox' => 'Ler a caixa de saída local do Mail'],
            'es' => ['notes_list' => 'Listar notas', 'deck_read_card' => 'Leer tarjeta de Deck', 'talk_reply' => 'Responder en Talk', 'mail_read_message_metadata' => 'Leer los metadatos del mensaje de correo', 'mail_read_outbox' => 'Leer la cola local de salida de correo'],
        ];
        $descriptions = [];
        try {
            foreach ($expectedTitles as $language => $titles) {
                Translator::use(new JsonL10n($language));
                $tools = array_column(
                    json_decode($this->toolsListJson(), false, 512, JSON_THROW_ON_ERROR)->result->tools,
                    null,
                    'name',
                );
                foreach ($titles as $name => $title) {
                    $this->assertSame($title, $tools[$name]->title, $language . ': ' . $name);
                    $this->assertSame($tools[$name]->title, $tools[$name]->annotations->title, $language . ': ' . $name);
                }
                foreach ($tools as $tool) {
                    // CustomerCheck's descriptions are localized as well as its titles.
                    if (!str_starts_with($tool->name, 'customercheck_')) {
                        $descriptions[$language][$tool->name] = $tool->description;
                    }
                    if (preg_match('/^(notes|deck|talk)_/', $tool->name) === 1 || $tool->name === 'mcp_status') {
                        $this->assertDoesNotMatchRegularExpression(
                            '/[À-ÿ]/u',
                            $tool->description,
                            $language . ': ' . $tool->name . ' has a description meant for the model, it stays English',
                        );
                    }
                }
            }
        } finally {
            Translator::reset();
        }
        foreach ($descriptions as $language => $byTool) {
            $this->assertSame($descriptions['en'], $byTool, $language . ': a description changed with the language');
        }
    }

    /**
     * The writing tools of the talk module publish a message under the user's own name: they change nothing
     * that exists, but nothing in the client takes them back, so they must be flagged the way the destructive
     * ones are and must never be presented as read-only.
     */
    public function testTalkWritingToolsAreAdvertisedAsDestructiveAndNotReadOnly(): void {
        $tools = array_column(
            json_decode($this->toolsListJson(), false, 512, JSON_THROW_ON_ERROR)->result->tools,
            null,
            'name',
        );

        foreach (['talk_reply', 'talk_attach_file', 'talk_quote_file', 'talk_message_user', 'talk_send_batch', 'talk_create_group'] as $name) {
            $annotations = $tools[$name]->annotations;
            $this->assertFalse($annotations->readOnlyHint, "$name: publishing a message is not reading");
            $this->assertTrue($annotations->destructiveHint, "$name: a sent message cannot be unsent by the client");
            $this->assertFalse($annotations->idempotentHint, "$name: repeating the call sends a second message");
            // The confirmation is the boolean the registry publishes on every write: nothing is stored between
            // the plan and the send, so there is no id, no token and no fingerprint for the client to carry back.
            $this->assertSame(['type' => 'boolean', 'description' => \OCA\Mcp\Mcp\Confirmation\ConfirmationMessages::confirmParameter()], json_decode(json_encode($tools[$name]->inputSchema->properties->confirm), true), $name);
            $this->assertObjectNotHasProperty('approval_id', $tools[$name]->inputSchema->properties, $name);
            $this->assertFalse(
                in_array('approval_id', $tools[$name]->inputSchema->required ?? [], true),
                "$name: no call is forced to carry an approval",
            );
        }

        $this->assertTrue($tools['talk_list_conversations']->annotations->readOnlyHint);
        $this->assertTrue($tools['talk_read_messages']->annotations->readOnlyHint);
    }

    /**
     * talk.create is its own grant, off until an administrator turns it on: a user allowed to reply is not by that
     * allowed to open conversations and invite people, so the group tool must not show up nor run on reply alone.
     */
    public function testTheGroupToolNeedsItsOwnGrantAndStaysOutOfTheListWithoutIt(): void {
        $onlyTalkWrites = static fn (string $module, string $operation): bool => $module === 'talk' && $operation !== 'create';
        $listed = array_column(
            json_decode($this->handle('{"jsonrpc":"2.0","id":1,"method":"tools/list"}', \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION, '{}', true, $onlyTalkWrites), false, 512, JSON_THROW_ON_ERROR)->result->tools,
            'name',
        );
        $this->assertContains('talk_message_user', $listed);
        $this->assertNotContains('talk_create_group', $listed);

        $call = json_decode($this->handle(
            json_encode(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'talk_create_group', 'arguments' => ['name' => 'Projeto X']]]),
            \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION,
            '{}',
            true,
            $onlyTalkWrites,
        ), true, 512, JSON_THROW_ON_ERROR);
        // Refused the same way as a tool that does not exist, before any draft is issued.
        $this->assertArrayNotHasKey('result', $call);
        $this->assertSame(-32602, $call['error']['code']);
        $this->assertSame('Unknown tool', $call['error']['message']);
    }

    /** Every sensitive grant has an independent publication and annotation contract. */
    /** @return iterable<string, array{string, string, list<string>}> */
    public static function sensitiveGrantScenarios(): iterable {
        yield 'mail read' => ['mail', 'read', ['mail_list_accounts', 'mail_list_mailboxes']];
        yield 'mail search' => ['mail', 'search', ['mail_search_messages']];
        yield 'mail read message' => ['mail', 'read_message', ['mail_read_message', 'mail_read_message_metadata', 'mail_read_thread']];
        yield 'mail read outbox' => ['mail', 'read_outbox', ['mail_read_outbox']];
        yield 'mail send' => ['mail', 'send', ['mail_send']];
        yield 'mail schedule' => ['mail', 'schedule', ['mail_schedule']];
        yield 'mail cancel delivery' => ['mail', 'cancel_delivery', ['mail_cancel_delivery']];
        yield 'mail read delivery' => ['mail', 'read_delivery', ['mail_read_delivery']];
        yield 'mail repair sent' => ['mail', 'repair_sent', ['mail_sent_repair']];
        yield 'mail read attachment' => ['mail', 'read_attachment', ['mail_read_attachment']];
        yield 'mail read drafts' => ['mail', 'read_drafts', ['mail_read_drafts']];
        yield 'mail write drafts' => ['mail', 'write_drafts', ['mail_write_draft']];
        yield 'mail delete drafts' => ['mail', 'delete_drafts', ['mail_delete_draft']];
        yield 'talk search' => ['talk', 'search', ['talk_search_messages']];
        yield 'deck read comments' => ['deck', 'read_comments', ['deck_list_comments']];
        yield 'deck comment' => ['deck', 'comment', ['deck_add_comment']];
        yield 'forms read' => ['forms', 'read', ['forms_list', 'forms_read']];
        yield 'forms read responses' => ['forms', 'read_responses', ['forms_read_responses']];
        yield 'forms summarize responses' => ['forms', 'summarize_responses', ['forms_summarize_responses']];
        yield 'deck search' => ['deck', 'search', ['deck_search_cards']];
        yield 'calendar availability' => ['calendar', 'availability', ['calendar_check_availability', 'calendar_check_resource_availability', 'calendar_find_slots']];
        yield 'talk publish summary' => ['talk', 'publish_summary', ['talk_publish_summary']];
    }

    /** Each grant independently exposes only its own tools with the appropriate safety annotations. */
    #[DataProvider('sensitiveGrantScenarios')]
    public function testSensitiveGrantsPublishOnlyTheirOwnTools(string $module, string $operation, array $expected): void {
        $response = $this->handle('{"jsonrpc":"2.0","id":1,"method":"tools/list"}',
            \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION, '{}', true,
            static fn (string $m, string $op): bool => $m === $module && $op === $operation);
        $tools = json_decode($response, false, 512, JSON_THROW_ON_ERROR)->result->tools;
        $names = [];
        foreach ($tools as $tool) {
            if (!str_starts_with($tool->name, 'mail_') && !str_starts_with($tool->name, 'forms_') && !str_starts_with($tool->name, 'deck_') && !str_starts_with($tool->name, 'talk_') && !str_starts_with($tool->name, 'calendar_')) {
                continue;
            }
            $names[] = $tool->name;
            self::assertSame(!in_array($operation, ['comment', 'publish_summary', 'write_drafts', 'delete_drafts', 'send', 'schedule', 'cancel_delivery', 'repair_sent'], true), $tool->annotations->readOnlyHint);
            self::assertSame(in_array($operation, ['comment', 'publish_summary', 'write_drafts', 'delete_drafts', 'send', 'schedule', 'cancel_delivery', 'repair_sent'], true), property_exists($tool->inputSchema->properties, 'confirm'));
        }
        self::assertEqualsCanonicalizing($expected, $names);
    }

    /** @return iterable<string, array{string}> */
    public static function independentlyAssignedTools(): iterable {
        foreach (['mail_send','mail_schedule','mail_cancel_delivery','mail_read_delivery','mail_sent_repair','forms_summarize_responses', 'deck_search_cards', 'calendar_check_availability', 'forms_list', 'forms_read', 'forms_read_responses', 'mail_search_messages',
            'mail_read_message', 'mail_read_message_metadata', 'mail_read_outbox', 'mail_read_thread', 'deck_list_comments', 'deck_add_comment', 'talk_publish_summary', 'mail_read_attachment', 'mail_read_drafts',
            'mail_write_draft', 'mail_delete_draft', 'talk_search_messages', 'talk_read_message_context'] as $name) {
            yield $name => [$name];
        }
    }

    public function testLegacyOperationGrantsDoNotEnableNewTools(): void {
        $newTools = array_keys(iterator_to_array(self::independentlyAssignedTools()));
        $request = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';
        $version = \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION;
        $legacy = json_decode($this->handle($request, $version, '{}', true, null, []), true)['result']['tools'];
        self::assertSame([], array_values(array_intersect($newTools, array_column($legacy, 'name'))),
            'Legacy operation grants cannot silently enable new tools');
    }

    /** A single assignment must not expose any other new capability. */
    #[DataProvider('independentlyAssignedTools')]
    public function testNewToolsRequireIndependentAssignmentsDespiteLegacyOperationGrants(string $name): void {
        $request = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';
        $version = \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION;
        $response = json_decode($this->handle($request, $version, '{}', true,
            static fn (): bool => false, [$name => true]), true);
        $published = array_values(array_diff(array_column($response['result']['tools'], 'name'), ['mcp_status', 'mcp_guide']));
        self::assertSame([$name], $published, 'One tool assignment must not enable another capability');
    }

    public function testSavingMailAttachmentsRequiresFilesCreateInAdditionToItsOwnToolGrant(): void {
        foreach ([false, true] as $filesCreate) {
            $response = json_decode($this->handle('{"jsonrpc":"2.0","id":1,"method":"tools/list"}',
                \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION, '{}', true,
                static fn (string $module, string $operation): bool => $filesCreate && $module === 'files' && $operation === 'create',
                ['mail_save_attachment' => true]), true);
            $names = array_column($response['result']['tools'], 'name');
            self::assertSame($filesCreate, in_array('mail_save_attachment', $names, true));
            self::assertNotContains('mail_read_attachment', $names);
            self::assertNotContains('mail_write_draft', $names);
        }
    }

    public function testExportingFormResponsesRequiresFilesCreateInAdditionToItsOwnToolGrant(): void {
        foreach ([false, true] as $filesCreate) {
            $response = json_decode($this->handle('{"jsonrpc":"2.0","id":1,"method":"tools/list"}',
                \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION, '{}', true,
                static fn (string $module, string $operation): bool => $filesCreate && $module === 'files' && $operation === 'create',
                ['forms_export_responses' => true]), true);
            $names = array_column($response['result']['tools'], 'name');
            self::assertSame($filesCreate, in_array('forms_export_responses', $names, true));
            self::assertNotContains('forms_read_responses', $names);
            self::assertNotContains('forms_summarize_responses', $names);
        }
    }

    public function testEveryRegisteredToolIsInTheTitleMap(): void {
        $tools = json_decode($this->toolsListJson(), false, 512, JSON_THROW_ON_ERROR)->result->tools;
        $missing = [];
        // A mapped title goes through the translator, the humanized fallback does not: the marker tells them apart
        // even when the English title happens to equal the humanized name.
        Translator::use(new class implements IL10N {
            public function t(string $text, $parameters = []): string { return '«' . $text . '»'; }
            public function n(string $text_singular, string $text_plural, int $count, array $parameters = []): string { return '«' . $text_singular . '»'; }
            public function l(string $type, $data, array $options = []) { return (string)$data; }
            public function getLanguageCode(): string { return 'en'; }
            public function getLocaleCode(): string { return 'en'; }
        });
        try {
            foreach ($tools as $tool) {
                if (!str_starts_with(ToolPresentation::title($tool->name), '«')) {
                    $missing[] = $tool->name;
                }
            }
        } finally {
            Translator::reset();
        }
        $this->assertSame([], $missing, 'these tools are missing a friendly title in ToolPresentation');
    }

    /** @return void */
    public function testCalendarWritesFollowTheAdminGrantWithoutAnySelftest(): void {
        $writes = ['calendar_create_event', 'calendar_update_event', 'calendar_move_event', 'calendar_delete_event', 'calendar_transfer_event'];
        $list = static fn (string $json): array => array_column(json_decode($json, true, 512, JSON_THROW_ON_ERROR)['result']['tools'], 'name');
        $request = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => new \stdClass()], JSON_THROW_ON_ERROR);

        $granted = $list($this->toolsListJson());
        $denied = $list($this->handle($request, \OCA\Mcp\Mcp\Protocol\ProtocolMetadata::VERSION, '{}', true, static fn (string $module, string $operation): bool => $module !== 'calendar' || $operation === 'read'));

        foreach ($writes as $name) {
            $this->assertContains($name, $granted, $name . ' must be listed when granted');
            $this->assertNotContains($name, $denied, $name . ' must stay hidden when the grant is off');
        }
    }

    public function testInitializeSendsDisplayInstructions(): void {
        $result = json_decode($this->initializeJson())->result;
        $this->assertSame(ToolPresentation::INSTRUCTIONS . "\n\nSource delivery is unavailable. Contact your administrator.", $result->instructions);
        $discover = json_decode($this->discoverJson())->result;
        $this->assertSame(ToolPresentation::INSTRUCTIONS . "\n\nSource delivery is unavailable. Contact your administrator.", $discover->instructions);
    }

    public function testInitializeEncodesCapabilitiesAsObjects(): void {
        $policy = \OCA\Mcp\Tests\Unit\InMemoryConfig::policy((new InMemoryConfig())->mock($this), new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore());
        $availability = new \OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability($policy, $this->createMock(IAppManager::class), $this->createMock(IUserManager::class));
        $protocol = new McpProtocol(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), new \OCA\Mcp\Mcp\Protocol\ToolRequests(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), new ToolRegistry([], $availability, new \OCA\Mcp\Mcp\Tools\Execution\ToolExecutor($availability, $this->createMock(LoggerInterface::class)))),
            new \OCA\Mcp\Mcp\Protocol\PromptRequests(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), new PromptCatalog(), $policy),
            new \OCA\Mcp\Mcp\Protocol\ResourceRequests(\OCA\Mcp\Tests\Unit\InstalledApp::identity($this), null), $this->createMock(LoggerInterface::class));
        $out = $protocol->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-11-25', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'Claude-User', 'version' => '1.0'],
        ]]), '', 'alice');
        $json = json_encode($out['body']);
        $this->assertStringContainsString('"capabilities":{"tools":{},"prompts":{},"resources":{}}', $json);
        $result = json_decode($json)->result;
        $this->assertSame('2025-06-18', $result->protocolVersion);
        $this->assertIsString($result->serverInfo->name);
        $this->assertIsString($result->serverInfo->version);
    }

    /** Checks one property schema, recursing into array items and nested objects. */
    private function assertSchema(string $path, mixed $rule): void {
        $this->assertIsObject($rule, "$path must be a schema object");
        $types = is_array($rule->type ?? null) ? $rule->type : [$rule->type ?? null];
        foreach ($types as $type) {
            $this->assertContains($type, self::JSON_TYPES, "$path has invalid type");
        }
        if (property_exists($rule, 'default')) {
            $this->assertTrue($this->matchesType($rule->default, $types), "$path default does not match its type");
        }
        if (isset($rule->enum)) {
            $this->assertIsArray($rule->enum, $path);
            $this->assertNotEmpty($rule->enum, $path);
        }
        if (in_array('array', $types, true) && isset($rule->items)) {
            $this->assertSchema($path . "[]", $rule->items);
        }
        if (in_array('object', $types, true) && isset($rule->properties)) {
            $this->assertIsObject($rule->properties, "$path properties must encode as {}");
            foreach (get_object_vars($rule->properties) as $name => $nested) {
                $this->assertSchema("$path.$name", $nested);
            }
        }
    }

    /** @param list<string> $types */
    private function matchesType(mixed $value, array $types): bool {
        foreach ($types as $type) {
            $ok = match ($type) {
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'array' => is_array($value),
                'object' => is_object($value),
                'null' => $value === null,
                default => false,
            };
            if ($ok) {
                return true;
            }
        }
        return false;
    }
}
