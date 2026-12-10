<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

/** Export only rows already authorized for this report page. */
final class PendingWorkCsv {
    public static function render(array $report): string {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('The report export could not be opened.');
        }
        try {
            self::row($stream, ['source', 'workspace_id', 'object_id', 'state', 'description',
                'amount_minor', 'currency', 'source_date', 'coverage', 'generated_at_utc']);
            $readAt = $report['asOf']['generatedAtUtc'];
            $workspace = $report['workspaceId'];
            foreach ($report['sources'] as $name => $source) {
                $coverage = $source['coverage'] ?? $source['page']['coverage'] ?? $source['status'];
                $coverage = is_string($coverage) ? $coverage : $source['status'];
                self::row($stream, [$name, $workspace, null, $source['status'], null, null, null, null, $coverage, $readAt]);
                $items = $source['items'] ?? $source['page']['items'] ?? [];
                foreach ($items as $item) {
                    $amount = $item['amount'] ?? [];
                    self::row($stream, [
                        $name, $workspace, $item['source']['id'] ?? $item['debtId'] ?? $item['id'] ?? null,
                        $item['state'] ?? $item['ledgerState'] ?? $item['status'] ?? null,
                        $item['title'] ?? $item['reference'] ?? $item['reason'] ?? null,
                        $item['amountMinor'] ?? $item['outstandingMinor'] ?? $amount['minor'] ?? null,
                        $item['currencyCode'] ?? $amount['currencyCode'] ?? null,
                        $item['bookingDate'] ?? $item['dueDate'] ?? $item['issueDate'] ?? null, $coverage, $readAt,
                    ]);
                }
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new \RuntimeException('The report export could not be read.');
            }
            return $csv;
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    private static function row(mixed $stream, array $fields): void {
        $values = array_map(static function (mixed $value): mixed {
            if (is_string($value) && preg_match('/^(?:[\r\n\t]|\s*[=+\-@])/u', $value) === 1) {
                return "'" . $value;
            }
            return $value;
        }, $fields);
        if (fputcsv($stream, $values, ',', '"', '') === false) {
            throw new \RuntimeException('The report export could not write a row.');
        }
    }
}
