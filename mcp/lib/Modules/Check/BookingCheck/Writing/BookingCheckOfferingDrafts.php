<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Writing;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BookingCheck\Access\BookingCheckAccess;
use OCA\Mcp\Modules\Check\BookingCheck\Integration\BookingCheckNativeServices;

final class BookingCheckOfferingDrafts {
    public function __construct(private BookingCheckAccess $access, private BookingCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->assertReadAccess($uid);
        $title = trim($arguments['title']);
        if ($title === '') {
            throw new \InvalidArgumentException('Use a title for the offering draft.');
        }

        return ['after' => [
            'title' => $title,
            'type' => $arguments['type'],
            'priceCents' => $arguments['priceCents'],
            'currency' => $arguments['currency'],
            'vatBasisPoints' => $arguments['vatBasisPoints'],
            'description' => isset($arguments['description']) ? trim($arguments['description']) : null,
        ]];
    }

    public function apply(array $state, string $uid): array {
        $after = $state['after'];
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $offering = $this->native->newOffering([
            'title' => $after['title'],
            'slug' => 'draft-' . bin2hex(random_bytes(16)),
            'type' => $after['type'],
            'descr' => $after['description'],
            'priceCents' => $after['priceCents'],
            'currency' => $after['currency'],
            'vatBp' => $after['vatBasisPoints'],
            'status' => 'draft',
            'approvalRequired' => 0,
            'bookSeries' => 0,
            'listInDirectory' => 0,
            'waitlistMode' => 'none',
            'sharingEnabled' => 0,
            'createdBy' => $uid,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        $offering = $this->native->offerings()->insert($offering);
        $id = (int)$offering->getId();
        if ($id < 1 || $offering->getStatus() !== 'draft' || $offering->getCreatedBy() !== $uid) {
            throw new \LogicException('BookingCheck did not create the expected draft offering.');
        }
        $this->native->audit()->log(null, $id, $uid, 'offering.created', null, 'draft');
        return ['offering' => ['id' => $id, 'status' => 'draft', 'title' => $after['title']]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertReadAccess($uid);
        if (isset($privateRefs['bookingcheck_offering_id'])) {
            $offering = $this->native->offerings()->find($privateRefs['bookingcheck_offering_id']);
            if ($offering === null || $offering->getCreatedBy() !== $uid) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function references(array $result): array {
        return ['bookingcheck_offering_id' => $result['offering']['id']];
    }
}
