<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Integration;

use Closure;
use OCP\App\IAppManager;
use OCP\IDBConnection;

/** Lazily resolves the optional ProjectCheck app's native services. */
final class ProjectCheckNativeServices {
    public const APP = 'projectcheck';
    public const VERSION = '2.0.108';
    public const PROJECT_DETAILS_VERSION = '2.0.108.1';
    public const PROJECT_LINKS_VERSION = '2.0.108.2';
    public const BILLING_TRANSITION_VERSION = '2.0.108.3';
    public const QUALIFIED_VERSIONS = [self::VERSION, self::PROJECT_DETAILS_VERSION, self::PROJECT_LINKS_VERSION, self::BILLING_TRANSITION_VERSION];

    private ?bool $projectDetails = null;

    /** @param Closure(string):object $resolve */
    public function __construct(
        private Closure $resolve,
        private ?IAppManager $apps = null,
        private ?IDBConnection $db = null,
    ) {}

    public function supportsProjectDetails(): bool {
        if ($this->projectDetails !== null) {
            return $this->projectDetails;
        }
        try {
            if (!in_array($this->apps?->getAppVersion(self::APP), [self::PROJECT_DETAILS_VERSION, self::PROJECT_LINKS_VERSION, self::BILLING_TRANSITION_VERSION], true) || $this->db === null) {
                return $this->projectDetails = false;
            }
            $cursor = $this->db->getQueryBuilder()->select('price_intent_status', 'price_intent_type', 'price_intent_amount', 'price_intent_currency')
                ->from('pc_projects')->setMaxResults(1)->executeQuery();
            $cursor->closeCursor();
            return $this->projectDetails = true;
        } catch (\Throwable) {
            return $this->projectDetails = false;
        }
    }

    public function supportsMissingPriceReport(): bool {
        try {
            return $this->supportsProjectDetails() && method_exists($this->projects(), 'listProjectsWithoutCommercialPrice');
        } catch (\Throwable) {
            return false;
        }
    }

    public function accessControl(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\AccessControlService');
    }

    public function projects(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\ProjectService');
    }

    public function customers(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\CustomerService');
    }

    public function budgets(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\BudgetService');
    }

    public function timeEntries(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\TimeEntryService');
    }

    public function memberHourlyRates(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\ProjectMemberHourlyRateService');
    }

    public function timeEntryMapper(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Db\\TimeEntryMapper');
    }

    public function supportsBillingTransitions(): bool {
        if ($this->apps?->getAppVersion(self::APP) !== self::BILLING_TRANSITION_VERSION) {
            return false;
        }
        try {
            $service = $this->billingTransitions();
            return method_exists($service, 'changeStatusWithinTransaction')
                && method_exists($service, 'publishCommittedStatusChange');
        } catch (\Throwable) {
            return false;
        }
    }

    public function billingTransitions(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\TimeEntryBillingService');
    }
}
