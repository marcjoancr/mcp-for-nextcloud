<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\CustomerCheck;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckToolCatalog;
use OCA\Mcp\Modules\Check\CustomerCheck\Execution\CustomerCheckWriteCoordinator;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;
use OCA\Mcp\Modules\Check\CustomerCheck\Reading\CustomerCheckReader;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckWrites;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckWriteTargets;
use OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckModule;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class CustomerCheckModuleTest extends TestCase {

    use \OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;

    public function testTheModuleRendersEveryWritePlan(): void {
        [$module] = $this->fixture();
        $workspace = ['workspaceId' => 7];
        $company = $workspace + ['companyId' => 10];
        $actions = [
            'create_company' => $workspace + ['name' => 'Example', 'country' => 'ES'],
            'update_company' => $company + ['website' => 'https://example.test/'],
            'create_contact' => $company + ['name' => 'A contact'],
            'update_contact' => $company + ['contactId' => 11, 'role' => 'Buyer'],
            'create_deal' => $company + ['title' => 'A deal'],
            'change_deal_stage' => $company + ['dealId' => 12, 'stage' => 'won'],
            'create_activity' => $company + ['type' => 'call', 'title' => 'Call', 'dueDate' => '2026-12-03'],
            'complete_activity' => $company + ['activityId' => 13],
            'link_projectcheck_customer' => $company + ['existingPcCustomerId' => 31],
        ];
        $plans = [];
        foreach ($actions as $action => $args) {
            $tool = 'customercheck_' . $action;
            $plans[$tool] = $module->preview($tool, $args, 'alice');
        }
        $target = ['workspace' => ['id' => 7, 'name' => 'CRM'], 'company' => ['id' => 10, 'name' => 'Example']];
        $plans += [
            'customercheck_unlink_projectcheck_customer' => $target + [
                'before' => ['expectedPcCustomerId' => 31], 'after' => ['pcCustomerId' => null, 'expectedPcCustomerId' => 31],
            ],
            'customercheck_create_agreement' => $target + ['after' => ['productCode' => 'custom', 'label' => 'Support', 'limits' => ['hoursQuota' => 4]]],
            'customercheck_update_agreement' => $target + ['before' => ['label' => 'Support'], 'after' => ['label' => 'Support 2027']],
            'customercheck_set_company_archived' => $target + ['before' => ['archived' => false], 'after' => ['archived' => true]],
            'customercheck_append_commercial_terms' => $target + [
                'before' => ['priceStatus' => 'pending'],
                'after' => ['priceStatus' => 'agreed', 'amountCents' => 35000, 'currencyCode' => 'EUR', 'billingCadence' => 'monthly'],
            ],
        ];
        $this->assertEveryWriteToolHasAReadablePlan($module, $plans);
    }

    public function testTheModulePublishesWritesWithConfirmationAndDefaultsToNoAccess(): void {
        self::assertTrue(class_exists(CustomerCheckModule::class), 'The CRM integration must provide a module.');
        [$module] = $this->fixture();
        $published = [];
        foreach ($module->definitions() as $definition) {
            $published[$definition['name']] = ToolPublication::present($definition);
        }
        self::assertCount(26, $published);
        self::assertTrue($published['customercheck_read_customer_pending_work']['annotations']['readOnlyHint']);
        self::assertArrayNotHasKey('confirm', $published['customercheck_read_customer_pending_work']['inputSchema']['properties']);
        self::assertTrue($published['customercheck_read_commercial_dossier']['annotations']['readOnlyHint']);
        self::assertTrue($published['customercheck_search_companies']['annotations']['readOnlyHint']);
        self::assertFalse($published['customercheck_create_company']['annotations']['readOnlyHint']);
        self::assertArrayHasKey('confirm', $published['customercheck_create_company']['inputSchema']['properties']);
        self::assertContains('dueDate', $published['customercheck_create_activity']['inputSchema']['required']);
        self::assertFalse(GrantPolicy::defaultGranted('customercheck', 'read'));
    }

    public function testLinkingAnExistingProjectCheckCustomerIsExplicitAndReplayRechecksBothScopes(): void {
        [$module, $crm] = $this->fixture();
        $definitions = CustomerCheckToolCatalog::definitions();
        self::assertArrayHasKey('customercheck_link_projectcheck_customer', $definitions);
        $definition = $definitions['customercheck_link_projectcheck_customer'];
        self::assertSame('customercheck', $definition['module']);
        self::assertSame('projectcheck', $definition['app']);
        self::assertSame('edit', $definition['operation']);
        self::assertSame(['projectcheck' => ['link_customer']], $definition['grantAllOf']);
        self::assertSame(['workspaceId', 'companyId', 'existingPcCustomerId'], array_slice($definition['inputSchema']['required'], 0, 3));

        $arguments = ['workspaceId' => 7, 'companyId' => 10, 'existingPcCustomerId' => 31];
        $plan = $module->preview('customercheck_link_projectcheck_customer', $arguments, 'alice');
        self::assertSame(31, $plan['after']['existingPcCustomerId']);
        self::assertSame(0, $crm->links);
        self::assertNotNull($module->renderPlan('customercheck_link_projectcheck_customer', $plan));

        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call('customercheck_link_projectcheck_customer', $confirmed, 'alice')['structuredContent'];
        self::assertSame(31, $result['projectcheckCustomerId']);
        self::assertSame(31, $result['operation']['resource_refs']['projectcheck_customer_id']);
        self::assertSame(1, $crm->links);
        $replay = $module->call('customercheck_link_projectcheck_customer', $confirmed, 'alice')['structuredContent'];
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame(31, $replay['operation']['resource_refs']['projectcheck_customer_id']);
        self::assertSame(1, $crm->links, 'A replay must not repeat the CustomerCheck mutation.');
        self::assertSame(4, $crm->projectChecks, 'Preview, locked revalidation, pre-commit revalidation, and replay must check the ProjectCheck actor scope.');
    }

    public function testTheLinkToolDeniesInaccessibleTargetsAndChangedLinks(): void {
        [$module, $crm] = $this->fixture();
        $tool = 'customercheck_link_projectcheck_customer';
        $arguments = ['workspaceId' => 7, 'companyId' => 10, 'existingPcCustomerId' => 31];

        $crm->projectAllowed = false;
        try {
            $module->preview($tool, $arguments, 'alice');
            self::fail('A ProjectCheck customer the actor cannot view or edit must remain hidden.');
        } catch (ToolFailure $e) {
            self::assertSame(ToolFailure::NOT_FOUND, $e->getMessage());
        }
        self::assertSame(0, $crm->links);

        $crm->projectAllowed = true;
        $plan = $module->preview($tool, $arguments, 'alice');
        $crm->company->fields['pcCustomerId'] = 32;
        try {
            $module->call($tool, $arguments + [
                'confirm' => true,
                'plan_state' => $plan['plan_state'],
                'operation_id' => $plan['operation_id'],
            ], 'alice');
            self::fail('A different customer link prevents the confirmed link.');
        } catch (BeforeEffectFailure $failure) {
            self::assertStringContainsString('already linked to a different ProjectCheck customer', $failure->getMessage());
            self::assertSame(32, $crm->company->fields['pcCustomerId']);
            self::assertSame(0, $crm->links);
        }
    }

    public function testTheLinkToolRequiresProjectCheckAppAccessAndExactVersion(): void {
        foreach ([['allowed' => false, 'version' => '2.0.108'], ['allowed' => true, 'version' => '2.0.109']] as $case) {
            [$module, $crm] = $this->fixture(projectVersion: $case['version']);
            $crm->projectAppAllowed = $case['allowed'];

            try {
                $module->preview('customercheck_link_projectcheck_customer', [
                    'workspaceId' => 7,
                    'companyId' => 10,
                    'existingPcCustomerId' => 31,
                ], 'alice');
                self::fail('Customer visibility alone must not bypass ProjectCheck app access or its pinned version.');
            } catch (ToolFailure $failure) {
                self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
            }
            self::assertSame(0, $crm->projectChecks, 'The native customer facade must not run when ProjectCheck app access fails.');
            self::assertSame(0, $crm->links);
        }
    }

    public function testProjectCheckAppAccessRevokedAfterPreviewDeniesConfirmation(): void {
        [$module, $crm] = $this->fixture();
        $arguments = ['workspaceId' => 7, 'companyId' => 10, 'existingPcCustomerId' => 31];
        $plan = $module->preview('customercheck_link_projectcheck_customer', $arguments, 'alice');
        $crm->projectAppAllowed = false;

        try {
            $module->call('customercheck_link_projectcheck_customer', $arguments + [
                'confirm' => true,
                'plan_state' => $plan['plan_state'],
                'operation_id' => $plan['operation_id'],
            ], 'alice');
            self::fail('Revoked ProjectCheck app access must deny a previously previewed link.');
        } catch (BeforeEffectFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }
        self::assertSame(0, $crm->links);
    }

    public function testProjectCheckAppAccessRevokedAfterApplyRollsBackBeforeCommit(): void {
        [$module, $crm] = $this->fixture();
        $arguments = ['workspaceId' => 7, 'companyId' => 10, 'existingPcCustomerId' => 31];
        $plan = $module->preview('customercheck_link_projectcheck_customer', $arguments, 'alice');
        $crm->revokeProjectAppAfterLink = true;

        try {
            $module->call('customercheck_link_projectcheck_customer', $arguments + [
                'confirm' => true,
                'plan_state' => $plan['plan_state'],
                'operation_id' => $plan['operation_id'],
            ], 'alice');
            self::fail('ProjectCheck access revoked during the local write must fail before commit.');
        } catch (BeforeEffectFailure $failure) {
            self::assertSame('The local transaction was rolled back. No change was committed.', $failure->getMessage());
        }
        self::assertSame(1, $crm->links, 'The fixture simulates native apply before the enclosing DB transaction rolls back.');
        self::assertSame(2, $crm->projectChecks, 'The pre-commit app gate runs before a final customer lookup.');
    }

    public function testLinkReplayFailsClosedIfCustomerCheckLinkWasRemoved(): void {
        [$module, $crm] = $this->fixture();
        $tool = 'customercheck_link_projectcheck_customer';
        $arguments = ['workspaceId' => 7, 'companyId' => 10, 'existingPcCustomerId' => 31];
        $plan = $module->preview($tool, $arguments, 'alice');
        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $module->call($tool, $confirmed, 'alice');
        $crm->company->fields['pcCustomerId'] = null;

        try {
            $module->call($tool, $confirmed, 'alice');
            self::fail('A replay must not recreate a removed CustomerCheck link.');
        } catch (ToolFailure $e) {
            self::assertSame(ToolFailure::NOT_FOUND, $e->getMessage());
        }
        self::assertSame(1, $crm->links);
    }

    public function testUnsupportedVersionAndDirectoryDenialHideTheModule(): void {
        [$unsupported] = $this->fixture('1.6.194');
        self::assertFalse($unsupported->permits('alice'));
        [$denied] = $this->fixture('1.6.193', false);
        self::assertFalse($denied->permits('alice'));
    }

    public function testOnlyQualifiedNativeVersionsArePermitted(): void {
        foreach (['1.6.193', '1.7.0'] as $version) {
            [$supported] = $this->fixture($version);
            self::assertTrue($supported->permits('alice'), 'Expected CustomerCheck ' . $version . ' to be supported.');
        }
        foreach (['1.6.194', '1.7.1'] as $version) {
            [$unsupported] = $this->fixture($version);
            self::assertFalse($unsupported->permits('alice'), 'Expected CustomerCheck ' . $version . ' to remain unsupported.');
        }
    }

    public function testForeignCompanyCannotBeReadOrUsedInAWritePreview(): void {
        [$module] = $this->fixture();
        foreach (['customercheck_read_company', 'customercheck_create_contact'] as $name) {
            try {
                if ($name === 'customercheck_read_company') {
                    $module->call($name, ['workspaceId' => 7, 'companyId' => 18], 'alice');
                } else {
                    $module->preview($name, ['workspaceId' => 7, 'companyId' => 18, 'name' => 'A contact'], 'alice');
                }
                self::fail('A foreign company must be treated as missing.');
            } catch (ToolFailure $e) {
                self::assertSame(ToolFailure::NOT_FOUND, $e->getMessage());
            }
        }
    }

    public function testAViewerCannotPreviewAWrite(): void {
        [$module] = $this->fixture(role: 'viewer');
        $this->expectException(ToolFailure::class);
        $module->preview('customercheck_create_company', ['workspaceId' => 7, 'name' => 'Example', 'country' => 'ES'], 'alice');
    }

    public function testApprovedCreateWritesOnceAndReplayReturnsItsIdentity(): void {
        [$module, $crm] = $this->fixture();
        $tool = 'customercheck_create_company';
        $arguments = ['workspaceId' => 7, 'name' => 'Example', 'country' => 'ES'];
        $plan = $module->preview($tool, $arguments, 'alice');
        self::assertSame('Example', $plan['after']['name']);
        self::assertSame(0, $crm->creates);
        $confirmed = array_reverse($arguments, true) + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(22, $result['company']['id']);
        $replay = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame(22, $replay['operation']['resource_refs']['company_id']);
        self::assertSame(1, $crm->creates);
    }

    public function testEditedCompanyRequiresASecondApprovalWhenNativeDataChanged(): void {
        [$module, $crm] = $this->fixture();
        $tool = 'customercheck_update_company';
        $arguments = ['workspaceId' => 7, 'companyId' => 10, 'website' => 'https://example.test/'];
        $plan = $module->preview($tool, $arguments, 'alice');
        self::assertArrayNotHasKey('notes', $plan['before'], 'An edit approval does not grant access to unrelated account notes.');
        $crm->company->fields['website'] = 'https://new.example.test/';
        try {
            $module->call($tool, $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']], 'alice');
            self::fail('A stale confirmation must not write.');
        } catch (PlanChanged $e) {
            self::assertSame('https://new.example.test/', $e->plan['before']['website']);
        }
        self::assertSame('https://new.example.test/', $crm->company->fields['website']);
    }

    private function fixture(string $version = '1.6.193', bool $allowed = true, string $role = 'member', string $projectVersion = '2.0.108'): array {
        $app = $this->createStub(IAppManager::class);
        $app->method('getAppVersion')->willReturn($version);
        $app->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);

        $crm = new CustomerCheckTestServices($allowed, $role);
        $crm->projectVersion = $projectVersion;
        $database = new SqliteDatabase($this, [new Version002700Date20261107000000()]);
        $db = $database->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $services = new CustomerCheckNativeServices(
            $crm->service(...),
            $crm->service(...),
            static fn (array $data): object => (object)$data,
        );
        $access = new CustomerCheckAccess($app, $users, $services);
        $reader = new CustomerCheckReader($access, $services);
        $projectCustomerLink = new \OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckProjectCustomerLink(
            $services,
            static fn (string $uid): bool => $uid === 'alice'
                && $crm->projectAppAllowed
                && $crm->projectVersion === '2.0.108',
        );
        $writer = new CustomerCheckWrites(
            $access,
            $services,
            new CustomerCheckWriteTargets($access, $services),
            $projectCustomerLink,
        );
        $coordinator = new CustomerCheckWriteCoordinator($access, $states, $journal, $db, static fn (): bool => true);
        $factories = [];
        foreach (CustomerCheckToolCatalog::classes() as $tool) {
            $factories[$tool::definition()->name] = is_a($tool, WriteTool::class, true)
                ? static fn () => new $tool($coordinator, $writer)
                : static fn () => new $tool($reader);
        }
        return [new CustomerCheckModule($factories, $access), $crm];
    }
}
