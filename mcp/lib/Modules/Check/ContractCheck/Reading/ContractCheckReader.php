<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;

final class ContractCheckReader {
    public function __construct(
        private ContractCheckAccess $access,
        private ContractCheckNativeServices $native,
    ) {}

    public function list(array $arguments, string $uid): array {
        $this->access->requireAccess($uid);
        $limit = max(1, min(100, (int)($arguments['limit'] ?? 20)));
        $offset = max(0, min(10000, (int)($arguments['offset'] ?? 0)));
        $window = self::deadlineWindow($arguments);
        $filters = array_intersect_key($arguments, array_flip(['type', 'partnerId']));
        $items = $this->native->contracts()->listForUser(
            $uid, $arguments['search'] ?? null, $arguments['status'] ?? null, $filters, $limit + 1, $offset,
        );
        $rows = $this->native->deadlines()->serializeMany(array_slice($items, 0, $limit), $uid);
        $hasFurtherRows = count($items) > $limit;
        $nextOffset = $hasFurtherRows && $offset + $limit <= 10000 ? $offset + $limit : null;
        $paging = ['limit' => $limit, 'offset' => $offset, 'nextOffset' => $nextOffset];
        if ($window === null) {
            return ['items' => array_map(ContractCheckResult::contract(...), $rows)] + $paging;
        }
        $matches = [];
        $unknown = 0;
        foreach ($rows as $record) {
            if ($window['kind'] === 'renewal' && ($record['termKind'] ?? null) !== 'auto_renew') {
                continue;
            }
            $date = match ($window['kind']) {
                'notice' => $record['deadline']['cancelBy'] ?? null,
                'renewal' => $record['deadline']['effectiveAt'] ?? null,
                'termEnd' => $record['endDate'] ?? null,
            };
            if ($date === null) {
                ++$unknown;
                continue;
            }
            if ($date >= $window['from'] && $date <= $window['to']) {
                $matches[] = ContractCheckResult::contract($record) + ['matchedDeadlineDate' => $date];
            }
        }
        return ['items' => $matches] + $paging + [
            'deadlineWindow' => $window,
            'asOfUtc' => gmdate(DATE_ATOM),
            'coverage' => [
                'sourceRowsExamined' => count($rows),
                'unknownInSourcePage' => $unknown,
                'moreSourceRows' => $hasFurtherRows,
                'scanLimitReached' => $hasFurtherRows && $nextOffset === null,
                'pagination' => 'offset on the native visible contract list; continue even if a page has zero matches',
            ],
        ];
    }

    /** @return ?array{kind:string,from:string,to:string} */
    private static function deadlineWindow(array $arguments): ?array {
        if (!isset($arguments['deadlineKind'], $arguments['deadlineFrom'], $arguments['deadlineTo'])) {
            if (isset($arguments['deadlineKind']) || isset($arguments['deadlineFrom']) || isset($arguments['deadlineTo'])) {
                throw new \InvalidArgumentException('Choose a deadline kind and both interval dates.');
            }
            return null;
        }
        $from = $arguments['deadlineFrom'];
        $to = $arguments['deadlineTo'];
        if (!self::validCivilDate($from) || !self::validCivilDate($to) || $from > $to) {
            throw new \InvalidArgumentException('Choose a valid inclusive civil date interval.');
        }
        return ['kind' => $arguments['deadlineKind'], 'from' => $from, 'to' => $to];
    }

    private static function validCivilDate(string $value): bool {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d') === $value && (int)$date->format('Y') > 0;
    }

    public function read(int $id, string $uid): array {
        $this->access->requireAccess($uid);
        try {
            $contract = $this->native->contracts()->getForUser($id, $uid);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return ['contract' => ContractCheckResult::contract($this->native->deadlines()->serialize($contract, $uid, false))];
    }

    public function prepareReviewTask(int $id, string $calendar, string $uid): array {
        $data = $this->read($id, $uid)['contract'];
        $calendar = trim($calendar);
        if ($calendar === '' || strlen($calendar) > 1024) {
            throw new \InvalidArgumentException('Choose a writable task calendar path.');
        }
        $deadline = $data['deadline']['cancelBy'] ?? null;
        $title = 'Review contract: ' . $data['title'];
        $description = sprintf(
            'Review ContractCheck contract #%d (revision %d). Reference: %s. Re-read the contract before acting.',
            $data['id'], $data['revision'], $data['refNo'] ?? 'no reference'
        );
        $payload = [
            'calendar' => $calendar,
            'summary' => mb_substr($title, 0, 1024),
            'description' => $description,
            'categories' => ['contract-review'],
        ];
        if (is_string($deadline) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) === 1) {
            $payload['due'] = $deadline;
        }
        return [
            'contract' => ['id' => $data['id'], 'revision' => $data['revision'], 'deadline' => $deadline],
            'tasksCreateTaskArguments' => $payload,
            'nextStep' => 'Review this payload, then call tasks_create_task with it; Tasks will request its own confirmation before writing.',
        ];
    }
}
