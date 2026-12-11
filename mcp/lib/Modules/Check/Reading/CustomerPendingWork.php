<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Reading;

use OCP\IURLGenerator;

final class CustomerPendingWork {
    private const COMPANY = 'customercheck_read_company';
    private const DOSSIER = 'customercheck_read_commercial_dossier';
    private const TERMS = 'customercheck_read_commercial_terms';
    private const CUSTOMER_LINK = 'customercheck_read_projectcheck_customer_link';
    private const PROJECT_SEARCH = 'projectcheck_search_projects';
    private const DOSSIER_SECTIONS = ['opportunities', 'activities', 'proposals', 'contracts'];

    public function __construct(
        private CheckSourceReader $reader,
        private ProjectPendingWork $projects,
        private IURLGenerator $urls,
    ) {}

    public function read(array $args, string $uid): array {
        $scope = ['workspaceId' => $args['workspaceId'], 'companyId' => $args['companyId']];
        $company = $this->reader->readAllowed(self::COMPANY, $scope, $uid)['company'] ?? null;
        if (($company['id'] ?? null) !== $scope['companyId']) {
            return $scope + ['company' => ['tool' => self::COMPANY, 'status' => 'unavailable'],
                'sources' => array_fill_keys([...self::DOSSIER_SECTIONS, 'commercialTerms', 'projects'], ['status' => 'not_checked'])];
        }
        $url = $this->urls->linkToRouteAbsolute('customercheck.page.companyDetail', ['id' => $company['id'], 'workspaceId' => $scope['workspaceId']]);
        $record = array_intersect_key($company, array_flip(['id', 'name', 'status']));
        $dossier = $this->reader->readAllowed(self::DOSSIER, $scope + array_intersect_key($args, array_flip([
            'limit', 'dealOffset', 'activityOffset', 'proposalBeforeId', 'contractBeforeId',
        ])), $uid)['sections'] ?? [];
        $sources = [];
        foreach (self::DOSSIER_SECTIONS as $name) {
            $sources[$name] = $this->dossierSection($name, $dossier[$name] ?? [], $url, $scope);
        }
        $sources['commercialTerms'] = $this->terms($scope, $uid, $url);
        $sources['projects'] = $this->customerProjects($scope, $args, $uid);
        return $scope + ['company' => ['tool' => self::COMPANY, 'status' => 'available', 'record' => $record + ['url' => $url]], 'sources' => $sources];
    }

    private function terms(array $scope, string $uid, string $url): array {
        $terms = $this->reader->readAllowed(self::TERMS, $scope + ['limit' => 1], $uid);
        if ($terms === null) {
            return ['tool' => self::TERMS, 'status' => 'unavailable'];
        }
        $version = $terms['current'] ?? [];
        $items = [];
        if (isset($terms['seriesId']) && in_array($version['priceStatus'] ?? null, ['agreed', 'free'], true)
            && in_array($version['billingCadence'] ?? null, ['monthly', 'annual'], true)
            && in_array($version['effectiveDateStatus'] ?? null, ['unknown', 'provisional'], true)) {
            $items[] = [
                'id' => $terms['seriesId'], 'revisionId' => $version['id'] ?? null,
                'reason' => 'recurring_start_unconfirmed', 'url' => $url,
                'recordUrl' => $this->urls->linkToRouteAbsolute('customercheck.commercial_terms_api.show', $scope),
            ] + array_intersect_key($version, array_flip([
                'amountCents', 'currencyCode', 'billingCadence', 'effectiveDateStatus', 'effectiveDate',
            ]));
        }
        return ['tool' => self::TERMS, 'status' => 'available', 'items' => $items];
    }

    private function customerProjects(array $scope, array $args, string $uid): array {
        $link = $this->reader->readAllowed(self::CUSTOMER_LINK, $scope, $uid);
        $linkState = $link['linkState'] ?? 'unavailable';
        $customerId = $link['projectcheckCustomer']['id'] ?? null;
        if ($linkState !== 'linked' || !is_int($customerId) || $customerId < 1) {
            return ['tool' => self::CUSTOMER_LINK, 'status' => $linkState === 'linked' ? 'unavailable' : $linkState];
        }
        $page = $this->reader->readAllowed(self::PROJECT_SEARCH, [
            'query' => '', 'customerId' => $customerId,
            'offset' => $args['projectOffset'] ?? 0, 'limit' => $args['projectLimit'] ?? 3,
        ], $uid);
        if ($page === null) {
            return ['tool' => self::PROJECT_SEARCH, 'status' => 'unavailable'];
        }
        $items = [];
        $partial = false;
        foreach ($page['items'] as $project) {
            $result = $this->projects->read([
                'projectId' => $project['id'],
                'documentsLimit' => $args['documentsLimit'] ?? 5, 'receiptsLimit' => $args['receiptsLimit'] ?? 5,
            ], $uid, $customerId);
            if ($result['sources']['project']['status'] !== 'available') {
                $partial = true;
                continue;
            }
            $items[] = $result;
        }
        return [
            'tool' => self::PROJECT_SEARCH, 'detailTool' => 'projectcheck_read_project',
            'status' => $partial ? 'partial' : 'available',
            'detailStatus' => $partial ? 'not_visible_or_unavailable' : 'available',
            'items' => $items, 'nextOffset' => $page['nextOffset'], 'hasMore' => $page['hasMore'] ?? $page['nextOffset'] !== null,
        ];
    }

    private function dossierSection(string $name, array $section, string $url, array $scope): array {
        if (($section['status'] ?? null) !== 'available') {
            return ['tool' => self::DOSSIER, 'status' => 'unavailable'];
        }
        $items = [];
        foreach ($section['items'] as $row) {
            $item = match ($name) {
                'opportunities' => self::opportunity($row),
                'activities' => self::activity($row),
                'proposals' => $this->proposal($row, $scope),
                'contracts' => $this->contract($row['contract']),
            };
            if ($item !== null) {
                $items[] = $item + ['url' => $url];
            }
        }
        return ['tool' => self::DOSSIER, 'status' => 'available', 'items' => $items] + array_intersect_key($section,
            array_flip(['nextOffset', 'nextBeforeId', 'hasMore', 'coverage']));
    }

    private static function opportunity(array $row): ?array {
        if (in_array($row['stage'], ['won', 'lost'], true)) {
            return null;
        }
        return ['id' => $row['id'], 'reason' => 'opportunity_open'] + array_intersect_key($row,
            array_flip(['title', 'stage', 'valueCents', 'currencyCode', 'expectedClose']));
    }

    private static function activity(array $row): ?array {
        if (($row['doneAt'] ?? null) !== null || ($row['isDone'] ?? false)) {
            return null;
        }
        return ['id' => $row['id'], 'reason' => 'activity_pending'] + array_intersect_key($row,
            array_flip(['title', 'type', 'dueDate', 'assigneeUserId']));
    }

    private function proposal(array $row, array $scope): ?array {
        $version = $row['current'];
        if (isset($version['acceptance'])) {
            return null;
        }
        return [
            'id' => $row['id'], 'revision' => $row['currentRevision'] ?? null, 'reason' => 'proposal_acceptance_unrecorded',
            'recordUrl' => $this->urls->linkToRouteAbsolute('customercheck.commercial_proposal_api.show', $scope + ['proposalId' => $row['id']]),
        ] + array_intersect_key($version, array_flip(['priceStatus', 'pricingModel', 'amountMinor', 'currencyCode', 'currencyDecimals', 'validUntil']));
    }

    private function contract(array $contract): ?array {
        $deadline = $contract['deadline']['cancelBy'] ?? $contract['endDate'] ?? null;
        if ($contract['status'] !== 'draft' && ($contract['status'] !== 'active' || $deadline === null)) {
            return null;
        }
        return [
            'id' => $contract['id'], 'reason' => $contract['status'] === 'draft' ? 'contract_draft' : 'contract_deadline',
            'dueDate' => $deadline, 'url' => $this->urls->linkToRouteAbsolute('contractcheck.page.contractShow', ['id' => $contract['id']]),
        ] + array_intersect_key($contract, array_flip(['title', 'status']));
    }
}
