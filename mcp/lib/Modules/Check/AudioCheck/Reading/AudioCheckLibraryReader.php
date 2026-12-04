<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Reading;

use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckAccess;
use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckFiles;
use OCA\Mcp\Modules\Check\AudioCheck\Integration\AudioCheckNativeServices;

final class AudioCheckLibraryReader {
    public function __construct(
        private AudioCheckAccess $access,
        private AudioCheckNativeServices $native,
        private AudioCheckFiles $files,
    ) {}

    public function search(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $this->files->assertScopeReadable();
        $query = trim($args['query']);
        if ($query === '') {
            throw new \InvalidArgumentException('Use search text for the audio library.');
        }
        $page = $args['page'] ?? 1;
        $limit = $args['limit'] ?? 20;
        $result = $this->native->library()->listTracks($uid, null, $query, 'title', $page, $limit);
        $items = [];
        foreach ($result['items'] as $track) {
            $id = (int)($track['fileId'] ?? 0);
            if ($id < 1 || ($track['unavailable'] ?? false) || $this->files->find($uid, $id) === null) {
                continue;
            }
            $items[] = [
                'fileId' => $id,
                'title' => (string)($track['title'] ?? ''),
                'artist' => (string)($track['artist'] ?? ''),
                'album' => (string)($track['album'] ?? ''),
                'durationMs' => (int)($track['durationMs'] ?? 0),
            ];
        }
        return ['items' => $items, 'page' => $page];
    }
}
