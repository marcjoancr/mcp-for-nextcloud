<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Mcp\Diagnostics;

use OCA\Mcp\Mcp\Operations\ActorRetired;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use Closure;

/** Read the persisted outcome without reopening or retrying the original operation. */
final class CheckOperationState {
    /** @param Closure(string,string):bool $allowsCheckWrite */
    public function __construct(private OperationJournal $journal, private Closure $allowsCheckWrite) {}

    public function read(string $id, string $uid): array {
        try {
            $receipt = $this->journal->get($uid, $id);
            if ($receipt === null || !($this->allowsCheckWrite)($receipt['tool'], $uid)) {
                return ['state' => 'unavailable'];
            }
            $checkpoint = $this->journal->privateResources($uid, $id);
        } catch (ActorRetired) {
            return ['state' => 'unavailable'];
        }
        $state = match (true) {
            ($checkpoint['check_effect_committed'] ?? false) === true, $receipt['state'] === 'succeeded' => 'applied',
            $receipt['state'] === 'failed_before_effect' => 'rejected_before_effect',
            in_array($receipt['state'], ['running', 'awaiting_user'], true) => 'pending',
            default => 'indeterminate',
        };
        return [
            'state' => $state,
            'journalState' => $receipt['state'],
            'updatedAt' => $receipt['updated_at'],
            'safeToRetry' => false,
        ];
    }
}
