<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit;

use OCA\Mcp\AppInfo\Application;
use OCA\Mcp\Platform\Dav\CalDav\ObjectStore as CalendarStore;
use OCA\Mcp\Platform\Dav\CalDav\DavReadStore as DavCalendarStore;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The factories Application::register() hands to the container run only in production, on the first get() of
 * the service. A constructor that changes without its factory would fail there with a TypeError that no other
 * test reaches, so each factory is executed here against a container that serves what it asks for.
 */
final class ApplicationRegistrationTest extends TestCase {
    /** Resolve registered factories with real app owners and explicit host doubles. */
    private function sharedContainer(array &$built): ContainerInterface {
        $factories = $this->registeredFactories();
        $container = $this->createMock(ContainerInterface::class);
        $get = function (string $id) use (&$get, &$built, $factories, &$container): object {
            if (isset($built[$id])) { return $built[$id]; }
            self::assertFalse(preg_match('/^OCA\\\\(?:Deck|Talk|DAV|Notes|Forms|Mail|CustomerCheck)\\\\/', $id) === 1, 'Optional app resolved eagerly: '.$id);
            if (isset($factories[$id])) { return $built[$id] = $factories[$id]($container); }
            if (!str_starts_with($id, 'OCA\\Mcp\\') || interface_exists($id)) { return $built[$id] = $this->createMock($id); }
            $class = new \ReflectionClass($id);
            $args = [];
            foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();
                $args[] = $type instanceof \ReflectionNamedType && !$type->isBuiltin()
                    ? $get($type->getName()) : ($parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : 'mcp');
            }
            return $built[$id] = $class->newInstanceArgs($args);
        };
        $container->method('get')->willReturnCallback($get);
        return $container;
    }

    public function testMailFactoriesBuildAllCapabilitiesWithoutResolvingNativeMail(): void {
        $built = [];
        $container = $this->sharedContainer($built);
        $module = $container->get(\OCA\Mcp\Modules\Mail\MailModule::class);
        self::assertCount(66, $module->definitions());
        foreach (\OCA\Mcp\Modules\Mail\MailToolCatalog::classes() as $tool) {
            self::assertInstanceOf($tool, $container->get($tool));
        }
        self::assertInstanceOf(\OCA\Mcp\Modules\Files\Creation\IncomingFileCreation::class,
            $container->get(\OCA\Mcp\Modules\Files\Contracts\IncomingFileWriter::class));
    }

    public function testFormsFactoriesBuildAllCapabilitiesWithoutResolvingNativeForms(): void {
        $built = [];
        $container = $this->sharedContainer($built);
        $module = $container->get(\OCA\Mcp\Modules\Forms\FormsModule::class);
        self::assertCount(6, $module->definitions());
        self::assertContains('forms_capabilities',array_column($module->definitions(),'name'));
        foreach (\OCA\Mcp\Modules\Forms\FormsToolCatalog::classes() as $tool) {
            self::assertInstanceOf($tool, $container->get($tool));
        }
        self::assertInstanceOf(\OCA\Mcp\Modules\Files\Creation\IncomingFileCreation::class,
            $container->get(\OCA\Mcp\Modules\Files\Contracts\IncomingFileWriter::class));
    }

    public function testCustomerCheckFactoriesBuildAllToolsWithoutResolvingNativeCustomerCheck(): void {
        $built = [];
        $container = $this->sharedContainer($built);
        $module = $container->get(\OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckModule::class);
        self::assertCount(23, $module->definitions());
        self::assertContains('customercheck_link_projectcheck_customer', array_column($module->definitions(), 'name'));
        foreach (\OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckToolCatalog::classes() as $tool) {
            self::assertInstanceOf($tool, $container->get($tool));
        }
    }

    public function testCheckSuiteFactoriesBuildToolsWithoutResolvingNativeDependencies(): void {
        $built = [];
        $container = $this->sharedContainer($built);
        foreach (\OCA\Mcp\Modules\Check\CheckModuleCatalog::MODULES as $class) {
            $module = $container->get($class);
            $factories = (new \ReflectionProperty($module, 'factories'))->getValue($module);
            $companionTools = [
                'defectcheck_submit_report', 'expensecheck_read_project_expense_totals', 'healthcheck_mute_alert_temporarily', 'worktimecheck_request_own_time_entry_correction',
                'budgetcheck_read_recurring_occurrence_history',
                'budgetcheck_read_recurring_amount_revisions', 'budgetcheck_schedule_recurring_amount_revision',
                'budgetcheck_read_expense_split', 'budgetcheck_classify_expense_split', 'budgetcheck_mark_opening_debt',
                'budgetcheck_read_partner_balance',
                'budgetcheck_list_treasury_accounts',
                'budgetcheck_read_treasury_account',
                'budgetcheck_list_treasury_events',
                'budgetcheck_read_treasury_cash_outlook',
                'budgetcheck_read_cash_commitment',
                'budgetcheck_create_cash_commitment',
                'budgetcheck_resolve_cash_commitment',
                'budgetcheck_cancel_cash_commitment',
                'budgetcheck_list_procurement_receipt_links',
                'budgetcheck_link_procurement_receipt',
                'budgetcheck_detach_procurement_receipt',
                'budgetcheck_create_treasury_account',
                'budgetcheck_record_treasury_event',
                'budgetcheck_list_treasury_statements',
                'budgetcheck_read_statement_reconciliation',
                'budgetcheck_import_treasury_statement',
                'budgetcheck_confirm_statement_reconciliation',
                'budgetcheck_link_consecutive_statements',
                'budgetcheck_list_economic_documents',
                'budgetcheck_read_economic_document',
                'budgetcheck_create_economic_document',
                'budgetcheck_intake_economic_document_with_expense_split',
                'budgetcheck_plan_invoice_intake',
                'budgetcheck_review_project_margin',
                'budgetcheck_import_transactions',
                'budgetcheck_link_expense_reimbursement', 'budgetcheck_read_expense_reimbursement_link',
                'budgetcheck_record_economic_document_payment',
                'budgetcheck_void_economic_document_payment',
                'budgetcheck_link_economic_document_expense',
                'customercheck_read_commercial_terms', 'customercheck_append_commercial_terms',
                'customercheck_list_commercial_proposals',
                'customercheck_read_commercial_proposal',
                'customercheck_create_commercial_proposal',
                'customercheck_append_commercial_proposal_version',
                'customercheck_accept_commercial_proposal_version',
                'customercheck_read_commercial_proposal_evidence',
                'customercheck_attach_commercial_proposal_evidence',
                'customercheck_read_accepted_proposal_project',
                'customercheck_link_accepted_proposal_project',
                'customercheck_detach_accepted_proposal_project',
                'projectcheck_update_commercial_price', 'projectcheck_create_internal_project', 'projectcheck_change_time_entry_billing_status',
                'projectcheck_change_time_entry_billing_batch',
                'projectcheck_list_projects_without_commercial_price',
                'budgetcheck_list_annual_plans',
                'budgetcheck_read_annual_plan',
                'budgetcheck_list_annual_plan_revisions',
                'budgetcheck_create_annual_plan',
                'budgetcheck_append_annual_plan_revision',
                'customercheck_read_dossier_link_history',
                'customercheck_link_proposal_opportunity',
                'customercheck_detach_proposal_opportunity',
                'customercheck_link_accepted_proposal_contract',
                'customercheck_detach_accepted_proposal_contract',
                'budgetcheck_link_annual_plan_actual',
                'budgetcheck_manage_monthly_close',
                'inventorycheck_list_cycle_counts', 'inventorycheck_read_cycle_count',
                'inventorycheck_create_cycle_count', 'inventorycheck_start_cycle_count',
                'inventorycheck_set_cycle_count', 'inventorycheck_close_cycle_count',
                'inventorycheck_list_assets', 'inventorycheck_read_asset', 'inventorycheck_manage_asset',
                'inventorycheck_list_tracked_stock_at_location',
                'inventorycheck_read_asset_loan',
                'inventorycheck_list_asset_files',
                'inventorycheck_read_asset_file',
                'inventorycheck_link_asset_file',
                'inventorycheck_detach_asset_file',
                'inventorycheck_loan_asset',
                'inventorycheck_return_asset_loan',
                'contractcheck_upsert_renewal_task',
                'contractcheck_plan_contract_reminder',
                'contractcheck_read_budget_document_link',
                'contractcheck_link_budget_document',
                'contractcheck_detach_budget_document_link',
                'contractcheck_read_costs',
                'contractcheck_add_cost',
                'contractcheck_update_cost',
                'contractcheck_list_parties',
                'contractcheck_read_party',
                'contractcheck_create_party',
                'contractcheck_update_party',
                'budgetcheck_read_project_workspace_link',
                'budgetcheck_read_workspace_project_link',
                'budgetcheck_link_project_workspace',
                'budgetcheck_detach_project_workspace',
                'budgetcheck_attach_transaction_receipt', 'budgetcheck_remove_transaction_receipt', 'budgetcheck_list_internal_debts', 'budgetcheck_read_internal_debt',
                'budgetcheck_record_internal_debt', 'budgetcheck_record_internal_settlement',
                'budgetcheck_reverse_internal_settlement', 'budgetcheck_cancel_internal_debt',
            ];
            self::assertSame(array_column($module->definitions(), 'name'),
                array_values(array_diff(array_keys($factories), $companionTools)));
            foreach ($factories as $name => $factory) {
                self::assertSame($name, $factory()::definition()->name);
            }
        }
        self::assertSame([], array_filter(array_keys($built), static function (string $id): bool {
            $namespace = explode('\\', $id, 3);
            return $namespace[0] === 'OCA' && str_ends_with(strtolower($namespace[1] ?? ''), 'check');
        }));
    }

    public function testFormsAudienceResolvesNativeServicesOnlyThroughRegisteredCallbacks(): void {
        $native = new class {
            public array $calls = [];
            public function linkedCircleAudience(array $origin,string $circle,int $share,int $file):array {
                return $this->calls[] = [$origin,$circle,$share,$file];
            }
            public function linkedSharedAudience(string $uid,string $path,?array $origin):array {
                return $this->calls[] = [$uid,$path,$origin];
            }
        };
        $built = ['OCA\\Forms\\Mcp\\Guard' => $native];
        $service = $this->sharedContainer($built)->get(\OCA\Mcp\Modules\Forms\Exports\FormsLinkedAudience::class);
        self::assertSame([],$native->calls);
        foreach (['circleAudience','originCircleAudience','sharedAudience'] as $name) {
            self::assertInstanceOf(\Closure::class,(new \ReflectionProperty($service,$name))->getValue($service));
        }
        $origin = ['uid'=>'alice','tool'=>'forms_link_results_file','connection'=>8,'references'=>['form_id'=>4,'owner_id'=>'alice']];
        $circle = (new \ReflectionProperty($service,'originCircleAudience'))->getValue($service);
        self::assertSame([$origin,'circle-a',11,2],$circle($origin,'alice','circle-a',11,2));
        $shared = (new \ReflectionProperty($service,'sharedAudience'))->getValue($service);
        self::assertSame(['alice','/exports/results.csv',$origin],$shared('alice','/exports/results.csv',$origin));
        self::assertCount(2,$native->calls);
    }

    public function testSharedPolicyFactoriesPreserveInstanceIdentity(): void {
        $config = new InMemoryConfig();
        $built = [IConfig::class => $config->mock($this),
            \OCP\IAppConfig::class => (new InMemoryAppConfig())->worker($this),
            \OCA\Mcp\OAuth\OAuthStore::class => new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore(),
            \OCA\Mcp\Db\LogsGroupsMapper::class => $this->createMock(\OCA\Mcp\Db\LogsGroupsMapper::class)];
        $tag = $this->createMock(\OCP\SystemTag\ISystemTag::class);
        $tag->method('getId')->willReturn('7');
        $tags = $this->createMock(\OCP\SystemTag\ISystemTagManager::class);
        $tags->method('getTagsByIds')->willReturn([$tag]);
        $built[\OCP\SystemTag\ISystemTagManager::class] = $tags;
        $listeners = [];
        $events = $this->createMock(\OCP\EventDispatcher\IEventDispatcher::class);
        $events->method('addListener')->willReturnCallback(static function ($event, $listener) use (&$listeners): void { $listeners[$event][] = $listener; });
        $built[\OCP\EventDispatcher\IEventDispatcher::class] = $events;
        $container = $this->sharedContainer($built);
        $guard = $container->get(\OCA\Mcp\Access\Visibility\VisibilityGuard::class);
        foreach ([
            \OCA\Mcp\Modules\Files\Contracts\FileResourceReader::class => 'visibilityGuard',
            \OCA\Mcp\Modules\Notes\Contracts\NoteResourceReader::class => 'visibilityGuard',
            \OCA\Mcp\Modules\Files\Checkout\CheckoutWriter::class => 'visibilityGuard',
            \OCA\Mcp\Modules\Files\Sharing\ShareAccess::class => 'visibilityGuard',
            \OCA\Mcp\Access\Logs\LogFileNames::class => 'visibility',
        ] as $owner => $property) {
            $service = $container->get($owner);
            self::assertSame(str_starts_with($owner, 'OCA\\Mcp\\Modules\\Files\\')
                ? $container->get(\OCA\Mcp\Access\ResourceScope\FilesAccessGuard::class) : $guard,
                (new \ReflectionProperty($service, $property))->getValue($service), $owner);
        }
        $guard->setHiddenTagIds(['7']);
        self::assertSame(['7'], $guard->getHiddenTagIds());
        $guard->setHiddenTagIds([]);
        self::assertSame([], $guard->getHiddenTagIds());
        $node = $this->createMock(\OCP\Files\File::class);
        self::assertTrue($guard->isVisible($node));
        $config->app['mcp'][\OCA\Mcp\Access\Visibility\VisibilityGuard::CONFIG_KEY] = '{bad';
        foreach ($listeners as $eventListeners) { foreach ($eventListeners as $listener) { $listener(); } }
        self::assertFalse($guard->isConfigurationValid());
        self::assertFalse($guard->isVisible($node));
        self::assertCount(7, $listeners);
    }

    public function testSharedProtocolFactoriesPreserveComposition(): void {
        $config = new InMemoryConfig();
        $nativeConfig = $config->mock($this);
        $policy = InMemoryConfig::policy($nativeConfig, new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore());
        $policy->setGlobalEnabled(true);
        $policy->setEligible('alice', true);
        $policy->setConnected('alice', true);
        $user = $this->createMock(\OCP\IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $session = $this->createMock(\OCP\IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $users = $this->createMock(\OCP\IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createMock(\OCP\App\IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(false);
        $admin = false;
        // Capture by reference so discovery/execution observe the same changing identity policy.
        $groups = $this->createMock(\OCP\IGroupManager::class);
        $groups->method('isAdmin')->willReturnCallback(static function () use (&$admin): bool { return $admin; });
        $groups->method('getBackends')->willReturn([new ArrayGroupBackend(static function () use (&$admin): array { return ['admin' => $admin ? ['alice'] : []]; })]);
        $mapper = $this->createMock(\OCA\Mcp\Db\LogsGroupsMapper::class);
        $mapper->method('state')->willReturn(['version' => 1, 'groups' => []]);
        $events = [];
        $dispatcher = $this->createMock(\OCP\EventDispatcher\IEventDispatcher::class);
        $dispatcher->method('dispatchTyped')->willReturnCallback(static function ($event) use (&$events): void { $events[] = $event->getParameters()['outcome']; });
        $logFactory = $this->createMock(\OCP\Log\ILogFactory::class);
        $logFactory->expects(self::never())->method('get');
        $built = [IConfig::class => $nativeConfig, \OCA\Mcp\Access\Grants\GrantPolicy::class => $policy,
            \OCA\Mcp\OAuth\OAuthStore::class => new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore(),
            \OCP\IAppConfig::class => (new InMemoryAppConfig())->worker($this),
            \OCP\IUserSession::class => $session, \OCP\IUserManager::class => $users, \OCP\App\IAppManager::class => $apps,
            \OCP\IGroupManager::class => $groups, \OCA\Mcp\Db\LogsGroupsMapper::class => $mapper,
            \OCP\EventDispatcher\IEventDispatcher::class => $dispatcher, \OCP\Log\ILogFactory::class => $logFactory];
        $remote = $this->createMock(\OCP\Security\Ip\IRemoteAddress::class);
        $remote->method('allowsAdminActions')->willReturn(true);
        $built[\OCP\Security\Ip\IRemoteAddress::class] = $remote;
        $container = $this->sharedContainer($built);
        $protocol = $container->get(\OCA\Mcp\Mcp\Protocol\McpProtocol::class);
        $registry = $container->get(\OCA\Mcp\Mcp\Tools\ToolRegistry::class);
        $availability = $container->get(\OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability::class);
        self::assertSame($policy, (new \ReflectionProperty($availability, 'policy'))->getValue($availability));
        $executor = $container->get(\OCA\Mcp\Mcp\Tools\Execution\ToolExecutor::class);
        self::assertSame($availability, (new \ReflectionProperty($executor, 'availability'))->getValue($executor));
        self::assertSame($availability, (new \ReflectionProperty($registry, 'availability'))->getValue($registry));
        $resources = $container->get(\OCA\Mcp\Mcp\Resources\ResourceRegistry::class);
        self::assertSame($registry->guide(), (new \ReflectionProperty($resources, 'guide'))->getValue($resources));
        $request = $this->createMock(\OCP\IRequest::class);
        $request->method('getHeader')->willReturnCallback(static fn ($name) => ['Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream'][$name] ?? '');
        $factory = $this->createMock(\OCP\L10N\IFactory::class);
        $factory->method('get')->willReturn(new \OCA\Mcp\Tests\Unit\L10n\JsonL10n('en'));
        $controller = $this->getMockBuilder(\OCA\Mcp\Controller\McpController::class)->onlyMethods(['readBody'])->setConstructorArgs([
            'mcp', $request, $session, $this->createMock(\OCP\IURLGenerator::class), $policy, $protocol,
            $container->get(\OCA\Mcp\OAuth\ResourceUrl::class), $container->get(\OCA\Mcp\OAuth\AccessTokenAuthenticator::class), new \OCA\Mcp\L10n\UserL10n($factory), InMemoryConfig::noCauses($this), $container->get(\OCA\Mcp\Access\Guests\GuestRestrictions::class),
        ])->getMock();
        $container->get(\OCA\Mcp\OAuth\ConnectionContext::class)->setSelection(['files_read', 'logs_list', 'notes_list']);
        $raw = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';
        $controller->method('readBody')->willReturnCallback(static function () use (&$raw): string { return $raw; });
        $response = $controller->post();
        self::assertSame(200, $response->getStatus());
        $names = array_column(json_decode($response->render(), true)['result']['tools'], 'name');
        self::assertContains('files_read', $names);
        self::assertNotContains('notes_list', $names);
        self::assertNotContains('logs_list', $names);
        $raw = '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"logs_list"}}';
        self::assertSame('Unknown tool', json_decode($controller->post()->render(), true)['error']['message']);
        $admin = true;
        $policy->setGrant('alice', 'logs', 'read', true);
        $raw = '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"logs_list","arguments":{"limit":"2"}}}';
        self::assertSame(-32602, json_decode($controller->post()->render(), true)['error']['code']);
        self::assertSame(['denied', 'invalid'], $events);
        self::assertArrayNotHasKey(\OCA\Mcp\Modules\Logs\Reading\LogReader::class, $built);
        $policy->setConnected('alice', false);
        self::assertSame(403, $controller->post()->getStatus());
    }

    /** @return array<string, callable> factories by service name, as register() declared them */
    private function registeredFactories(): array {
        $factories = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->method('registerService')->willReturnCallback(
            static function (string $name, callable $factory) use (&$factories): void {
                $factories[$name] = $factory;
            },
        );

        // App::__construct() needs a running server; register() does not, so the constructor is skipped.
        $application = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
        $application->register($context);

        return $factories;
    }

    private function container(): ContainerInterface {
        $services = [
            ITimeFactory::class => $this->createMock(ITimeFactory::class),
            IConfig::class => $this->createMock(IConfig::class),
            \OCP\ISession::class => $this->createMock(\OCP\ISession::class),
        ];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            static fn (string $id): object => $services[$id] ?? throw new \RuntimeException('unexpected service ' . $id),
        );

        return $container;
    }

    public function testUserRevocationListenersAreRegisteredWithOcpEvents(): void {
        $events = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->method('registerEventListener')->willReturnCallback(function ($event, $listener) use (&$events): void {
            $events[$event] = $listener;
        });
        (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);
        self::assertSame(\OCA\Mcp\OAuth\UserRevocationListener::class, $events[\OCP\User\Events\UserChangedEvent::class]);
        self::assertSame(\OCA\Mcp\Listener\ConnectionToolsCreationListener::class, $events[\OCP\User\Events\BeforeUserCreatedEvent::class]);
        foreach ([\OCP\User\Events\BeforeUserDeletedEvent::class, \OCP\User\Events\UserDeletedEvent::class,
            \OCP\Group\Events\BeforeUserRemovedEvent::class, \OCP\Group\Events\UserRemovedEvent::class] as $event) {
            self::assertSame(\OCA\Mcp\Listener\UserCauseListener::class, $events[$event]);
        }
        foreach ([\OCP\Group\Events\BeforeGroupCreatedEvent::class, \OCP\Group\Events\GroupCreatedEvent::class,
            \OCP\Group\Events\BeforeGroupDeletedEvent::class, \OCP\Group\Events\GroupDeletedEvent::class] as $event) {
            self::assertSame(\OCA\Mcp\Listener\GroupLifecycleListener::class, $events[$event]);
        }
    }

	public function testDeckFactoriesBuildEveryToolLazilyWithRequiredContext(): void {
        $factories = $this->registeredFactories();
        $built = [];
        $container = $this->createMock(ContainerInterface::class);
        $get = function (string $id) use (&$get, &$built, $factories, &$container): object {
            if (isset($built[$id])) { return $built[$id]; }
            self::assertFalse(str_starts_with($id, 'OCA\\Deck\\'), 'Native Deck was resolved before execution: ' . $id);
            if (isset($factories[$id])) { return $built[$id] = $factories[$id]($container); }
            if (!str_starts_with($id, 'OCA\\Mcp\\') || interface_exists($id)) { return $built[$id] = $this->createMock($id); }
            $r = new \ReflectionClass($id);
            $args = [];
            foreach ($r->getConstructor()?->getParameters() ?? [] as $p) {
                $t = $p->getType();
                $args[] = $t instanceof \ReflectionNamedType && !$t->isBuiltin() ? $get($t->getName()) : $p->getDefaultValue();
            }
            return $built[$id] = $r->newInstanceArgs($args);
        };
        $container->method('get')->willReturnCallback($get);
        $module = $get(\OCA\Mcp\Modules\Deck\DeckModule::class);
        self::assertCount(21, $module->definitions());
        foreach (\OCA\Mcp\Modules\Deck\DeckToolCatalog::classes() as $tool) {
            self::assertInstanceOf($tool, $get($tool));
        }
        foreach ([\OCA\Mcp\Modules\Deck\Cards\CardWriter::class, \OCA\Mcp\Modules\Deck\Followup\FollowupQuery::class,
            \OCA\Mcp\Modules\Deck\Cards\EditCardPlan::class, \OCA\Mcp\Modules\Deck\Execution\PreviewBoundary::class,
            \OCA\Mcp\Modules\Deck\Presentation\DeckFormatterFactory::class] as $class) {
            self::assertInstanceOf(\OCA\Mcp\Platform\Time\UserTimezone::class, (new \ReflectionProperty($class, 'zones'))->getValue($get($class)));
        }
        $caller = $get(\OCA\Mcp\Modules\Deck\Access\DeckCaller::class);
        self::assertSame($get(\OCP\ISession::class), (new \ReflectionProperty($caller, 'session'))->getValue($caller));
    }

	public function testTalkFactoriesBuildEveryToolLazilyWithMandatoryVisibility(): void {
        $factories = $this->registeredFactories();
        $built = [];
        $container = $this->createMock(ContainerInterface::class);
        $get = function (string $id) use (&$get, &$built, $factories, &$container): object {
            if (isset($built[$id])) { return $built[$id]; }
            self::assertFalse(str_starts_with($id, 'OCA\\Talk\\'), 'Native Talk was resolved before execution: ' . $id);
            if (isset($factories[$id])) { return $built[$id] = $factories[$id]($container); }
            if (!str_starts_with($id, 'OCA\\Mcp\\') || interface_exists($id)) { return $built[$id] = $this->createMock($id); }
            $r = new \ReflectionClass($id);
            $args = [];
            foreach ($r->getConstructor()?->getParameters() ?? [] as $p) {
                $t = $p->getType();
                $args[] = $t instanceof \ReflectionNamedType && !$t->isBuiltin() ? $get($t->getName()) : $p->getDefaultValue();
            }
            return $built[$id] = $r->newInstanceArgs($args);
        };
        $container->method('get')->willReturnCallback($get);
        $module = $get(\OCA\Mcp\Modules\Talk\TalkModule::class);
        self::assertCount(11, $module->definitions());
        foreach (\OCA\Mcp\Modules\Talk\TalkToolCatalog::classes() as $tool) {
            self::assertInstanceOf($tool, $get($tool));
        }
        self::assertInstanceOf(\OCA\Mcp\Modules\Calendar\References\CalendarEventReferenceReader::class, $get(\OCA\Mcp\Modules\Calendar\Contracts\EventReferenceReader::class));
        foreach ([\OCA\Mcp\Modules\Talk\Attachments\UserFileResolver::class, \OCA\Mcp\Modules\Talk\Attachments\AttachmentAccess::class] as $class) {
            self::assertSame($get(\OCA\Mcp\Access\Visibility\VisibilityGuard::class), (new \ReflectionProperty($class, 'visibilityGuard'))->getValue($get($class)));
        }
        self::assertSame($get(\OCP\IUserManager::class), (new \ReflectionProperty(\OCA\Mcp\Modules\Talk\Integration\TalkAvailability::class, 'userManager'))->getValue($get(\OCA\Mcp\Modules\Talk\Integration\TalkAvailability::class)));
    }

    public function testAllDavToolsAndConsumersAutowireWithoutResolvingNativeDav(): void {
        $factories = $this->registeredFactories();
        $built = [];
        $container = $this->createMock(ContainerInterface::class);
        $get = function (string $id) use (&$get, &$built, $factories, &$container): object {
            if (isset($built[$id])) { return $built[$id]; }
            self::assertFalse(str_starts_with($id, 'OCA\DAV\\'), 'Native DAV resolved before execution: '.$id);
            if (isset($factories[$id])) { return $built[$id] = $factories[$id]($container); }
            if (!str_starts_with($id, 'OCA\Mcp\\') || interface_exists($id)) { return $built[$id] = $this->createMock($id); }
            $r = new \ReflectionClass($id);
            $args = [];
            foreach ($r->getConstructor()?->getParameters() ?? [] as $p) {
                $t = $p->getType();
                $args[] = $t instanceof \ReflectionNamedType && !$t->isBuiltin() ? $get($t->getName()) : $p->getDefaultValue();
            }
            return $built[$id] = $r->newInstanceArgs($args);
        };
        $container->method('get')->willReturnCallback($get);
        $count = 0;
        foreach (['Calendar'=>25, 'Contacts'=>18, 'Tasks'=>7] as $feature=>$expected) {
            $module = $get('OCA\Mcp\Modules\\'.$feature.'\\'.$feature.'Module');
            self::assertCount($expected, $module->definitions());
            $catalog = 'OCA\Mcp\Modules\\'.$feature.'\\'.$feature.'ToolCatalog';
            foreach ($catalog::classes() as $tool) { self::assertInstanceOf($tool, $get($tool)); $count++; }
        }
        self::assertSame(55, $count);
        self::assertInstanceOf(\OCA\Mcp\Modules\Calendar\References\CalendarEventReferenceReader::class, $get(\OCA\Mcp\Modules\Calendar\Contracts\EventReferenceReader::class));
        self::assertInstanceOf(\OCA\Mcp\Modules\Calendar\Selftest\CalendarSelftestRunner::class, $get(\OCA\Mcp\Modules\Calendar\Selftest\CalendarSelftestRunner::class));
        self::assertInstanceOf(\OCA\Mcp\Command\CalendarSelftest::class, $get(\OCA\Mcp\Command\CalendarSelftest::class));
        self::assertSame($get(\OCA\Mcp\Platform\Dav\CalDav\CalendarAdministration::class), $get(\OCA\Mcp\Platform\Dav\CalDav\CalendarAclProbe::class));
    }

    public function testCalendarDavIsBoundToTheDispatcherAndReaderStaysLazy(): void {
        $factories = $this->registeredFactories();
        $dispatcher = new \OCA\Mcp\Platform\Dav\CalDav\EmbeddedCalDavDispatcher(
            static fn () => throw new \RuntimeException('must stay lazy'),
            new \OCA\Mcp\Platform\Dav\Transport\Session($this->createMock(\OCP\IUserSession::class)),
            $this->createMock(IConfig::class), new \Psr\Log\NullLogger());
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->once())->method('get')->with(\OCA\Mcp\Platform\Dav\CalDav\EmbeddedCalDavDispatcher::class)->willReturn($dispatcher);
        self::assertSame($dispatcher, $factories[\OCA\Mcp\Platform\Dav\CalDav\CalDavWriter::class]($container));
        self::assertInstanceOf(\OCA\Mcp\Modules\Calendar\Integration\DavCalendarSelftestReader::class, $factories[\OCA\Mcp\Modules\Calendar\Selftest\CalendarSelftestReader::class]($container));
    }

    /**
     * The dispatcher builds its server through EmbeddedCalDavServerFactory, which knows the Nextcloud 31 class too.
     * Without the DAV app (as in this suite) the factory answers with the generic calendar failure; a direct
     * `new EmbeddedCalDavServer()` would die with "class not found" on Nextcloud 31 instead.
     */
    public function testTheDispatcherBuildsItsServerThroughTheVersionAwareFactory(): void {
        $factories = $this->registeredFactories();
        $services = [
            \OCP\IUserSession::class => $this->createMock(\OCP\IUserSession::class),
            IConfig::class => $this->createMock(IConfig::class),
            \Psr\Log\LoggerInterface::class => new \Psr\Log\NullLogger(),
        ];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            static fn (string $id): object => $services[$id] ?? throw new \RuntimeException('unexpected service ' . $id),
        );

        $dispatcher = $factories[\OCA\Mcp\Platform\Dav\CalDav\EmbeddedCalDavDispatcher::class]($container);
        $serverFactory = (new \ReflectionProperty(\OCA\Mcp\Platform\Dav\CalDav\EmbeddedCalDavDispatcher::class, 'serverFactory'))->getValue($dispatcher);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(\OCA\Mcp\Modules\Calendar\Events\EventMessages::DAV_FAILURE);
        $serverFactory();
    }

    public function testTheCalendarStoreFactoryBuildsTheDavStore(): void {
        $factories = $this->registeredFactories();

        $this->assertInstanceOf(DavCalendarStore::class, $factories[CalendarStore::class]($this->container()));
    }

    /**
     * What the container serves for an id the app did not register: a double, the final tool modules through
     * the ToolModule contract, and any other final class (which PHPUnit cannot double) autowired from its
     * constructor types, as Nextcloud's own container does.
     *
     * @param \Closure(string):object $get resolver for the constructor dependencies
     */
    private function unregistered(string $id, \Closure $get): object {
        $class = new \ReflectionClass($id);
        if (!$class->isFinal()) {
            return $this->createMock($id);
        }
        if ($class->implementsInterface(\OCA\Mcp\Mcp\Tools\ToolModule::class)) {
            return $this->createMock(\OCA\Mcp\Mcp\Tools\ToolModule::class);
        }
        $arguments = [];
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
            } elseif ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $get($type->getName());
            } else {
                $this->fail('cannot autowire ' . $id . '::$' . $parameter->getName());
            }
        }

        return $class->newInstanceArgs($arguments);
    }

    /**
     * The sharing services are autowired, not registered: the server builds them from their constructor types,
     * as unregistered() does here, and hands the lister to FilesModule through its typed parameter. A
     * constructor that asks for something the container cannot serve fails here and not on the first share.
     */
    public function testTheSharingServicesAutowireAndReachTheFilesModule(): void {
        $built = [];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            function (string $id) use (&$built, &$container): object {
                return $built[$id] ??= $this->unregistered($id, static fn (string $dependency): object => $container->get($dependency));
            },
        );

        $lister = $container->get(\OCA\Mcp\Modules\Files\Sharing\ShareLister::class);
        $this->assertInstanceOf(\OCA\Mcp\Modules\Files\Sharing\ShareLister::class, $lister);
        foreach ([\OCA\Mcp\Modules\Files\Sharing\ShareAccess::class, \OCA\Mcp\Modules\Files\Sharing\ShareFormatter::class,
            \OCA\Mcp\Modules\Files\Sharing\ShareRecipientResolver::class, \OCA\Mcp\Modules\Files\Sharing\ShareWriter::class, \OCA\Mcp\Modules\Files\Sharing\ShareRemover::class,
            \OCA\Mcp\Modules\Files\Sharing\LinkPassword::class, \OCA\Mcp\Mcp\Confirmation\PlanState::class] as $service) {
            $this->assertInstanceOf($service, $container->get($service));
        }
        // Invariant 1: a hidden node is never listed nor shared, so the guard cannot be left out by the container.
        $guard = (new \ReflectionProperty(\OCA\Mcp\Modules\Files\Sharing\ShareAccess::class, 'visibilityGuard'))
            ->getValue($container->get(\OCA\Mcp\Modules\Files\Sharing\ShareAccess::class));
        $this->assertInstanceOf(\OCA\Mcp\Access\Visibility\VisibilityGuard::class, $guard);
        $this->assertFalse((new \ReflectionMethod(\OCA\Mcp\Modules\Files\Sharing\ShareAccess::class, '__construct'))
            ->getParameters()[2]->allowsNull(), 'o guard de visibilidade é obrigatório');

        foreach ([
            \OCA\Mcp\Modules\Files\Tools\ListShares::class => \OCA\Mcp\Modules\Files\Sharing\ShareLister::class,
            \OCA\Mcp\Modules\Files\Tools\ShareFile::class => \OCA\Mcp\Modules\Files\Sharing\ShareWriter::class,
            \OCA\Mcp\Modules\Files\Tools\UnshareFile::class => \OCA\Mcp\Modules\Files\Sharing\ShareRemover::class,
        ] as $handler => $service) {
            $parameter = (new \ReflectionMethod($handler, '__construct'))->getParameters()[1];
            self::assertSame($service, (string)$parameter->getType());
            self::assertFalse($parameter->allowsNull());
        }
    }

    /**
     * FileCreation (files_upload, files_create and the create link of the checkout route) is autowired like the sharing
     * services: the server builds it from its constructor types and hands it to FilesModule and CheckoutController
     * through their typed parameters. The visibility guard and the file name validator of the core are mandatory, so a
     * hidden folder or a name Nextcloud refuses can never be skipped because the container left one out.
     */
    public function testFileCreationAutowiresWithItsGuardsAndReachesTheModuleAndTheController(): void {
        $built = [];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            function (string $id) use (&$built, &$container): object {
                return $built[$id] ??= $this->unregistered($id, static fn (string $dependency): object => $container->get($dependency));
            },
        );

        $creation = $container->get(\OCA\Mcp\Modules\Files\Creation\FileCreation::class);
        $this->assertInstanceOf(\OCA\Mcp\Modules\Files\Creation\FileCreation::class, $creation);
        $this->assertInstanceOf(\OCA\Mcp\Access\Visibility\VisibilityGuard::class,
            (new \ReflectionProperty(\OCA\Mcp\Modules\Files\Creation\FileCreation::class, 'visibilityGuard'))->getValue($creation));
        $this->assertInstanceOf(\OCP\Files\IFilenameValidator::class,
            (new \ReflectionProperty(\OCA\Mcp\Modules\Files\Creation\FileCreation::class, 'filenames'))->getValue($creation));
        foreach ((new \ReflectionMethod(\OCA\Mcp\Modules\Files\Creation\FileCreation::class, '__construct'))->getParameters() as $parameter) {
            $this->assertFalse($parameter->allowsNull(), 'FileCreation::$' . $parameter->getName() . ' é obrigatório');
        }

        foreach ([\OCA\Mcp\Modules\Files\Checkout\CheckoutWriter::class] as $class) {
            $parameters = array_column(array_map(
                static fn (\ReflectionParameter $p): array => ['name' => $p->getName(), 'type' => (string)$p->getType()],
                (new \ReflectionMethod($class, '__construct'))->getParameters(),
            ), 'type', 'name');
            $this->assertSame('?' . \OCA\Mcp\Modules\Files\Creation\FileCreation::class, $parameters['creation'], $class);
        }
    }

    /**
     * Boots every factory register() declares, the way the server does on the first get(): a service the app
     * registered is built by its own factory, anything else is a double. A constructor that drifts from its
     * factory, or a factory that builds a collaborator without what it needs, fails here instead of with an
     * HTTP 500 on every request in production.
     */
    public function testFilesRegistrationKeepsDiscoveryLazy(): void {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $module = $this->registeredFactories()[\OCA\Mcp\Modules\Files\FilesModule::class]($container);
        self::assertContains('files_upload_reference', array_column($module->definitions(), 'name'));
    }

    public function testEveryRegisteredFactoryBuildsItsService(): void {
        $factories = $this->registeredFactories();
        $built = [];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            function (string $id) use (&$built, &$container, $factories): object {
                if (isset($built[$id])) {
                    return $built[$id];
                }
                $service = isset($factories[$id])
                    ? $factories[$id]($container)
                    : $this->unregistered($id, static fn (string $dependency): object => $container->get($dependency));

                return $built[$id] = $service;
            },
        );

        $this->assertArrayHasKey(\OCA\Mcp\Mcp\Resources\ResourceRegistry::class, $factories);
        foreach ($factories as $id => $factory) {
            $service = $container->get($id);
            $this->assertIsObject($service, 'factory of ' . $id . ' returned no object');
        }

        $files = $container->get(\OCA\Mcp\Modules\Files\FilesModule::class);
        $toolFactories = (new \ReflectionProperty($files, 'factories'))->getValue($files);
        foreach (\OCA\Mcp\Modules\Files\FilesToolCatalog::classes() as $toolClass) {
            $name = $toolClass::definition()->name;
            self::assertInstanceOf($toolClass, $toolFactories[$name](), $name);
        }

        // mcp://guide must render the guide the mcp_guide tool returns, so both come from one ToolGuide.
        $tools = $container->get(\OCA\Mcp\Mcp\Tools\ToolRegistry::class);
        $guide = (new \ReflectionProperty(\OCA\Mcp\Mcp\Resources\ResourceRegistry::class, 'guide'))
            ->getValue($container->get(\OCA\Mcp\Mcp\Resources\ResourceRegistry::class));
        $this->assertSame($tools->guide(), $guide);
    }
    public function testNotesFactoriesAndResourceContractKeepGuardsAndDoNotTouchStorage(): void {
        $factories=$this->registeredFactories();
        $built=[];
        $container=$this->createMock(ContainerInterface::class);
        $get=function(string $id) use (&$get,&$built,&$container,$factories): object {
            if (isset($built[$id])) { return $built[$id]; }
            self::assertFalse(str_starts_with($id,'OCA\Notes\\') || str_starts_with($id,'OCA\FilesLock\\'),'Optional app resolved: '.$id);
            if (isset($factories[$id])) { return $built[$id]=$factories[$id]($container); }
            if (!str_starts_with($id,'OCA\Mcp\\') || interface_exists($id)) {
                $mock=$this->createMock($id);
                if ($id===\OCP\Files\IRootFolder::class) { $mock->method('getUserFolder')->willThrowException(new \LogicException('Storage touched during construction')); }
                if ($id===\OCP\Files\Lock\ILockManager::class) { $mock->method('getLocks')->willThrowException(new \LogicException('Locks touched during construction')); }
                return $built[$id]=$mock;
            }
            $r=new \ReflectionClass($id);$args=[];
            foreach ($r->getConstructor()?->getParameters() ?? [] as $p) {
                $t=$p->getType();$args[]=$t instanceof \ReflectionNamedType && !$t->isBuiltin() ? $get($t->getName()) : $p->getDefaultValue();
            }
            return $built[$id]=$r->newInstanceArgs($args);
        };
        $container->method('get')->willReturnCallback($get);
        $module=$get(\OCA\Mcp\Modules\Notes\NotesModule::class);
        self::assertCount(7,$module->definitions());
        self::assertCount(8,$module->guideNotes());
        self::assertNull($module->renderPlan('notes_edit',[]));
        self::assertCount(1,$built,'Metadata must resolve only the module');
        foreach (\OCA\Mcp\Modules\Notes\NotesToolCatalog::classes() as $tool) { self::assertInstanceOf($tool,$get($tool)); }
        foreach ([\OCA\Mcp\Modules\Notes\Storage\NotesFolders::class,\OCA\Mcp\Modules\Notes\Storage\NoteLookup::class,\OCA\Mcp\Modules\Notes\Storage\NoteMetadata::class,\OCA\Mcp\Modules\Notes\Execution\NoteWriteAccess::class] as $class) {
            self::assertSame($get(\OCA\Mcp\Access\Visibility\VisibilityGuard::class),(new \ReflectionProperty($class,'visibilityGuard'))->getValue($get($class)));
        }
        $reader=$get(\OCA\Mcp\Modules\Notes\Contracts\NoteResourceReader::class);
        self::assertInstanceOf(\OCA\Mcp\Modules\Notes\Resources\NextcloudNoteResourceReader::class,$reader);
        self::assertSame($get(\OCA\Mcp\Access\Visibility\VisibilityGuard::class),(new \ReflectionProperty($reader,'visibilityGuard'))->getValue($reader));
        $lookup=(new \ReflectionProperty($reader,'lookup'))->getValue($reader);
        self::assertNull((new \ReflectionProperty($lookup,'visibilityGuard'))->getValue($lookup),'Resource asserts visibility after selecting the original candidate');
    }


    public function testPeopleFactoriesKeepDiscoveryLazyAndExecuteBehindTheGrant(): void {
        $factories = $this->registeredFactories();
        $resolved = [];
        $built = [];
        $search = $this->createMock(\OCP\Collaboration\Collaborators\ISearch::class);
        $search->expects(self::once())->method('search')->with('éé', [0], false, 10, 0)
            ->willReturn([['users' => [['value' => ['shareWith' => 'native-user']]]], false]);
        $container = $this->createMock(ContainerInterface::class);
        $get = function (string $id) use (&$get, &$built, &$resolved, $factories, $container, $search): object {
            if (isset($built[$id])) { return $built[$id]; }
            $resolved[] = $id;
            if (isset($factories[$id])) { return $built[$id] = $factories[$id]($container); }
            return $built[$id] = match ($id) {
                \OCP\Collaboration\Collaborators\ISearch::class => $search,
                \Psr\Log\LoggerInterface::class => $this->createMock(\Psr\Log\LoggerInterface::class),
                \OCA\Mcp\Modules\People\Search\PeopleSearch::class => new \OCA\Mcp\Modules\People\Search\PeopleSearch(
                    $get(\OCP\Collaboration\Collaborators\ISearch::class), $get(\Psr\Log\LoggerInterface::class),
                ),
                default => throw new \LogicException('Unexpected People dependency: '.$id),
            };
        };
        $container->method('get')->willReturnCallback($get);
        $module = $get(\OCA\Mcp\Modules\People\PeopleModule::class);
        self::assertSame(['users_search', 'users_resolve', 'users_list_teams', 'users_list_team_members', 'users_filter_team_members', 'users_add_team_member', 'users_remove_team_member'], array_column($module->definitions(), 'name'));
        self::assertNotEmpty($module->guideNotes());
        $policy = InMemoryConfig::policy((new InMemoryConfig())->mock($this), new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore());
        $apps = $this->createMock(\OCP\App\IAppManager::class);
        $apps->expects(self::never())->method('isEnabledForUser');
        $availability = new \OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability($policy, $apps, $this->createMock(\OCP\IUserManager::class));
        $registry = new \OCA\Mcp\Mcp\Tools\ToolRegistry([$module], $availability, new \OCA\Mcp\Mcp\Tools\Execution\ToolExecutor($availability, $this->createMock(\Psr\Log\LoggerInterface::class)));
        self::assertSame(['users_search'], array_column($registry->definitions('alice'), 'name'));
        self::assertStringContainsString('users_search', $registry->guide()->result($registry->definitions('alice'), ['module' => 'people'])['content'][0]['text']);
        $policy->setGrant('alice', 'people', 'read', false);
        self::assertSame([], $registry->definitions('alice'));
        try { $registry->call('users_search', ['query' => 'éé'], 'alice'); self::fail('Grant denial must reject the call'); }
        catch (\OCA\Mcp\Mcp\Tools\Validation\UnknownToolException) { self::addToAssertionCount(1); }
        self::assertSame([\OCA\Mcp\Modules\People\PeopleModule::class], $resolved, 'Discovery and denial must not construct search dependencies');
        $policy->setGrant('alice', 'people', 'read', true);
        $result = $registry->call('users_search', ['query' => ' éé '], 'alice');
        self::assertSame([['type' => 'user', 'uid' => 'native-user', 'displayName' => 'native-user']], json_decode($result['content'][0]['text'], true));
    }

    public function testLogsFactoriesKeepRestrictedHooksIndependentAndWithholdUnauditedData(): void {
        $factories = $this->registeredFactories();
        $config = new InMemoryConfig();
        $nativeConfig = $config->mock($this);
        $policy = InMemoryConfig::policy($nativeConfig, new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore());
        $allowed = true;
        $groups = $this->createMock(\OCP\IGroupManager::class);
        $groups->method('isAdmin')->willReturnCallback(static function () use (&$allowed): bool { return $allowed; });
        $db = new SqliteDatabase($this, [new \OCA\Mcp\Migration\Version001002Date20261008000000()]);
        $mapper = new \OCA\Mcp\Db\LogsGroupsMapper($db->connection(), (new InMemoryAppConfig())->worker($this));
        $groups->method('getBackends')->willReturn([new \OCA\Mcp\Tests\Unit\ArrayGroupBackend(static function () use (&$allowed): array { return ['admin' => $allowed ? ['root'] : []]; })]);
        $access = \OCA\Mcp\Tests\Unit\InMemoryConfig::logsAccess($this, $nativeConfig, $groups, $mapper, new InMemoryLocks());
        $guard = new \OCA\Mcp\Access\Visibility\VisibilityGuard(\OCA\Mcp\Tests\Support\Access\BackupPolicy\BackupDocumentFixture::location($this), $nativeConfig, $this->createMock(\OCP\SystemTag\ISystemTagObjectMapper::class));
        $privacy = new \OCA\Mcp\Access\Logs\LogFileNames((new InMemoryAppConfig())->worker($this), $guard);
        $log = new \OCA\Mcp\Tests\Support\Logs\FakeFileLog(\OCA\Mcp\Tests\Support\Logs\FakeFileLog::lines(1, static fn (): array => ['message' => 'synthetic-private']));
        $nativeFactory = $this->createMock(\OCP\Log\ILogFactory::class);
        $nativeFactory->method('get')->with('file')->willReturn($log);
        $events = [];
        $auditDown = false;
        $dispatcher = $this->createMock(\OCP\EventDispatcher\IEventDispatcher::class);
        $dispatcher->method('dispatchTyped')->willReturnCallback(static function ($event) use (&$events, &$auditDown): void {
            if ($auditDown) { throw new \RuntimeException('synthetic audit outage'); }
            $events[] = $event;
        });
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $services = [IConfig::class => $nativeConfig, \OCA\Mcp\Access\Logs\LogsAccess::class => $access,
            \OCA\Mcp\Access\Logs\LogFileNames::class => $privacy, \OCP\Log\ILogFactory::class => $nativeFactory,
            \OCP\EventDispatcher\IEventDispatcher::class => $dispatcher, \Psr\Log\LoggerInterface::class => $logger];
        $built = $resolved = [];
        $container = $this->createMock(ContainerInterface::class);
        $get = function (string $id) use (&$get, &$built, &$resolved, $services, $factories, $container): object {
            if (isset($built[$id])) { return $built[$id]; }
            $resolved[] = $id;
            if (isset($services[$id])) { return $built[$id] = $services[$id]; }
            if (isset($factories[$id])) { return $built[$id] = $factories[$id]($container); }
            self::assertStringStartsWith('OCA\\Mcp\\Modules\\Logs\\', $id, 'Unexpected dependency in Logs composition');
            $reflection = new \ReflectionClass($id);
            $arguments = [];
            foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();
                if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                    throw new \LogicException('Expected an explicitly typed service dependency');
                }
                $arguments[] = $get($type->getName());
            }
            return $built[$id] = $reflection->newInstanceArgs($arguments);
        };
        $container->method('get')->willReturnCallback($get);
        $module = $get(\OCA\Mcp\Modules\Logs\LogsModule::class);
        self::assertCount(2, $module->definitions());
        self::assertCount(6, $module->guideNotes());
        self::assertSame([\OCA\Mcp\Modules\Logs\LogsModule::class], $resolved);
        $apps = $this->createMock(\OCP\App\IAppManager::class);
        $apps->expects(self::never())->method('isEnabledForUser');
        $availability = new \OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability($policy, $apps, $this->createMock(\OCP\IUserManager::class));
        $registry = new \OCA\Mcp\Mcp\Tools\ToolRegistry([$module], $availability, new \OCA\Mcp\Mcp\Tools\Execution\ToolExecutor($availability, $logger));
        self::assertSame([], $registry->definitions('root'), 'The default read grant stays denied even to admins');
        self::assertSame([\OCA\Mcp\Modules\Logs\LogsModule::class, \OCA\Mcp\Access\Logs\LogsAccess::class], $resolved);
        self::assertSame([], $events);
        $reject = function (array $args) use ($registry): void {
            try { $registry->call('logs_list', $args, 'root'); self::fail('Expected registry refusal'); }
            catch (\InvalidArgumentException) { $this->addToAssertionCount(1); }
        };
        $reject([]);
        $policy->setGrant('root', 'logs', 'read', true);
        $allowed = false;
        $reject([]);
        $allowed = true;
        self::assertSame(['logs_list', 'logs_analyze'], array_column($registry->definitions('root'), 'name'));
        $reject(['limit' => '2']);
        self::assertSame(['denied', 'denied', 'invalid'], array_map(static fn ($event) => $event->getParameters()['outcome'], $events));
        self::assertSame([], $log->calls);
        self::assertNotContains(\OCA\Mcp\Modules\Logs\Reading\LogQuery::class, $resolved);
        self::assertNotContains(\OCA\Mcp\Modules\Logs\Tools\ListLogs::class, $resolved);
        self::assertNotContains(\OCP\Log\ILogFactory::class, $resolved);
        self::assertSame('synthetic-private', $registry->call('logs_list', [], 'root')['structuredContent']['entries'][0]['message']);
        self::assertSame(1, $registry->call('logs_analyze', [], 'root')['structuredContent']['summary']['matched']);
        self::assertSame([[50, 0], [5000, 0]], $log->calls);
        $guard->setHiddenTagIds(['7']);
        self::assertSame('[hidden]', $registry->call('logs_list', [], 'root')['structuredContent']['entries'][0]['message']);
        $privacy->setEnabled(false);
        self::assertSame('synthetic-private', $registry->call('logs_list', [], 'root')['structuredContent']['entries'][0]['message']);
        $auditDown = true;
        $result = $registry->call('logs_list', [], 'root');
        self::assertTrue($result['isError']);
        self::assertArrayNotHasKey('structuredContent', $result);
        self::assertStringNotContainsString('synthetic-private', $result['content'][0]['text']);
        $auditDown = false;
        $config->system['log_type'] = 'syslog';
        $reads = count($log->calls);
        self::assertSame([], $registry->definitions('root'));
        $reject([]);
        self::assertCount($reads, $log->calls);
        self::assertSame('denied', $events[array_key_last($events)]->getParameters()['outcome']);
    }

}
