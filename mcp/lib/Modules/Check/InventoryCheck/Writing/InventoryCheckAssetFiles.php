<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCP\Files\File;
use OCP\Files\ForbiddenException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IURLGenerator;

final class InventoryCheckAssetFiles {
    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private IRootFolder $root,
        private FilesAccessGuard $guard,
        private IURLGenerator $urls,
    ) {}

    public function list(array $args, string $uid): array {
        $this->access->assertAssetAccess($uid);
        $this->refreshScope();
        $page = InventoryCheckErrors::run(fn (): array => $this->native->assets()->listFileLinks(
            $uid, $args['assetKey'], $args['afterId'] ?? null, $args['limit'] ?? 50,
        ));
        $items = [];
        foreach ($page['items'] as $link) {
            if ($this->visibleFile($uid, $link['fileId']) !== null) {
                $items[] = $this->withUrl($link);
            }
        }
        $page['items'] = $items;
        return $page + ['coverage' => 'current asset location and Files visibility; empty pages can have a continuation'];
    }

    public function read(array $args, string $uid): array {
        $this->access->assertAssetAccess($uid);
        $this->refreshScope();
        $result = InventoryCheckErrors::run(fn (): array => $this->native->assets()->readFileLink($uid, $args['fileLinkId']));
        $link = $result['fileLink'];
        if (!hash_equals($args['assetKey'], $result['asset']['assetKey']) || $this->visibleFile($uid, $link['fileId']) === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ['fileLink' => $this->withUrl($link), 'assetRevision' => (int)$result['asset']['revision']];
    }

    public function linkSnapshot(array $args, string $uid, bool $lock): array {
        $this->authorizeLink($args, $uid, []);
        $preview = InventoryCheckErrors::run(fn (): array => $this->native->assets()->previewFileLink(
            $uid, $args['assetKey'], $args['expectedRevision'], $args['fileId'], $args['role'],
        ));
        $file = $this->visibleFile($uid, $args['fileId']);
        if ($file === null || !hash_equals((string)$file->getEtag(), (string)$preview['etag'])) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return $preview;
    }

    public function linkApply(array $state, string $uid): array {
        $this->refreshScope();
        if ($this->visibleFile($uid, $state['fileId']) === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $result = InventoryCheckErrors::run(fn (): array => $this->native->assets()->confirmFileLink(
            $uid, $state['assetKey'], $state['revision'], $state['fileId'], $state['role'], $state['previewHash'],
        ));
        return $this->writeResult($result, $this->withUrl($result['fileLink']));
    }

    public function detachSnapshot(array $args, string $uid, bool $lock): array {
        $this->authorizeDetach($args, $uid, []);
        return InventoryCheckErrors::run(fn (): array => $this->native->assets()->previewFileDetach(
            $uid, $args['assetKey'], $args['fileLinkId'], $args['expectedRevision'], $args['reason'],
        ));
    }

    public function detachApply(array $state, string $uid): array {
        $result = InventoryCheckErrors::run(fn (): array => $this->native->assets()->detachFile(
            $uid, $state['assetKey'], $state['fileLink']['id'], $state['revision'], $state['reason'], $state['previewHash'],
        ));
        return $this->writeResult($result, $result['fileLink']) + ['originalFilePreserved' => true];
    }

    public function authorizeLink(array $args, string $uid, array $refs): void {
        $this->assertAsset($args['assetKey'], $uid, $refs);
        $this->refreshScope();
        if ($this->visibleFile($uid, $args['fileId']) === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if (isset($refs['inventorycheck_asset_file_link_id'])) {
            $link = $this->read([
                'assetKey' => $args['assetKey'], 'fileLinkId' => $refs['inventorycheck_asset_file_link_id'],
            ], $uid)['fileLink'];
            if ($link['fileId'] !== $args['fileId'] || $link['role'] !== $args['role']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function authorizeDetach(array $args, string $uid, array $refs): void {
        $this->assertAsset($args['assetKey'], $uid, $refs);
        if (($refs['inventorycheck_asset_file_link_id'] ?? $args['fileLinkId']) !== $args['fileLinkId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public static function references(array $result): array {
        return ['inventorycheck_asset_id' => $result['asset']['id'], 'inventorycheck_asset_file_link_id' => $result['fileLink']['id']];
    }

    private function assertAsset(string $key, string $uid, array $refs): void {
        $this->access->assertAssetAccess($uid);
        $asset = InventoryCheckErrors::run(fn (): array => $this->native->assets()->read($uid, $key));
        if (($refs['inventorycheck_asset_id'] ?? $asset['id']) !== $asset['id']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    private function refreshScope(): void {
        $this->guard->clearCache(true);
        $this->guard->assertScopeReadable();
    }

    private function visibleFile(string $uid, int $fileId): ?File {
        try {
            foreach ($this->root->getUserFolder($uid)->getById($fileId) as $node) {
                if ($node instanceof File && (int)$node->getId() === $fileId && $node->isReadable() && $this->guard->isVisible($node)) {
                    return $node;
                }
            }
        } catch (ForbiddenException|NotFoundException|NotPermittedException) {
            return null;
        }
        return null;
    }

    private function withUrl(array $link): array {
        return $link + ['url' => $this->urls->linkToRouteAbsolute('files.View.showFile', ['fileid' => $link['fileId']])];
    }

    private function writeResult(array $result, array $link): array {
        return ['asset' => ['id' => (int)$result['id'], 'assetKey' => $result['assetKey'], 'revision' => (int)$result['revision']],
            'fileLink' => $link, 'bytesCopied' => false, 'stockMovementCreated' => false];
    }
}
