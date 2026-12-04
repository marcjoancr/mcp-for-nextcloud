<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\CreateWorkOrderDraft;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ListWorkOrders;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ReadWorkOrder;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ListWorkOrderPhotos;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\SetChecklistResult;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\AttachExistingFilePhoto;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ReadWorkOrderChecklist;

final class MaintenanceCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ListWorkOrders::class, ReadWorkOrder::class, ReadWorkOrderChecklist::class, ListWorkOrderPhotos::class, CreateWorkOrderDraft::class, SetChecklistResult::class, AttachExistingFilePhoto::class];
    }

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array {
        $definitions = [];
        foreach (self::classes() as $tool) {
            $definition = $tool::definition();
            if (isset($definitions[$definition->name])) {
                throw new \LogicException('Duplicate tool: ' . $definition->name);
            }
            $definitions[$definition->name] = $definition->toArray();
        }
        return $definitions;
    }
}
