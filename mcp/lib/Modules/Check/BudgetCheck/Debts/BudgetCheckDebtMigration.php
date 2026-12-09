<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Debts;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckDebtAccess;

/** Explicit, repeatable import from the immutable MCP debt archive to native BudgetCheck. */
final class BudgetCheckDebtMigration {
    public function __construct(private InternalDebtStore $legacy, private BudgetCheckDebtAccess $access) {}

    /** @return array{ready:int,migrated:int,alreadyMigrated:int,needsReview:int,mappings:list<array<string,mixed>>} */
    public function run(int $workspaceId, string $managerUid, bool $apply): array {
        $workspace = $this->access->workspace($workspaceId, $managerUid);
        $native = $this->access->nativeDebts();
        $records = $this->legacy->exportForNativeMigration($workspaceId, $workspace['key']);
        if ($records !== [] && (!method_exists($native, 'legacyImportStatus') || !method_exists($native, 'importLegacy'))) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $counts = ['ready' => 0, 'migrated' => 0, 'alreadyMigrated' => 0, 'needsReview' => 0, 'mappings' => []];
        foreach ($records as $record) {
            try {
                $status = $native->legacyImportStatus($workspaceId, $managerUid, $record);
                if ($status === 'alreadyMigrated') {
                    $counts['alreadyMigrated']++;
                    $mapping = $native->legacyImportMapping($workspaceId, $managerUid, $record);
                    if ($mapping !== null) { $counts['mappings'][] = $mapping; }
                    continue;
                }
                if ($status !== 'ready') {
                    $counts['needsReview']++;
                    continue;
                }
                if (!$apply) {
                    $counts['ready']++;
                    continue;
                }
                $imported = $native->importLegacy($workspaceId, $managerUid, $record);
                if ($native->legacyImportStatus($workspaceId, $managerUid, $record) !== 'alreadyMigrated') {
                    $counts['needsReview']++;
                    continue;
                }
                $counts['migrated']++;
                if (isset($imported['mapping']) && is_array($imported['mapping'])) { $counts['mappings'][] = $imported['mapping']; }
            } catch (\Throwable) {
                $counts['needsReview']++;
            }
        }
        return $counts;
    }

    public function assertWorkspaceReady(int $workspaceId, string $managerUid): void {
        $counts = $this->run($workspaceId, $managerUid, false);
        if ($counts['ready'] > 0 || $counts['needsReview'] > 0) {
            throw new ToolFailure('BudgetCheck debt migration is pending; an administrator must review and apply the explicit migration before using debts in this workspace.');
        }
    }
}
