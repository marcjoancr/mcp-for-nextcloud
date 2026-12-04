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

final class ReadWorkOrder implements Tool {
    public function __construct(private MaintenanceCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return MaintenanceCheckToolDefinition::build(
            'maintenancecheck_read_work_order',
            'Read one work-order summary you may access. Detailed notes, photos, and signatures are omitted.',
            ['workOrderId' => MaintenanceCheckToolDefinition::id(Translator::t('MaintenanceCheck work-order ID.'))],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return MaintenanceCheckResult::structured($this->reader->readWorkOrder($arguments, $context->userId));
    }
}
