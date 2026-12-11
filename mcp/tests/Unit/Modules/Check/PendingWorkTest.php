<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check;

use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;
use OCA\Mcp\Modules\Check\Reading\CustomerPendingWork;
use OCA\Mcp\Modules\Check\Reading\ProjectPendingWork;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

final class PendingWorkTest extends TestCase {
    public function testProjectUsesOnlyTheLinkedWorkspaceAndKeepsDocumentIdentitiesAndCursor(): void {
        [$project] = $this->reports(
            static function (string $tool, array $args): ?array {
                return match ($tool) {
                    'projectcheck_read_project' => ['project' => ['id' => 5, 'name' => 'Website',
                        'customer' => ['id' => 4], 'commercialPrice' => ['status' => 'unknown'], 'description' => 'Do not return this']],
                    'budgetcheck_read_project_workspace_link' => ['link' => ['id' => 13, 'projectId' => 5, 'workspaceId' => 7]],
                    'budgetcheck_list_economic_documents' => (static function () use ($args): array {
                        self::assertSame(['workspaceId' => 7, 'afterId' => 8, 'limit' => 3], $args);
                        return ['items' => [['id' => 12], ['id' => 13]], 'nextAfterId' => 13];
                    })(),
                    'budgetcheck_read_treasury_cash_outlook' => (static function () use ($args): array {
                        self::assertSame(['workspaceId' => 7, 'afterId' => 1, 'limit' => 2], $args);
                        return ['workspaceId' => 7, 'items' => [
                            ['id' => 2, 'workspaceId' => 7, 'direction' => 'inflow', 'state' => 'open', 'amountMinor' => 94000,
                                'currencyCode' => 'EUR', 'currencyDecimals' => 2, 'expectedDate' => null, 'dueState' => 'unknown_date',
                                'concept' => 'Expected receipt', 'acceptedPreviewHash' => 'Internal hash'],
                            ['id' => 3, 'workspaceId' => 7, 'direction' => 'outflow', 'state' => 'open', 'amountMinor' => 10000],
                        ], 'nextAfterId' => 3, 'hasMore' => true];
                    })(),
                    'budgetcheck_read_economic_document' => $args['documentId'] === 12
                        ? ['document' => ['id' => 12, 'direction' => 'income', 'reference' => 'INV-12',
                            'totalMinor' => 92000, 'outstandingMinor' => 42000, 'currencyCode' => 'EUR', 'dueDate' => null]]
                        : null,
                    default => self::fail('Unexpected source ' . $tool),
                };
            },
        );
        $result = $project->read([
            'projectId' => 5, 'documentsAfterId' => 8, 'documentsLimit' => 3,
            'receiptsAfterId' => 1, 'receiptsLimit' => 2,
        ], 'alice');
        $receipts = $result['sources']['expectedReceipts'] ?? [];
        self::assertSame('available', $receipts['status'] ?? null);
        self::assertSame(3, $receipts['nextAfterId']);
        self::assertTrue($receipts['hasMore']);
        self::assertSame([2], array_column($receipts['items'], 'id'));
        $receipt = $receipts['items'][0];
        self::assertSame(94000, $receipt['amountMinor']);
        self::assertNull($receipt['expectedDate']);
        self::assertSame('unknown_date', $receipt['dueState']);
        self::assertArrayNotHasKey('outstandingMinor', $receipt);
        self::assertArrayNotHasKey('acceptedPreviewHash', $receipt);
        self::assertSame('https://nextcloud.test/budgetcheck.future_cash_commitment.read?workspaceId=7&commitmentId=2', $receipt['recordUrl']);
        self::assertSame('commercial_price_unknown', $result['sources']['project']['reason']);
        self::assertArrayNotHasKey('description', $result['sources']['project']['record']);
        $docs = $result['sources']['economicDocuments'];
        self::assertSame('partial', $docs['status']);
        self::assertSame(13, $docs['nextAfterId']);
        self::assertSame([12], array_column($docs['items'], 'id'));
        self::assertSame(42000, $docs['items'][0]['outstandingMinor']);
        self::assertSame(['collection_pending'], $docs['items'][0]['reasons']);
        self::assertSame('https://nextcloud.test/budgetcheck.economic_document.readDocument?workspaceId=7&documentId=12', $docs['items'][0]['recordUrl']);
    }

    public function testARestrictedOrMissingWorkspaceLinkDoesNotAuthorizeDocumentReads(): void {
        [$report] = $this->reports(static fn (string $tool): array => match ($tool) {
            'projectcheck_read_project' => ['project' => ['id' => 5, 'commercialPrice' => ['status' => 'free', 'amount' => '0.00']]],
            'budgetcheck_read_project_workspace_link' => ['link' => null],
            default => self::fail('An unverified link led to ' . $tool),
        });
        $result = $report->read(['projectId' => 5], 'alice')['sources'];
        self::assertNull($result['project']['reason']);
        self::assertSame('not_visible_or_missing', $result['workspaceLink']['status']);
        self::assertSame('not_checked', $result['economicDocuments']['status']);
        self::assertSame('not_checked', $result['expectedReceipts']['status'] ?? null);
    }

    public function testCustomerKeepsCommercialResultsWhenProjectAccessIsUnavailable(): void {
        [, $customer] = $this->reports(
            static fn (string $tool): array => match ($tool) {
                'customercheck_read_company' => ['company' => ['id' => 4, 'name' => 'Client', 'notes' => 'Private free text']],
                'customercheck_read_commercial_dossier' => ['sections' => [
                    'opportunities' => ['status' => 'available', 'items' => [['id' => 30, 'stage' => 'lead'], ['id' => 31, 'stage' => 'won']], 'nextOffset' => 3],
                    'proposals' => ['status' => 'available', 'items' => [['id' => 8, 'current' => ['priceStatus' => 'pending']], ['id' => 9, 'current' => ['acceptance' => ['id' => 5]]]]],
                    'activities' => ['status' => 'unavailable'],
                    'contracts' => ['status' => 'available', 'items' => [['contract' => ['id' => 11, 'status' => 'draft', 'title' => 'Draft']]]],
                ]],
                'customercheck_read_commercial_terms' => ['seriesId' => 6, 'current' => ['priceStatus' => 'agreed',
                    'billingCadence' => 'monthly', 'effectiveDateStatus' => 'unknown', 'amountCents' => 30000]],
                default => self::fail('Read from an inaccessible or unknown source ' . $tool),
            },
            static fn (string $uid, string $tool): bool => $tool !== 'customercheck_read_projectcheck_customer_link',
        );
        $result = $customer->read(['workspaceId' => 1, 'companyId' => 4], 'alice');
        self::assertArrayNotHasKey('notes', $result['company']['record']);
        $sources = $result['sources'];
        self::assertSame([30], array_column($sources['opportunities']['items'], 'id'));
        self::assertSame(3, $sources['opportunities']['nextOffset']);
        self::assertSame([8], array_column($sources['proposals']['items'], 'id'));
        self::assertSame('unavailable', $sources['activities']['status']);
        self::assertSame('https://nextcloud.test/contractcheck.page.contractShow?id=11', $sources['contracts']['items'][0]['url']);
        self::assertSame('recurring_start_unconfirmed', $sources['commercialTerms']['items'][0]['reason']);
        self::assertSame('unavailable', $sources['projects']['status']);
        self::assertArrayNotHasKey('items', $sources['projects']);
    }

    public function testCustomerProjectRelationIsVerifiedAgainBeforeReadingBudgetCheck(): void {
        [, $customer] = $this->reports(static function (string $tool, array $args): ?array {
            return match ($tool) {
                'customercheck_read_company' => ['company' => ['id' => 4]],
                'customercheck_read_commercial_dossier', 'customercheck_read_commercial_terms' => null,
                'customercheck_read_projectcheck_customer_link' => ['linkState' => 'linked', 'projectcheckCustomer' => ['id' => 17]],
                'projectcheck_search_projects' => (static function () use ($args): array {
                    self::assertSame(['query' => '', 'customerId' => 17, 'offset' => 6, 'limit' => 3], $args);
                    return ['items' => [['id' => 5]], 'nextOffset' => 7];
                })(),
                'projectcheck_read_project' => ['project' => ['id' => 5, 'customer' => ['id' => 99], 'name' => 'Another customer']],
                default => self::fail('Crossed a customer boundary through ' . $tool),
            };
        });
        $projects = $customer->read(['workspaceId' => 1, 'companyId' => 4, 'projectOffset' => 6], 'alice')['sources']['projects'];
        self::assertSame('partial', $projects['status']);
        self::assertSame([], $projects['items']);
        self::assertSame(7, $projects['nextOffset']);
    }

    public function testAPageWithOnlyExpectedPaymentsKeepsTheNativeCursor(): void {
        [$report] = $this->reports(static fn (string $tool): array => match ($tool) {
            'projectcheck_read_project' => ['project' => ['id' => 5]],
            'budgetcheck_read_project_workspace_link' => ['link' => ['id' => 13, 'projectId' => 5, 'workspaceId' => 7]],
            'budgetcheck_list_economic_documents' => ['items' => [], 'nextAfterId' => null],
            'budgetcheck_read_treasury_cash_outlook' => ['workspaceId' => 7, 'items' => [
                ['id' => 11, 'workspaceId' => 7, 'direction' => 'outflow', 'state' => 'open', 'amountMinor' => 10000],
            ], 'nextAfterId' => 11, 'hasMore' => true],
            default => self::fail('Unexpected source ' . $tool),
        });
        $receipts = $report->read(['projectId' => 5, 'receiptsLimit' => 1], 'alice')['sources']['expectedReceipts'] ?? [];
        self::assertSame('available', $receipts['status'] ?? null);
        self::assertSame([], $receipts['items']);
        self::assertSame(11, $receipts['nextAfterId']);
        self::assertTrue($receipts['hasMore']);
    }

    public function testFullyPaidIncomeIsAnAvailableEmptyPageEvenWithoutCashOutlookAccess(): void {
        [$report] = $this->reports(static fn (string $tool): array => match ($tool) {
            'projectcheck_read_project' => ['project' => ['id' => 5]],
            'budgetcheck_read_project_workspace_link' => ['link' => ['id' => 13, 'projectId' => 5, 'workspaceId' => 7]],
            'budgetcheck_list_economic_documents' => ['items' => [['id' => 12]], 'nextAfterId' => null],
            'budgetcheck_read_economic_document' => ['document' => [
                'id' => 12, 'direction' => 'income', 'totalMinor' => 1000, 'outstandingMinor' => 0,
            ]],
            default => self::fail('Unexpected source ' . $tool),
        }, static fn (string $uid, string $tool): bool => $tool !== 'budgetcheck_read_treasury_cash_outlook');
        $sources = $report->read(['projectId' => 5], 'alice')['sources'];
        $docs = $sources['economicDocuments'];
        self::assertSame('available', $docs['status']);
        self::assertSame([], $docs['items']);
        self::assertNull($docs['nextAfterId']);
        self::assertSame('unavailable', $sources['expectedReceipts']['status'] ?? null);
        self::assertArrayNotHasKey('items', $sources['expectedReceipts']);
    }

    public function testCompanyWithoutReadAccessDoesNotQueryDependentSources(): void {
        [, $report] = $this->reports(
            static fn (): never => self::fail('A denied root allowed resource reads'),
            static fn (string $uid, string $tool): bool => $tool !== 'customercheck_read_company',
        );
        $result = $report->read(['workspaceId' => 1, 'companyId' => 4], 'alice');
        self::assertSame('unavailable', $result['company']['status']);
        self::assertSame('not_checked', $result['sources']['commercialTerms']['status']);
        self::assertSame('not_checked', $result['sources']['projects']['status']);
    }

    private function reports(\Closure $read, ?\Closure $allows = null): array {
        $reader = new CheckSourceReader(static function (string $tool, array $args, string $uid) use ($read): array {
            self::assertSame('alice', $uid);
            self::assertArrayNotHasKey('confirm', $args);
            $result = $read($tool, $args);
            return $result === null ? ['isError' => true] : ['structuredContent' => $result];
        }, $allows ?? static fn (): bool => true);
        $urls = $this->createStub(IURLGenerator::class);
        $urls->method('linkToRouteAbsolute')->willReturnCallback(static fn (string $route, array $args): string =>
            'https://nextcloud.test/' . $route . '?' . http_build_query($args));
        $project = new ProjectPendingWork($reader, $urls);
        return [$project, new CustomerPendingWork($reader, $project, $urls)];
    }
}
