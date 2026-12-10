<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reading;

use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

final class BudgetCheckRecurringOccurrenceHistory
{
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function read(array $arguments, string $uid): array
    {
        $workspaceId = (int)$arguments['workspaceId'];
        $this->access->workspace($workspaceId, $uid);
        $ruleId = (int)$arguments['ruleId'];
        $from = $arguments['from'] ?? null;
        $to = $arguments['to'] ?? null;
        $limit = (int)($arguments['limit'] ?? 50);
        $afterId = isset($arguments['afterId']) ? (int)$arguments['afterId'] : null;
        $rules = $this->native->recurringRules();
        if (!method_exists($rules, 'supportsOccurrenceHistory') || $rules->supportsOccurrenceHistory() !== true || !method_exists($rules, 'occurrenceHistoryForWorkspace')) {
            throw new \RuntimeException('Recurring occurrence history is unavailable in the installed BudgetCheck extension.');
        }
        return $rules->occurrenceHistoryForWorkspace($workspaceId, $ruleId, $uid, $from, $to, $limit, $afterId);
    }
}
