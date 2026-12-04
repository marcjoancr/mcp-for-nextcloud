<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\WorkTimeCheck;

use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation\WorkTimeCheckPlanRenderer;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Writing\WorkTimeCheckManualEntries;
use OCP\App\IAppManager;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class WorkTimeCheckManualEntryTest extends TestCase {
    public function testTrimmedAsciiAndUnicodeJustificationMustStillMeetNativeMinimum(): void {
        $writer = $this->writer();
        foreach (["  short   ", "  ééééééééé "] as $justification) {
            try {
                $writer->snapshot([
                    'date' => '2026-12-03',
                    'startTime' => '08:00',
                    'endTime' => '16:00',
                    'justification' => $justification,
                ], 'alice', false);
                self::fail('A short trimmed justification must be rejected.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame('A justification of at least 10 characters is required.', $e->getMessage());
            }
        }
    }

    public function testCalculatedBreakIsShownAndBoundIntoPlanState(): void {
        $plan = ['after' => [
            'date' => '2026-12-03',
            'startTime' => '2026-12-03 08:00:00',
            'endTime' => '2026-12-03 16:00:00',
            'timezone' => 'Europe/Berlin',
            'justification' => 'Correct missing manual record',
            'breaks' => [[
                'start' => '2026-12-03T12:00:00+01:00',
                'end' => '2026-12-03T12:30:00+01:00',
                'minutes' => 30,
                'automatic' => true,
            ]],
        ]];
        $text = WorkTimeCheckPlanRenderer::manualEntry($plan);
        self::assertIsString($text);
        self::assertStringContainsString('Automatic break', $text);
        self::assertStringContainsString('30 min', $text);

        $config = $this->createStub(IConfig::class);
        $config->method('getSystemValueString')->willReturn('unit-test-secret');
        $states = new PlanState($config);
        $original = $states->of('worktimecheck_request_own_manual_entry', 'alice', $plan);
        $changed = $plan;
        $changed['after']['breaks'][0]['minutes'] = 35;
        self::assertNotSame($original, $states->of('worktimecheck_request_own_manual_entry', 'alice', $changed));
        self::assertStringContainsString('35 min', WorkTimeCheckPlanRenderer::manualEntry($changed));
    }

    private function writer(): WorkTimeCheckManualEntries {
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(WorkTimeCheckNativeServices::VERSION);
        $native = new WorkTimeCheckNativeServices(static fn (string $class): object => match ($class) {
            'OCA\\ArbeitszeitCheck\\Service\\PermissionService' => new class {
                public function isUserAllowedByAccessGroups(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\ArbeitszeitCheck\\Service\\TimeCaptureMethodService' => new class {
                public function getSettings(string $uid): array { return ['manualTimeEntryEnabled' => true, 'manualTimeEntriesRequireApproval' => true]; }
            },
            'OCA\\ArbeitszeitCheck\\Service\\TeamResolverService' => new class {
                public function hasAssignableManagerForEmployee(string $uid): bool { return true; }
            },
            'OCA\\ArbeitszeitCheck\\Service\\TimeZoneService' => new class {
                public function parseStrictDate(string $value): \DateTimeImmutable {
                    $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Berlin'));
                    if ($day === false || $day->format('Y-m-d') !== $value) { throw new \InvalidArgumentException('Invalid date'); }
                    return $day;
                }
                public function parseClientDateTime(string $value): \DateTime { return new \DateTime($value, new \DateTimeZone('Europe/Berlin')); }
                public function storageTimeZoneName(): string { return 'Europe/Berlin'; }
            },
            default => throw new \LogicException('Unexpected WorkTimeCheck service: ' . $class),
        });
        $access = new WorkTimeCheckAccess($apps, $users, $native);
        return new WorkTimeCheckManualEntries($access, $native);
    }
}
