<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;

final class ContractCheckDrafts {
    public function __construct(
        private ContractCheckAccess $access,
        private ContractCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireManager($uid);
        $contracts = $this->native->contracts();
        if (method_exists($contracts, 'reviewDraft')) {
            $input = array_intersect_key($arguments, array_fill_keys([
                'title', 'type', 'partnerId', 'ownerUid', 'scope', 'refNo', 'signedAt', 'startDate', 'endDate',
                'termKind', 'renewalValue', 'renewalUnit', 'noticeValue', 'noticeUnit', 'noticeAnchor', 'costCenter', 'tags', 'notes',
            ], true));
            try {
                return ['after' => $contracts->reviewDraft($input + ['ownerUid' => $uid, 'scope' => 'restricted'], $uid)];
            } catch (\Throwable $failure) {
                if (is_a($failure, 'OCA\\ContractCheck\\Exception\\ValidationException')) {
                    throw new ToolFailure('Review the supplied ContractCheck draft fields.');
                }
                throw $failure;
            }
        }
        $title = trim($arguments['title']);
        $termKind = $arguments['termKind'] ?? 'fixed';
        $noticeAnchor = $arguments['noticeAnchor'] ?? 'contract_end';
        $endDate = $arguments['endDate'] ?? null;
        $startDate = $arguments['startDate'] ?? null;
        $signedAt = $arguments['signedAt'] ?? null;
        foreach (['endDate' => $endDate, 'startDate' => $startDate, 'signedAt' => $signedAt] as $field => $dateValue) {
            if ($dateValue !== null && !self::validDate($dateValue)) {
                throw new \InvalidArgumentException('Enter a valid ' . $field . ' in YYYY-MM-DD format.');
            }
        }
        if ($startDate !== null && $endDate !== null && $endDate <= $startDate) {
            throw new \InvalidArgumentException('End date must be after start date.');
        }
        if ($signedAt !== null && $startDate !== null && $signedAt > $startDate) {
            throw new \InvalidArgumentException('Signed date cannot be after start date.');
        }
        if (!in_array($termKind, ['fixed', 'auto_renew', 'indefinite'], true)) {
            throw new \InvalidArgumentException('Choose fixed, auto_renew or indefinite term kind.');
        }
        if (!in_array($noticeAnchor, ['contract_end', 'month_end', 'quarter_end', 'year_end', 'anytime'], true)) {
            throw new \InvalidArgumentException('Choose a supported notice anchor.');
        }
        if ($termKind === 'indefinite') {
            if ($endDate !== null) {
                throw new \InvalidArgumentException('An indefinite term requires endDate to be null.');
            }
            if (!array_key_exists('noticeAnchor', $arguments) || $noticeAnchor === 'contract_end') {
                throw new \InvalidArgumentException('Choose an explicit non-contract-end notice anchor for an indefinite term.');
            }
        } elseif ($endDate === null) {
            throw new \InvalidArgumentException('Fixed and auto-renew terms require an end date.');
        }

        $renewalValue = $arguments['renewalValue'] ?? null;
        $renewalUnit = $arguments['renewalUnit'] ?? null;
        if ($termKind === 'auto_renew') {
            if (!is_int($renewalValue) || $renewalValue < 1 || $renewalValue > 600
                || !in_array($renewalUnit, ['months', 'years'], true)) {
                throw new \InvalidArgumentException('Auto-renew terms require a renewal period from 1 to 600 months or years.');
            }
        } else {
            // ContractCheck clears renewal values for terms other than auto-renew.
            $renewalValue = null;
            $renewalUnit = null;
        }

        $noticeValue = $arguments['noticeValue'] ?? null;
        $noticeUnit = $arguments['noticeUnit'] ?? null;
        if ($noticeAnchor === 'anytime') {
            // Match ContractValidator's native zero-day default for this anchor.
            $noticeValue ??= 0;
            $noticeUnit ??= 'days';
        } elseif (!is_int($noticeValue) || $noticeValue < 0 || !in_array($noticeUnit, ['days', 'months'], true)
            || ($noticeUnit === 'months' && $noticeValue > 600) || ($noticeUnit === 'days' && $noticeValue > 36500)) {
            throw new \InvalidArgumentException('This notice anchor requires a supported notice value and unit.');
        }
        if ($title === '') {
            throw new \InvalidArgumentException('Enter a contract title.');
        }

        // Preserve the existing MCP defaults; owner assignment remains enforced by native AccessService.
        $after = [
            'title' => $title,
            'type' => $arguments['type'] ?? 'other',
            'partnerId' => $arguments['partnerId'] ?? null,
            'ownerUid' => array_key_exists('ownerUid', $arguments) ? self::nullableString($arguments['ownerUid'], 64) : $uid,
            'scope' => $arguments['scope'] ?? 'restricted',
            'refNo' => self::nullableString($arguments['refNo'] ?? null, 64),
            'signedAt' => $signedAt,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'termKind' => $termKind,
            'renewalValue' => $renewalValue,
            'renewalUnit' => $renewalUnit,
            'noticeValue' => $noticeValue,
            'noticeUnit' => $noticeUnit,
            'noticeAnchor' => $noticeAnchor,
            'costCenter' => self::nullableString($arguments['costCenter'] ?? null, 64),
            'tags' => self::tags($arguments['tags'] ?? []),
            'notes' => self::nullableString($arguments['notes'] ?? null, 10000),
        ];
        return ['after' => $after];
    }

    public function apply(array $state, string $uid): array {
        $contract = $this->native->contracts()->create($state['after'], $uid);
        return ['contract' => ContractCheckResult::contract($contract->toArray())];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->requireManager($uid);
        if (isset($privateRefs['contractcheck_contract_id'])) {
            try {
                $this->native->contracts()->getForUser($privateRefs['contractcheck_contract_id'], $uid);
            } catch (\Throwable $failure) {
                if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                throw $failure;
            }
        }
    }

    public function references(array $result): array {
        $id = $result['contract']['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('ContractCheck did not return a valid contract ID.');
        }
        return ['contractcheck_contract_id' => $id];
    }

    private static function validDate(mixed $value): bool {
        if (!is_string($value)) { return false; }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d') === $value && (int)$date->format('Y') >= 1;
    }

    private static function nullableString(mixed $value, int $max): ?string {
        if (!is_string($value)) { return null; }
        $value = mb_substr(trim($value), 0, $max);
        return $value === '' ? null : $value;
    }

    /** @return list<string> */
    private static function tags(mixed $value): array {
        if (!is_array($value)) { return []; }
        $tags = [];
        foreach ($value as $tag) {
            if (!is_string($tag)) { continue; }
            $tag = mb_substr(trim($tag), 0, 40);
            if ($tag !== '') { $tags[] = $tag; }
        }
        return array_slice(array_values(array_unique($tags)), 0, 20);
    }
}
