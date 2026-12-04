<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Integration;

use Closure;

/** Lazily resolves only the qualified CareCheck 0.4.3 services used by MCP. */
final class CareCheckNativeServices {
	public const APP = 'carecheck';
	public const VERSION = '0.4.3';

	/** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve, private ?Closure $buildTaskCatalog = null) {}

    public function taskCatalog(): object {
        return ($this->resolve)('OCA\\CareCheck\\Db\\TaskCatalogMapper');
    }

    public function newTaskCatalog(): object {
        if ($this->buildTaskCatalog !== null) {
            return ($this->buildTaskCatalog)();
        }
        $class = 'OCA\\CareCheck\\Db\\TaskCatalog';
        if (!class_exists($class)) {
            throw new \LogicException('The CareCheck task catalogue entity is unavailable.');
        }
        return new $class();
    }

	public function acl(): object {
		return ($this->resolve)('OCA\\CareCheck\\Service\\AclService');
	}

	public function tours(): object {
		return ($this->resolve)('OCA\\CareCheck\\Service\\TourService');
	}
}
