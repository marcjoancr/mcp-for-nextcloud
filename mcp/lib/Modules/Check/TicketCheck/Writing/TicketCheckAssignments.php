<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;

/** Assigns an accessible ticket through TicketCheck's locked native workflow. */
final class TicketCheckAssignments {
    /** @param Closure(array<string,mixed>,string):bool $freshGrant */
    public function __construct(
        private PlanState $states,
        private OperationJournal $journal,
        private TicketCheckAccess $access,
        private TicketCheckNativeServices $native,
        private Closure $freshGrant,
    ) {}

    public function preview(ToolDefinition $tool, array $arguments, string $uid): array {
        $this->assertGrant($tool, $uid);
        return $this->plan($tool, $arguments, $uid, $this->snapshot($arguments, $uid));
    }

    public function execute(ToolDefinition $tool, array $arguments, string $uid): array {
        PlanState::require($arguments);
        $this->assertGrant($tool, $uid);
        $this->snapshot($arguments, $uid);
        $result = $this->journal->execute($tool->name, $uid, $arguments, function () use ($tool, $arguments, $uid): array {
            $this->assertGrant($tool, $uid);
            $state = BeforeEffectFailure::preflight(fn () => $this->snapshot($arguments, $uid));
            $this->assertMatches($tool, $arguments, $uid, $state);
            $ticketId = $state['target']['ticketId'];
            $assigneeUid = $state['assignment']['assigneeUid'];
            // Admission is durable before TicketCheck performs its native DB write and notifications.
            $this->journal->checkpoint(['ticketcheck_ticket_id' => $ticketId]);
            $ticket = $this->native->ticketService()->assignTicket(
                $ticketId,
                $assigneeUid,
                function (object $lockedTicket) use ($tool, $arguments, $uid, $ticketId): void {
                    if ((int)$lockedTicket->getId() !== $ticketId) {
                        throw new BeforeEffectFailure(ToolFailure::NOT_FOUND);
                    }
                    $this->assertGrant($tool, $uid);
                    BeforeEffectFailure::preflight(fn () => $this->access->assertAssignmentTarget($uid, $lockedTicket));
                    $state = BeforeEffectFailure::preflight(fn () => $this->assignmentState($arguments, $lockedTicket));
                    $this->assertMatches($tool, $arguments, $uid, $state);
                },
            );
            try {
                $this->native->activityEvents()->logTicketAssigned($uid, $ticket, $assigneeUid);
            } catch (\Throwable) {
                // The native route treats activity telemetry as best effort after assignment.
            }
            return ['ticket' => [
                'ticketId' => (int)$ticket->getId(),
                'number' => (string)$ticket->getTicketNumber(),
                'assigneeUid' => $assigneeUid,
                'status' => (string)$ticket->getStatus(),
            ]];
        }, function () use ($arguments, $uid): void {
            $this->snapshot($arguments, $uid);
        });
        $operationId = $result['operation']['operation_id'] ?? null;
        if (is_string($operationId)) {
            $refs = $this->journal->privateResources($uid, $operationId);
            $ticketId = $refs['ticketcheck_ticket_id'] ?? null;
            if (is_int($ticketId) && $ticketId > 0) {
                $result['operation']['resource_refs'] = ['ticket_id' => $ticketId];
            }
        }
        return $result;
    }

    private function snapshot(array $arguments, string $uid): array {
        return $this->assignmentState($arguments, $this->access->assignmentTarget($uid, $arguments['ticketId']));
    }

    private function assignmentState(array $arguments, object $ticket): array {
        $assigneeUid = trim($arguments['assigneeUid']);
        if ($assigneeUid === '') {
            throw new \InvalidArgumentException('assigneeUid cannot be empty.');
        }
        $validation = $this->native->userValidation()->validateUserForAssignment($assigneeUid, (int)$ticket->getProjectId());
        if (($validation['valid'] ?? false) !== true) {
            throw new \InvalidArgumentException('Invalid assignee: ' . (string)($validation['reason'] ?? 'not assignable'));
        }
        return [
            'target' => [
                'requestedTicketId' => $arguments['ticketId'],
                'ticketId' => (int)$ticket->getId(),
                'number' => (string)$ticket->getTicketNumber(),
                'title' => (string)$ticket->getTitle(),
                'currentAssigneeUid' => $ticket->getAssignedTo(),
                'currentStatus' => (string)$ticket->getStatus(),
            ],
            'assignment' => ['assigneeUid' => $assigneeUid],
            'notifications' => ['assigneeEmail' => true, 'companion' => true],
        ];
    }

    private function assertMatches(ToolDefinition $tool, array $arguments, string $uid, array $state): void {
        if (!PlanState::matches($this->states->of($tool->name, $uid, ['action' => $tool->name] + $state), $arguments)) {
            throw new PlanChanged($this->plan($tool, $arguments, $uid, $state));
        }
    }

    private function plan(ToolDefinition $tool, array $arguments, string $uid, array $state): array {
        $state = ['action' => $tool->name] + $state;
        $state[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $state);
        return $this->journal->plan($tool->name, $uid, $arguments, $state);
    }

    private function assertGrant(ToolDefinition $tool, string $uid): void {
        if (!($this->freshGrant)($tool->toArray(), $uid)) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
    }
}
