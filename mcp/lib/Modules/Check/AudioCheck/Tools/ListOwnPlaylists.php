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
use OCA\Mcp\Modules\Check\AudioCheck\Reading\AudioCheckPlaylistReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListOwnPlaylists implements Tool {
    public function __construct(private AudioCheckPlaylistReader $playlists) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'audiocheck',
            'audiocheck_list_own_playlists',
            'read',
            'List a page of your own AudioCheck playlists. Each summary contains the name and pinned state.',
            [
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
            ],
            [],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return AudioCheckResult::structured($this->playlists->listOwn($arguments, $context->userId));
    }
}
