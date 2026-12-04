<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckAccess;
use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckFiles;
use OCA\Mcp\Modules\Check\AudioCheck\Integration\AudioCheckNativeServices;
use OCA\Mcp\Modules\Check\AudioCheck\Presentation\AudioCheckResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

final class AudioCheckPlaylistChanges {
    public function __construct(
        private AudioCheckAccess $access,
        private AudioCheckNativeServices $native,
        private AudioCheckFiles $files,
        private IDBConnection $db,
    ) {}

    public function renameSnapshot(array $arguments, string $uid, bool $lock): array {
        $playlist = $this->target($uid, $arguments['playlistId'], $lock);
        $name = trim($arguments['name']);
        if ($name === '') {
            throw new \InvalidArgumentException('Use a name for the playlist.');
        }
        return ['playlist' => AudioCheckResult::playlist($playlist), 'after' => ['name' => $name]];
    }

    public function rename(array $state, string $uid): array {
        try {
            $playlist = $this->native->playlists()->updatePlaylist($uid, $state['playlist']['id'], ['name' => $state['after']['name']]);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\AudioCheck\\Exception\\ValidationException')) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
            throw $failure;
        }
        return ['playlist' => AudioCheckResult::playlist($playlist)];
    }

    public function trackSnapshot(array $arguments, string $uid, bool $lock): array {
        $playlist = $this->target($uid, $arguments['playlistId'], $lock);
        $file = $this->files->requireFile($uid, $arguments['fileId']);
        if (in_array($arguments['fileId'], array_column($playlist['items'], 'fileId'), true)) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return [
            'playlist' => AudioCheckResult::playlist($playlist),
            'file' => ['id' => $arguments['fileId'], 'name' => $file->getName(), 'etag' => $file->getEtag()],
        ];
    }

    public function addTrack(array $state, string $uid): array {
        $id = $state['file']['id'];
        try {
            $playlist = $this->native->playlists()->addItem($uid, $state['playlist']['id'], $id);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\AudioCheck\\Exception\\ValidationException')) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
            throw $failure;
        }
        return ['playlist' => AudioCheckResult::playlist($playlist), 'fileId' => $id];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $playlist = $this->target($uid, $arguments['playlistId'], false);
        if (!isset($arguments['fileId'])) {
            return;
        }
        $fileId = $arguments['fileId'];
        $this->files->requireFile($uid, $fileId);
        if (isset($privateRefs['audiocheck_file_id']) && !in_array($fileId, array_column($playlist['items'], 'fileId'), true)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        return array_filter([
            'audiocheck_playlist_id' => $result['playlist']['id'],
            'audiocheck_file_id' => $result['fileId'] ?? null,
        ], static fn (?int $id): bool => $id !== null);
    }

    private function target(string $uid, int $id, bool $lock): array {
        $this->access->assertAppAccess($uid);
        if ($lock) {
            // Reserve the actor's playlist row in the receipt transaction before computing the final plan.
            $query = $this->db->getQueryBuilder();
            $query->update('ac_playlists')
                ->set('name', 'name')
                ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                ->andWhere($query->expr()->eq('user_id', $query->createNamedParameter($uid)))
                ->executeStatement();
        }
        try {
            return $this->native->playlists()->getPlaylist($uid, $id);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }
}
