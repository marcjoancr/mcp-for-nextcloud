<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Import;

use Closure;

/** Produces a reviewable row-by-row import plan without performing writes. */
final class BatchImportPlanner {
    /**
     * @param array{format:string,sourceSha256:string,fields:list<string>,rowCount:int,rows:list<array{row:int,data:array<string,mixed>,fingerprint:string,issue:?string}>} $parsed
     * @param Closure(array<string, mixed>):array<string, mixed> $validate validates with the owning native module
     * @param Closure(array<string, mixed>):?array<string, mixed> $findConflict returns an exact existing identity, if any
     * @return array{sourceSha256:string,rowCount:int,ready:bool,counts:array<string,int>,rows:list<array<string,mixed>>}
     */
    public function review(array $parsed, Closure $validate, Closure $findConflict): array {
        $rows = [];
        $counts = ['ready' => 0, 'invalid' => 0, 'duplicate_in_file' => 0, 'conflict' => 0];
        foreach ($parsed['rows'] as $entry) {
            if ($entry['issue'] !== null) {
                $rows[] = $this->row($entry, 'duplicate_in_file', 'This row duplicates an earlier row in the source.');
                $counts['duplicate_in_file']++;
                continue;
            }
            try {
                $nativePayload = $validate($entry['data']);
                if (!is_array($nativePayload)) {
                    throw new \LogicException('The native import validator must return a payload.');
                }
                $conflict = $findConflict($nativePayload);
                if ($conflict !== null) {
                    $rows[] = $this->row($entry, 'conflict', 'A matching native record already exists.', ['existing' => $conflict]);
                    $counts['conflict']++;
                    continue;
                }
                $rows[] = $this->row($entry, 'ready', null, ['nativePayload' => $nativePayload]);
                $counts['ready']++;
            } catch (\InvalidArgumentException $failure) {
                $rows[] = $this->row($entry, 'invalid', self::safeReason($failure->getMessage()));
                $counts['invalid']++;
            }
        }
        return [
            'sourceSha256' => $parsed['sourceSha256'],
            'rowCount' => $parsed['rowCount'],
            'ready' => $parsed['rowCount'] > 0 && $counts['ready'] === $parsed['rowCount'],
            'counts' => $counts,
            'rows' => $rows,
        ];
    }

    private function row(array $entry, string $status, ?string $reason, array $extra = []): array {
        return ['row' => $entry['row'], 'fingerprint' => $entry['fingerprint'], 'status' => $status, 'reason' => $reason] + $extra;
    }

    private static function safeReason(string $reason): string {
        $reason = trim(preg_replace('/[\r\n\t ]+/', ' ', $reason) ?? 'Row failed native validation.');
        return mb_substr($reason === '' ? 'Row failed native validation.' : $reason, 0, 240);
    }
}
