<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\DefectCheck\Tools\ListPublishedForms;
use OCA\Mcp\Modules\Check\DefectCheck\Tools\ReadLinkedTicket;
use OCA\Mcp\Modules\Check\DefectCheck\Tools\ReadPublishedForm;
use OCA\Mcp\Modules\Check\DefectCheck\Tools\SubmitReport;

final class DefectCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ListPublishedForms::class, ReadPublishedForm::class, ReadLinkedTicket::class, SubmitReport::class];
    }

    public static function definitions(): array {
        $definitions = [];
        foreach (self::classes() as $class) {
            $definition = $class::definition();
            $definitions[$definition->name] = $definition->toArray();
        }
        return $definitions;
    }
}
