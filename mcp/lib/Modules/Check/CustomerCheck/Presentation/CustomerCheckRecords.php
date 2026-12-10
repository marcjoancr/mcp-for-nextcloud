<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Presentation;

final class CustomerCheckRecords {
    public static function project(string $kind, object $record): array {
        $result = ['id' => (int)$record->getId()] + match ($kind) {
            'company' => [
                'name' => $record->getName(),
                'slug' => $record->getSlug(),
                'status' => $record->getStatus(),
                'country' => $record->getCountry(),
                'lang' => $record->getLang(),
                'website' => $record->getWebsite(),
                'vatId' => $record->getVatId(),
                'addrStreet' => $record->getAddrStreet(),
                'addrZip' => $record->getAddrZip(),
                'addrCity' => $record->getAddrCity(),
                'notes' => $record->getNotes(),
                'accountOwnerUserId' => $record->getAccountOwnerUserId(),
            ],
            'contact' => [
                'companyId' => $record->getCompanyId(),
                'name' => $record->getName(),
                'email' => $record->getEmail(),
                'phone' => $record->getPhone(),
                'role' => $record->getRole(),
                'status' => $record->getStatus(),
                'notes' => $record->getNotes(),
            ],
            'deal' => [
                'companyId' => $record->getCompanyId(),
                'title' => $record->getTitle(),
                'stage' => $record->getStage(),
                'valueCents' => $record->getValueCents(),
                'personId' => $record->getPersonId(),
                'ownerUserId' => $record->getOwnerUserId(),
                'notes' => $record->getNotes(),
                'lostReasonCode' => $record->getLostReasonCode(),
                'lostReason' => $record->getLostReason(),
                'expectedClose' => self::date($record->getExpectedClose(), 'Y-m-d'),
            ],
            'activity' => [
                'companyId' => $record->getCompanyId(),
                'type' => $record->getType(),
                'title' => $record->getTitle(),
                'details' => $record->getDetails(),
                'dealId' => $record->getDealId(),
                'assigneeUserId' => $record->getAssigneeUserId(),
                'dueDate' => self::date($record->getDueDate(), 'Y-m-d'),
            ],
            'agreement' => [
                'companyId' => $record->getCompanyId(),
                'kind' => $record->getKind(),
                'productCode' => $record->getProductCode(),
                'label' => $record->getLabel(),
                'limits' => $record->decodedLimits(),
                'status' => $record->getStatus(),
                'startsAt' => self::date($record->getStartsAt(), 'Y-m-d'),
                'validUntil' => self::date($record->getValidUntil(), 'Y-m-d'),
                'amountCents' => (int)$record->getAmountCents(),
                // Native CustomerCheck describes this amount as net euros. It
                // has no currency or price-knowledge column of its own.
                'amountCurrency' => 'EUR',
                'priceKnowledge' => (int)$record->getAmountCents() === 0 ? 'unknown_or_zero' : 'recorded_amount',
            ],
        };
        $result['updatedAt'] = self::date($record->getUpdatedAt(), DATE_ATOM);
        if ($kind === 'company') {
            $result['workspaceId'] = (int)$record->getWorkspaceId();
            $result['archived'] = $record->isArchived();
        }
        if ($kind === 'activity') {
            $result['doneAt'] = self::date($record->getDoneAt(), DATE_ATOM);
        }
        return $result;
    }

    /** An approved write may reveal its target, revision and changed fields. */
    public static function changeView(array $record, array $changes): array {
        $identity = ['id', 'workspaceId', 'companyId', 'name', 'title', 'stage', 'type', 'doneAt', 'updatedAt', 'amountCurrency', 'priceKnowledge'];
        return array_intersect_key($record, array_fill_keys([...$identity, ...array_keys($changes)], true));
    }

    private static function date(?\DateTimeInterface $value, string $format): ?string {
        return $value?->format($format);
    }
}
