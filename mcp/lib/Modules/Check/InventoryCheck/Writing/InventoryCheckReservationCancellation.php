<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckOperationalReader;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;

/** Confirmed cancellation only; the native reservation status CAS is authoritative. */
final class InventoryCheckReservationCancellation {
    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckOperationalReader $reader,
    ) {}

    public function snapshot(array $args, string $uid, bool $lock): array {
        $this->access->assertOfficeAccess($uid);
        $id = $this->reservationId($args);
        $row = $this->readTarget($uid, $id);
        if ($row['status'] !== 'reserved') {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return [
            'target' => ['reservationId' => $id, 'itemId' => $row['itemId'], 'locationId' => $row['locationId']],
            'before' => $row,
            'after' => ['status' => 'cancelled'],
        ];
    }

    public function apply(array $state, string $uid): array {
        $id = (int)$state['target']['reservationId'];
        InventoryCheckErrors::run(fn () => $this->native->reservations()->cancel($uid, $id));
        $row = $this->readTarget($uid, $id);
        return ['id' => $id, 'reservation' => $row];
    }

    public function authorize(array $args, string $uid, array $refs): void {
        $this->access->assertOfficeAccess($uid);
        $id = $refs['inventorycheck_reservation_id'] ?? $this->reservationId($args);
        if ($id !== $this->reservationId($args)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->readTarget($uid, $id);
    }

    public function references(array $written): array {
        $id = $written['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('InventoryCheck did not return a valid reservation identity.');
        }
        return ['inventorycheck_reservation_id' => $id];
    }

    private function reservationId(array $args): int {
        $id = $args['reservationId'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \InvalidArgumentException('reservationId must be a positive integer.');
        }
        return $id;
    }

    private function readTarget(string $uid, int $id): array {
        return InventoryCheckErrors::run(fn (): array => $this->reader->readReservation(['reservationId' => $id], $uid))['reservation'];
    }
}
