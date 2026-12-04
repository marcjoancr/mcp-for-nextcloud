<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\AudioCheck\Presentation\AudioCheckResult;
use OCA\Mcp\Modules\Check\AudioCheck\Reading\AudioCheckLibraryReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class SearchLibrary implements Tool {
    public function __construct(private AudioCheckLibraryReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'audiocheck', 'audiocheck_search_library', 'read',
            'Search indexed audio in your personal library within the permitted Files scope. Pages can contain fewer results if files are unavailable.',
            [
                'query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 160],
                'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ],
            ['query'],
            grantAllOf: ['files' => ['read']],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return AudioCheckResult::structured($this->reader->search($arguments, $context->userId));
    }
}
