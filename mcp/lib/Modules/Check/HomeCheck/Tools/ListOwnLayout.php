<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HomeCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\HomeCheck\Presentation\HomeCheckResult;
use OCA\Mcp\Modules\Check\HomeCheck\Reading\HomeCheckStoredLayout;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListOwnLayout implements Tool {
    public function __construct(private HomeCheckStoredLayout $stored) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'homecheck', 'homecheck_list_own_layout', 'read',
            'List the tile IDs and names of your saved personal HomeCheck layout.', [], [],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return HomeCheckResult::structured($this->stored->listOwn($context->userId));
    }
}
