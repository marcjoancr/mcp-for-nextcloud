<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Upload;

use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Modules\Files\Contracts\FileConnectionContext;
use OCA\Mcp\Platform\FileAccess\Nodes\NodeAccess;
use OCA\Mcp\Platform\FileAccess\Paths\PathGuard;
use OCP\Files\SimpleFS\ISimpleFolder;

final class BinaryUploads {
    public function __construct(
        private UploadSpool $spool,
        private UploadDestination $destination,
        private PlanState $plans,
        private FileConnectionContext $connection,
    ) {}

    public function plan(string $tool, string $user, array $arguments): array {
        $digest = UploadBytes::digest($arguments['sha256']);
        $destination = $this->destination->preview($user, $arguments['path'], $arguments['size']);
        $plan = [
            'path' => $destination['path'],
            'size' => $arguments['size'],
            'sha256' => $digest,
            'destinationFolderId' => $destination['destinationFolderId'],
            'access' => $destination['access'],
            'shared' => $destination['shared'],
            'requiresSharedConfirmation' => $destination['requiresSharedConfirmation'],
            'maxBytes' => min($destination['maxBytes'], $tool === 'files_upload_binary' ? UploadBytes::CHUNK : UploadBytes::MAX_FILE),
            'expiresInSeconds' => UploadSpool::TTL,
            'message' => 'This upload will create a new file without replacing an existing file.',
        ];
        // A client can obtain a different reference for the same bytes between preview and confirmation.
        $plan[PlanState::ARGUMENT] = $this->plans->of($tool, $user, [
            $this->connection->current(), $plan, $arguments['request_id'] ?? null,
        ]);
        return $plan;
    }

    /** @param ?string $bytes verified inline data
     * @param (\Closure():resource)|null $openSource opens an already verified reference stream for publication
     */
    public function start(string $tool, string $user, array $arguments, ?string $bytes = null, ?\Closure $openSource = null): array {
        PlanState::require($arguments);
        $path = PathGuard::normalize($arguments['path']);
        $digest = UploadBytes::digest($arguments['sha256']);
        $size = $arguments['size'];
        $request = $arguments['request_id'] ?? $path . ':' . $size . ':' . $digest;
        $id = $this->plans->of($tool . '/session', $user, [$this->connection->current(), $request]);
        $reference = $openSource !== null;
        return $this->spool->locked($id, function () use ($tool, $user, $arguments, $bytes, $path, $digest, $size, $id, $reference, $openSource): array {
            $folder = $this->spool->find($id);
            $manifest = $folder === null ? null : $this->spool->read($folder, 'manifest');
            if ($folder !== null && $this->spool->expired($folder, $manifest)) {
                if ($manifest !== null) {
                    throw new UploadFailure('upload_expired', 'This upload expired. Start a new transfer with a new request_id.');
                }
                $this->spool->discardUninitialized($folder);
                $folder = null;
            }
            if ($manifest === null) {
                $plan = $this->plan($tool, $user, $arguments);
                if (!PlanState::matches($plan[PlanState::ARGUMENT], $arguments)) {
                    throw new PlanChanged($plan);
                }
                if ($plan['requiresSharedConfirmation'] && ($arguments['confirm_shared'] ?? false) !== true) {
                    throw new PlanChanged($plan);
                }
                $manifest = [
                    'user' => $user, 'connection' => $this->connection->current(),
                    'path' => $path, 'size' => $size, 'digest' => $digest,
                    'folderId' => $plan['destinationFolderId'], 'shared' => $plan['shared'][0] ?? null,
                    'plan' => $plan[PlanState::ARGUMENT],
                ] + ($reference ? ['source' => 'reference'] : []);
                $this->spool->reserve($id, $manifest);
                [$folder, $manifest] = $this->session($id, $user);
            } elseif ($manifest['path'] !== $path || $manifest['size'] !== $size || $manifest['digest'] !== $digest
                || isset($manifest['source']) !== $reference
                || (!PlanState::matches($manifest['plan'], $arguments)
                    && !$this->acceptRefreshedLegacyPlan($folder, $manifest, $tool, $user, $arguments))) {
                throw new UploadFailure('request_conflict', 'This request_id already belongs to a different upload.');
            } elseif ($manifest['shared'] !== null && ($arguments['confirm_shared'] ?? false) !== true) {
                throw new UploadFailure('shared_confirmation_required', 'This upload requires confirm_shared: true.');
            }
            if ($openSource !== null) {
                return $this->finish($id, $folder, $manifest, $openSource);
            }
            if ($bytes === null) {
                return $this->state($id, $folder, $manifest);
            }
            if ($size > 0) {
                $this->add($folder, $manifest, 0, $bytes);
            }
            return $this->finish($id, $folder, $manifest);
        });
    }

    private function acceptRefreshedLegacyPlan(ISimpleFolder $folder, array $manifest, string $tool, string $user, array $arguments): bool {
        if (!isset($manifest['source']) || $manifest['source'] === 'reference') {
            return false;
        }
        $refreshed = $this->spool->read($folder, 'reference-plan')['plan'] ?? null;
        if (is_string($refreshed) && PlanState::matches($refreshed, $arguments)) {
            return true;
        }
        if ($folder->fileExists('receipt') || $folder->fileExists('aborted')) {
            return false;
        }
        // Keep the original token and authorize the new one against the live destination before resuming.
        $plan = $this->plan($tool, $user, $arguments)[PlanState::ARGUMENT];
        if (!PlanState::matches($plan, $arguments)) {
            return false;
        }
        $this->spool->record($folder, 'reference-plan', ['plan' => $plan]);
        return true;
    }

    public function status(string $id, string $user): array {
        return $this->within($id, $user, fn ($folder, $manifest) => $this->state($id, $folder, $manifest));
    }

    public function chunk(string $id, string $user, array $arguments): array {
        return $this->within($id, $user, function ($folder, $manifest) use ($id, $arguments): array {
            if (isset($manifest['source'])) {
                throw new UploadFailure('reference_required', 'Retry this upload with a reference to the original bytes.');
            }
            $offset = $arguments['offset'];
            $size = min(UploadBytes::CHUNK, $manifest['size'] - $offset);
            if ($size <= 0 || $offset % UploadBytes::CHUNK !== 0) {
                throw new UploadFailure('invalid_offset', 'Use a valid chunk boundary below the declared file size.');
            }
            if ($folder->fileExists('receipt') || $folder->fileExists('aborted')) {
                throw new UploadFailure('upload_closed', 'The upload is closed. Consult its status.');
            }
            $this->destination->assertAvailable($manifest);
            $bytes = UploadBytes::decode($arguments['content_base64'], $size);
            $this->add($folder, $manifest, $offset, $bytes);
            return $this->state($id, $folder, $manifest);
        });
    }

    public function complete(string $id, string $user): array {
        return $this->within($id, $user, fn ($folder, $manifest) => $this->finish($id, $folder, $manifest));
    }

    public function abort(string $id, string $user): array {
        return $this->within($id, $user, function ($folder, $manifest) use ($id): array {
            if (!$folder->fileExists('receipt') && !$folder->fileExists('aborted')) {
                try {
                    $this->recover($folder, $manifest);
                } catch (\OCA\Mcp\Modules\Files\Creation\FileExists) {
                    // A different file at the destination has no effect on cancellation.
                }
                if (!$folder->fileExists('receipt')) {
                    $this->spool->record($folder, 'aborted', ['aborted' => true]);
                }
            }
            $this->spool->clearParts($folder);
            return ['uploadId' => $id, 'status' => $folder->fileExists('receipt') ? 'completed' : 'aborted'];
        });
    }

    /** @return array{ISimpleFolder,array<string,mixed>} */
    private function session(string $id, string $user): array {
        if (preg_match('/\A[a-f0-9]{64}\z/', $id) !== 1) {
            throw new UploadFailure('upload_not_found', 'Upload not found.');
        }
        $folder = $this->spool->find($id);
        $manifest = $folder === null ? null : $this->spool->read($folder, 'manifest');
        if ($manifest === null || $manifest['user'] !== $user || $manifest['connection'] !== $this->connection->current()) {
            throw new UploadFailure('upload_not_found', 'Upload not found.');
        }
        if ($this->spool->expired($folder, $manifest)) {
            throw new UploadFailure('upload_expired', 'This upload expired. Start a new transfer.');
        }
        return [$folder, $manifest];
    }

    private function within(string $id, string $user, callable $work): array {
        if (preg_match('/\A[a-f0-9]{64}\z/', $id) !== 1) {
            throw new UploadFailure('upload_not_found', 'Upload not found.');
        }
        return NodeAccess::run(fn () => $this->spool->locked($id, fn () => $work(...$this->session($id, $user))));
    }

    private function add(ISimpleFolder $folder, array $manifest, int $offset, string $bytes): void {
        if ($folder->fileExists('receipt') || $folder->fileExists('aborted')) {
            return;
        }
        $next = $this->nextOffset($folder, $manifest['size']);
        $name = $this->part($offset);
        if ($offset < $next && $folder->getFile($name)->getContent() === $bytes) {
            return;
        }
        if ($offset !== $next) {
            throw new UploadFailure('offset_conflict', 'The chunk does not match the next byte offset or the recorded bytes.', $next);
        }
        $this->spool->store($folder, $name, $bytes);
    }

    private function part(int $offset): string {
        return 'part-' . sprintf('%08d', $offset);
    }

    private function nextOffset(ISimpleFolder $folder, int $size): int {
        $files = [];
        foreach ($folder->getDirectoryListing() as $file) {
            $files[$file->getName()] = $file;
        }
        $offset = 0;
        while ($offset < $size && isset($files[$this->part($offset)])) {
            $length = min(UploadBytes::CHUNK, $size - $offset);
            if ((int)$files[$this->part($offset)]->getSize() !== $length) {
                break;
            }
            $offset += $length;
        }
        return $offset;
    }

    private function state(string $id, ISimpleFolder $folder, array $manifest): array {
        if ($folder->fileExists('aborted')) {
            return ['uploadId' => $id, 'status' => 'aborted'];
        }
        $receipt = $this->spool->read($folder, 'receipt');
        $this->destination->assertAvailable($manifest, $receipt !== null);
        $data = ['uploadId' => $id, 'path' => $manifest['path'], 'size' => $manifest['size'], 'sha256' => $manifest['digest'],
            'expiresAt' => $manifest['expiresAt'], 'chunkBytes' => UploadBytes::CHUNK];
        if ($receipt !== null) {
            return $data + ['status' => 'completed', 'nextOffset' => $manifest['size'], 'file' => $receipt];
        }
         return $data + ['status' => 'pending', 'nextOffset' => $this->nextOffset($folder, $manifest['size'])];
    }

    private function recover(ISimpleFolder $folder, array $manifest): void {
        $attempt = $this->spool->read($folder, 'publish-attempt');
        if ($attempt === null) {
            return;
        }
        $receipt = $this->destination->recover($manifest, $attempt);
        if ($receipt !== null) {
            $this->spool->record($folder, 'receipt', $receipt);
        }
        $this->spool->forgetAttempt($folder);
    }

    /** @param (\Closure():resource)|null $openSource */
    private function finish(string $id, ISimpleFolder $folder, array $manifest, ?\Closure $openSource = null): array {
        if ($folder->fileExists('aborted')) {
            throw new UploadFailure('upload_aborted', 'This upload was cancelled.');
        }
        if (!$folder->fileExists('receipt')) {
            $this->recover($folder, $manifest);
        }
        if (!$folder->fileExists('receipt')) {
            $size = $manifest['size'];
            if (isset($manifest['source']) && $openSource === null) {
                throw new UploadFailure('reference_required', 'Retry this upload with a reference to the original bytes.');
            }
            $next = $openSource === null ? $this->nextOffset($folder, $size) : $size;
            if ($next !== $size) {
                throw new UploadFailure('upload_incomplete', 'Send the remaining chunks before completing the upload.', $next);
            }
            // Revalidate the live configured upload limit as well as native destination permissions.
            $this->destination->preview($manifest['user'], $manifest['path'], $size);
            $stream = $openSource === null ? tmpfile() : $openSource();
            if ($stream === false) {
                throw new UploadFailure('spool_write_failed', 'Could not assemble the staged file. Retry completion.');
            }
            try {
                if ($openSource === null) {
                    $digest = hash_init('sha256');
                    for ($offset = 0; $offset < $size; $offset += UploadBytes::CHUNK) {
                        $bytes = $folder->getFile($this->part($offset))->getContent();
                        if (strlen($bytes) !== min(UploadBytes::CHUNK, $size - $offset) || fwrite($stream, $bytes) !== strlen($bytes)) {
                            throw new UploadFailure('spool_read_failed', 'Could not assemble the staged file. Retry completion.');
                        }
                        hash_update($digest, $bytes);
                    }
                    if (!hash_equals($manifest['digest'], hash_final($digest))) {
                        throw new UploadFailure('integrity_mismatch', 'The assembled bytes do not match the declared SHA-256. Cancel and restart the upload.');
                    }
                    rewind($stream);
                }
                $receipt = $this->destination->publish(
                    $manifest, $stream,
                    fn ($attempt) => $this->spool->record($folder, 'publish-attempt', $attempt),
                    fn () => $this->spool->forgetAttempt($folder),
                );
                $this->spool->record($folder, 'receipt', $receipt);
                $this->spool->forgetAttempt($folder);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }
        $this->spool->clearParts($folder);
        return $this->state($id, $folder, $manifest);
    }
}
