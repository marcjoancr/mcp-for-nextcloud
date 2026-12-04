<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Writing;

use Closure;
use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Access\MaintenanceCheckAccess;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckErrors;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;
use OCA\Mcp\Platform\FileAccess\Nodes\NodeAccess;
use OCP\Files\File;
use OCP\Files\IRootFolder;

/** Adds an authorized existing Files image as evidence to an accessible, open work order. */
final class MaintenanceCheckPhotoAttachment {
    private const MAX_BYTES = 10 * 1024 * 1024;
    private const PHOTO_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** @param Closure(array, string):bool $freshGrant */
    public function __construct(
        private MaintenanceCheckAccess $access,
        private MaintenanceCheckNativeServices $native,
        private IRootFolder $root,
        private FilesAccessGuard $files,
        private PlanState $states,
        private OperationJournal $journal,
        private Closure $freshGrant,
    ) {}

    public function preview(ToolDefinition $tool, array $arguments, string $uid): array {
        $this->assertGrant($tool, $uid);
        $state = ['action' => $tool->name] + $this->snapshot($arguments, $uid);
        $state[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $state);
        return $this->journal->plan($tool->name, $uid, $arguments, $state);
    }

    public function execute(ToolDefinition $tool, array $arguments, string $uid): array {
        PlanState::require($arguments);
        $this->assertGrant($tool, $uid);
        $this->authorize($arguments, $uid);
        return $this->journal->execute($tool->name, $uid, $arguments, function () use ($tool, $arguments, $uid): array {
            $this->assertGrant($tool, $uid);
            $state = ['action' => $tool->name] + BeforeEffectFailure::preflight(fn () => $this->snapshot($arguments, $uid));
            if (!PlanState::matches($this->states->of($tool->name, $uid, $state), $arguments)) {
                $changed = $state;
                $changed[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $changed);
                throw new PlanChanged($this->journal->plan($tool->name, $uid, $arguments, $changed));
            }
            $file = $this->requireReadableImage($uid, $arguments['fileId']);
            if ((string)$file->getEtag() !== $state['before']['file']['etag']) {
                $changed = ['action' => $tool->name] + BeforeEffectFailure::preflight(fn () => $this->snapshot($arguments, $uid));
                $changed[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $changed);
                throw new PlanChanged($this->journal->plan($tool->name, $uid, $arguments, $changed));
            }
            $this->authorize($arguments, $uid);
            $bytes = (string)BeforeEffectFailure::preflight(fn () => $file->getContent());
            if ((string)$file->getEtag() !== $state['before']['file']['etag']) {
                $changed = ['action' => $tool->name] + BeforeEffectFailure::preflight(fn () => $this->snapshot($arguments, $uid));
                $changed[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $changed);
                throw new PlanChanged($this->journal->plan($tool->name, $uid, $arguments, $changed));
            }
            if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
                throw new \InvalidArgumentException('Choose a non-empty image no larger than 10 MiB.');
            }
            // The native service writes AppData and a DB row; reserve before either effect and never replay it.
            $this->journal->checkpoint(['native_write_started' => true]);
            $photo = MaintenanceCheckErrors::run(fn () => $this->native->evidence()->addPhoto($uid, $arguments['workOrderId'], $bytes, (string)$file->getName()));
            return ['workOrderId' => (int)$arguments['workOrderId'], 'photo' => array_intersect_key(
                $photo,
                array_fill_keys(['id', 'name', 'mime', 'sizeBytes', 'createdAt'], true),
            )];
        }, function () use ($arguments, $uid, $tool): void {
            $this->assertGrant($tool, $uid);
            $this->authorize($arguments, $uid);
        }, resourceTarget: 'maintenancecheck-photo:' . $arguments['workOrderId'] . ':' . $arguments['fileId']);
    }

    private function snapshot(array $arguments, string $uid): array {
        $this->authorize($arguments, $uid);
        $workOrder = MaintenanceCheckErrors::run(fn () => $this->native->workOrders()->get($arguments['workOrderId'], $uid));
        $file = $this->requireReadableImage($uid, $arguments['fileId']);
        $size = (int)$file->getSize();
        $mime = strtolower((string)$file->getMimetype());
        if ($size < 1 || $size > self::MAX_BYTES || !in_array($mime, self::PHOTO_MIMES, true)) {
            throw new \InvalidArgumentException('Choose a JPEG, PNG, or WebP image no larger than 10 MiB.');
        }
        return ['before' => [
            'workOrder' => ['id' => (int)$arguments['workOrderId'], 'number' => (string)($workOrder['number'] ?? ''), 'status' => (string)($workOrder['status'] ?? '')],
            'file' => ['name' => (string)$file->getName(), 'mime' => $mime, 'sizeBytes' => $size, 'etag' => (string)$file->getEtag()],
        ], 'after' => ['workOrderId' => (int)$arguments['workOrderId'], 'fileName' => (string)$file->getName()]];
    }

    private function authorize(array $arguments, string $uid): void {
        $this->access->assertAppAccess($uid);
        MaintenanceCheckErrors::run(fn () => $this->native->workOrders()->get($arguments['workOrderId'], $uid));
        $this->requireReadableImage($uid, $arguments['fileId']);
    }

    private function requireReadableImage(string $uid, int $fileId): File {
        $this->files->clearCache(true);
        $this->files->assertScopeReadable();
        return NodeAccess::run(function () use ($uid, $fileId): File {
            foreach ($this->root->getUserFolder($uid)->getById($fileId) as $node) {
                if (!$node instanceof File || (int)$node->getId() !== $fileId) { continue; }
                $this->files->assertVisible($node);
                if (!$node->isReadable()) { break; }
                return $node;
            }
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        });
    }

    private function assertGrant(ToolDefinition $tool, string $uid): void {
        if (!(($this->freshGrant)($tool->toArray(), $uid))) { throw new BeforeEffectFailure(ToolFailure::FORBIDDEN); }
    }
}
