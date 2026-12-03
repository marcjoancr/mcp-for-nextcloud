<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Integration;

use Closure;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/** Converts CustomerCheck service exceptions into stable MCP tool failures. */
final class CustomerCheckErrors {
    public static function run(Closure $operation): mixed {
        try {
            return $operation();
        } catch (ToolFailure|\InvalidArgumentException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            if (is_a($exception, 'OCA\\CustomerCheck\\Exception\\NotFoundException')
                || $exception instanceof \OCP\AppFramework\Db\DoesNotExistException) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($exception, 'OCA\\CustomerCheck\\Exception\\ValidationException')) {
                throw new ToolFailure(Translator::t('CustomerCheck refused the values or this action for the workspace.'));
            }
            if (is_a($exception, 'OCA\\CustomerCheck\\Exception\\ConflictException')) {
                throw new ToolFailure(Translator::t('The CustomerCheck record changed. Read it again before retrying.'));
            }
            throw new ToolFailure(Translator::t('CustomerCheck could not complete the request.'));
        }
    }
}
