<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckErrors;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;

/** CRM-scoped adapter for commercial proposal relationships. */
final class CustomerCheckDossierLinks {
    public function __construct(private CustomerCheckAccess $access, private CustomerCheckNativeServices $native) {}

    /** @return array{items:list<array<string,mixed>>,nextBeforeId:?int,hasMore:bool} */
    public function listForCompany(array $args, string $uid, string $kind, ?int $beforeId = null, int $limit = 50): array {
        $this->scope($args, $uid, 'read');
        if ($kind === 'contract' && !$this->native->supportsDossierContracts()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if (!in_array($kind, ['opportunity', 'project', 'contract'], true) || $limit < 1 || $limit > 100 || ($beforeId !== null && $beforeId < 1)) {
            throw new \InvalidArgumentException('A valid dossier-link kind and page are required.');
        }
        $native = $this->native->dossierLinks();
        $result = self::nativeResult(fn (): array => $kind === 'project'
            ? $native->listProjectLinksForCompany($args['companyId'], $uid, $beforeId, $limit)
            : $native->listForCompany($args['companyId'], $uid, $kind, $beforeId, $limit));
        if (!is_array($result['items'] ?? null)) {
            throw new BeforeEffectFailure('CustomerCheck returned an invalid dossier-link page.');
        }
        return $result;
    }

    public function readForAudit(array $args, string $uid): array {
        $this->scope($args, $uid, 'read');
        if ($args['kind'] === 'contract' && !$this->native->supportsDossierContracts()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $link = $this->authorizedLink($args, $uid, $args['linkId']);
        if ($link['kind'] !== $args['kind']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $link;
    }

    public function attachSnapshot(array $args, string $uid, bool $lock): array {
        $this->scope($args, $uid, 'write');
        $edge = self::edge($args);
        return self::nativeResult(fn (): array => $this->native->dossierLinks()->previewAttach($args['companyId'], $edge, $uid));
    }

    public function attachOpportunitySnapshot(array $args, string $uid, bool $lock): array {
        return $this->attachSnapshot($args + ['kind' => 'opportunity'], $uid, $lock);
    }

    public function attachContractSnapshot(array $args, string $uid, bool $lock): array {
        return $this->attachSnapshot($args + ['kind' => 'contract'], $uid, $lock);
    }

    public function attachApply(array $state, string $uid): array {
        $target = $state['target'];
        $link = self::nativeResult(fn (): array => $this->native->dossierLinks()->attach(
            $target['companyId'], self::edge($target), $state['previewHash'], $uid,
        ));
        return ['link' => $link];
    }

    public function detachSnapshot(array $args, string $uid, bool $lock): array {
        $this->scope($args, $uid, 'write');
        return self::nativeResult(fn (): array => $this->native->dossierLinks()->previewDetach(
            $args['companyId'], $args['linkId'], $args['expectedVersion'], $args['reason'], $uid,
        ));
    }

    public function detachOpportunitySnapshot(array $args, string $uid, bool $lock): array {
        return self::requireKind($this->detachSnapshot($args, $uid, $lock), 'opportunity');
    }

    public function detachContractSnapshot(array $args, string $uid, bool $lock): array {
        return self::requireKind($this->detachSnapshot($args, $uid, $lock), 'contract');
    }

    public function detachApply(array $state, string $uid): array {
        $target = $state['target'];
        $link = self::nativeResult(fn (): array => $this->native->dossierLinks()->detach(
            $target['companyId'], $target['linkId'], $target['expectedVersion'], $target['reason'], $state['previewHash'], $uid,
        ));
        return ['link' => $link];
    }

    /** Re-authorize the newly-created identity before returning a replay receipt. */
    public function authorizeAttach(array $args, string $uid, array $refs): void {
        $this->scope($args, $uid, 'write');
        if (isset($refs['customercheck_dossier_link_id'])) {
            $link = $this->authorizedLink($args, $uid, $refs['customercheck_dossier_link_id']);
            $expected = self::edge($args);
            foreach ($expected as $key => $value) {
                if (($link[$key] ?? null) !== $value) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
            $currentRefs = self::references(['link' => $link]);
            foreach ($refs as $key => $value) {
                if (($currentRefs[$key] ?? null) !== $value) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
        }
    }

    public function authorizeAttachOpportunity(array $args, string $uid, array $refs): void {
        $this->authorizeAttach($args + ['kind' => 'opportunity'], $uid, $refs);
    }

    public function authorizeAttachContract(array $args, string $uid, array $refs): void {
        $this->authorizeAttach($args + ['kind' => 'contract'], $uid, $refs);
    }

    public function authorizeDetach(array $args, string $uid, array $refs): void {
        $this->scope($args, $uid, 'write');
        if (($refs['customercheck_dossier_link_id'] ?? $args['linkId']) !== $args['linkId']
            || (isset($refs['customercheck_company_id']) && $refs['customercheck_company_id'] !== $args['companyId'])) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $link = $this->authorizedLink($args, $uid, $args['linkId']);
        $expectedKind = $args['_kind'] ?? null;
        if ($expectedKind !== null && ($link['kind'] ?? null) !== $expectedKind) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if ($refs !== []) {
            $currentRefs = self::references(['link' => $link]);
            foreach ($refs as $key => $value) {
                if (($currentRefs[$key] ?? null) !== $value) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
        }
    }

    public function authorizeDetachOpportunity(array $args, string $uid, array $refs): void {
        $this->authorizeDetach($args + ['_kind' => 'opportunity'], $uid, $refs);
    }

    public function authorizeDetachContract(array $args, string $uid, array $refs): void {
        $this->authorizeDetach($args + ['_kind' => 'contract'], $uid, $refs);
    }

    /** @return array<string,int> Private journal identities; CheckLocalWrite filters by customercheck_. */
    public static function references(array $result): array {
        $link = $result['link'] ?? [];
        $refs = [
            'customercheck_company_id' => $link['companyId'] ?? null,
            'customercheck_commercial_proposal_id' => $link['proposalId'] ?? null,
            'customercheck_dossier_link_id' => $link['id'] ?? null,
            // String-valued link kinds are journaled as a stable integer discriminator.
            'customercheck_dossier_link_kind' => isset($link['kind']) ? self::kindCode($link['kind']) : null,
        ];
        if (($link['kind'] ?? null) === 'opportunity') {
            $refs['customercheck_deal_id'] = $link['dealId'] ?? null;
        } elseif (($link['kind'] ?? null) === 'contract') {
            $refs['customercheck_commercial_proposal_revision'] = $link['revision'] ?? null;
            $refs['customercheck_proposal_acceptance_id'] = $link['acceptanceId'] ?? null;
            $refs['customercheck_contract_id'] = $link['contractId'] ?? null;
        } else {
            throw new \LogicException('CustomerCheck did not return a supported dossier-link kind.');
        }
        foreach ($refs as $key => $value) {
            if (!is_int($value) || $value < 1) {
                throw new \LogicException('CustomerCheck did not return a valid dossier-link identity: ' . $key);
            }
        }
        return $refs;
    }

    private function scope(array $args, string $uid, string $operation): void {
        $this->access->workspace($uid, $args['workspaceId'], $operation);
        $this->access->company($args['workspaceId'], $args['companyId']);
        if (!$this->native->supportsDossierLinks()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    private function authorizedLink(array $args, string $uid, int $linkId): array {
        $link = self::nativeResult(fn (): array => $this->native->dossierLinks()->readLink($args['companyId'], $linkId, $uid));
        if (($link['companyId'] ?? null) !== $args['companyId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $link;
    }

    private static function edge(array $args): array {
        $edge = ['proposalId' => $args['proposalId'], 'kind' => $args['kind']];
        if ($args['kind'] === 'opportunity') {
            $edge['dealId'] = $args['dealId'];
        } elseif ($args['kind'] === 'contract') {
            $edge += ['revision' => $args['revision'], 'acceptanceId' => $args['acceptanceId'], 'contractId' => $args['contractId']];
        } else {
            throw new \InvalidArgumentException('A supported commercial dossier-link kind is required.');
        }
        return $edge;
    }

    private static function kindCode(string $kind): int {
        return match ($kind) {
            'opportunity' => 1,
            'contract' => 2,
            default => throw new \LogicException('CustomerCheck returned an unsupported dossier-link kind.'),
        };
    }

    private static function requireKind(array $plan, string $kind): array {
        if (($plan['target']['edge']['kind'] ?? null) !== $kind) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $plan;
    }

    private static function nativeResult(Closure $operation): array {
        try {
            return CustomerCheckErrors::run($operation);
        } catch (ToolFailure|\InvalidArgumentException $failure) {
            throw new BeforeEffectFailure($failure->getMessage());
        }
    }
}
