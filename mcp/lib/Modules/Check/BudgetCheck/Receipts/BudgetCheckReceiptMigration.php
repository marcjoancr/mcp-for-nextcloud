<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Receipts;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

/** One-way import from the legacy archive, with the original caller's current native access. */
final class BudgetCheckReceiptMigration {
    public function __construct(
        private BudgetCheckReceiptStore $legacy,
        private BudgetCheckReceiptLinks $receipts,
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private IDBConnection $db,
    ) {}

    public function run(int $workspaceId, string $manager, bool $apply): array {
        if (!$this->native->supportsFileReferences()) {
            throw new ToolFailure('BudgetCheck file references are unavailable.');
        }
        $workspaceKey = BudgetCheckReceiptLinks::workspaceKey($this->access->managerWorkspace($workspaceId, $manager));
        $counts = ['ready' => 0, 'migrated' => 0, 'alreadyMigrated' => 0, 'needsReview' => 0];
        $cursor = null;
        while (($rows = $this->legacy->page($workspaceKey, $cursor)) !== []) {
            foreach ($rows as $row) {
                $cursor = [(int)$row['transaction_id'], (string)$row['transaction_key'], (int)$row['file_id']];
                $counts[$this->process($workspaceId, $workspaceKey, $row, $apply)]++;
            }
        }
        return $counts;
    }

    private function process(int $workspaceId, string $workspaceKey, array $row, bool $apply): string {
        if ($row['native_attachment_id'] !== null) {
            return 'alreadyMigrated';
        }
        if ($apply) {
            $this->db->beginTransaction();
        }
        try {
            if ($apply && $this->legacy->checkpointForUpdate($workspaceKey, $row) !== null) {
                $this->db->commit();
                return 'alreadyMigrated';
            }
            $attachment = $this->receipts->rehearseLegacyReference($workspaceId, $workspaceKey, $row, $apply);
            if (!$apply) {
                return 'ready';
            }
            $this->legacy->markMigrated($workspaceKey, $row, $attachment['id']);
            $this->db->commit();
            return 'migrated';
        } catch (ToolFailure) {
            if ($apply) {
                $this->db->rollBack();
            }
            return 'needsReview';
        } catch (\Throwable $e) {
            if ($apply) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
