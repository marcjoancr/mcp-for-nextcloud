<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class AssetFilePlanRenderer {
    public static function render(string $tool, array $plan): string {
        $asset = 'InventoryCheck asset #' . (int)($plan['assetId'] ?? 0) . ' · revision ' . (int)($plan['revision'] ?? 0);
        if ($tool === 'inventorycheck_detach_asset_file') {
            return implode("\n", ['Detach reference #' . (int)($plan['fileLink']['id'] ?? 0), $asset,
                'Reason · ' . PlanText::quoted($plan['reason'] ?? ''), 'The original file remains in Files.']);
        }
        return implode("\n", ['Link a Files original to a serialized asset', $asset,
            'File #' . (int)($plan['fileId'] ?? 0) . ' · ' . PlanText::quoted($plan['fileName'] ?? ''),
            'Role · ' . PlanText::inline($plan['role'] ?? '') . ' · ETag ' . PlanText::inline($plan['etag'] ?? ''),
            'This review does not change stock, custody or ownership.']);
    }
}
