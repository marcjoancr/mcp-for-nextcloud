<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;

/** Starts a support ticket from a CustomerCheck identity already linked to TicketCheck. */
final class TicketCheckCustomerSupportTickets {
    public function __construct(
        private TicketCheckAccess $ticketAccess,
        private TicketCheckNativeServices $ticketNative,
        private CustomerCheckAccess $customerAccess,
        private CustomerCheckNativeServices $customerNative,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->ticketAccess->assertCreateAccess($uid);
        $company = $this->company($arguments, $uid, $lock);
        $customerId = (int)($company->getTcCustomerId() ?? 0);
        if ($customerId < 1) {
            throw new \InvalidArgumentException('This CustomerCheck company is not linked to a TicketCheck customer.');
        }
        try {
            $customer = $this->ticketNative->helpdeskCustomers()->find($customerId);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ['target' => [
            'workspaceId' => (int)$arguments['workspaceId'],
            'companyId' => (int)$company->getId(),
            'companyName' => (string)$company->getName(),
            'ticketCustomerId' => $customerId,
            'ticketCustomerName' => (string)$customer->getName(),
        ], 'ticket' => [
            'title' => trim($arguments['title']),
            'description' => trim($arguments['description']),
            'priority' => $arguments['priority'],
        ]];
    }

    public function apply(array $state, string $uid): array {
        $customer = $this->ticketNative->helpdeskCustomers()->find($state['target']['ticketCustomerId']);
        $ticket = $this->ticketNative->ticketService()->createTicket([
            'title' => $state['ticket']['title'],
            'description' => $state['ticket']['description'],
            'priority' => $state['ticket']['priority'],
            'customer_id' => $state['target']['ticketCustomerId'],
            'customer_name' => (string)$customer->getName(),
            'customer_email' => (string)($customer->getEmail() ?? ''),
        ], false);
        return ['ticket' => [
            'id' => (int)$ticket->getId(),
            'number' => (string)$ticket->getTicketNumber(),
            'customerId' => $state['target']['ticketCustomerId'],
        ]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->ticketAccess->assertCreateAccess($uid);
        $company = $this->company($arguments, $uid, false);
        $customerId = (int)($company->getTcCustomerId() ?? 0);
        if ($customerId < 1) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if (!isset($privateRefs['ticketcheck_ticket_id'])) {
            return;
        }
        try {
            $ticket = $this->ticketNative->ticketService()->getActiveTicket($privateRefs['ticketcheck_ticket_id']);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if ((int)$ticket->getCustomerId() !== $customerId
            || !$this->ticketNative->permissions()->canViewTicketWithProjectAccess($ticket)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        $ticketId = $result['ticket']['id'] ?? null;
        if (!is_int($ticketId) || $ticketId < 1) {
            throw new \LogicException('TicketCheck did not return a valid ticket ID.');
        }
        return ['ticketcheck_ticket_id' => $ticketId];
    }

    private function company(array $arguments, string $uid, bool $lock): object {
        $this->customerAccess->workspace($uid, (int)$arguments['workspaceId'], 'read');
        if ($lock) {
            $this->customerAccess->company((int)$arguments['workspaceId'], (int)$arguments['companyId']);
            $this->customerNative->companies()->lockRow((int)$arguments['companyId']);
            $this->customerAccess->workspace($uid, (int)$arguments['workspaceId'], 'read');
        }
        $company = $this->customerAccess->company((int)$arguments['workspaceId'], (int)$arguments['companyId']);
        if ($company->isArchived()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $company;
    }

}
