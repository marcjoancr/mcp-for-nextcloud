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

final class CustomerCheckAcceptedProjectLinks {
    public function __construct(private CustomerCheckAccess $access, private CustomerCheckNativeServices $native) {}

    public function read(array $args, string $uid): array {
        $this->scope($args, $uid, 'read');
        return self::nativeResult(fn (): array => $this->native->acceptedProjectLinks()->readForAcceptance(
            $args['companyId'], $args['proposalId'], $args['revision'], $args['acceptanceId'], $uid,
        ));
    }

    public function attachSnapshot(array $args, string $uid, bool $lock): array {
        $this->scope($args, $uid, 'write');
        return self::nativeResult(fn (): array => $this->native->acceptedProjectLinks()->previewAttachForWorkspace(
            $args['companyId'], $args['proposalId'], $args['revision'], $args['acceptanceId'], $args['projectId'], $uid,
        ));
    }

    public function attachApply(array $state, string $uid): array {
        $target = $state['target'];
        $link = self::nativeResult(fn (): array => $this->native->acceptedProjectLinks()->attachForWorkspace(
            $target['companyId'], $target['proposalId'], $target['revision'], $target['acceptanceId'], $target['projectId'],
            $state['previewHash'], $uid,
        ));
        return ['link' => $link];
    }

    public function detachSnapshot(array $args, string $uid, bool $lock): array {
        $this->scope($args, $uid, 'write');
        return self::nativeResult(fn (): array => $this->native->acceptedProjectLinks()->previewDetachForWorkspace(
            $args['companyId'], $args['linkId'], $args['expectedVersion'], $args['reason'], $uid,
        ));
    }

    public function detachApply(array $state, string $uid): array {
        $target = $state['target'];
        $link = self::nativeResult(fn (): array => $this->native->acceptedProjectLinks()->detachForWorkspace(
            $target['companyId'], $target['linkId'], $target['expectedVersion'], $target['reason'], $state['previewHash'], $uid,
        ));
        return ['link' => $link];
    }

    public function authorizeAttach(array $args, string $uid, array $refs): void {
        $this->scope($args, $uid, 'write');
        if (isset($refs['customercheck_accepted_project_link_id'])) {
            $link = $this->authorizedLink($args, $uid, $refs['customercheck_accepted_project_link_id']);
            foreach (['proposalId', 'revision', 'acceptanceId', 'projectId'] as $key) {
                if ($link[$key] !== $args[$key]) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
        }
    }

    public function authorizeDetach(array $args, string $uid, array $refs): void {
        $this->scope($args, $uid, 'write');
        if (($refs['customercheck_accepted_project_link_id'] ?? $args['linkId']) !== $args['linkId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->authorizedLink($args, $uid, $args['linkId']);
    }

    public static function references(array $result): array {
        $link = $result['link'];
        return ['customercheck_company_id' => $link['companyId'], 'customercheck_proposal_id' => $link['proposalId'],
            'customercheck_proposal_acceptance_id' => $link['acceptanceId'], 'customercheck_accepted_project_link_id' => $link['id']];
    }

    private function scope(array $args, string $uid, string $operation): void {
        $this->access->workspace($uid, $args['workspaceId'], $operation);
        $this->access->company($args['workspaceId'], $args['companyId']);
    }

    private function authorizedLink(array $args, string $uid, int $linkId): array {
        $link = self::nativeResult(fn (): array => $this->native->acceptedProjectLinks()->readForWorkspace($args['companyId'], $linkId, $uid));
        if ($link['workspaceId'] !== $args['workspaceId'] || ($link['crmCustomerLinkMatches'] ?? true) === false
            || ($link['projectDetailsVisible'] ?? true) === false) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $link;
    }

    private static function nativeResult(Closure $operation): array {
        try {
            return CustomerCheckErrors::run($operation);
        } catch (ToolFailure|\InvalidArgumentException $failure) {
            throw new BeforeEffectFailure($failure->getMessage());
        }
    }
}
