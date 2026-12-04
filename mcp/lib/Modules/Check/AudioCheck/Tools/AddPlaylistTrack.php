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
use OCA\Mcp\Modules\Check\AudioCheck\Presentation\AudioCheckResult;
use OCA\Mcp\Modules\Check\AudioCheck\Writing\AudioCheckPlaylistChanges;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class AddPlaylistTrack implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private AudioCheckPlaylistChanges $changes) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'audiocheck',
            'audiocheck_add_playlist_track',
            'edit',
            'Add a readable audio file to a personal AudioCheck playlist after confirmation.',
            [
                'playlistId' => ['type' => 'integer', 'minimum' => 1],
                'fileId' => ['type' => 'integer', 'minimum' => 1],
            ],
            ['playlistId', 'fileId'],
            grantAllOf: ['files' => ['read']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->changes->trackSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return AudioCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->changes->trackSnapshot(...), $this->changes->addTrack(...),
            $this->changes->authorize(...), $this->changes->references(...),
        ));
    }
}
