<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\TourCheck\Access\TourCheckAccess;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckErrors;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckNativeServices;
use OCA\Mcp\Modules\Check\TourCheck\Tools\CreateIncident;

/** Reservation is durable before invoking native create, which can run Flow and critical alerts. */
final class TourCheckIncidentSubmission {
    public const TOOL = 'tourcheck_create_incident';
    private const CATEGORIES = ['security', 'damage', 'safety', 'maintenance', 'customer', 'threshold', 'checklist', 'other'];
    private const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    public function __construct(
        private TourCheckAccess $access,
        private TourCheckNativeServices $native,
        private PlanState $states,
        private OperationJournal $journal,
        private Closure $freshGrant,
    ) {}

    public function plan(array $arguments, string $uid): array {
        $this->assertGrant($uid);
        $state = $this->snapshot($arguments, $uid);
        $state['plan_state'] = $this->states->of(self::TOOL, $uid, $state);
        return $this->journal->plan(self::TOOL, $uid, $arguments, $state);
    }

    public function execute(array $arguments, string $uid): array {
        PlanState::require($arguments);
        $this->assertGrant($uid);
        $state = $this->snapshot($arguments, $uid);
        if (!PlanState::matches($this->states->of(self::TOOL, $uid, $state), $arguments)) {
            throw new PlanChanged($this->plan($arguments, $uid));
        }
        $cid = hash('sha256', (string)$arguments['operation_id']);
        $result = $this->journal->execute(self::TOOL, $uid, $arguments, function () use ($arguments, $state, $uid, $cid): array {
            $this->assertGrant($uid);
            $freshState = $this->snapshot($arguments, $uid);
            if (!PlanState::matches($this->states->of(self::TOOL, $uid, $freshState), $arguments)) {
                throw new PlanChanged($this->plan($arguments, $uid));
            }
            // This checkpoint is durable before the native service can commit, emit Flow, or alert supervisors.
            $this->journal->checkpoint(['native_write_started' => true, 'client_incident_id' => $cid,
                'tourcheck_site_id' => $state['siteId']]);
            $incident = TourCheckErrors::run(fn () => $this->native->incidentService()->create($state['siteId'], [
                'client_incident_id' => $cid,
                'round_id' => $state['roundId'] ?? null,
                'category' => $state['category'], 'severity' => $state['severity'],
                'note' => $state['note'],
            ], $uid));
            $this->journal->checkpoint(['tourcheck_incident_id' => (int)$incident->getId()]);
            return ['incident' => ['id' => (int)$incident->getId(), 'siteId' => $state['siteId'],
                'category' => $state['category'], 'severity' => $state['severity'], 'status' => 'open']];
        }, function (array $receipt) use ($arguments, $uid): void {
            $this->assertGrant($uid);
            $this->access->assertAppAccess($uid);
            $refs = $this->journal->privateResources($uid, $receipt['operation_id']);
            if (isset($refs['tourcheck_site_id'])) {
                TourCheckErrors::run(fn () => $this->native->sites()->getVisible((int)$refs['tourcheck_site_id']));
            } else {
                $this->snapshot($arguments, $uid);
            }
        });
        if (!isset($result['incident'])) {
            $receiptId = $result['operation']['operation_id'] ?? $arguments['operation_id'];
            $refs = $this->journal->privateResources($uid, $receiptId);
            $found = null;
            if (isset($refs['client_incident_id'])) {
                $candidate = $this->native->incidents()->findByClientId($refs['client_incident_id']);
                if ($candidate !== null) {
                    TourCheckErrors::run(fn () => $this->native->sites()->getVisible((int)$candidate->getSiteId()));
                    $found = (int)$candidate->getId();
                }
            }
            $result['reconciliation'] = ['nativeIncidentFound' => $found !== null, 'incidentId' => $found,
                'message' => $found !== null
                    ? 'The incident exists. Flow or supervisor notification delivery is unknown; do not retry this operation.'
                    : 'The incident could not be verified. Flow or supervisor notification outcome is unknown; do not retry this operation.'];
        }
        return $result;
    }

    private function snapshot(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        return TourCheckErrors::run(function () use ($arguments): array {
            $site = $this->native->sites()->getVisible($arguments['siteId']);
            $roundId = null;
            if (isset($arguments['roundId'])) {
                $round = $this->native->rounds()->getVisible($arguments['roundId']);
                if ((int)$round->getSiteId() !== (int)$site->getId()) {
                    throw new \OCA\Mcp\Mcp\Tools\Results\ToolFailure(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::NOT_FOUND);
                }
                $roundId = (int)$round->getId();
            }
            $note = trim($arguments['note']);
            if (!in_array($arguments['category'], self::CATEGORIES, true)
                || !in_array($arguments['severity'], self::SEVERITIES, true) || $note === '') {
                throw new \InvalidArgumentException('Choose a valid incident category, severity and note.');
            }
            return ['siteId' => (int)$site->getId(), 'roundId' => $roundId,
                'category' => $arguments['category'], 'severity' => $arguments['severity'], 'note' => $note];
        });
    }

    private function assertGrant(string $uid): void {
        if (!(($this->freshGrant)(CreateIncident::definition()->toArray(), $uid))) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
    }
}
