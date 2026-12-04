<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Integration;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/** ACL bridge for explicitly granted Check-to-Check references. */
final class InventoryCheckDestinationAccess {
    /** @param Closure(string,int):array{id:int,label:string} $project @param Closure(string,int):array{id:int,label:string} $maintenance */
    public function __construct(private Closure $project, private Closure $maintenance) {}

    /** @return array{id:int,label:string} */
    public function project(string $uid, int $id): array { return $this->resolve($this->project, $uid, $id); }

    /** @return array{id:int,label:string} */
    public function maintenance(string $uid, int $id): array { return $this->resolve($this->maintenance, $uid, $id); }

    /** @return array{id:int,label:string} */
    private function resolve(Closure $access, string $uid, int $id): array {
        $target = $access($uid, $id);
        if (!is_array($target) || ($target['id'] ?? null) !== $id || !is_string($target['label'] ?? null) || trim($target['label']) === '') {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ['id' => $id, 'label' => $target['label']];
    }
}
