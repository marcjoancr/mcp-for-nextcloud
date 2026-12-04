<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Presentation\MaintenanceCheckResult;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Reading\MaintenanceCheckReader;

final class ListWorkOrderPhotos implements Tool {
    public function __construct(private MaintenanceCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return MaintenanceCheckToolDefinition::build(
            'maintenancecheck_list_work_order_photos',
            'List photo metadata for a MaintenanceCheck work order you can execute.',
            ['workOrderId' => MaintenanceCheckToolDefinition::id(Translator::t('MaintenanceCheck work-order ID.'))],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return MaintenanceCheckResult::structured($this->reader->listPhotos($arguments, $context->userId));
    }
}
