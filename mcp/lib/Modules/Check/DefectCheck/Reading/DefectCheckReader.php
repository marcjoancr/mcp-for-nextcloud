<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\DefectCheck\Access\DefectCheckAccess;
use OCA\Mcp\Modules\Check\DefectCheck\Integration\DefectCheckNativeServices;
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;

final class DefectCheckReader {
    public const SUPPORTED_FIELDS = ['text', 'textarea', 'number', 'date', 'select', 'radio', 'checkbox', 'multiselect'];

    public function __construct(
        private DefectCheckAccess $access,
        private DefectCheckNativeServices $native,
        private TicketCheckAccess $tickets,
    ) {}

    public function listForms(array $arguments, string $uid): array {
        $this->access->assertAdmin($uid);
        $limit = $arguments['limit'] ?? 20;
        $offset = $arguments['offset'] ?? 0;
        $forms = array_values(array_filter($this->native->forms()->listAll(),
            static fn (object $form): bool => $form->getIsPublished() && $form->getIsEnabled()));
        $items = array_map(fn (object $form): array => array_intersect_key(
            $this->native->forms()->publicDescriptor($form), array_fill_keys(['slug', 'title', 'schemaVersion'], true),
        ), array_slice($forms, $offset, $limit));
        return ['items' => $items, 'nextOffset' => count($forms) > $offset + $limit && $offset + $limit <= 10000 ? $offset + $limit : null];
    }

    public function readForm(string $slug, string $uid): array {
        $this->access->assertAdmin($uid);
        $descriptor = $this->native->forms()->publicDescriptor($this->publishedForm($slug));
        $fields = array_map(static fn (array $field): array => array_intersect_key(
            $field, array_fill_keys(['key', 'type', 'label', 'required', 'options'], true),
        ), $descriptor['fields']);
        $supportsAnonymousAnswers = true;
        foreach ($fields as $field) {
            if ($field['required'] && !in_array($field['type'], self::SUPPORTED_FIELDS, true)) {
                $supportsAnonymousAnswers = false;
                break;
            }
        }
        return ['form' => array_intersect_key($descriptor, array_fill_keys(['slug', 'title', 'schemaVersion'], true))
            + ['fields' => $fields, 'supportsAnonymousAnswers' => $supportsAnonymousAnswers]];
    }

    public function linkedTicket(int $reportId, string $uid): array {
        $this->access->assertAdmin($uid);
        $this->tickets->assertReadAccess($uid);
        $report = $this->native->reports()->findByIdOrNull($reportId);
        if ($report === null || (int)$report->getTicketId() < 1) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $ticket = $this->tickets->activityTarget($uid, (int)$report->getTicketId());
        return ['reportId' => (int)$report->getId(), 'referenceCode' => (string)$report->getReferenceCode(), 'ticket' => [
            'id' => (int)$ticket->getId(), 'number' => (string)$ticket->getTicketNumber(), 'status' => (string)$ticket->getStatus(),
        ]];
    }

    public function publishedForm(string $slug): object {
        try {
            return $this->native->forms()->getPublic($slug);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\DefectCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }
}
