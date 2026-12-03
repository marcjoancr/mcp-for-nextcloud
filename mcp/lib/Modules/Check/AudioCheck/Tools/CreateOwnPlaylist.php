<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\AudioCheck\Presentation\AudioCheckResult;
use OCA\Mcp\Modules\Check\AudioCheck\Writing\AudioCheckPlaylistWriter;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateOwnPlaylist implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private AudioCheckPlaylistWriter $playlists) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'audiocheck',
            'audiocheck_create_own_playlist',
            'create',
            'Create an empty personal AudioCheck playlist after confirmation.',
            ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255]],
            ['name'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->playlists->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return AudioCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->playlists->snapshot(...), $this->playlists->apply(...),
            $this->playlists->authorize(...), $this->playlists->references(...),
        ));
    }
}
