<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Integration;

use OCP\IConfig;

/** Adapts the optional native app's quantity and adjustment policies and projections. */
class InventoryCheckNativeRules {
    private const SCALE = 'OCA\\InventoryCheck\\Service\\QtyScale';
    private const CODES = 'OCA\\InventoryCheck\\Service\\CodeRules';
    private const REASONS = 'OCA\\InventoryCheck\\Service\\ReasonCodes';
    /** Pinned to FlangeService::KEY_PROJECT_ENABLED / KEY_MAINT_ENABLED in InventoryCheck 1.6.0. */
    private const FLANGE_KEYS = ['project' => 'project_flange_enabled', 'maintenance' => 'maint_flange_enabled'];

    public function __construct(private IConfig $config) {}

    public function currentScale(): int { return (int)$this->call(self::SCALE, 'current', [$this->config]); }

    public function assertCrossReferenceEnabled(string $destinationKind): void {
        $key = self::FLANGE_KEYS[$destinationKind] ?? throw new \LogicException('Unsupported InventoryCheck flange destination.');
        if ($this->config->getAppValue(InventoryCheckNativeServices::APP, $key, '0') !== '1') {
            throw new \OCA\Mcp\Mcp\Tools\Results\ToolFailure(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::FORBIDDEN);
        }
    }
    public function toStorage(mixed $display): int { return (int)$this->call(self::SCALE, 'toStorage', [$this->config, $display]); }
    public function toDisplay(int $storage): int|string { return $this->call(self::SCALE, 'toDisplay', [$this->config, $storage]); }
    public function formatItem(array $item): array { return $this->call(self::SCALE, 'formatItem', [$item, $this->config]); }
    public function formatBalance(array $balance): array { return $this->call(self::SCALE, 'formatBalance', [$balance, $this->config]); }
    public function formatMovement(array $movement): array { return $this->call(self::SCALE, 'formatMovement', [$movement, $this->config]); }

    public function normalizeReason(?string $reason): ?string {
        if ($reason === null) { return null; }
        $reason = (string)$this->call(self::CODES, 'trim', [$reason]);
        if ($reason === '') { return null; }
        if (mb_strlen($reason) > 512) { throw new \InvalidArgumentException('Reason must be at most 512 characters.'); }
        return $reason;
    }

    public function normalizeReasonCode(?string $code): ?string {
        try {
            return $this->call(self::REASONS, 'requireForAdjust', [$this->config, $code]);
        } catch (\Throwable $exception) {
            if (($code === null || trim($code) === '') && (bool)$this->call(self::REASONS, 'isRequired', [$this->config])) {
                throw new \InvalidArgumentException('Choose an adjustment reason code required by InventoryCheck settings.');
            }
            throw $exception;
        }
    }

    public function normalizeLotCode(?string $code, string $trackMode): ?string {
        $code = $code === null ? '' : (string)$this->call(self::CODES, 'trim', [$code]);
        if ($trackMode === 'none') {
            if ($code !== '') { throw new \InvalidArgumentException('Lot code is not allowed for an untracked item.'); }
            return null;
        }
        if (!in_array($trackMode, ['lot', 'serial'], true) || !(bool)$this->call(self::CODES, 'isValidLotCode', [$code])) {
            throw new \InvalidArgumentException('A valid lot or serial code is required.');
        }
        return $code;
    }

    private function call(string $class, string $method, array $arguments): mixed {
        if (!class_exists($class) || !is_callable([$class, $method])) {
            throw new \RuntimeException('The supported InventoryCheck native rules are unavailable.');
        }
        return forward_static_call_array([$class, $method], $arguments);
    }
}
