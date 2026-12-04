<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\KanzleiCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class KanzleiCheckPlanRenderer {
    public static function documentRequest(array $plan): string {
        $draft = $plan['draft'] ?? $plan['state'] ?? $plan;
        $deadline = $draft['deadline'] ?? null;
        if (!is_string($deadline) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $deadline) !== 1) $deadline = null;
        $text = sprintf('Create open request “%s” for KanzleiCheck organisation %d with %d items%s. It will be visible to organisation users; native reminder policy may send follow-up email.',
            PlanText::quoted((string)($draft['title'] ?? '')), (int)($draft['orgId'] ?? $draft['organisationId'] ?? 0), count($draft['items'] ?? []),
            $deadline !== null ? ' by ' . $deadline : '');
        foreach ($draft['items'] ?? [] as $item) {
            if (is_array($item)) $text .= ' Requested item · ' . PlanText::quoted((string)($item['kind'] ?? 'upload')) . ': ' . PlanText::quoted((string)($item['label'] ?? ''));
        }
        return $text;
    }
}
