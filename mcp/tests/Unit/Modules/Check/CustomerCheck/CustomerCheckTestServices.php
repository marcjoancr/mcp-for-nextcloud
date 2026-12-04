<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\CustomerCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

final class CustomerCheckTestServices {
    public int $creates = 0;
    public int $links = 0;
    public int $projectChecks = 0;
    public bool $projectAllowed = true;
    public bool $projectAppAllowed = true;
    public bool $revokeProjectAppAfterLink = false;
    public string $projectVersion = '2.0.108';
    public CustomerCheckTestEntity $company;

    public function __construct(private bool $allowed, private string $role) {
        $this->company = new CustomerCheckTestEntity(['id' => 10, 'workspaceId' => 7, 'name' => 'Visible', 'website' => null]);
    }

    public function service(string $class): object {
        return $this;
    }

    public function canUseApp(string $uid): bool {
        return $uid === 'alice' && $this->allowed;
    }

    public function assertCapability(string $uid, int $workspace, string $capability, bool $remember): void {
        if ($uid !== 'alice' || $workspace !== 7 || $remember || ($capability === 'write' && $this->role === 'viewer')) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function requireWorkspace(int $id): CustomerCheckTestEntity {
        return new CustomerCheckTestEntity(['id' => $id, 'name' => 'Commercial']);
    }

    public function lockRow(int $id): bool {
        return true;
    }

    public function get(int $id): CustomerCheckTestEntity {
        return match ($id) {
            11 => new CustomerCheckTestEntity(['id' => 11, 'companyId' => 10, 'name' => 'Contact']),
            12 => new CustomerCheckTestEntity(['id' => 12, 'companyId' => 10, 'title' => 'Deal', 'stage' => 'lead']),
            13 => new CustomerCheckTestEntity(['id' => 13, 'companyId' => 10, 'title' => 'Activity']),
            18 => new CustomerCheckTestEntity(['id' => 18, 'workspaceId' => 9, 'name' => 'Private']),
            default => $this->company,
        };
    }

    public function create(array $data, string $actor): CustomerCheckTestEntity {
        $this->creates++;
        return new CustomerCheckTestEntity(['id' => 22, 'updatedAt' => new \DateTime('2026-12-03T11:00:00Z')] + $data);
    }

    public function projectWriteAvailable(): bool {
        return true;
    }

    public function createOrLinkPcCustomer(int $companyId, string $actorUid, ?int $existingPcCustomerId, ?string $updatedAtPrecondition, ?string $idempotencyKey = null): array {
        if ($companyId !== 10 || $actorUid !== 'alice' || $existingPcCustomerId !== 31 || $updatedAtPrecondition !== '2026-12-03T11:00:00+00:00' || $idempotencyKey !== null) {
            throw new \RuntimeException('Unexpected ProjectCheck link request.');
        }
        $this->links++;
        $this->company->fields['pcCustomerId'] = 31;
        if ($this->revokeProjectAppAfterLink) {
            $this->projectAppAllowed = false;
        }
        return ['company' => $this->company, 'pcCustomerId' => 31, 'created' => false];
    }

    public function ensureLink(object $request): object {
        $this->projectChecks++;
        $allowed = $this->projectAllowed
            && ($request->actorUid ?? null) === 'alice'
            && ($request->crmCompanyId ?? null) === 10
            && ($request->existingPcCustomerId ?? null) === 31;
        return (object)[
            'ok' => $allowed,
            'data' => $allowed ? ['pcCustomerId' => 31, 'created' => false] : null,
        ];
    }
}

final class CustomerCheckTestEntity {
    public function __construct(public array $fields) {}

    public function isArchived(): bool {
        return false;
    }

    public function __call(string $method, array $arguments): mixed {
        return $this->fields[lcfirst(substr($method, 3))] ?? match ($method) {
            'getSlug' => 'visible-company',
            'getUpdatedAt' => new \DateTime('2026-12-03T11:00:00Z'),
            default => null,
        };
    }
}
