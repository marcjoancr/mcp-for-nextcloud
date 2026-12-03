<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Integration;

use Closure;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/** Converts ProjectCheck exceptions into stable tool failures. */
final class ProjectCheckErrors {
    public static function run(Closure $operation): mixed {
        try {
            return $operation();
        } catch (ToolFailure|\InvalidArgumentException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            if (is_a($exception, 'OCA\\ProjectCheck\\Exception\\ProjectNotFoundException')
                || $exception instanceof \OCP\AppFramework\Db\DoesNotExistException) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($exception, 'OCA\\ProjectCheck\\Exception\\PermissionDeniedException')) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
            if (is_a($exception, 'OCA\\ProjectCheck\\Exception\\ValidationException')) {
                throw new ToolFailure(Translator::t('ProjectCheck refused the values or this action.'));
            }
            throw new ToolFailure(Translator::t('ProjectCheck could not complete the request.'));
        }
    }
}
