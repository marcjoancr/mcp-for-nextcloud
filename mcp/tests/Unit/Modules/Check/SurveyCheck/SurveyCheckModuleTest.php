<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\SurveyCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\SurveyCheck\Tools\CreateSurveyDraft;
use OCA\Mcp\Modules\Check\SurveyCheck\Writing\SurveyCheckDrafts;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\AppFramework\Utility\ITimeFactory;
use OCA\Mcp\Modules\Check\SurveyCheck\Access\SurveyCheckAccess;
use OCA\Mcp\Modules\Check\SurveyCheck\Integration\SurveyCheckNativeServices;
use OCA\Mcp\Modules\Check\SurveyCheck\Privacy\SurveyCheckAggregatePolicy;
use OCA\Mcp\Modules\Check\SurveyCheck\Reading\SurveyCheckReader;
use OCA\Mcp\Modules\Check\SurveyCheck\SurveyCheckModule;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class SurveyCheckModuleTest extends TestCase {
    use AssertsReadablePlans;

    public function testAuthorCreatesOnePrivateDraftAfterConfirmation(): void {
        [$module, $native] = $this->fixture();
        $tool = 'surveycheck_create_survey_draft';
        $arguments = ['title' => ' Annual survey ', 'description' => ' Feedback '];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
        self::assertSame('Annual survey', $plan['after']['title']);
        self::assertSame([], $native->drafts);
        $confirmed = $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['id' => 80, 'title' => 'Annual survey', 'status' => 'draft'], $result['survey']);
        self::assertSame(['survey_id' => 80], $result['operation']['resource_refs']);
        self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
        self::assertCount(1, $native->drafts);

        $native->author = false;
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $module->call($tool, $confirmed, 'alice');
    }

    public function testPublishesOneOwnerOnlyAggregatedResultsReadWithoutSliceInputs(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame(['surveycheck_read_aggregated_results', 'surveycheck_create_survey_draft'], array_keys($definitions));
        $definition = $definitions['surveycheck_read_aggregated_results'];
        self::assertSame('surveycheck', $definition['module']);
        self::assertSame('surveycheck', $definition['app']);
        self::assertTrue($definition['annotations']['readOnlyHint']);
        self::assertSame(['surveyId'], array_keys($definition['inputSchema']['properties']));
        self::assertSame(['surveyId'], $definition['inputSchema']['required']);
        self::assertFalse($definition['inputSchema']['additionalProperties']);
    }

    public function testExposesOnlyNativeFloorProtectedNonFreeTextAggregates(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('surveycheck_read_aggregated_results', ['surveyId' => 42], 'alice')['structuredContent'];

        self::assertSame([42, 'alice', 'owner'], $native->calls['surveyLookup']);
        self::assertSame(42, $result['surveyId']);
        self::assertFalse($result['underFloor']);
        self::assertSame([
            [
                'question' => 'Overall satisfaction',
                'type' => 'rating',
                'suppressed' => false,
                'aggregate' => ['n' => 8, 'mean' => 4.25, 'median' => 4.0],
            ],
            [
                'question' => 'Would you recommend us?',
                'type' => 'nps',
                'suppressed' => false,
                'aggregate' => ['n' => 11, 'nps' => 50],
            ],
            [
                'question' => 'Preferred channel',
                'type' => 'single',
                'suppressed' => false,
                'aggregate' => ['n' => 11, 'counts' => ['email' => 6, 'phone' => 5], 'pct' => ['email' => 54.5, 'phone' => 45.5]],
            ],
            [
                'question' => 'Private topic',
                'type' => 'multi',
                'suppressed' => true,
                'aggregate' => null,
            ],
        ], $result['questions']);
        self::assertArrayNotHasKey('turnout', $result);
        self::assertArrayNotHasKey('demographics', $result);
        self::assertArrayNotHasKey('trend', $result);
        self::assertArrayNotHasKey('outcomes', $result);
        self::assertArrayNotHasKey('respondents', $result);
        self::assertStringNotContainsString('Raw identifiable answer', json_encode($result, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('Private other response', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testNativeUnderFloorAndUnexpectedLowNNeverExposeAggregate(): void {
        [$module, $native] = $this->fixture();
        $native->results = [
            'under_floor' => true,
            'n' => null,
            'questions' => [[
                'id' => 11,
                'title' => 'Sensitive question', 'type' => 'rating', 'suppressed' => false,
                'aggregate' => ['n' => 4, 'mean' => 5.0, 'median' => 5],
            ]],
            'turnout' => ['answered' => 4],
        ];

        $result = $module->call('surveycheck_read_aggregated_results', ['surveyId' => 42], 'alice')['structuredContent'];

        self::assertTrue($result['underFloor']);
        self::assertSame([[
            'question' => 'Sensitive question', 'type' => 'rating', 'suppressed' => true, 'aggregate' => null,
        ]], $result['questions']);
        self::assertArrayNotHasKey('turnout', $result);
    }

    public function testOwnerAclIsRequiredBeforeNativeResultsAreRead(): void {
        [$module, $native] = $this->fixture(owner: false);

        $this->expectException(ToolFailure::class);
        try {
            $module->call('surveycheck_read_aggregated_results', ['surveyId' => 42], 'alice');
        } finally {
            self::assertSame(0, $native->resultCalls);
        }
    }

    public function testOpenOrReopenedSurveyResultsAreNotExposed(): void {
        [$module, $native] = $this->fixture(surveyStatus: 'closed');

        $this->expectException(ToolFailure::class);
        try {
            $module->call('surveycheck_read_aggregated_results', ['surveyId' => 42], 'alice');
        } finally {
            self::assertSame(0, $native->resultCalls);
        }
    }

    public function testRareAnswerBucketSuppressesTheWholeQuestion(): void {
        [$module, $native] = $this->fixture();
        $native->results['questions'][2]['aggregate']['counts'] = ['email' => 10, 'phone' => 1];
        $native->results['questions'][2]['aggregate']['pct'] = ['email' => 90.9, 'phone' => 9.1];

        $result = $module->call('surveycheck_read_aggregated_results', ['surveyId' => 42], 'alice')['structuredContent'];

        self::assertSame([
            'question' => 'Preferred channel',
            'type' => 'single',
            'suppressed' => true,
            'aggregate' => null,
        ], $result['questions'][2]);
        self::assertStringNotContainsString('phone', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testComplementarySuppressionHidesUncountedSingleChoicesAndLikertCells(): void {
        [$module, $native] = $this->fixture();
        $native->results['questions'][2]['aggregate']['counts'] = ['email' => 6, 'phone' => 5];
        $native->results['questions'][2]['aggregate']['pct'] = ['email' => 54.5, 'phone' => 45.5];
        $native->results['questions'][] = [
            'id' => 8, 'title' => 'Unanswered scale', 'type' => 'likert', 'suppressed' => false,
            'aggregate' => ['n' => 11, 'matrix' => ['r1' => ['counts' => ['s1' => 10], 'mean' => 1.0]]],
        ];
        $result = $module->call('surveycheck_read_aggregated_results', ['surveyId' => 42], 'alice')['structuredContent'];

        self::assertSame(['email' => 6, 'phone' => 5], $result['questions'][2]['aggregate']['counts']);
        self::assertSame([
            'question' => 'Unanswered scale', 'type' => 'likert', 'suppressed' => true, 'aggregate' => null,
        ], $result['questions'][4]);

        $native->results['questions'][2]['aggregate']['counts'] = ['email' => 6, 'phone' => 4];
        $native->results['questions'][2]['aggregate']['pct'] = ['email' => 54.5, 'phone' => 45.5];
        $result = $module->call('surveycheck_read_aggregated_results', ['surveyId' => 42], 'alice')['structuredContent'];
        self::assertTrue($result['questions'][2]['suppressed']);
    }

    public function testConsentUsesNativeCountAndSuppressesRareGrantedOrDeclinedBucket(): void {
        [$module, $native] = $this->fixture();
        $native->results['questions'][] = [
            'id' => 10,
            'title' => 'Data sharing approval',
            'type' => 'consent',
            'suppressed' => false,
            'aggregate' => ['count' => 10, 'granted' => 5],
        ];
        $native->results['questions'][] = [
            'id' => 11,
            'title' => 'Rare data sharing approval',
            'type' => 'consent',
            'suppressed' => false,
            'aggregate' => ['count' => 10, 'granted' => 1],
        ];

        $result = $module->call('surveycheck_read_aggregated_results', ['surveyId' => 42], 'alice')['structuredContent'];
        $questions = array_column($result['questions'], null, 'question');

        self::assertSame([
            'question' => 'Data sharing approval',
            'type' => 'consent',
            'suppressed' => false,
            'aggregate' => ['count' => 10, 'granted' => 5],
        ], $questions['Data sharing approval']);
        self::assertSame([
            'question' => 'Rare data sharing approval',
            'type' => 'consent',
            'suppressed' => true,
            'aggregate' => null,
        ], $questions['Rare data sharing approval']);
    }

    public function testAppAccessVersionAndEnabledStateGateModule(): void {
        [$old] = $this->fixture(version: '1.0.2');
        self::assertFalse($old->permits('alice'));
        [$disabled] = $this->fixture(enabled: false);
        self::assertFalse($disabled->permits('alice'));
        [$doorClosed] = $this->fixture(appDoor: false);
        self::assertFalse($doorClosed->permits('alice'));
    }

    /** @return array{SurveyCheckModule, SurveyCheckFakeServices} */
    private function fixture(
        string $version = '1.0.3',
        bool $enabled = true,
        bool $appDoor = true,
        bool $owner = true,
        string $surveyStatus = 'archived',
    ): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($version);
        $apps->method('isEnabledForUser')->willReturn($enabled);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn($enabled);
        $user->method('getUID')->willReturn('alice');
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);

        $native = new SurveyCheckFakeServices($appDoor, $owner, $surveyStatus);
        $services = new SurveyCheckNativeServices(static fn (string $class): object => $native->service($class));
        $access = new SurveyCheckAccess($apps, $users, $services);
        $reader = new SurveyCheckReader($access, $services, new SurveyCheckAggregatePolicy());
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $drafts = new SurveyCheckDrafts($access, $services);
        $factories = [
            'surveycheck_read_aggregated_results' => static fn () => new \OCA\Mcp\Modules\Check\SurveyCheck\Tools\ReadAggregatedResults($reader),
            'surveycheck_create_survey_draft' => static fn () => new CreateSurveyDraft($writer, $drafts),
        ];

        return [new SurveyCheckModule($factories, $access), $native];
    }
}

final class SurveyCheckFakeServices {
    public array $calls = [];
    public array $drafts = [];
    public bool $author = true;
    public int $resultCalls = 0;
    public array $results = [
        'under_floor' => false,
        'n' => 11,
        'per_question' => ['raw-identity' => 'must-not-escape'],
        'questions' => [
            ['id' => 1, 'title' => 'Overall satisfaction', 'type' => 'rating', 'suppressed' => false,
                'aggregate' => ['n' => 8, 'mean' => 4.25, 'median' => 4.0, 'histogram' => [4 => 8], 'texts' => ['Raw identifiable answer']]],
            ['id' => 2, 'title' => 'Would you recommend us?', 'type' => 'nps', 'suppressed' => false,
                'aggregate' => ['n' => 11, 'nps' => 50, 'promoters' => 11, 'histogram' => [9 => 5, 10 => 6]]],
            ['id' => 3, 'title' => 'Preferred channel', 'type' => 'single', 'suppressed' => false,
                'aggregate' => ['n' => 11, 'counts' => ['email' => 6, 'phone' => 5], 'pct' => ['email' => 54.5, 'phone' => 45.5], 'others' => ['Private other response']]],
            ['id' => 4, 'title' => 'Private topic', 'type' => 'multi', 'suppressed' => true, 'aggregate' => null],
            ['id' => 5, 'title' => 'Tell us more', 'type' => 'text_long', 'suppressed' => false,
                'aggregate' => ['n' => 8, 'texts' => ['Raw identifiable answer']]],
            ['id' => 9, 'title' => 'Demographic slice', 'type' => 'single', 'suppressed' => false,
                'aggregate' => ['n' => 8, 'counts' => ['x' => 8]]],
            ['id' => 7, 'title' => 'Dynamic suggestion', 'type' => 'suggest_choice', 'suppressed' => false,
                'aggregate' => ['n' => 8, 'counts' => ['respondent-wording' => 8]]],
        ],
        'demographic_questions' => [['title' => 'secret segment']],
        'turnout' => ['answered' => 8, 'assigned' => 9],
    ];

    public function __construct(public bool $appDoor = true, public bool $owner = true, public string $surveyStatus = 'archived') {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\SurveyCheck\\Service\\RoleService' => new class($this) {
                public function __construct(private SurveyCheckFakeServices $owner) {}
                public function mayEnter(string $uid): bool { return $this->owner->appDoor && $uid === 'alice'; }
                public function canAuthor(string $uid): bool { return $this->owner->author && $uid === 'alice'; }
            },
            'OCA\\SurveyCheck\\Service\\SurveyService' => new class($this) {
                public function __construct(private SurveyCheckFakeServices $owner) {}
                public function findForUser(int $id, string $uid, string $minLevel): object {
                    $this->owner->calls['surveyLookup'] = [$id, $uid, $minLevel];
                    if (!$this->owner->owner || $minLevel !== 'owner' || $uid !== 'alice') {
                        throw new \RuntimeException('not found');
                    }
                    return $this->owner->drafts[$id] ?? new SurveyCheckFakeSurvey($id, $this->owner->surveyStatus);
                }
                public function create(string $uid, string $title, ?string $description): object {
                    $id = 80 + count($this->owner->drafts);
                    return $this->owner->drafts[$id] = new SurveyCheckFakeSurvey($id, 'draft', $uid, $title, $description);
                }
            },
            'OCA\\SurveyCheck\\Service\\SanitizeService' => new class {
                public function title(string $value): string { return trim($value); }
                public function plainText(string $value, int $max): string { return mb_substr(trim($value), 0, $max); }
            },
            'OCA\\SurveyCheck\\Db\\QuestionMapper' => new class {
                public function listForSurvey(int $surveyId): array {
                    return [new SurveyCheckFakeQuestion(9, true), new SurveyCheckFakeQuestion(1, false)];
                }
            },
            'OCA\\SurveyCheck\\Service\\ResultsService' => new class($this) {
                public function __construct(private SurveyCheckFakeServices $owner) {}
                public function resultsFor(object $survey): array {
                    ++$this->owner->resultCalls;
                    return $this->owner->results;
                }
            },
            default => throw new \LogicException('Unexpected SurveyCheck service: ' . $class),
        };
    }
}

final class SurveyCheckFakeSurvey {
    public function __construct(private int $id, private string $status, private string $uid = 'alice', private string $title = '', private ?string $description = null) {}
    public function getOwnerUid(): string { return $this->uid; }
    public function getTitle(): string { return $this->title; }
    public function getDescription(): ?string { return $this->description; }
    public function getResultsVisibility(): string { return 'owner'; }
    public function getTier(): string { return 'confidential'; }
    public function getId(): int { return $this->id; }
    public function getStatus(): string { return $this->status; }
}

final class SurveyCheckFakeQuestion {
    public function __construct(private int $id, private bool $demographic) {}
    public function getId(): int { return $this->id; }
    public function getDemographic(): int { return $this->demographic ? 1 : 0; }
}
