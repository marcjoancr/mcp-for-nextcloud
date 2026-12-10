<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\ProjectWorkspaceLinks;

final class ProjectWorkspaceLinkSchema {
    public static function id(string $description): array {
        return ['type' => 'integer', 'minimum' => 1, 'description' => $description];
    }

    public static function hash(): array {
        return ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'];
    }

    public static function requestKey(): array {
        return ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'pattern' => '^[A-Za-z0-9._:-]+$'];
    }

    public static function reason(): array {
        return ['type' => 'string', 'minLength' => 1, 'maxLength' => 255];
    }
}
