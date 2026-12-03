<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check;

use OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckModule;

final class CheckModuleCatalog {
    /** Check app modules in tools/list order. */
    public const MODULES = [
        CustomerCheckModule::class,
    ];
}
