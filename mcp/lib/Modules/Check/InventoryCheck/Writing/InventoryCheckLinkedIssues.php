<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckDestinationAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;

/** Issues stock with a fixed native reference type after authorizing both apps and resources. */
final class InventoryCheckLinkedIssues {
    private ?int $pendingScale = null;

    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckNativeRules $rules,
        private InventoryCheckDestinationAccess $destinations,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock, string $destinationKind): array {
        $this->pendingScale = null;
        $this->rules->assertCrossReferenceEnabled($destinationKind);
        $target = $this->access->movementTarget($uid, (int)$arguments['itemId'], (int)$arguments['locationId'], true);
        // Native issueWithRef deliberately accepts no lot/serial code; fail closed for tracked stock.
        if (($target['item']['trackMode'] ?? 'none') !== 'none') {
            throw new \InvalidArgumentException('Linked issue does not support lot- or serial-tracked items.');
        }
        $refId = (int)$arguments['destinationId'];
        $destination = $this->destination($destinationKind, $uid, $refId);
        $scale = $this->rules->currentScale();
        $qty = $this->rules->toStorage($arguments['quantity']);
        if ($qty <= 0) { throw new \InvalidArgumentException('Issue quantity must be greater than zero.'); }
        if ($this->rules->currentScale() !== $scale) { throw new \InvalidArgumentException('InventoryCheck quantity units changed. Review the issue again.'); }
        $reason = $this->rules->normalizeReason($arguments['reason'] ?? null);
        $location = $this->native->locations()->get($uid, (int)$arguments['locationId']);
        return ['issue' => [
            'destinationKind' => $destinationKind, 'destinationId' => $refId, 'destinationLabel' => $destination['label'],
            'itemId' => (int)$target['item']['id'], 'itemName' => (string)($target['item']['name'] ?? ''),
            'locationId' => (int)$location['id'], 'locationName' => (string)($location['name'] ?? ''),
            'quantityStorage' => $qty, 'quantity' => $this->rules->toDisplay($qty), 'quantityScale' => $scale, 'reason' => $reason,
        ]];
    }

    public function apply(array $state, string $uid): array {
        $issue = $state['issue'];
        $this->rules->assertCrossReferenceEnabled($issue['destinationKind']);
        if ($this->rules->currentScale() !== $issue['quantityScale']) { throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed. Review the issue again.'); }
        // These are the exact stable reference constants accepted by InventoryCheck's StockIssueFacade.
        $refType = $issue['destinationKind'] === 'project' ? 'project' : 'maint_wo';
        $result = $this->native->movements()->issueWithRef(
            $uid, $issue['itemId'], $issue['locationId'], $issue['quantityStorage'], $issue['reason'],
            $refType, $issue['destinationId'], false,
        );
        return [
            'destinationKind' => $issue['destinationKind'], 'destinationId' => $issue['destinationId'],
            'itemId' => $issue['itemId'], 'locationId' => $issue['locationId'],
            'movementId' => $result['movements'][0]['id'] ?? null, 'quantityScale' => $issue['quantityScale'],
        ];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs, string $destinationKind): void {
        $this->rules->assertCrossReferenceEnabled($destinationKind);
        $item = $privateRefs['inventorycheck_item_id'] ?? (int)$arguments['itemId'];
        $location = $privateRefs['inventorycheck_location_id'] ?? (int)$arguments['locationId'];
        $destination = $privateRefs['inventorycheck_destination_' . $destinationKind . '_id'] ?? (int)$arguments['destinationId'];
        if ($item !== (int)$arguments['itemId'] || $location !== (int)$arguments['locationId'] || $destination !== (int)$arguments['destinationId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->movementTarget($uid, $item, $location, true);
        $this->destination($destinationKind, $uid, $destination);
        if ($this->pendingScale !== null) {
            $scale = $this->pendingScale; $this->pendingScale = null;
            if ($this->rules->currentScale() !== $scale) { throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed before commit.'); }
        }
    }

    public function references(array $result, string $destinationKind): array {
        $refs = [];
        foreach (['itemId' => 'inventorycheck_item_id', 'locationId' => 'inventorycheck_location_id', 'movementId' => 'inventorycheck_movement_id'] as $field => $key) {
            if (is_int($result[$field] ?? null) && $result[$field] > 0) { $refs[$key] = $result[$field]; }
        }
        $destinationId = $result['destinationId'] ?? null;
        if (!is_int($destinationId) || $destinationId < 1 || count($refs) !== 3 || !is_int($result['quantityScale'] ?? null)) {
            throw new \LogicException('InventoryCheck did not return valid linked issue references.');
        }
        $refs['inventorycheck_destination_' . $destinationKind . '_id'] = $destinationId;
        $this->pendingScale = $result['quantityScale'];
        return $refs;
    }

    /** @return array{id:int,label:string} */
    private function destination(string $kind, string $uid, int $id): array {
        return match ($kind) {
            'project' => $this->destinations->project($uid, $id),
            'maintenance' => $this->destinations->maintenance($uid, $id),
            default => throw new \LogicException('Unsupported InventoryCheck destination.'),
        };
    }
}
