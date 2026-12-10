<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Presentation;

final class ProjectCheckRecords {
    public static function projectSummary(object $project): array {
        return [
            'id' => (int)$project->getId(),
            'name' => (string)$project->getName(),
            'status' => (string)$project->getStatus(),
            'projectType' => (string)$project->getProjectType(),
        ];
    }

    public static function project(object $project): array {
        return self::projectSummary($project) + [
            'priority' => (string)$project->getPriority(),
            'startDate' => self::date($project->getStartDate()),
            'endDate' => self::date($project->getEndDate()),
            'customer' => $project->getCustomerId() === null ? null : [
                'id' => (int)$project->getCustomerId(),
                'name' => $project->getCustomerName(),
            ],
            'description' => $project->getShortDescription(),
            'detailedDescription' => $project->getDetailedDescription(),
            'category' => $project->getCategory(),
            'tags' => $project->getTagsArray(),
            'costRateMode' => $project->getCostRateMode(),
            'revision' => $project->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    public static function commercialPrice(object $project): array {
        return [
            'status' => (string)$project->getPriceIntentStatus(),
            'type' => $project->getPriceIntentType(),
            'amount' => $project->getPriceIntentAmount(),
            'currency' => $project->getPriceIntentCurrency(),
        ];
    }

    /** The native project detail route's authorized budget projection, minus employee rate and internal alerts. */
    public static function budget(array $budget): array {
        return array_intersect_key($budget, array_fill_keys([
            'total_budget', 'used_budget', 'remaining_budget', 'consumption_percentage',
            'warning_level', 'used_hours', 'remaining_hours', 'hours_estimated', 'capacity_basis',
        ], true));
    }

    public static function ownTimeEntry(object $entry): array {
        return [
            'id' => (int)$entry->getId(),
            'projectId' => (int)$entry->getProjectId(),
            'date' => (string)$entry->getFormattedDate(),
            'hours' => (float)$entry->getHours(),
            'description' => (string)($entry->getDescription() ?? ''),
        ];
    }

    public static function teamTimeEntry(object $entry): array {
        return self::ownTimeEntry($entry) + [
            'userId' => (string)$entry->getUserId(),
            'billingStatus' => (string)$entry->getBillingStatus(),
        ];
    }

    private static function date(?\DateTimeInterface $date): ?string {
        return $date?->format('Y-m-d');
    }
}
