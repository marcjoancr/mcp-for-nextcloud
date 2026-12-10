<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\CycleCounts;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;

/** MCP read/confirmed-write adapter for native InventoryCheck cycle-count campaigns. */
final class InventoryCheckCycleCounts {
    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckNativeRules $rules,
    ) {}

    public function list(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $result = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->list(
            $uid, $args['status'] ?? null, $args['limit'] ?? 50, $args['offset'] ?? 0,
        ));
        $result['trackedLotSerialPolicy'] = 'Native cycle-count creation excludes lot/serial-tracked items.';
        return $result;
    }

    public function read(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get(
            $uid, $args['campaignId'], $args['limit'] ?? 50, $args['offset'] ?? 0,
        ));
        if (is_array($campaign['lines'] ?? null)) {
            $campaign['lines'] = array_map(fn (array $line): array => $this->formatLine($line), $campaign['lines']);
        }
        $campaign['lotSerialPolicy'] = 'Native campaign creation excludes lot/serial-tracked items. If an included item later changes to lot/serial tracking, native close rejects the campaign.';
        return $campaign;
    }

    public function closeSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->assertOfficeAccess($uid);
        $campaignId = $args['campaignId'];
        if ($lock) {
            // Native order is campaign → item rows → location → balances. This first
            // lock serializes setCount with the reviewed exact line set.
            $this->native->cycleCampaignMapper()->lockById($campaignId, true);
        }
        $review = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->previewClose($uid, $campaignId));
        if (is_array($review['lines'] ?? null)) {
            $review['lines'] = array_map(function (array $line): array {
                foreach (['systemQty', 'qtyCounted', 'currentQty'] as $field) {
                    if (is_int($line[$field] ?? null)) { $line[$field] = $this->rules->toDisplay($line[$field]); }
                }
                return $line;
            }, $review['lines']);
        }
        if (($review['status'] ?? null) !== 'counting') { throw new ToolFailure('This cycle count is no longer being counted.'); }
        if ((int)($review['linesUncounted'] ?? 0) !== 0) { throw new ToolFailure('Every campaign line must be counted before close.'); }
        if ((int)($review['postedLineCount'] ?? 0) !== 0) { throw new ToolFailure('This campaign contains an already-posted line and needs native review.'); }
        if ((int)($review['conflictCount'] ?? 0) !== 0) {
            throw new ToolFailure('Live stock conflicts with the frozen count. Review the conflict lines; MCP close never acknowledges conflicts.');
        }
        return ['before' => $review, 'after' => [
            'status' => 'closed', 'lineCount' => (int)$review['linesTotal'],
            'snapshotHash' => (string)$review['snapshotHash'],
        ]];
    }

    public function close(array $state, string $uid): array {
        $before = $state['before'];
        $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->close(
            $uid, (int)$before['campaignId'], false, false, (string)$before['snapshotHash'], true,
        ));
        if (is_array($campaign['lines'] ?? null)) {
            $campaign['lines'] = array_map(fn (array $line): array => $this->formatLine($line), $campaign['lines']);
        }
        return ['campaign' => $campaign];
    }

    public function authorizeClose(array $args, string $uid, array $refs): void {
        $this->access->assertOfficeAccess($uid);
        $campaignId = $refs['inventorycheck_campaign_id'] ?? $args['campaignId'];
        if ($campaignId !== $args['campaignId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get($uid, $campaignId, 1, 0));
    }

    public function dispatchDeferredNotifications(array $campaign): array {
        $ids = $campaign['deferredLowStockItemIds'] ?? [];
        unset($campaign['deferredLowStockItemIds']);
        foreach ($ids as $itemId) {
            if (is_int($itemId) && $itemId > 0) {
                // Called only after CheckLocalWrite returns, which is after its outer commit.
                // Native low-stock notification is intentionally best effort.
                try { $this->native->movements()->notifyLowStockAfterChange($itemId); } catch (\Throwable) {}
            }
        }
        return $campaign;
    }

    public static function closeReferences(array $result): array {
        return ['inventorycheck_campaign_id' => (int)$result['campaign']['id'],
            'inventorycheck_location_id' => (int)$result['campaign']['locationId']];
    }

    public function createSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->assertOfficeAccess($uid);
        $locationId = $args['locationId'];
        $location = InventoryCheckErrors::run(fn (): array => $this->native->locations()->get($uid, $locationId));
        if ($lock) {
            $this->native->locationMapper()->lockById($locationId, true);
            $location = InventoryCheckErrors::run(fn (): array => $this->native->locations()->get($uid, $locationId));
        }
        if (($location['active'] ?? false) !== true) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $codeRules = 'OCA\\InventoryCheck\\Service\\CodeRules';
        $name = $codeRules::trim($args['name']);
        if ($name === '' || mb_strlen($name) > 255) { throw new \InvalidArgumentException('Campaign name must be 1–255 characters.'); }
        return ['after' => [
            'locationId' => $locationId, 'locationCode' => (string)($location['code'] ?? ''),
            'locationName' => (string)($location['name'] ?? ''), 'name' => $name,
            'rosterSelection' => 'native_at_confirmation',
            'trackedLotSerialItems' => 'excluded_by_native_cycle_count',
        ]];
    }

    public function create(array $state, string $uid): array {
        $after = $state['after'];
        $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->create(
            $uid, (int)$after['locationId'], (string)$after['name'],
        ));
        return ['campaign' => $campaign, 'rosterSelection' => 'native_at_confirmation',
            'trackedLotSerialItems' => 'excluded_by_native_cycle_count'];
    }

    public function startSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->assertOfficeAccess($uid);
        $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get($uid, $args['campaignId'], 1, 0));
        if ($lock) {
            $this->native->cycleCampaignMapper()->lockById($args['campaignId'], true);
            $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get($uid, $args['campaignId'], 1, 0));
        }
        if (($campaign['status'] ?? null) !== 'open') { throw new ToolFailure('This cycle count is no longer open.'); }
        return ['before' => [
            'campaignId' => (int)$campaign['id'], 'locationId' => (int)$campaign['locationId'],
            'name' => (string)$campaign['name'], 'status' => (string)$campaign['status'],
            'linesTotal' => (int)($campaign['linesTotal'] ?? 0), 'linesCounted' => (int)($campaign['linesCounted'] ?? 0),
        ], 'after' => ['status' => 'counting']];
    }

    public function start(array $state, string $uid): array {
        $campaignId = (int)$state['before']['campaignId'];
        return ['campaign' => InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->startCounting($uid, $campaignId))];
    }

    public function countSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->assertAppAccess($uid);
        $campaignId = $args['campaignId'];
        $lineId = $args['lineId'];
        // CycleCountService::get is the native location-ACL authority. The adapter
        // reads a single known line and never walks campaign pages for authorization.
        $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get($uid, $campaignId, 1, 0));
        if ($lock) {
            $this->native->cycleCampaignMapper()->lockById($campaignId, true);
            $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get($uid, $campaignId, 1, 0));
        }
        $lineMapper = $this->native->cycleLineMapper();
        $line = InventoryCheckErrors::run(fn () => $lineMapper->findById($lineId));
        if ((int)$line->getCampaignId() !== $campaignId) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        if ((string)($campaign['status'] ?? '') !== 'counting') {
            throw new ToolFailure('This cycle count is not open for counting.');
        }
        if ($line->getPostedMovId() !== null) { throw new ToolFailure('This cycle-count line has already been posted.'); }
        $scale = $this->rules->currentScale();
        $qtyStorage = $this->rules->toStorage($args['qtyCounted']);
        $semantics = 'OCA\\InventoryCheck\\Service\\CycleCountSemantics';
        if (!$semantics::isQtyCountedValid($qtyStorage)) {
            throw new \InvalidArgumentException('Counted quantity must be between zero and the native quantity limit.');
        }
        if ($this->rules->currentScale() !== $scale) { throw new \InvalidArgumentException('InventoryCheck quantity units changed; review the count again.'); }
        return ['before' => [
            'campaignId' => $campaignId, 'campaignStatus' => (string)$campaign['status'],
            'locationId' => (int)$campaign['locationId'], 'lineId' => $lineId,
            'itemId' => (int)$line->getItemId(), 'systemQtyStorage' => (int)$line->getSystemQty(),
            'systemQty' => $this->rules->toDisplay((int)$line->getSystemQty()),
            'qtyCountedStorage' => $line->getQtyCounted() === null ? null : (int)$line->getQtyCounted(),
            'qtyCountedBefore' => $line->getQtyCounted() === null ? null : $this->rules->toDisplay((int)$line->getQtyCounted()),
            'postedMovementId' => $line->getPostedMovId() === null ? null : (int)$line->getPostedMovId(),
            'updatedAt' => (int)$line->getUpdatedAt(), 'quantityScale' => $scale,
        ], 'after' => ['qtyCountedStorage' => $qtyStorage, 'qtyCounted' => $this->rules->toDisplay($qtyStorage), 'quantityScale' => $scale]];
    }

    public function setCount(array $state, string $uid): array {
        if ($this->rules->currentScale() !== (int)$state['after']['quantityScale']) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed. Review the count again.');
        }
        $line = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->setCount(
            $uid, (int)$state['before']['lineId'], (int)$state['after']['qtyCountedStorage'],
        ));
        $line = $this->formatLine($line);
        return ['campaignId' => (int)$state['before']['campaignId'], 'locationId' => (int)$state['before']['locationId'],
            'line' => $line, 'quantityScale' => (int)$state['after']['quantityScale']];
    }

    public function authorizeCreate(array $args, string $uid, array $refs): void {
        $this->access->assertOfficeAccess($uid);
        if (($refs['inventorycheck_location_id'] ?? $args['locationId']) !== $args['locationId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        InventoryCheckErrors::run(fn (): array => $this->native->locations()->get($uid, $args['locationId']));
        if (isset($refs['inventorycheck_campaign_id'])) {
            $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get($uid, $refs['inventorycheck_campaign_id'], 1, 0));
            if ((int)$campaign['locationId'] !== $args['locationId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        }
    }

    public function authorizeCampaign(array $args, string $uid, array $refs): void {
        $campaignId = $refs['inventorycheck_campaign_id'] ?? $args['campaignId'];
        if (isset($args['campaignId']) && $campaignId !== $args['campaignId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $this->access->assertOfficeAccess($uid);
        InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get($uid, $campaignId, 1, 0));
    }

    public function authorizeCount(array $args, string $uid, array $refs): void {
        $this->access->assertAppAccess($uid);
        $campaignId = $refs['inventorycheck_campaign_id'] ?? $args['campaignId'];
        $lineId = $refs['inventorycheck_line_id'] ?? $args['lineId'];
        if ($campaignId !== $args['campaignId'] || $lineId !== $args['lineId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $campaign = InventoryCheckErrors::run(fn (): array => $this->native->cycleCounts()->get($uid, $campaignId, 1, 0));
        $line = InventoryCheckErrors::run(fn () => $this->native->cycleLineMapper()->findById($lineId));
        if ((int)$line->getCampaignId() !== $campaignId || !in_array((string)$campaign['status'], ['open', 'counting'], true)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public static function campaignReferences(array $result): array {
        return ['inventorycheck_campaign_id' => (int)$result['campaign']['id'],
            'inventorycheck_location_id' => (int)$result['campaign']['locationId']];
    }

    public static function countReferences(array $result): array {
        return ['inventorycheck_campaign_id' => $result['campaignId'], 'inventorycheck_location_id' => $result['locationId'],
            'inventorycheck_line_id' => (int)$result['line']['id']];
    }

    private function formatLine(array $line): array {
        foreach (['systemQty', 'qtyCounted', 'currentQty'] as $field) {
            if (is_int($line[$field] ?? null)) { $line[$field] = $this->rules->toDisplay($line[$field]); }
        }
        return $line;
    }
}
