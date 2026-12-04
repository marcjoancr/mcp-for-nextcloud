<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Reading;

use DateTimeInterface;
use OCA\Mcp\Modules\Check\TourCheck\Access\TourCheckAccess;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckErrors;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckNativeServices;

final class TourCheckReader {
    public function prepareIncident(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        return TourCheckErrors::run(function () use ($args): array {
            $site = $args['siteId'];
            $this->native->sites()->getVisible($site);
            $draft = ['site_id' => $site];
            if (isset($args['roundId'])) {
                $round = $this->native->rounds()->getVisible($args['roundId']);
                if ((int)$round->getSiteId() !== $site) {
                    throw new \OCA\Mcp\Mcp\Tools\Results\ToolFailure(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::NOT_FOUND);
                }
                $draft['round_id'] = (int)$round->getId();
            }
            $note = trim($args['note']);
            if ($note === '') {
                throw new \InvalidArgumentException('Enter an incident note.');
            }
            return ['draft' => $draft + ['category' => $args['category'], 'severity' => $args['severity'], 'note' => $note]];
        });
    }

    public function __construct(
        private TourCheckAccess $access,
        private TourCheckNativeServices $native,
    ) {}

    /** @return array<string, mixed> */
    public function readRoundSummary(int $roundId, string $uid): array {
        if ($roundId < 1) {
            throw new \InvalidArgumentException('Use a positive TourCheck round ID.');
        }

        $this->access->assertAppAccess($uid);
        $round = TourCheckErrors::run(fn () => $this->native->rounds()->getVisible($roundId));
        return ['round' => [
            'id' => (int)$round->getId(),
            'siteId' => (int)$round->getSiteId(),
            'status' => (string)$round->getStatus(),
            'scheduledStart' => self::date($round->getScheduledStart()),
            'windowEnd' => self::date($round->getWindowEnd()),
            'startedAt' => self::date($round->getStartedAt()),
            'completedAt' => self::date($round->getCompletedAt()),
        ]];
    }

    private static function date(?DateTimeInterface $value): ?string {
        return $value?->format(DateTimeInterface::ATOM);
    }
}
