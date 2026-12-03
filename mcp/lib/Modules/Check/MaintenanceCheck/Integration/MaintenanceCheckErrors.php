<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Integration;

use Closure;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

final class MaintenanceCheckErrors {
    public static function run(Closure $operation): mixed {
        try {
            return $operation();
        } catch (ToolFailure|\InvalidArgumentException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            if (is_a($exception, 'OCA\\MaintenanceCheck\\Exception\\NotFoundException')
                || $exception instanceof \OCP\AppFramework\Db\DoesNotExistException) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($exception, 'OCA\\MaintenanceCheck\\Exception\\PermissionDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($exception, 'OCA\\MaintenanceCheck\\Exception\\AppAccessDeniedException')) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
            if (is_a($exception, 'OCA\\MaintenanceCheck\\Exception\\ValidationException')) {
                throw new ToolFailure(Translator::t('MaintenanceCheck refused this request.'));
            }
            throw new ToolFailure(Translator::t('MaintenanceCheck could not complete the request.'));
        }
    }
}
