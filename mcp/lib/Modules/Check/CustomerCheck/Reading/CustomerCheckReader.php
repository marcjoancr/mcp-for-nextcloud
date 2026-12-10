<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Reading;

use Closure;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckDate;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckErrors;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckRecords;

final class CustomerCheckReader {
    public function __construct(private CustomerCheckAccess $access, private CustomerCheckNativeServices $native) {}

    public function listWorkspaces(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        return ['workspaces' => CustomerCheckErrors::run(fn (): array => $this->native->workspaces()->listVisibleSummaries($uid))];
    }

    public function searchCompanies(array $args, string $uid): array {
        return $this->list('company', fn (): object => $this->native->companies(), $args, $uid, hidePrivateCompanyFields: true);
    }

    public function readCompany(array $args, string $uid): array {
        $workspaceId = $args['workspaceId'];
        $this->access->workspace($uid, $workspaceId, 'read');
        return CustomerCheckErrors::run(fn (): array => [
            'company' => CustomerCheckRecords::project('company', $this->access->company($workspaceId, $args['companyId'])),
        ]);
    }

    public function listContacts(array $args, string $uid): array {
        return $this->list('contact', fn (): object => $this->native->contacts(), $args, $uid);
    }

    public function listDeals(array $args, string $uid): array {
        return $this->list('deal', fn (): object => $this->native->deals(), $args, $uid);
    }

    public function listActivities(array $args, string $uid): array {
        return $this->list('activity', fn (): object => $this->native->activities(), $args, $uid);
    }

    public function listAgreements(array $args, string $uid): array {
        return $this->list('agreement', fn (): object => $this->native->agreements(), $args, $uid);
    }

    public function readAgreement(array $args, string $uid): array {
        $workspaceId = $args['workspaceId'];
        $this->access->workspace($uid, $workspaceId, 'read');
        return CustomerCheckErrors::run(function () use ($args, $workspaceId): array {
            $company = $this->access->company($workspaceId, $args['companyId']);
            $agreement = $this->native->agreements()->get($args['agreementId']);
            if ((int)$agreement->getCompanyId() !== (int)$company->getId()) {
                throw new \OCA\Mcp\Mcp\Tools\Results\ToolFailure(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::NOT_FOUND);
            }
            return ['agreement' => CustomerCheckRecords::project('agreement', $agreement)];
        });
    }

    /** @param Closure():object $service */
    private function list(string $kind, Closure $service, array $args, string $uid, bool $hidePrivateCompanyFields = false): array {
        $workspaceId = $args['workspaceId'];
        $this->access->workspace($uid, $workspaceId, 'read');
        return CustomerCheckErrors::run(function () use ($kind, $service, $args, $workspaceId, $hidePrivateCompanyFields): array {
            $companyId = $args['companyId'] ?? null;
            if ($companyId !== null) {
                $this->access->company($workspaceId, $companyId);
            }

            $filters = ['workspaceId' => $workspaceId];
            if ($companyId !== null) {
                $filters['companyId'] = $companyId;
            }
            if (isset($args['query'])) {
                $filters['search'] = trim($args['query']);
            }
            foreach (['status', 'stage', 'openOnly'] as $name) {
                if (isset($args[$name])) {
                    $filters[$name] = $args[$name];
                }
            }
            if (isset($args['dueOnOrBefore'])) {
                $filters['dueBefore'] = CustomerCheckDate::parse($args['dueOnOrBefore']);
            }

            $limit = $args['limit'] ?? 20;
            $offset = $args['offset'] ?? 0;
            $rows = $service()->search($filters, $limit + 1, $offset);
            $items = array_map(static function (object $row) use ($kind, $hidePrivateCompanyFields): array {
                $record = CustomerCheckRecords::project($kind, $row);
                if ($hidePrivateCompanyFields) {
                    unset($record['notes'], $record['vatId'], $record['addrStreet']);
                }
                return $record;
            }, array_slice($rows, 0, $limit));

            return [
                'workspaceId' => $workspaceId,
                'items' => $items,
                'nextOffset' => count($rows) > $limit && $offset + $limit <= 10000 ? $offset + $limit : null,
            ];
        });
    }
}
