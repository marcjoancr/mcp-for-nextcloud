<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\DefectCheck\Access\DefectCheckAccess;
use OCA\Mcp\Modules\Check\DefectCheck\Integration\DefectCheckNativeServices;
use OCA\Mcp\Modules\Check\DefectCheck\Reading\DefectCheckReader;
use OCA\Mcp\Modules\Check\DefectCheck\Tools\SubmitReport;
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCP\IRequest;

final class DefectCheckSubmissions {
    public function __construct(
        private DefectCheckAccess $access,
        private TicketCheckAccess $tickets,
        private DefectCheckReader $reader,
        private DefectCheckNativeServices $native,
        private IRequest $request,
        private PlanState $states,
        private OperationJournal $journal,
        private Closure $freshGrant,
    ) {}

    public function preview(array $arguments, string $uid): array {
        [, $plan] = $this->prepare($arguments, $uid);
        return $this->confirmation($arguments, $uid, $plan);
    }

    public function execute(array $arguments, string $uid): array {
        PlanState::require($arguments);
        $tool = SubmitReport::definition()->name;
        $result = $this->journal->execute($tool, $uid, $arguments, function () use ($arguments, $uid, $tool): array {
            [$form, $state] = BeforeEffectFailure::preflight(fn () => $this->prepare($arguments, $uid));
            if (!PlanState::matches($this->states->of($tool, $uid, $state), $arguments)) {
                throw new PlanChanged($this->confirmation($arguments, $uid, $state));
            }
            $remote = $this->request->getRemoteAddress();
            BeforeEffectFailure::preflight(fn () => $this->native->rateLimit()->assertUnderLimit(
                'submit', $remote, $this->native->settings()->getSubmitPerIpHour(),
            ));
            $key = hash('sha256', $this->journal->activeId($uid));
            $this->journal->checkpoint(['defectcheck_form_id' => (int)$form->getId(), 'defectcheck_submission_key' => $key]);
            $posted = $this->native->submissions()->submit($form, [
                'schemaVersion' => $state['schemaVersion'], 'idempotencyKey' => $key, 'answers' => $state['answers'],
            ], $remote);
            return ['report' => ['id' => (int)$posted['reportId'], 'referenceCode' => (string)$posted['referenceCode'],
                'ticketCreated' => is_string($posted['ticketNumber'] ?? null) && $posted['ticketNumber'] !== '']];
        }, function () use ($uid): void {
            $this->authorize($uid);
        });
        $this->authorize($uid);
        if (!isset($result['report']) && isset($result['operation']['operation_id'])) {
            $report = $this->recoverReport($uid, $result['operation']['operation_id']);
            if ($report !== null) {
                $result['report'] = $report;
            }
        }
        return $result;
    }

    /** @return ?array{id:int,referenceCode:string,ticketCreated:bool} */
    private function recoverReport(string $uid, string $operationId): ?array {
        $refs = $this->journal->privateResources($uid, $operationId);
        if (!isset($refs['defectcheck_form_id'], $refs['defectcheck_submission_key'])) {
            return null;
        }
        try {
            $report = $this->native->reports()->findByIdempotencyKey($refs['defectcheck_form_id'], $refs['defectcheck_submission_key']);
        } catch (\Throwable) {
            // The original receipt remains useful when the native report store is momentarily unavailable.
            return null;
        }
        if ($report === null) {
            return null;
        }
        return ['id' => (int)$report->getId(), 'referenceCode' => (string)$report->getReferenceCode(),
            'ticketCreated' => (int)$report->getTicketId() > 0];
    }

    private function authorize(string $uid): void {
        if (!(($this->freshGrant)(SubmitReport::definition()->toArray(), $uid))) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
        $this->access->assertAdmin($uid);
        $this->tickets->assertCreateAccess($uid);
    }

    private function prepare(array $arguments, string $uid): array {
        $this->authorize($uid);
        if (!$this->native->canSubmit()) {
            throw new ToolFailure('The native TicketCheck defect intake is unavailable.');
        }
        $form = $this->reader->publishedForm($arguments['slug']);
        $schemaVersion = (int)$form->getSchemaVersion();
        if ($schemaVersion !== $arguments['schemaVersion']) {
            throw new ToolFailure('The reporting form changed. Read the current form before confirming.');
        }
        $fields = $this->native->fields()->findByFormId((int)$form->getId());
        $allow = [];
        foreach ($fields as $field) {
            if (in_array($field->getType(), DefectCheckReader::SUPPORTED_FIELDS, true)) {
                $allow[$field->getFieldKey()] = true;
            }
        }
        $answers = [];
        foreach ($arguments['answers'] as $entry) {
            $key = $entry['key'];
            if (!isset($allow[$key]) || array_key_exists($key, $answers)) {
                throw new \InvalidArgumentException('Use each supported form field at most once.');
            }
            $answers[$key] = $entry['value'];
        }
        try {
            $answers = array_intersect_key($this->native->answers()->validate($fields, $answers), $answers);
        } catch (\Throwable $error) {
            if (is_a($error, 'OCA\\DefectCheck\\Exception\\ValidationException')) {
                throw new \InvalidArgumentException('The published form requires different or additional answers.');
            }
            throw $error;
        }
        return [$form, ['formId' => (int)$form->getId(), 'slug' => (string)$form->getSlug(),
            'schemaVersion' => $schemaVersion, 'answers' => $answers]];
    }

    private function confirmation(array $arguments, string $uid, array $state): array {
        $tool = SubmitReport::definition()->name;
        return $this->journal->plan($tool, $uid, $arguments, $state + [
            PlanState::ARGUMENT => $this->states->of($tool, $uid, $state),
        ]);
    }
}
