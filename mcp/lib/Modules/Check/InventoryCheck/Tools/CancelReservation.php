<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckReservationCancellation;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CancelReservation implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InventoryCheckReservationCancellation $cancellation) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck',
            'inventorycheck_cancel_reservation',
            'edit',
            'After confirmation, cancel one open InventoryCheck reservation using the native status compare-and-set. Office and current location access are required.',
            ['reservationId' => InventoryCheckToolDefinition::id('Native InventoryCheck reservation ID.')],
            ['reservationId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->cancellation->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->cancellation->snapshot(...),
            $this->cancellation->apply(...),
            $this->cancellation->authorize(...),
            $this->cancellation->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
