<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;

/** Confirmation-backed, manager-only writes to ContractCheck's shared party directory. */
final class ContractCheckPartyOperations {
    public function __construct(private ContractCheckAccess $access, private ContractCheckNativeServices $native) {}

    public function createSnapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireManager($uid);
        $after = self::validateParty($arguments);
        return ['target' => ['action' => 'create_party'], 'before' => null, 'after' => $after];
    }

    public function create(array $state, string $uid): array {
        $party = $this->native->parties()->create($state['after'], $uid);
        return ['party' => $party->toArray()];
    }

    public function updateSnapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireManager($uid);
        $party = $lock ? $this->partyForUpdate($arguments['partyId']) : $this->party($arguments['partyId']);
        // Recheck manager authority once the confirmed path holds the party row lock.
        $this->access->requireManager($uid);
        $after = self::validateParty($arguments);
        return [
            'target' => ['partyId' => (int)$party->getId(), 'name' => (string)$party->getName(), 'action' => 'update_party'],
            'before' => $party->toArray(),
            'after' => $after,
        ];
    }

    public function update(array $state, string $uid): array {
        $party = $this->native->parties()->update((int)$state['target']['partyId'], $state['after'], $uid, $state['before']);
        return ['party' => $party->toArray()];
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        $this->access->requireManager($uid);
        $id = $refs['contractcheck_party_id'] ?? ($arguments['partyId'] ?? null);
        if ($id !== null) { $this->party((int)$id); }
    }

    public static function references(array $result): array {
        $id = $result['party']['id'] ?? null;
        if (!is_int($id) || $id < 1) { throw new \LogicException('ContractCheck did not return a valid party ID.'); }
        return ['contractcheck_party_id' => $id];
    }

    private function party(int $id): object {
        try {
            return $this->native->parties()->get($id);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }

    private function partyForUpdate(int $id): object {
        try {
            return $this->native->parties()->getForUpdate($id);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }

    private static function validateParty(array $input): array {
        $name = is_string($input['name'] ?? null) ? mb_substr(trim($input['name']), 0, 255) : '';
        if ($name === '') { throw new \InvalidArgumentException('A party name is required.'); }
        $email = self::nullable($input['contactEmail'] ?? null, 255);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Enter a valid contact email address.');
        }
        return [
            'name' => $name,
            'contactName' => self::nullable($input['contactName'] ?? null, 255),
            'contactEmail' => $email,
            'contactPhone' => self::nullable($input['contactPhone'] ?? null, 64),
            'contactUid' => self::nullable($input['contactUid'] ?? null, 64),
            'address' => self::nullable($input['address'] ?? null, 4000),
            'notes' => self::nullable($input['notes'] ?? null, 10000),
        ];
    }

    private static function nullable(mixed $value, int $maxLength): ?string {
        if (!is_string($value)) { return null; }
        $value = mb_substr(trim($value), 0, $maxLength);
        return $value === '' ? null : $value;
    }
}
