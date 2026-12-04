<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Reading;

use OCA\Mcp\Modules\Check\MaintenanceCheck\Access\MaintenanceCheckAccess;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckErrors;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;

final class MaintenanceCheckReader {
    private const MAX_LIMIT = 100;
    private const MAX_OFFSET = 10000;
    private const SUMMARY_FIELDS = [
        'id', 'number', 'kind', 'status', 'priority', 'title', 'dueOn', 'estimatedMinutes',
        'customerName', 'equipmentLabel',
    ];

    public function __construct(private MaintenanceCheckAccess $access, private MaintenanceCheckNativeServices $native) {}

    public function listWorkOrders(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $limit = self::boundedLimit($arguments);
        $offset = self::boundedOffset($arguments);
        $query = [
            'limit' => (string)$limit,
            'offset' => (string)$offset,
        ];
        foreach (['query' => 'q', 'status' => 'status', 'kind' => 'kind', 'priority' => 'priority', 'from' => 'from', 'to' => 'to'] as $argument => $filter) {
            if (isset($arguments[$argument])) {
                $query[$filter] = trim((string)$arguments[$argument]);
            }
        }
        if (($arguments['openOnly'] ?? false) === true) {
            $query['open'] = '1';
        }
        if (($arguments['mineOnly'] ?? false) === true) {
            $query['mine'] = '1';
        }

        return MaintenanceCheckErrors::run(function () use ($uid, $query, $limit, $offset): array {
            $result = $this->native->workOrders()->list($uid, $query);
            $rows = is_array($result['data'] ?? null) ? $result['data'] : [];
            $total = max(0, (int)($result['total'] ?? count($rows)));
            $workOrders = [];
            foreach (array_slice($rows, 0, $limit) as $row) {
                if (is_array($row)) {
                    $workOrders[] = self::summary($row);
                }
            }
            return [
                'workOrders' => $workOrders,
                'total' => $total,
                'limit' => $limit,
                'offset' => $offset,
                'nextOffset' => $offset + count($workOrders) < $total && $offset + $limit <= self::MAX_OFFSET
                    ? $offset + $limit
                    : null,
            ];
        });
    }

    public function readWorkOrder(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        return MaintenanceCheckErrors::run(fn (): array => [
            'workOrder' => self::summary($this->native->workOrders()->get($arguments['workOrderId'], $uid)),
        ]);
    }

    public function listPhotos(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $id = $arguments['workOrderId'];
        return MaintenanceCheckErrors::run(function () use ($id, $uid): array {
            $photos = $this->native->evidence()->listPhotos($id, $uid);
            return ['workOrderId' => $id, 'items' => array_map(static fn (array $photo): array =>
                array_intersect_key($photo, array_fill_keys(['id', 'name', 'mime', 'sizeBytes', 'createdAt'], true)), $photos)];
        });
    }

    public function readChecklist(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $id = (int)$arguments['workOrderId'];
        return MaintenanceCheckErrors::run(function () use ($id, $uid): array {
            // WoChecklistService::detail has no ACL of its own; apply the same native executor policy as result writes.
            $workOrder = $this->native->workOrderMapper()->findById($id);
            $this->native->workOrderAccess()->assertCanExecute($uid, $workOrder);
            $detail = $this->native->checklist()->detail($id);
            $items = array_map(static fn (array $item): array => array_intersect_key(
                $item,
                array_fill_keys(['code', 'label', 'required', 'visible', 'result', 'note'], true),
            ), $detail['items'] ?? []);
            return ['workOrderId' => $id, 'items' => $items, 'assessment' => $detail['assessment'] ?? []];
        });
    }

    private static function summary(array $workOrder): array {
        return array_intersect_key($workOrder, array_fill_keys(self::SUMMARY_FIELDS, true));
    }

    private static function boundedLimit(array $arguments): int {
        return max(1, min(self::MAX_LIMIT, (int)($arguments['limit'] ?? 20)));
    }

    private static function boundedOffset(array $arguments): int {
        return max(0, min(self::MAX_OFFSET, (int)($arguments['offset'] ?? 0)));
    }
}
