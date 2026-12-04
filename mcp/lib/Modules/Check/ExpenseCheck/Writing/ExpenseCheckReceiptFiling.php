<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Writing;

use Closure;
use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Platform\FileAccess\Nodes\NodeAccess;
use OCP\Files\File;
use OCP\Files\IRootFolder;

/** Files the authenticated user's inbox receipt to one exact line on their editable claim. */
final class ExpenseCheckReceiptFiling {
    private const MAX_RECEIPT_BYTES = 5 * 1024 * 1024;
    private const RECEIPT_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'application/pdf', 'application/xml', 'text/xml'];

    /** @param Closure(array, string):bool $freshGrant */
    public function __construct(
        private ExpenseCheckAccess $access,
        private ExpenseCheckNativeServices $native,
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
        $this->authorize($arguments, $uid, true);
        $result = $this->journal->execute($tool->name, $uid, $arguments, function () use ($tool, $arguments, $uid): array {
            $this->assertGrant($tool, $uid);
            $state = ['action' => $tool->name] + BeforeEffectFailure::preflight(fn () => $this->snapshot($arguments, $uid));
            if (!PlanState::matches($this->states->of($tool->name, $uid, $state), $arguments)) {
                $changed = $state;
                $changed[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $changed);
                throw new PlanChanged($this->journal->plan($tool->name, $uid, $arguments, $changed));
            }
            $this->authorize($arguments, $uid);
            $receipt = $this->requireInboxReceipt($arguments['receiptId'], $uid);
            $file = $this->requireReceiptFile($receipt, $uid);
            if ((string)$file->getEtag() !== $state['before']['receipt']['etag']) {
                $changed = ['action' => $tool->name] + BeforeEffectFailure::preflight(fn () => $this->snapshot($arguments, $uid));
                $changed[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $changed);
                throw new PlanChanged($this->journal->plan($tool->name, $uid, $arguments, $changed));
            }
            // The native service moves the Nextcloud node before updating its DB row. Reserve and checkpoint first;
            // an exception after this point is uncertain and OperationJournal will never invoke this closure on replay.
            $this->journal->checkpoint(['native_write_started' => true]);
            $claim = $this->native->lifecycle()->loadVisible($arguments['claimId'], $uid);
            $line = $this->requireLine($claim->getId(), $arguments['lineId']);
            $attached = $this->native->attachmentService()->fileFromInbox($receipt, $claim, $line, $uid);
            return ['receipt' => [
                'id' => (int)$attached->getId(),
                'name' => (string)$attached->getName(),
                'mime' => (string)$attached->getMime(),
                'sizeBytes' => (int)$attached->getSize(),
                'claimId' => (int)$claim->getId(),
                'lineId' => (int)$line->getId(),
            ]];
        }, function () use ($arguments, $uid, $tool): void {
            $this->assertGrant($tool, $uid);
            $this->authorize($arguments, $uid, true);
        }, resourceTarget: 'expensecheck-receipt:' . $arguments['receiptId']);
        if (($result['operation']['replayed'] ?? false) === true) {
            $receipt = $this->findFiledReceipt($arguments, $uid);
            if ($receipt !== null) {
                $result['receipt'] = [
                    'id' => (int)$receipt->getId(), 'name' => (string)$receipt->getName(),
                    'mime' => (string)$receipt->getMime(), 'sizeBytes' => (int)$receipt->getSize(),
                    'claimId' => (int)$arguments['claimId'], 'lineId' => (int)$arguments['lineId'],
                ];
            }
        }
        return $result;
    }

    /** @return array<string, mixed> */
    private function snapshot(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $claim = $this->native->lifecycle()->loadVisible($arguments['claimId'], $uid);
        if ($claim->getUserId() !== $uid || !in_array($claim->getStatus(), ['draft', 'changes_requested'], true)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $line = $this->requireLine($claim->getId(), $arguments['lineId']);
        $receipt = $this->requireInboxReceipt($arguments['receiptId'], $uid);
        $file = $this->requireReceiptFile($receipt, $uid);
        return ['before' => [
            'receipt' => ['id' => (int)$receipt->getId(), 'name' => (string)$receipt->getName(), 'mime' => (string)$file->getMimetype(), 'sizeBytes' => (int)$file->getSize(), 'etag' => (string)$file->getEtag()],
            'claim' => ['id' => (int)$claim->getId(), 'number' => (string)$claim->getClaimNo(), 'status' => (string)$claim->getStatus()],
            'line' => ['id' => (int)$line->getId(), 'type' => (string)$line->getLineType(), 'date' => $line->getOccurredOn()->format('Y-m-d'), 'amountMinor' => (int)$line->getAmountMinor()],
        ], 'after' => ['claimId' => (int)$claim->getId(), 'lineId' => (int)$line->getId()]];
    }

    private function authorize(array $arguments, string $uid, bool $allowAlreadyFiled = false): void {
        $this->access->assertAppAccess($uid);
        $claim = $this->native->lifecycle()->loadVisible($arguments['claimId'], $uid);
        if ($claim->getUserId() !== $uid || !in_array($claim->getStatus(), ['draft', 'changes_requested'], true)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->requireLine($claim->getId(), $arguments['lineId']);
        if ($allowAlreadyFiled) {
            foreach ($this->native->attachments()->findByClaim($claim->getId()) as $receipt) {
                if ((int)$receipt->getId() === $arguments['receiptId'] && $receipt->getInbox() === 0
                    && $receipt->getUploadedBy() === $uid && $receipt->getClaimId() === $claim->getId()
                    && $receipt->getLineId() === $arguments['lineId']) { $this->requireReceiptFile($receipt, $uid); return; }
            }
        }
        $receipt = $this->requireInboxReceipt($arguments['receiptId'], $uid);
        $this->requireReceiptFile($receipt, $uid);
    }

    private function requireLine(int $claimId, int $lineId): object {
        foreach ($this->native->lines()->findByClaim($claimId) as $line) {
            if ((int)$line->getId() === $lineId && (int)$line->getClaimId() === $claimId) { return $line; }
        }
        throw new ToolFailure(ToolFailure::NOT_FOUND);
    }

    private function requireInboxReceipt(int $receiptId, string $uid): object {
        foreach ($this->native->attachments()->findInbox($uid) as $receipt) {
            if ((int)$receipt->getId() === $receiptId && $receipt->getInbox() === 1
                && $receipt->getUploadedBy() === $uid && $receipt->getClaimId() === null) { return $receipt; }
        }
        throw new ToolFailure(ToolFailure::NOT_FOUND);
    }

    private function requireReceiptFile(object $receipt, string $uid): File {
        $this->files->clearCache(true);
        $this->files->assertScopeReadable();
        return NodeAccess::run(function () use ($receipt, $uid): File {
            foreach ($this->root->getUserFolder($uid)->getById((int)$receipt->getFileId()) as $node) {
                if (!$node instanceof File || (int)$node->getId() !== (int)$receipt->getFileId()) { continue; }
                $this->files->assertVisible($node);
                if (!$node->isReadable()) { break; }
                $mime = strtolower((string)$node->getMimetype());
                $size = (int)$node->getSize();
                if ((string)$node->getName() !== (string)$receipt->getName()
                    || $mime !== strtolower((string)$receipt->getMime())
                    || $size !== (int)$receipt->getSize()
                    || $size < 1 || $size > min(self::MAX_RECEIPT_BYTES, (int)$this->native->settings()->attachmentMaxMb() * 1048576)
                    || !in_array($mime, self::RECEIPT_MIMES, true)) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                return $node;
            }
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        });
    }

    private function findFiledReceipt(array $arguments, string $uid): ?object {
        foreach ($this->native->attachments()->findByClaim($arguments['claimId']) as $receipt) {
            if ((int)$receipt->getId() === $arguments['receiptId'] && $receipt->getInbox() === 0
                && $receipt->getUploadedBy() === $uid && $receipt->getClaimId() === $arguments['claimId']
                && $receipt->getLineId() === $arguments['lineId']) { return $receipt; }
        }
        return null;
    }

    private function assertGrant(ToolDefinition $tool, string $uid): void {
        if (!(($this->freshGrant)($tool->toArray(), $uid))) { throw new BeforeEffectFailure(ToolFailure::FORBIDDEN); }
    }
}
