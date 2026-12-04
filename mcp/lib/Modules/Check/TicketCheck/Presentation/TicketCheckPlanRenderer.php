<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class TicketCheckPlanRenderer {
    public static function assignTicket(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $assignment = $plan['assignment'] ?? [];
        if (!isset($target['number'], $target['title'], $assignment['assigneeUid'])
            || !is_string($target['number']) || !is_string($target['title']) || !is_string($assignment['assigneeUid'])) {
            return null;
        }
        return implode("\n\n", [
            'Assign ' . PlanText::inline($target['number']) . ' · ' . PlanText::quoted($target['title']),
            'Current assignee · ' . PlanText::inline((string)($target['currentAssigneeUid'] ?? 'unassigned')),
            'New assignee · ' . PlanText::inline($assignment['assigneeUid']),
            'Status · ' . PlanText::inline((string)($target['currentStatus'] ?? ''))
                . (($target['currentStatus'] ?? null) === 'new' ? ' → in progress.' : '.'),
            'Native effects · TicketCheck may send an assignment email and companion notification.',
        ]);
    }

    public static function createCustomerSupportTicket(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $ticket = $plan['ticket'] ?? [];
        if (!isset($target['companyName'], $target['ticketCustomerName'], $ticket['title'], $ticket['description'])
            || !is_string($target['companyName']) || !is_string($target['ticketCustomerName'])
            || !is_string($ticket['title']) || !is_string($ticket['description'])) {
            return null;
        }
        return implode("\n\n", [
            'Create a TicketCheck support ticket for CustomerCheck company ' . PlanText::quoted($target['companyName']),
            'TicketCheck customer · ' . PlanText::quoted($target['ticketCustomerName']),
            'Ticket · ' . PlanText::quoted($ticket['title']) . ' (' . PlanText::inline($ticket['priority']) . ')',
            'Description · ' . PlanText::quoted($ticket['description']),
            'Customer notification · disabled.',
        ]);
    }

    public static function createTicket(array $plan): ?string {
        $ticket = $plan['ticket'] ?? [];
        if (!isset($ticket['title'], $ticket['description'], $ticket['priority'])
            || !is_string($ticket['title']) || !is_string($ticket['description']) || !is_string($ticket['priority'])) {
            return null;
        }
        return implode("\n\n", [
            'Create a TicketCheck ticket · ' . PlanText::quoted($ticket['title']),
            'Priority · ' . PlanText::inline($ticket['priority']),
            'Description · ' . PlanText::quoted($ticket['description']),
            'Customer notification · disabled.',
        ]);
    }

    public static function internalNote(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $note = $plan['note'] ?? [];
        if (!isset($target['number'], $target['title'], $note['content'])
            || !is_string($target['number']) || !is_string($target['title']) || !is_string($note['content'])) {
            return null;
        }

        $lines = [
            'Add an internal note to ' . PlanText::inline($target['number']) . ' · ' . PlanText::quoted($target['title']),
            'Note · ' . PlanText::quoted($note['content']),
            'Visibility · internal only; customers are not notified.',
        ];
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
