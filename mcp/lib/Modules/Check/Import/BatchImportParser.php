<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Import;

/** Parses bounded tabular imports and applies only an explicit caller-owned field map. */
final class BatchImportParser {
    public function __construct(private int $maxBytes = 2097152, private int $maxRows = 500) {
        if ($maxBytes < 1 || $maxRows < 1) {
            throw new \InvalidArgumentException('Import limits must be positive.');
        }
    }

    /**
     * @param array<string, string> $mapping source field/header => native target field
     * @param list<string> $allowedTargets
     * @return array{format:string,sourceSha256:string,fields:list<string>,rowCount:int,rows:list<array{row:int,data:array<string,mixed>,fingerprint:string,issue:?string}>}
     */
    public function parse(string $source, string $format, array $mapping, array $allowedTargets): array {
        if (strlen($source) > $this->maxBytes) {
            throw new \InvalidArgumentException('Import source exceeds the size limit.');
        }
        if (!in_array($format, ['csv', 'json'], true)) {
            throw new \InvalidArgumentException('Import format must be csv or json.');
        }
        $mapping = $this->validateMapping($mapping, $allowedTargets);
        $rawRows = $format === 'csv' ? $this->csvRows($source, array_keys($mapping)) : $this->jsonRows($source, array_keys($mapping));
        if (count($rawRows) > $this->maxRows) {
            throw new \InvalidArgumentException('Import source exceeds the row limit.');
        }

        $seen = [];
        $rows = [];
        foreach ($rawRows as $index => $raw) {
            $data = [];
            foreach ($mapping as $sourceField => $targetField) {
                $data[$targetField] = $raw[$sourceField] ?? null;
            }
            // Sort only for stable hashing. Preserve the explicit mapping order in returned data.
            $canonical = $data;
            ksort($canonical);
            $fingerprint = hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $issue = isset($seen[$fingerprint]) ? 'duplicate_in_file' : null;
            $seen[$fingerprint] = true;
            $rows[] = ['row' => $index + ($format === 'csv' ? 2 : 1), 'data' => $data, 'fingerprint' => $fingerprint, 'issue' => $issue];
        }

        return ['format' => $format, 'sourceSha256' => hash('sha256', $source), 'fields' => array_values($mapping), 'rowCount' => count($rows), 'rows' => $rows];
    }

    /** @param array<string, string> $mapping @param list<string> $allowedTargets @return array<string, string> */
    private function validateMapping(array $mapping, array $allowedTargets): array {
        if ($mapping === []) {
            throw new \InvalidArgumentException('Provide an explicit field mapping.');
        }
        $targets = [];
        foreach ($mapping as $source => $target) {
            if (!is_string($source) || trim($source) === '' || !is_string($target) || !in_array($target, $allowedTargets, true)) {
                throw new \InvalidArgumentException('Mapping target is not supported.');
            }
            if (isset($targets[$target])) {
                throw new \InvalidArgumentException('Each native field can be mapped only once.');
            }
            $targets[$target] = true;
        }
        return $mapping;
    }

    /** @param list<string> $headers @return list<array<string, mixed>> */
    private function csvRows(string $source, array $headers): array {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Unable to prepare import source.');
        }
        try {
            fwrite($stream, $source);
            rewind($stream);
            $header = fgetcsv($stream, 0, ',', '"', '\\');
            if (!is_array($header) || $header === []) {
                throw new \InvalidArgumentException('CSV source must have a header row.');
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]) ?? (string)$header[0];
            if (count($header) !== count(array_unique($header)) || array_diff($headers, $header) !== []) {
                throw new \InvalidArgumentException('CSV headers must uniquely include every mapped source field.');
            }
            $rows = [];
            while (($values = fgetcsv($stream, 0, ',', '"', '\\')) !== false) {
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($header)) {
                    throw new \InvalidArgumentException('CSV rows must match the header column count.');
                }
                $rows[] = array_combine($header, $values);
                if (count($rows) > $this->maxRows) {
                    throw new \InvalidArgumentException('Import source exceeds the row limit.');
                }
            }
            return $rows;
        } finally {
            fclose($stream);
        }
    }

    /** @param list<string> $fields @return list<array<string, mixed>> */
    private function jsonRows(string $source, array $fields): array {
        try {
            $decoded = json_decode($source, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \InvalidArgumentException('Import source contains invalid JSON.', 0, $exception);
        }
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new \InvalidArgumentException('JSON source must be an array of objects.');
        }
        $rows = [];
        foreach ($decoded as $row) {
            if (!is_array($row) || array_is_list($row)) {
                throw new \InvalidArgumentException('JSON rows must be objects.');
            }
            foreach ($fields as $field) {
                if (array_key_exists($field, $row) && !is_scalar($row[$field]) && $row[$field] !== null) {
                    throw new \InvalidArgumentException('JSON mapped values must be scalar or null.');
                }
            }
            $rows[] = $row;
            if (count($rows) > $this->maxRows) {
                throw new \InvalidArgumentException('Import source exceeds the row limit.');
            }
        }
        return $rows;
    }
}
