<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\SnackCheck\Access\SnackCheckAccess;
use OCA\Mcp\Modules\Check\SnackCheck\Integration\SnackCheckNativeServices;

final class SnackCheckConsumption {
    public function __construct(
        private SnackCheckAccess $access,
        private SnackCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $site = $this->access->defaultSite($uid);

        $period = $this->native->periods()->findOpen();
        if ($period === null) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        // Native consumption locks the period before the item. Take the same locks before comparing the plan.
        if ($lock) {
            $period = $this->native->periodRows()->lockRow((int)$period->getId());
            if ($period === null || $period->getState() !== 'open') {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
        }

        $item = $this->findItem($arguments['itemId'], $lock);
        if ((int)$item->getActive() !== 1 || (int)$item->getSiteId() !== (int)$site->getId()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $quantity = $arguments['quantity'];
        $unitCents = (int)$item->getPriceCents();
        if ($unitCents < 0 || $quantity < 1 || $quantity > 100) {
            throw new \InvalidArgumentException('Use an active catalog item and a quantity between 1 and 100.');
        }

        return ['after' => [
            'siteId' => (int)$site->getId(),
            'siteName' => (string)$site->getName(),
            'itemId' => $arguments['itemId'],
            'itemName' => (string)$item->getName(),
            'periodId' => (int)$period->getId(),
            'period' => (string)$period->getLabel(),
            'quantity' => $quantity,
            'unitPriceCents' => $unitCents,
            'lineTotalCents' => $unitCents * $quantity,
            'currency' => (string)$item->getCurrency(),
        ]];
    }

    public function apply(array $state, string $uid): array {
        $after = $state['after'];
        try {
            $this->native->rateLimit()->assertUserLog($uid);
            $result = $this->native->consumption()->create([
                'itemId' => $after['itemId'],
                'qty' => $after['quantity'],
                'idempotencyKey' => 'mcp-' . bin2hex(random_bytes(26)),
                'siteId' => $after['siteId'],
                'actorUserId' => $uid,
                'source' => 'mcp',
                'mode' => 'self',
            ]);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\SnackCheck\\Exception\\DomainException')) {
                throw new ToolFailure(match ($failure->getCode()) {
                    404 => ToolFailure::NOT_FOUND,
                    409 => ToolFailure::CONFLICT,
                    429 => 'SnackCheck rate limit reached. Try again later.',
                    default => ToolFailure::FORBIDDEN,
                });
            }
            throw $failure;
        }

        $log = $result['log'];
        if ((int)$log->getPeriodId() !== $after['periodId'] || (int)$log->getLineTotalCents() !== $after['lineTotalCents']) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return ['consumption' => [
            'id' => (int)$log->getId(),
            'itemId' => (int)$log->getItemId(),
            'quantity' => (int)$log->getQty(),
            'lineTotalCents' => (int)$log->getLineTotalCents(),
            'currency' => $after['currency'],
        ]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertAppAccess($uid);
        if (!isset($privateRefs['snackcheck_consumption_id'])) {
            return;
        }

        $log = $this->native->logs()->find($privateRefs['snackcheck_consumption_id']);
        if ($log === null || $log->getUserId() !== $uid || $log->getLoggedBy() !== $uid
            || $log->getBillingBucket() !== 'personal' || $log->getVoidedAt() !== null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        $id = $result['consumption']['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('SnackCheck did not return a valid consumption ID.');
        }
        return ['snackcheck_consumption_id' => $id];
    }

    private function findItem(int $id, bool $lock): object {
        try {
            $catalog = $this->native->catalog();
            return $lock ? $catalog->getForUpdate($id) : $catalog->get($id);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\SnackCheck\\Exception\\DomainException') && $failure->getCode() === 404) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }
}
