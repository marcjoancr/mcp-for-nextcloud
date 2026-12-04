<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Tasks;

use OCA\Mcp\Modules\Tasks\Content\TaskDocument;
use OCA\Mcp\Modules\Tasks\Content\TaskRelations;
use OCA\Mcp\Modules\Tasks\Content\TaskCategories;
use OCA\Mcp\Modules\Tasks\Content\TaskDates;
use OCA\Mcp\Modules\Tasks\Content\TaskPatch;
use OCA\Mcp\Modules\Tasks\Execution\TaskWriter;
use OCA\Mcp\Modules\Tasks\Presentation\TaskOutput;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Platform\Dav\CalDav\CalDavWriter;
use OCA\Mcp\Platform\Dav\CalDav\ObjectStore;
use OCA\Mcp\Platform\Dav\Transport\DavResult;
use OCA\Mcp\Platform\Dav\Collections\Collection;
use OCA\Mcp\Platform\FileAccess\References\OutputReferenceFilter;
use PHPUnit\Framework\TestCase;

final class StableTaskCreationTest extends TestCase {
    public function testInternalStableUidIsUsedWithoutChangingDefaultRandomUidBehavior(): void {
        $document = new TaskDocument(new TaskCategories(), new TaskRelations());
        $patch = new TaskPatch($document, new TaskCategories(), new TaskDates(), new TaskRelations());
        $now = new \DateTimeImmutable('2026-12-04T10:00:00+00:00');

        $stable = $patch->create(['summary' => 'Review'], $now, 'stable-contract-task');
        $ordinary = $patch->create(['summary' => 'Review'], $now);

        self::assertSame('stable-contract-task', (string)$document->master($stable)->UID);
        self::assertNotSame('stable-contract-task', (string)$document->master($ordinary)->UID);
    }

    public function testConfirmedStableCreateAndLostResponseRecoveryHaveTheSameTaskShape(): void {
        $ics = self::ics('contract-review-uid', 'Review contract: Renewal');
        $store = new StableTaskObjectStore($ics);
        $dav = $this->createMock(CalDavWriter::class);
        $dav->expects(self::once())->method('put')->with('alice', 'work', 'contract-review-uid.ics', $ics, false)
            ->willReturnCallback(static function () use ($store): DavResult {
                $store->writes++;
                return new DavResult(201, 'etag-1');
            });
        $data = new TaskDocument(new TaskCategories(), new TaskRelations());
        $filter = $this->createMock(OutputReferenceFilter::class);
        $filter->method('outputCalendar')->willReturnCallback(static fn (string $uid, $calendar) => $calendar);
        $writer = new TaskWriter($dav, $store, $data, new TaskOutput($data, $filter));
        $calendar = new Collection(4, 'work', 'Work', 'alice', 'principals/users/alice', true, '/calendars/alice/work/');
        $expected = ['summary' => 'Review contract: Renewal', 'description' => 'Review ContractCheck contract #17 (revision 4).', 'due' => null, 'categories' => ['contract-review']];

        $created = $writer->save(['calendar' => $calendar, 'row' => null, 'after' => $data->parse($ics)], 'alice');
        $recovered = $writer->recoverStable($calendar, 'contract-review-uid', $expected, 'alice');

        self::assertSame($created, $recovered);
        self::assertSame(1, $store->writes);
    }

    public function testReplayRecoversTheSameStableTaskWithoutWritingAgain(): void {
        $ics = self::ics('contract-review-uid', 'Review contract: Renewal');
        $store = new StableTaskObjectStore($ics);
        $writer = $this->writer($store);
        $calendar = new Collection(4, 'work', 'Work', 'alice', 'principals/users/alice', true, '/calendars/alice/work/');
        $expected = ['summary' => 'Review contract: Renewal', 'description' => 'Review ContractCheck contract #17 (revision 4).', 'due' => null, 'categories' => ['contract-review']];

        $first = $writer->recoverStable($calendar, 'contract-review-uid', $expected, 'alice');
        $second = $writer->recoverStable($calendar, 'contract-review-uid', $expected, 'alice');

        self::assertSame($first, $second);
        self::assertSame('contract-review-uid', $second['uid']);
        self::assertSame(2, $store->reads);
        self::assertSame(0, $store->writes);
    }

    public function testReplayRefusesAnObjectThatOccupiesTheStableUidWithDifferentContent(): void {
        $store = new StableTaskObjectStore(self::ics('contract-review-uid', 'A different task'));
        $writer = $this->writer($store);
        $calendar = new Collection(4, 'work', 'Work', 'alice', 'principals/users/alice', true, '/calendars/alice/work/');
        $expected = ['summary' => 'Review contract: Renewal', 'description' => 'Review ContractCheck contract #17 (revision 4).', 'due' => null, 'categories' => ['contract-review']];

        try {
            $writer->recoverStable($calendar, 'contract-review-uid', $expected, 'alice');
            self::fail('A conflicting VTODO must not be reported as a successful retry.');
        } catch (\RuntimeException $failure) {
            self::assertSame(ToolFailure::CONFLICT, $failure->getMessage());
        }
        self::assertSame(0, $store->writes);
    }

    private function writer(StableTaskObjectStore $store): TaskWriter {
        $data = new TaskDocument(new TaskCategories(), new TaskRelations());
        $filter = $this->createMock(OutputReferenceFilter::class);
        $filter->method('outputCalendar')->willReturnCallback(static fn (string $uid, $calendar) => $calendar);
        return new TaskWriter($this->createStub(CalDavWriter::class), $store, $data, new TaskOutput($data, $filter));
    }

    private static function ics(string $uid, string $summary): string {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VTODO\r\nUID:$uid\r\nSUMMARY:$summary\r\nDESCRIPTION:Review ContractCheck contract #17 (revision 4).\r\nCATEGORIES:contract-review\r\nSTATUS:NEEDS-ACTION\r\nEND:VTODO\r\nEND:VCALENDAR\r\n";
    }
}

final class StableTaskObjectStore implements ObjectStore {
    public int $reads = 0;
    public int $writes = 0;
    public function __construct(private string $ics) {}
    public function objects(int $calendarId, array $uris): array { return []; }
    public function object(int $calendarId, string $uri): ?array {
        $this->reads++;
        return $uri === 'contract-review-uid.ics' ? ['data' => $this->ics, 'etag' => 'etag-1'] : null;
    }
    public function objectByUid(int $calendarId, string $uid, string $component): ?array { return null; }
}
