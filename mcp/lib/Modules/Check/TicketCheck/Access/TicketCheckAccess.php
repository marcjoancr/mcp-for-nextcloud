<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

final class TicketCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private IUserSession $session,
        private TicketCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            if ($user === null || !$user->isEnabled() || !$this->isCurrentSessionUser($user, $uid)) {
                return false;
            }
            if (!AppEnablement::forUser($this->apps, TicketCheckNativeServices::APP, $user)
                || !in_array($this->apps->getAppVersion(TicketCheckNativeServices::APP), TicketCheckNativeServices::QUALIFIED_VERSIONS, true)) {
                return false;
            }

            $permissions = $this->native->permissions();
            return !$permissions->isGuest() && $permissions->canViewHelpdeskOverview($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertReadAccess(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function assertInternalNoteAccess(string $uid): void {
        $this->assertReadAccess($uid);
        $permissions = $this->native->permissions();
        if ($permissions->isGuest() || !$permissions->canCreateInternalNotes()) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function assertCreateAccess(string $uid): void {
        $this->assertReadAccess($uid);
        $permissions = $this->native->permissions();
        if ($permissions->isGuest() || (!$permissions->isAgent() && !$permissions->isHelpdeskAdmin())) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function internalNoteTarget(string $uid, int $ticketId): object {
        $this->assertInternalNoteAccess($uid);
        try {
            $ticket = $this->native->ticketService()->getActiveTicket($ticketId);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->assertTicketInternalNoteAccess($uid, $ticket);
        return $ticket;
    }

    public function activityTarget(string $uid, int $ticketId): object {
        $this->assertReadAccess($uid);
        try {
            $ticket = $this->native->ticketService()->getActiveTicket($ticketId);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if (!$this->native->permissions()->canViewTicketWithProjectAccess($ticket)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $ticket;
    }

    public function assertTicketInternalNoteAccess(string $uid, object $ticket): void {
        $this->assertInternalNoteAccess($uid);
        $permissions = $this->native->permissions();
        if (!$permissions->canViewTicketWithProjectAccess($ticket) || !$permissions->canCommentOnTicket($ticket)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function assignmentTarget(string $uid, int $ticketId): object {
        $this->assertReadAccess($uid);
        try {
            $ticket = $this->native->ticketService()->getActiveTicket($ticketId);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if (!$this->native->permissions()->canEditTicket($ticket)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $ticket;
    }

    public function assertAssignmentTarget(string $uid, object $ticket): void {
        $this->assertReadAccess($uid);
        if (!$this->native->permissions()->canEditTicket($ticket)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    private function isCurrentSessionUser(IUser $user, string $uid): bool {
        $sessionUser = $this->session->getUser();
        return $sessionUser !== null
            && $sessionUser->getUID() === $uid
            && $user->getUID() === $uid;
    }
}
