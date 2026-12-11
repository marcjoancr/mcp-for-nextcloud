<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Reading;

use Closure;
use OCA\Mcp\Mcp\Confirmation\WriteGate;
use OCA\Mcp\Mcp\Tools\Validation\UnknownToolException;

/** Reads a selected source or previews its next effect within the current grants. */
final class CheckSourceReader {
    /**
     * @param Closure(string, array, string):array $call
     * @param Closure(string, string):bool $allows
     */
    public function __construct(private Closure $call, private Closure $allows) {}

    public function read(string $name, array $args, string $uid): ?array {
        unset($args[WriteGate::CONFIRM]);
        try {
            $result = ($this->call)($name, $args, $uid);
        } catch (UnknownToolException) {
            return null;
        }
        return ($result['isError'] ?? false) ? null : ($result['structuredContent'] ?? null);
    }

    /** Reads a source only if the connection currently exposes it. */
    public function readAllowed(string $name, array $args, string $uid): ?array {
        try {
            return $this->allows($uid, $name) ? $this->read($name, $args, $uid) : null;
        } catch (\OCA\Mcp\Access\Policy\PolicyUnavailable) {
            return null;
        }
    }

    public function allows(string $uid, string $name): bool {
        return ($this->allows)($uid, $name);
    }
}
