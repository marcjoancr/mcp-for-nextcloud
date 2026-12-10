<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Presentation;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;

final class ContractCheckResult {
    public static function structured(array $data): array {
        return ToolResult::json($data) + ['structuredContent' => $data];
    }

    public static function contract(array $record): array {
        return array_intersect_key($record, array_flip([
            'id', 'refNo', 'title', 'type', 'partnerId', 'partnerName', 'ownerUid', 'scope', 'status',
            'signedAt', 'startDate', 'endDate', 'termKind', 'renewalValue', 'renewalUnit',
            'noticeValue', 'noticeUnit', 'noticeAnchor', 'leadDays', 'costCenter', 'tags',
            'revision', 'deadline', 'deadlineInstanceId', 'costs',
        ]));
    }
}
