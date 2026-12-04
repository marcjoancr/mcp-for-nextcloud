<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BookingCheck\Access\BookingCheckAccess;
use OCA\Mcp\Modules\Check\BookingCheck\Integration\BookingCheckNativeServices;

/** Executes BookingCheck's native decline cascade within CheckLocalWrite's DB transaction. */
final class BookingCheckWaitlistRemoval {
    public function __construct(private BookingCheckAccess $access, private BookingCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->assertWaitlistAccess($uid);
        if (!$this->native->license()->hasFeature('waitlist')) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        // Do not lock the waitlist row here: native decline locks offering → inventory → waitlist.
        // Acquiring this row first would invert BookingCheck's global lock order and deadlock a release.
        $entry = $this->native->waitlistEntries()->find($arguments['waitlistEntryId']);
        if ($entry === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $state = (string)$entry->getState();
        if (!in_array($state, ['waiting', 'offered', 'notified'], true)) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return ['waitlistEntryId' => (int)$entry->getId(), 'state' => $state];
    }

    public function apply(array $state, string $uid): array {
        if (!$this->native->waitlist()->decline($state['waitlistEntryId'])) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ['waitlistEntryId' => $state['waitlistEntryId'], 'state' => 'declined'];
    }

    public function authorize(array $arguments, string $uid, array $references): void {
        $this->access->assertWaitlistAccess($uid);
        if (!$this->native->license()->hasFeature('waitlist')) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        if (isset($references['bookingcheck_waitlist_entry_id'])
            && $references['bookingcheck_waitlist_entry_id'] !== $arguments['waitlistEntryId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        return ['bookingcheck_waitlist_entry_id' => $result['waitlistEntryId']];
    }
}
