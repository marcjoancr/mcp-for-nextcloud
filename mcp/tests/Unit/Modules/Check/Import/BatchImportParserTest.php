<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\Import;

use OCA\Mcp\Modules\Check\Import\BatchImportParser;
use OCA\Mcp\Modules\Check\Import\BatchImportPlanner;
use PHPUnit\Framework\TestCase;

final class BatchImportParserTest extends TestCase {
    public function testMapsCsvFieldsExplicitlyAndFlagsDuplicatesWithoutDroppingRows(): void {
        $parsed = (new BatchImportParser())->parse(
            "date,memo,amount\n2026-01-02,Hosting,49.00\n2026-01-02,Hosting,49.00\n",
            'csv',
            ['date' => 'bookingDate', 'memo' => 'title', 'amount' => 'amount'],
            ['bookingDate', 'title', 'amount'],
        );

        self::assertSame(2, $parsed['rowCount']);
        self::assertSame(['bookingDate', 'title', 'amount'], $parsed['fields']);
        self::assertSame(['2026-01-02', 'Hosting', '49.00'], array_values($parsed['rows'][0]['data']));
        self::assertSame('duplicate_in_file', $parsed['rows'][1]['issue']);
        self::assertSame($parsed['rows'][0]['fingerprint'], $parsed['rows'][1]['fingerprint']);
    }

    public function testJsonRequiresObjectRowsAndRejectsUnknownMappingTargets(): void {
        $parser = new BatchImportParser();
        self::assertSame('JSON rows must be objects.', $this->failureMessage(fn () => $parser->parse(
            '["not", "objects"]', 'json', ['memo' => 'title'], ['title'],
        )));
        self::assertSame('Mapping target is not supported.', $this->failureMessage(fn () => $parser->parse(
            '[{"memo":"x"}]', 'json', ['memo' => 'workspaceId'], ['title'],
        )));
    }

    public function testEnforcesPayloadAndRowBounds(): void {
        $parser = new BatchImportParser(32, 1);
        self::assertSame('Import source exceeds the size limit.', $this->failureMessage(fn () => $parser->parse(
            'title\n'.str_repeat('x', 40), 'csv', ['title' => 'title'], ['title'],
        )));
        self::assertSame('Import source exceeds the row limit.', $this->failureMessage(fn () => (new BatchImportParser(1024, 1))->parse(
            "title\na\nb\n", 'csv', ['title' => 'title'], ['title'],
        )));
    }

    public function testReviewKeepsRowValidationAndExistingRecordConflictsVisible(): void {
        $parsed = (new BatchImportParser())->parse(
            "ref,title\na,Alpha\nb,Beta\nc,Gamma\n",
            'csv', ['ref' => 'externalRef', 'title' => 'title'], ['externalRef', 'title'],
        );
        $plan = (new BatchImportPlanner())->review(
            $parsed,
            static function (array $row): array {
                if ($row['title'] === 'Beta') {
                    throw new \InvalidArgumentException('Title does not pass native validation.');
                }
                return $row;
            },
            static fn (array $row): ?array => $row['externalRef'] === 'c' ? ['externalRef' => 'c'] : null,
        );

        self::assertFalse($plan['ready']);
        self::assertSame(['ready' => 1, 'invalid' => 1, 'duplicate_in_file' => 0, 'conflict' => 1], $plan['counts']);
        self::assertSame(['ready', 'invalid', 'conflict'], array_column($plan['rows'], 'status'));
        self::assertSame('Title does not pass native validation.', $plan['rows'][1]['reason']);
        self::assertSame(['externalRef' => 'c'], $plan['rows'][2]['existing']);
    }

    private function failureMessage(callable $call): string {
        try {
            $call();
        } catch (\InvalidArgumentException $exception) {
            return $exception->getMessage();
        }
        self::fail('Expected import parsing to fail.');
    }
}
