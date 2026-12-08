<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Debts;

final class InternalDebt {
    public const MAX_AMOUNT = 9_999_999_999_999;

    public function __construct(
        public readonly int $amountMinor,
        public readonly int $settledMinor,
        public readonly string $incurredOn,
        public readonly bool $cancelled,
    ) {}

    public function outstandingMinor(): int {
        return $this->cancelled ? 0 : $this->amountMinor - $this->settledMinor;
    }

    public function status(): string {
        if ($this->cancelled) {
            return 'cancelled';
        }
        return $this->outstandingMinor() === 0 ? 'settled' : 'open';
    }

    public function settle(int $amountMinor, string $paidOn): self {
        if ($amountMinor < 1 || $amountMinor > $this->outstandingMinor()) {
            throw new \InvalidArgumentException('Use a positive settlement up to the outstanding amount.');
        }
        if ($paidOn < $this->incurredOn) {
            throw new \InvalidArgumentException('The payment date cannot precede the debt.');
        }
        return new self($this->amountMinor, $this->settledMinor + $amountMinor, $this->incurredOn, false);
    }

    public function cancel(): self {
        if ($this->cancelled || $this->settledMinor !== 0) {
            throw new \InvalidArgumentException('Only an open debt without settlements can be cancelled.');
        }
        return new self($this->amountMinor, 0, $this->incurredOn, true);
    }
}
