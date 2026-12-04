<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Access\Grants;

use OCA\Mcp\Tests\Unit\InMemoryConfig;

use InvalidArgumentException;
use OCA\Mcp\Access\Grants\GrantPolicy;
use PHPUnit\Framework\TestCase;

final class GrantPolicyTest extends TestCase {
    private InMemoryConfig $store;
    private GrantPolicy $policy;

    protected function setUp(): void {
        $this->store = new InMemoryConfig();
        $this->policy = \OCA\Mcp\Tests\Unit\InMemoryConfig::policy($this->store->mock($this), new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore());
    }

    public function testEverythingStartsClosed(): void {
        $this->assertFalse($this->policy->globalEnabled());
        $this->assertFalse($this->policy->eligible('admin'));
        $this->assertFalse($this->policy->connected('admin'));
        $this->assertFalse($this->policy->canConnect('admin'));
    }

    public function testConnectionNeedsGlobalEligibilityAndPersonalActivation(): void {
        $this->policy->setGlobalEnabled(true);
        $this->assertFalse($this->policy->canConnect('alice'));
        $this->policy->setEligible('alice', true);
        $this->assertFalse($this->policy->canConnect('alice'));
        $this->policy->setConnected('alice', true);
        $this->assertTrue($this->policy->canConnect('alice'));
    }

    /** "Connected" means eligible and activated: a user who activated but is not (or no longer) eligible does not count. */
    public function testConnectedUsersAreEligibleAndActivated(): void {
        foreach (['bob', 'alice', 'carl'] as $uid) {
            $this->policy->setEligible($uid, true);
        }
        $this->policy->setConnected('bob', true);
        $this->policy->setConnected('alice', true);
        $this->policy->setConnected('dave', true);
        $this->assertSame(['alice', 'bob'], $this->policy->connectedUsers());
    }

    public function testEachSwitchRevokesOnNextCheck(): void {
        $this->policy->setGlobalEnabled(true);
        $this->policy->setEligible('alice', true);
        $this->policy->setConnected('alice', true);

        $this->policy->setConnected('alice', false);
        $this->assertFalse($this->policy->canConnect('alice'));
        $this->policy->setConnected('alice', true);

        $this->policy->setEligible('alice', false);
        $this->assertFalse($this->policy->canConnect('alice'));
        $this->policy->setEligible('alice', true);

        $this->policy->setGlobalEnabled(false);
        $this->assertFalse($this->policy->canConnect('alice'));
    }

    public function testLegacyMailDiscoveryDoesNotGrantMessageOrFormAccess(): void {
        $this->policy->setGrant('alice', 'mail', 'read', true);
        foreach ([['mail', 'search'], ['mail', 'read_message'], ['forms', 'read']] as [$module, $operation]) {
            $this->assertFalse($this->policy->granted('alice', $module, $operation));
            $this->policy->setGrant('alice', $module, $operation, true);
            $this->assertTrue($this->policy->granted('alice', $module, $operation));
            $this->assertFalse($this->policy->granted('bob', $module, $operation));
            $this->policy->setGrant('alice', $module, $operation, false);
        }
    }

    public function testExistingDeckGrantsDoNotEnableCommentAccess(): void {
        $this->policy->setGrant('alice', 'deck', 'edit', true);
        self::assertTrue($this->policy->granted('alice', 'deck', 'read'));
        self::assertFalse($this->policy->granted('alice', 'deck', 'read_comments'));
        self::assertFalse($this->policy->granted('alice', 'deck', 'comment'));
        $this->policy->setGrant('alice', 'deck', 'comment', true);
        self::assertTrue($this->policy->granted('alice', 'deck', 'comment'));
        self::assertFalse($this->policy->granted('alice', 'deck', 'read_comments'));
        self::assertFalse($this->policy->granted('bob', 'deck', 'comment'));
    }

    public function testFormResponsesAndTalkSummariesRequireIndependentExplicitGrants(): void {
        $this->policy->setGrant('alice', 'forms', 'read', true);
        $this->policy->setGrant('alice', 'talk', 'reply', true);
        self::assertFalse($this->policy->granted('alice', 'forms', 'read_responses'));
        self::assertFalse($this->policy->granted('alice', 'talk', 'publish_summary'));
        $this->policy->setGrant('alice', 'forms', 'read_responses', true);
        self::assertTrue($this->policy->granted('alice', 'forms', 'read_responses'));
        self::assertFalse($this->policy->granted('alice', 'talk', 'publish_summary'));
        self::assertFalse($this->policy->granted('bob', 'forms', 'read_responses'));
        $this->policy->setGrant('alice', 'talk', 'publish_summary', true);
        self::assertTrue($this->policy->granted('alice', 'talk', 'publish_summary'));
        self::assertFalse($this->policy->granted('bob', 'talk', 'publish_summary'));
    }

    public function testAttachmentDraftAndTalkSearchGrantsAreIndependentAndUserScoped(): void {
        $this->policy->setGrant('alice', 'mail', 'read_message', true);
        $this->policy->setGrant('alice', 'talk', 'read', true);
        $operations = [
            ['mail', 'read_attachment'], ['mail', 'save_attachment'],
            ['mail', 'read_drafts'], ['mail', 'write_drafts'], ['mail', 'delete_drafts'],
            ['talk', 'search'],
        ];
        foreach ($operations as [$module, $operation]) {
            self::assertContains($operation, GrantPolicy::CATALOG[$module]);
            self::assertFalse($this->policy->granted('alice', $module, $operation));
            $this->policy->setGrant('alice', $module, $operation, true);
            self::assertTrue($this->policy->granted('alice', $module, $operation));
            self::assertFalse($this->policy->granted('bob', $module, $operation));
            self::assertFalse($this->policy->granted('alice', 'files', 'create'));
            $this->policy->setGrant('alice', $module, $operation, false);
        }
    }

    public function testFormAnalysisDeckSearchAndCalendarAvailabilityAreIndependentAndUserScoped(): void {
        foreach (['forms', 'deck', 'calendar'] as $module) {
            $this->policy->setGrant('alice', $module, 'read', true);
        }
        foreach ([['forms', 'summarize_responses'], ['forms', 'export_responses'], ['deck', 'search'], ['calendar', 'availability']] as [$module, $operation]) {
            self::assertContains($operation, GrantPolicy::CATALOG[$module]);
            self::assertFalse($this->policy->granted('alice', $module, $operation));
            $this->policy->setGrant('alice', $module, $operation, true);
            self::assertTrue($this->policy->granted('alice', $module, $operation));
            self::assertFalse($this->policy->granted('bob', $module, $operation));
            self::assertFalse($this->policy->granted('alice', 'files', 'create'));
            $this->policy->setGrant('alice', $module, $operation, false);
        }
    }

    public function testFilesMetadataTagsAndUploadLinksHaveSeparateUserGrants(): void {
        foreach (['read', 'edit', 'create', 'link', 'share'] as $legacy) {
            $this->policy->setGrant('alice', 'files', $legacy, true);
        }
        $operations = ['description_read', 'description_edit', 'tags_read', 'tags_create', 'tags_edit', 'upload_link'];
        foreach ($operations as $operation) {
            self::assertContains($operation, GrantPolicy::CATALOG['files']);
            self::assertFalse($this->policy->granted('alice', 'files', $operation));
            $this->policy->setGrant('alice', 'files', $operation, true);
            self::assertTrue($this->policy->granted('alice', 'files', $operation));
            self::assertFalse($this->policy->granted('bob', 'files', $operation));
            foreach (array_diff($operations, [$operation]) as $other) {
                self::assertFalse($this->policy->granted('alice', 'files', $other));
            }
            $this->policy->setGrant('alice', 'files', $operation, false);
        }
    }

    public function testDefaultGrantsAllowOnlyNonSensitiveReads(): void {
        foreach (GrantPolicy::CATALOG as $module => $operations) {
            foreach ($operations as $operation) {
                $expected = $operation === 'read' && in_array($module, ['files', 'notes', 'deck', 'contacts', 'tasks', 'calendar', 'people', 'talk'], true);
                $this->assertSame($expected, $this->policy->granted('alice', $module, $operation), "$module.$operation");
                $this->assertSame($expected, GrantPolicy::defaultGranted($module, $operation), "$module.$operation");
            }
        }
    }

    /**
     * The server log shows the file names of every user, so reading it is the one read that starts denied: nobody
     * gets it by omission, and an administrator who turns it on for one user turns it on for that user only.
     */
    public function testLogsReadStartsDeniedAndIsGrantedPerUser(): void {
        $this->assertSame(['read'], GrantPolicy::CATALOG['logs']);
        $this->assertFalse($this->policy->granted('alice', 'logs', 'read'));
        $this->policy->setGrant('alice', 'logs', 'read', true);
        $this->assertTrue($this->policy->granted('alice', 'logs', 'read'));
        $this->assertFalse($this->policy->granted('bob', 'logs', 'read'));
        $state = $this->policy->forUsers(['alice', 'bob']);
        $this->assertTrue($state['alice']['grants']['logs']['read']);
        $this->assertFalse($state['bob']['grants']['logs']['read']);
        $this->assertTrue($state['bob']['grants']['files']['read']);
    }

    public function testCatalogMatchesContractAndFilesHasNoDelete(): void {
        $this->assertSame(['read', 'edit', 'create', 'move', 'restore', 'share', 'link', 'description_read', 'description_edit', 'tags_read', 'tags_create', 'tags_edit', 'upload_link'], GrantPolicy::CATALOG['files']);
        $this->assertSame(['read', 'create', 'edit', 'move', 'delete', 'transfer', 'availability', 'share', 'restore'], GrantPolicy::CATALOG['calendar']);
        $this->assertSame(['read', 'reply', 'attach', 'quote', 'create', 'publish_summary', 'search'], GrantPolicy::CATALOG['talk']);
        $this->expectException(InvalidArgumentException::class);
        $this->policy->setGrant('alice', 'files', 'delete', true);
    }

    public function testGrantsAreIndependentPerUserAndOperation(): void {
        $this->policy->setGrant('alice', 'notes', 'edit', true);
        $this->policy->setGrant('alice', 'files', 'read', false);
        $this->assertTrue($this->policy->granted('alice', 'notes', 'edit'));
        $this->assertFalse($this->policy->granted('alice', 'notes', 'delete'));
        $this->assertFalse($this->policy->granted('alice', 'files', 'read'));
        $this->assertFalse($this->policy->granted('bob', 'notes', 'edit'));
        $this->assertTrue($this->policy->granted('bob', 'files', 'read'));
    }

    public function testStateSurvivesANewPolicyInstance(): void {
        $this->policy->setGlobalEnabled(true);
        $this->policy->setGrant('alice', 'deck', 'move', true);
        $fresh = \OCA\Mcp\Tests\Unit\InMemoryConfig::policy($this->store->mock($this), new \OCA\Mcp\Tests\Unit\OAuth\InMemoryOAuthStore());
        $this->assertTrue($fresh->globalEnabled());
        $this->assertTrue($fresh->granted('alice', 'deck', 'move'));
    }

    public function testServiceSwitchUsesItsOwnKeyAndNeverCoreReservedKeys(): void {
        // Core stores the app's own enablement as 'yes' under mcp/enabled; it must not read as the MCP service.
        $this->store->app['mcp']['enabled'] = 'yes';
        $this->assertFalse($this->policy->globalEnabled());
        $this->policy->setGlobalEnabled(true);
        $this->assertSame(['enabled' => 'yes', 'service_enabled' => '1'], $this->store->app['mcp']);

        $this->policy->canConnect('alice');
        $this->policy->setEligible('alice', true);
        $this->policy->setConnected('alice', true);
        foreach (GrantPolicy::CATALOG as $module => $operations) {
            foreach ($operations as $operation) {
                $this->policy->granted('alice', $module, $operation);
                $this->policy->setGrant('alice', $module, $operation, true);
            }
        }
        $this->policy->forUsers(['alice', 'bob']);
        $this->policy->setGlobalEnabled(false);
        $keys = array_map(static fn (array $a) => $a[2], $this->store->accessed);
        $this->assertSame([], array_values(array_intersect($keys, GrantPolicy::RESERVED_APP_KEYS)));
        $this->assertSame(['mcp'], array_values(array_unique(array_map(static fn (array $a) => $a[1], $this->store->accessed))));
        $this->assertSame(['service_enabled'], array_values(array_unique(array_map(static fn (array $a) => $a[2],
            array_filter($this->store->accessed, static fn (array $a) => $a[0] === 'app')))));
    }

    public function testForUsersLoadsOneQueryPerKeyAndAppliesDefaults(): void {
        $this->policy->setEligible('alice', true);
        $this->policy->setGrant('alice', 'files', 'read', false);
        $this->policy->setGrant('bob', 'notes', 'delete', true);
        $this->store->batchCalls = 0; // Measure the read, separately from transactional setters.
        $state = $this->policy->forUsers(['alice', 'bob', 'carol', 'alice']);
        $keys = 2 + array_sum(array_map('count', GrantPolicy::CATALOG));
        $this->assertSame($keys, $this->store->batchCalls);
        $this->assertSame(['alice', 'bob', 'carol'], array_keys($state));
        $this->assertTrue($state['alice']['eligible']);
        $this->assertFalse($state['alice']['grants']['files']['read']);
        $this->assertTrue($state['bob']['grants']['notes']['delete']);
        $this->assertSame(['read' => true, 'edit' => false, 'create' => false, 'move' => false, 'restore' => false, 'share' => false, 'link' => false, 'description_read' => false, 'description_edit' => false, 'tags_read' => false, 'tags_create' => false, 'tags_edit' => false, 'upload_link' => false], $state['carol']['grants']['files']);
        foreach (['alice', 'bob', 'carol'] as $uid) {
            foreach (GrantPolicy::CATALOG as $module => $operations) {
                foreach ($operations as $operation) {
                    $this->assertSame($this->policy->granted($uid, $module, $operation), $state[$uid]['grants'][$module][$operation]);
                }
            }
            $this->assertSame($this->policy->connected($uid), $state[$uid]['connected']);
        }
        $this->assertSame([], $this->policy->forUsers([]));
    }

    public function testUnknownModuleIsRejected(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->policy->granted('alice', 'unknown-module', 'read');
    }
}
