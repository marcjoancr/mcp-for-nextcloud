<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Writing;

use Closure;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckDate;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckErrors;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckRecords;

final class CustomerCheckWrites {
    private const COMPANY_FIELDS = ['name', 'status', 'country', 'lang', 'website', 'vatId', 'addrStreet', 'addrZip', 'addrCity', 'notes'];
    private const CONTACT_FIELDS = ['name', 'email', 'phone', 'role', 'notes'];
    private const AGREEMENT_FIELDS = ['productCode', 'kind', 'label', 'limits', 'startsAt', 'validUntil', 'amountCents'];

    public function __construct(
        private CustomerCheckAccess $access,
        private CustomerCheckNativeServices $services,
        private CustomerCheckWriteTargets $targets,
        private CustomerCheckProjectCustomerLink $projectCustomerLink,
    ) {}

    public function planCreateCompany(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, static function () use ($args): array {
            $changes = self::fields($args, self::COMPANY_FIELDS);
            $changes['country'] = strtoupper($changes['country']);
            return [null, $changes + ['status' => 'lead', 'lang' => 'de']];
        });
    }

    public function createCompany(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $company = $this->services->companies()->create($plan['after'] + ['workspaceId' => $plan['workspace']['id']], $uid);
            return ['company' => CustomerCheckRecords::project('company', $company)];
        });
    }

    public function planCreateAgreement(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function (?object $company) use ($args): array {
            if ($company === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $changes = self::fields($args, self::AGREEMENT_FIELDS);
            if (!isset($changes['productCode']) || !isset($changes['label']) || !isset($changes['startsAt'])) {
                throw new \InvalidArgumentException(Translator::t('Agreement product, label and start date are required.'));
            }
            $changes['startsAt'] = CustomerCheckDate::parse($changes['startsAt'])->format('Y-m-d');
            if (isset($changes['validUntil']) && $changes['validUntil'] !== '') {
                $changes['validUntil'] = CustomerCheckDate::parse($changes['validUntil'])->format('Y-m-d');
            }
            if (isset($changes['amountCents']) && (!is_int($changes['amountCents']) || $changes['amountCents'] < 0)) {
                throw new \InvalidArgumentException(Translator::t('Enter a nonnegative amount in integer euro cents.'));
            }
            if (isset($changes['limits']) && !is_array($changes['limits'])) {
                throw new \InvalidArgumentException(Translator::t('Agreement limits must be an object.'));
            }
            $service = $this->services->agreements();
            $changes['kind'] ??= $service->defaultKindFor($changes['productCode']);
            $limitsProvided = array_key_exists('limits', $changes);
            $limits = $changes['limits'] ?? $service->defaultLimitsFor($changes['productCode']);
            if (!$limitsProvided && $changes['kind'] === 'license'
                && (int)($limits['mobileSeats'] ?? 0) + (int)($limits['terminalDevices'] ?? 0) <= 0) {
                $limits['mobileSeats'] = 1;
                $limits['bundle'] ??= false;
            }
            $changes['limits'] = $service->validateLimits($changes['kind'], $limits);
            // These are the native create defaults. Zero is exposed as ambiguous.
            $changes['amountCents'] ??= 0;
            return [null, $changes];
        });
    }

    public function createAgreement(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $agreement = $this->services->agreements()->create(
                $plan['after'] + ['companyId' => $plan['company']['id']],
                $uid,
            );
            return ['agreement' => CustomerCheckRecords::project('agreement', $agreement)];
        });
    }

    public function planUpdateAgreement(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function () use ($args, $lock): array {
            $id = $args['agreementId'];
            $agreement = $this->targets->related(
                $args['companyId'],
                fn (): object => $this->services->agreements()->get($id),
                $lock ? fn (): bool => $this->services->agreementMapper()->lockRow($id) : null,
            );
            $before = CustomerCheckRecords::project('agreement', $agreement);
            $changes = self::fields($args, self::AGREEMENT_FIELDS);
            foreach (['startsAt', 'validUntil'] as $dateField) {
                if (isset($changes[$dateField]) && $changes[$dateField] !== '') {
                    $changes[$dateField] = CustomerCheckDate::parse($changes[$dateField])->format('Y-m-d');
                }
            }
            if (isset($changes['amountCents']) && (!is_int($changes['amountCents']) || $changes['amountCents'] < 0)) {
                throw new \InvalidArgumentException(Translator::t('Enter a nonnegative amount in integer euro cents.'));
            }
            if (isset($changes['limits'])) {
                if (!is_array($changes['limits'])) {
                    throw new \InvalidArgumentException(Translator::t('Agreement limits must be an object.'));
                }
                $changes['limits'] = $this->services->agreements()->validateLimits($changes['kind'] ?? $before['kind'], $changes['limits']);
            }
            return [$before, $changes];
        });
    }

    public function updateAgreement(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $before = $plan['before'];
            $agreement = $this->services->agreements()->update(
                $before['id'],
                $plan['after'],
                $uid,
                self::revision($before),
            );
            return ['agreement' => CustomerCheckRecords::project('agreement', $agreement)];
        });
    }

    /** Recheck agreement ownership on a replay without applying its update again. */
    public function verifyAgreement(array $args, string $uid): void {
        CustomerCheckErrors::run(function () use ($args): void {
            $agreement = $this->services->agreements()->get($args['agreementId']);
            if ((int)$agreement->getCompanyId() !== $args['companyId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        });
    }

    public function planUpdateCompany(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, static fn (?object $company): array => [
            $company === null ? null : CustomerCheckRecords::project('company', $company),
            self::fields($args, self::COMPANY_FIELDS),
        ]);
    }

    public function updateCompany(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $company = $this->services->companies()->update($plan['company']['id'], $plan['after'], $uid, self::revision($plan['before']));
            return ['company' => CustomerCheckRecords::project('company', $company)];
        });
    }

    public function planCreateContact(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, static fn (): array => [null, self::fields($args, self::CONTACT_FIELDS)]);
    }

    public function createContact(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $contact = $this->services->contacts()->create($plan['company']['id'], $plan['after'], $uid);
            return ['contact' => CustomerCheckRecords::project('contact', $contact)];
        });
    }

    public function planUpdateContact(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function () use ($args): array {
            $person = $this->targets->related($args['companyId'], fn (): object => $this->services->contacts()->get($args['contactId']));
            return [CustomerCheckRecords::project('contact', $person), self::fields($args, self::CONTACT_FIELDS)];
        });
    }

    public function updateContact(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $before = $plan['before'];
            $contact = $this->services->contacts()->update($before['id'], $plan['after'], $uid, self::revision($before));
            return ['contact' => CustomerCheckRecords::project('contact', $contact)];
        });
    }

    public function planCreateDeal(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function () use ($args): array {
            $changes = self::fields($args, ['title', 'valueCents', 'personId', 'expectedClose', 'notes']) + ['stage' => 'lead', 'valueCents' => 0];
            if (isset($changes['personId'])) {
                $this->targets->related($args['companyId'], fn (): object => $this->services->contacts()->get($changes['personId']));
            }
            return [null, $changes];
        });
    }

    public function createDeal(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $deal = $this->services->deals()->create($plan['after'] + ['companyId' => $plan['company']['id']], $uid);
            return ['deal' => CustomerCheckRecords::project('deal', $deal)];
        });
    }

    public function planChangeDealStage(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function () use ($args, $lock): array {
            $id = $args['dealId'];
            $deal = $this->targets->related(
                $args['companyId'],
                fn (): object => $this->services->deals()->get($id),
                $lock ? fn (): bool => $this->services->dealMapper()->lockRow($id) : null,
            );
            $before = CustomerCheckRecords::project('deal', $deal);
            $changes = self::fields($args, ['stage', 'lostReasonCode', 'lostReason']);
            self::validateStage($before, $changes);
            return [$before, $changes];
        });
    }

    public function changeDealStage(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $before = $plan['before'];
            $changes = $plan['after'];
            if ($before['stage'] === $changes['stage']) {
                return ['deal' => $before, 'sequencesFired' => []];
            }
            $result = $this->services->deals()->changeStage(
                $before['id'], $changes['stage'], $changes['lostReason'] ?? null, self::revision($before), $uid, $changes,
            );
            return ['deal' => CustomerCheckRecords::project('deal', $result['deal']), 'sequencesFired' => $result['sequencesFired']];
        });
    }

    public function planCreateActivity(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function () use ($args): array {
            $changes = self::fields($args, ['type', 'title', 'details', 'dueDate', 'dealId']);
            if (isset($changes['dealId'])) {
                $this->targets->related($args['companyId'], fn (): object => $this->services->deals()->get($changes['dealId']));
            }
            return [null, $changes];
        });
    }

    public function createActivity(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $activity = $this->services->activities()->create($plan['after'] + ['companyId' => $plan['company']['id']], $uid);
            return ['activity' => CustomerCheckRecords::project('activity', $activity)];
        });
    }

    public function planCompleteActivity(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function () use ($args, $lock): array {
            $id = $args['activityId'];
            $activity = $this->targets->related(
                $args['companyId'],
                fn (): object => $this->services->activities()->get($id),
                $lock ? fn (): bool => $this->services->activityMapper()->lockRow($id) : null,
            );
            return [CustomerCheckRecords::project('activity', $activity), ['done' => true]];
        });
    }

    public function completeActivity(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $before = $plan['before'];
            if ($before['doneAt'] !== null) {
                return ['activity' => $before];
            }
            $activity = $this->services->activities()->setDone($before['id'], true, $uid, self::revision($before));
            return ['activity' => CustomerCheckRecords::project('activity', $activity)];
        });
    }

    public function planLinkProjectCheckCustomer(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function (?object $company) use ($args, $uid): array {
            if ($company === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $existingId = (int)($company->getPcCustomerId() ?? 0);
            $targetId = $args['existingPcCustomerId'];
            if ($existingId > 0 && $existingId !== $targetId) {
                throw new ToolFailure(Translator::t('This CustomerCheck company is already linked to a different ProjectCheck customer.'));
            }
            $this->projectCustomerLink->assertVisible($company, $uid, $targetId);
            $before = CustomerCheckRecords::project('company', $company);
            $before['existingPcCustomerId'] = $existingId > 0 ? $existingId : null;
            return [$before, ['existingPcCustomerId' => $targetId]];
        });
    }

    public function linkProjectCheckCustomer(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $this->projectCustomerLink->assertAvailable($uid);
            $companyId = $plan['company']['id'];
            $targetId = $plan['after']['existingPcCustomerId'];
            $result = $this->services->siblingWrites()->createOrLinkPcCustomer(
                $companyId,
                $uid,
                $targetId,
                $plan['before']['updatedAt'],
                null,
            );
            if (($result['created'] ?? true) !== false || (int)($result['pcCustomerId'] ?? 0) !== $targetId) {
                throw new ToolFailure(Translator::t('CustomerCheck did not preserve the requested ProjectCheck customer link.'));
            }
            return [
                'company' => CustomerCheckRecords::project('company', $result['company']),
                'projectcheckCustomerId' => $targetId,
                'created' => false,
            ];
        });
    }

    public function planUnlinkProjectCheckCustomer(array $args, string $uid, bool $lock): array {
        return $this->plan($args, $uid, $lock, function (?object $company) use ($args, $uid): array {
            if ($company === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $expectedId = (int)($args['expectedPcCustomerId'] ?? 0);
            $currentId = (int)($company->getPcCustomerId() ?? 0);
            if ($expectedId <= 0 || $currentId !== $expectedId) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $this->projectCustomerLink->assertVisible($company, $uid, $expectedId);
            $before = CustomerCheckRecords::project('company', $company);
            $before['expectedPcCustomerId'] = $expectedId;
            return [$before, ['pcCustomerId' => null, 'expectedPcCustomerId' => $expectedId]];
        });
    }

    public function unlinkProjectCheckCustomer(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $customerId = (int)$plan['before']['expectedPcCustomerId'];
            $company = $this->services->siblingWrites()->unlinkPcCustomer(
                (int)$plan['company']['id'], $uid, $plan['before']['updatedAt'],
            );
            return [
                'company' => CustomerCheckRecords::project('company', $company),
                'unlinkedProjectCheckCustomerId' => $customerId,
            ];
        });
    }

    /** Recheck both app and target ACL after commit/replay, without changing either record. */
    public function verifyProjectCheckCustomerUnlink(array $args, string $uid): void {
        CustomerCheckErrors::run(function () use ($args, $uid): void {
            $company = $this->access->company($args['workspaceId'], $args['companyId']);
            if ((int)($company->getPcCustomerId() ?? 0) > 0) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $this->projectCustomerLink->assertVisible($company, $uid, $args['expectedPcCustomerId']);
        });
    }

    /** Recheck the foreign actor scope on journal replay without repeating the CRM write. */
    public function verifyProjectCheckCustomerLink(array $args, string $uid): void {
        CustomerCheckErrors::run(function () use ($args, $uid): void {
            $workspaceId = $args['workspaceId'];
            $company = $this->access->company($workspaceId, $args['companyId']);
            $linkedId = (int)($company->getPcCustomerId() ?? 0);
            if ($linkedId !== $args['existingPcCustomerId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $this->projectCustomerLink->assertVisible($company, $uid, $linkedId);
        });
    }

    /** Preserve the web application's best-effort effects after the CRM data is committed. */
    public function afterCompanyUpdate(array $plan, array $result, string $uid): array {
        if ($plan['before']['name'] === $result['company']['name']) {
            return [];
        }
        return self::synchronize(function () use ($plan, $result, $uid): void {
            $workspaceId = $plan['workspace']['id'];
            $this->access->workspace($uid, $workspaceId, 'write');
            $company = $this->services->companies()->get($result['company']['id']);
            if ((int)$company->getWorkspaceId() === $workspaceId) {
                $this->services->siblingWrites()->pushDisplayNameAfterRename($company, $uid, $plan['before']['name']);
            }
        });
    }

    public function afterContactWrite(array $plan, array $result, string $uid): array {
        if (($result['contact']['email'] ?? '') === '' || ($plan['before']['email'] ?? null) === $result['contact']['email']) {
            return [];
        }
        return self::synchronize(function () use ($plan, $uid): void {
            $workspaceId = $plan['workspace']['id'];
            $this->access->workspace($uid, $workspaceId, 'write');
            $this->services->mailReview()->reconcileKnownSharedMail($workspaceId);
        });
    }

    private static function synchronize(Closure $operation): array {
        try {
            $operation();
        } catch (\Throwable) {
            return ['warning' => Translator::t('The CRM change was saved. CustomerCheck could not finish the related synchronization.')];
        }
        return [];
    }

    /** @param Closure(?object):array{?array, array} $draft */
    private function plan(array $args, string $uid, bool $lock, Closure $draft): array {
        return CustomerCheckErrors::run(function () use ($args, $uid, $lock, $draft): array {
            [$workspace, $company] = $this->targets->scope($uid, $args['workspaceId'], $args['companyId'] ?? null, $lock);
            [$before, $changes] = $draft($company);
            if ($changes === []) {
                throw new \InvalidArgumentException(Translator::t('Provide at least one CustomerCheck field to update.'));
            }
            ksort($changes, SORT_STRING);
            return [
                'workspace' => $workspace,
                'company' => $company === null ? null : ['id' => (int)$company->getId(), 'name' => (string)$company->getName()],
                'before' => $before === null ? null : CustomerCheckRecords::changeView($before, $changes),
                'after' => $changes,
            ];
        });
    }

    private static function fields(array $args, array $allowed): array {
        $changes = array_intersect_key($args, array_fill_keys($allowed, true));
        foreach ($changes as $field => $value) {
            if (is_string($value)) {
                $changes[$field] = trim($value);
            }
        }
        foreach (['name', 'title'] as $field) {
            if (isset($changes[$field]) && $changes[$field] === '') {
                throw new \InvalidArgumentException(Translator::t('Enter a non-empty name or title.'));
            }
        }
        foreach (['expectedClose', 'dueDate', 'startsAt', 'validUntil'] as $field) {
            if (isset($changes[$field])) {
                CustomerCheckDate::parse($changes[$field]);
            }
        }
        return $changes;
    }

    private static function validateStage(array $before, array $changes): void {
        if (in_array($before['stage'], ['won', 'lost'], true) && $before['stage'] !== $changes['stage']) {
            throw new \InvalidArgumentException(Translator::t('CustomerCheck closed opportunities cannot be reopened.'));
        }
        if ($changes['stage'] === 'lost' && $before['stage'] !== 'lost') {
            $reason = $changes['lostReasonCode'] ?? '';
            if ($reason === '' || ($reason === 'other' && ($changes['lostReason'] ?? '') === '')) {
                throw new \InvalidArgumentException(Translator::t('Choose a loss reason and explain it if you choose other.'));
            }
        }
    }

    private static function revision(array $record): string {
        if (!is_string($record['updatedAt'])) {
            throw new ToolFailure(Translator::t('CustomerCheck did not provide a revision for this record.'));
        }
        return $record['updatedAt'];
    }
}
