<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Writing;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckAccess;
use OCA\Mcp\Modules\Check\AudioCheck\Integration\AudioCheckNativeServices;
use OCA\Mcp\Modules\Check\AudioCheck\Presentation\AudioCheckResult;

final class AudioCheckPlaylistWriter {
    public function __construct(
        private AudioCheckAccess $access,
        private AudioCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->assertAppAccess($uid);
        $name = trim($arguments['name']);
        if ($name === '') {
            throw new \InvalidArgumentException('Use a name for the playlist.');
        }
        return ['after' => ['name' => $name, 'ownerUid' => $uid]];
    }

    public function apply(array $state, string $uid): array {
        try {
            $playlist = $this->native->playlists()->createPlaylist($uid, $state['after']['name']);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\AudioCheck\\Exception\\ValidationException')) {
                throw new ToolFailure(Translator::t('AudioCheck refused the playlist name.'));
            }
            throw $failure;
        }
        return ['playlist' => AudioCheckResult::playlist($playlist)];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertAppAccess($uid);
        if (!isset($privateRefs['audiocheck_playlist_id'])) {
            return;
        }
        try {
            $this->native->playlists()->getPlaylist($uid, $privateRefs['audiocheck_playlist_id']);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\AudioCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }

    public function references(array $result): array {
        $id = $result['playlist']['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('AudioCheck did not return a valid playlist ID.');
        }
        return ['audiocheck_playlist_id' => $id];
    }
}
