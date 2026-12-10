<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\CustomerCheck;

use OCA\Mcp\Modules\Check\CustomerCheck\Reading\CommercialDossier;
use PHPUnit\Framework\TestCase;

final class CommercialDossierTest extends TestCase {
    public function testSectionsUseIndependentPagesAndOmitUnpublishedSources(): void {
        $scope = ['workspaceId' => 6, 'companyId' => 12];
        $sources = [
            'customercheck_read_company' => ['company' => ['id' => 12, 'name' => 'Fixture']],
            'customercheck_list_deals' => ['items' => [['id' => 20]], 'nextOffset' => 5],
            'customercheck_list_commercial_proposals' => ['items' => [], 'nextBeforeId' => null],
        ];
        $arguments = [];
        $report = new CommercialDossier(
            static function (string $name, array $args, string $uid) use ($sources, &$arguments): ?array {
                $arguments[$name] = $args;
                self::assertSame('operator', $uid);
                return $sources[$name] ?? null;
            },
            static fn (): ?array => null,
        );

        $data = $report->read($scope + ['limit' => 2, 'dealOffset' => 3, 'proposalBeforeId' => 17], 'operator');

        self::assertSame($scope + ['limit' => 2, 'offset' => 3], $arguments['customercheck_list_deals']);
        self::assertSame($scope + ['limit' => 2, 'beforeId' => 17], $arguments['customercheck_list_commercial_proposals']);
        self::assertSame(5, $data['sections']['opportunities']['nextOffset']);
        self::assertSame(['status' => 'unavailable'], $data['sections']['activities']);
        self::assertSame('available', $data['sections']['proposals']['status']);
        self::assertSame([], $data['sections']['proposals']['items']);
        self::assertSame(['status' => 'unavailable'], $data['sections']['contracts']);
    }

    public function testProjectsAndContractsUseOnlyRecordedEdgesAndCurrentReadAccess(): void {
        $scope = ['workspaceId' => 6, 'companyId' => 12];
        $calls = [];
        $report = new CommercialDossier(
            static function (string $name, array $args, string $uid) use (&$calls): ?array {
                $calls[] = [$name, $args, $uid];
                return match ($name) {
                    'customercheck_read_company' => ['company' => ['id' => 12]],
                    'projectcheck_read_project' => $args['projectId'] === 31 ? ['project' => ['id' => 31]] : null,
                    'contractcheck_read_contract' => ['contract' => ['id' => $args['id']]],
                    'contractcheck_list_documents' => null,
                    default => null,
                };
            },
            static fn (string $kind): ?array => match ($kind) {
                'project' => ['items' => [['id' => 4, 'projectId' => 31], ['id' => 3, 'projectId' => 30]], 'nextBeforeId' => 3, 'hasMore' => true],
                'contract' => ['items' => [['id' => 2, 'contractId' => 41]], 'nextBeforeId' => null, 'hasMore' => false],
                default => null,
            },
        );
        $data = $report->read($scope, 'operator');

        self::assertSame([['id' => 4, 'projectId' => 31, 'project' => ['id' => 31]]], $data['sections']['projects']['items']);
        self::assertSame(3, $data['sections']['projects']['nextBeforeId']);
        self::assertSame(['status' => 'unavailable'], $data['sections']['contracts']['items'][0]['documents']);
        self::assertContains(['contractcheck_read_contract', ['id' => 41], 'operator'], $calls);
        self::assertStringNotContainsString('"projectId":30', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
