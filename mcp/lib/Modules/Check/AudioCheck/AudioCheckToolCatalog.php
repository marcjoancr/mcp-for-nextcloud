<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\CreateOwnPlaylist;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\ListOwnPlaylists;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\SearchLibrary;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\RenameOwnPlaylist;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\AddPlaylistTrack;

final class AudioCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ListOwnPlaylists::class, CreateOwnPlaylist::class, SearchLibrary::class, RenameOwnPlaylist::class, AddPlaylistTrack::class];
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
