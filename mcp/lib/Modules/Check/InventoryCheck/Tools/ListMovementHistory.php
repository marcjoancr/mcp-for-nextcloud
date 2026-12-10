<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckDestinationAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Presentation\InventoryCheckResult;
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckReader;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ReadWorkOrder;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ReadProject;

final class ListMovementHistory implements Tool {
    /** @param Closure(array<string, mixed>, string):bool $grant */
    public function __construct(
        private InventoryCheckReader $reader,
        private InventoryCheckDestinationAccess $destinations,
        private Closure $grant,
    ) {}

    public static function definition(): ToolDefinition {
        return InventoryCheckToolDefinition::build(
            'inventorycheck_list_movement_history',
            'List stock movement history from InventoryCheck locations you can access. Filtering by a Check destination also requires access to that project or work order.',
            [
                'itemId' => InventoryCheckToolDefinition::id('Filter by InventoryCheck item ID.'),
                'locationId' => InventoryCheckToolDefinition::id('Filter by a visible InventoryCheck location ID.'),
                'from' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Include movements from this Unix timestamp, inclusive.'],
                'to' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Include movements through this Unix timestamp, inclusive.'],
                'projectId' => InventoryCheckToolDefinition::id('Filter to issues linked to an accessible ProjectCheck project.'),
                'maintenanceId' => InventoryCheckToolDefinition::id('Filter to issues linked to an accessible MaintenanceCheck work order.'),
            ],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        if (isset($arguments['projectId']) && isset($arguments['maintenanceId'])) {
            throw new \InvalidArgumentException('Filter movement history by one Check destination at a time.');
        }
        if (isset($arguments['projectId'])) {
            if (!(($this->grant)(ReadProject::definition()->toArray(), $context->userId))) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
            $this->destinations->project($context->userId, (int)$arguments['projectId']);
        } elseif (isset($arguments['maintenanceId'])) {
            if (!(($this->grant)(ReadWorkOrder::definition()->toArray(), $context->userId))) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
            $this->destinations->maintenance($context->userId, (int)$arguments['maintenanceId']);
        }
        return InventoryCheckResult::structured($this->reader->listMovementHistory($arguments, $context->userId));
    }
}
