<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Support\Check;

use Closure;
use OCA\Mcp\Access\Logs\LogsAccess;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

/** Optional Check module actors for wire contracts which exercise catalog publication only. */
final class CheckCatalogFixture {
    /** @param Closure(string):object $stub */
    public static function build(string $module, Closure $stub): ToolModule {
        $base = substr($module, 0, (int)strrpos($module, '\\'));
        $name = substr($module, (int)strrpos($module, '\\') + 1, -strlen('Module'));
        $catalog = $base . '\\' . $name . 'ToolCatalog';
        $native = $base . '\\Integration\\' . $name . 'NativeServices';
        $access = $base . '\\Access\\' . $name . 'Access';
        $appManager = $stub(IAppManager::class);
        $appManager->method('isEnabledForUser')->willReturn(true);
        $appManager->method('getAppVersion')->with($native::APP)->willReturn($native::VERSION);
        $users = $stub(IUserManager::class);
        $user = $stub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn('alice');
        $users->method('get')->willReturn($user);
        $role = new class {
            public function canUseApp(string $uid): bool {
                return $uid === 'alice';
            }

            public function canViewHelpdeskOverview(string $uid): bool {
                return $this->canUseApp($uid);
            }

            public function requireEmployee(string $uid): void {
                if (!$this->canUseApp($uid)) {
                    throw new \RuntimeException('Expected an employee actor.');
                }
            }

            public function requireAppAccess(IUser $user): void {
                if (!$this->canUseApp($user->getUID())) {
                    throw new \RuntimeException('Expected an admitted actor.');
                }
            }

            public function isStaff(string $uid): bool {
                return $this->canUseApp($uid);
            }

            public function isEntitled(string $uid): bool {
                return $this->canUseApp($uid);
            }

            public function mayEnter(string $uid): bool {
                return $this->canUseApp($uid);
            }

            public function assertAppAccess(): string {
                return 'alice';
            }

            public function canAccessApp(string $uid): bool {
                return $this->canUseApp($uid);
            }

            public function actorRef(?string $token): string {
                return 'uid:alice';
            }

            public function assertDispatch(string $actor): void {
                if ($actor !== 'uid:alice') {
                    throw new \RuntimeException('Expected a dispatcher actor.');
                }
            }

            public function isAppAdmin(string $uid): bool {
                return $this->canUseApp($uid);
            }

            public function isGuest(): bool {
                return false;
            }

            public function isUserAllowedByAccessGroups(string $uid): bool {
                return $this->canUseApp($uid);
            }

            public function hasAppAccess(string $uid): bool {
                return $this->canUseApp($uid);
            }
        };
        $factories = array_fill_keys(array_keys($catalog::definitions()), static fn () => throw new \LogicException('Metadata only'));
        $services = new $native(static fn (): object => $role);
        if ($name === 'HealthCheck') {
            $logs = $stub(LogsAccess::class);
            $logs->method('permits')->willReturn(true);
            return new $module($factories, new $access($appManager, $users, $logs, $services), canMute: static fn (): bool => true);
        }
        if ($name === 'BudgetCheck') {
            return new $module(
                $factories,
                new $access($appManager, $users, $services),
                canAttachFiles: static fn (): bool => true,
                canUseDebts: static fn (): bool => true,
                occurrenceHistoryStatus: static fn (): string => 'available',
                amountRevisionStatus: static fn (): string => 'available',
                expenseSplitStatus: static fn (): string => 'available',
                treasuryStatus: static fn (): string => 'available',
                statementStatus: static fn (): string => 'available',
                economicDocumentStatus: static fn (): string => 'available',
                annualPlanStatus: static fn (): string => 'available',
                projectWorkspaceLinkStatus: static fn (): string => 'available',
                monthlyCloseStatus: static fn (): string => 'available',
                economicIntakeStatus: static fn (): string => 'available',
                statementChainStatus: static fn (): string => 'available',
                cashCommitmentStatus: static fn (): string => 'available',
                procurementLinkStatus: static fn (): string => 'available',
                marginReviewStatus: static fn (): string => 'available',
                transactionImportStatus: static fn (): string => 'available',
                reimbursementLinkStatus: static fn (): string => 'available',
                partnerBalanceStatus: static fn (): string => 'available',
            );
        }
        if ($name === 'CustomerCheck') {
            return new $module($factories, new $access($appManager, $users, $services),
                proposalsAvailable: static fn (): bool => true, evidenceAvailable: static fn (): bool => true,
                acceptedProjectLinksAvailable: static fn (): bool => true, dossierLinksAvailable: static fn (): bool => true,
                dossierContractsAvailable: static fn (): bool => true);
        }
        if ($name === 'ProjectCheck') {
            return new $module($factories, new $access($appManager, $users, $services), billingTransitionAvailable: static fn (): bool => true, missingPriceReportAvailable: static fn (): bool => true);
        }
        if ($name === 'ContractCheck') {
            return new $module($factories, new $access($appManager, $users, $services), supportsCostsAndParties: static fn (): bool => true,
                renewalStorageReady: static fn (): bool => true, budgetDocumentLinkReady: static fn (): bool => true);
        }
        if ($name === 'InventoryCheck') {
            return new $module($factories, new $access($appManager, $users, $services), cycleCountStatus: static fn (): string => 'available',
                assetStatus: static fn (): string => 'available', trackedStockStatus: static fn (): string => 'available',
                assetLoanStatus: static fn (): string => 'available',
                assetFileStatus: static fn (): string => 'available');
        }
        if ($name === 'WorkTimeCheck') {
            return new $module($factories, new $access($appManager, $users, $services), canCorrect: static fn (): bool => true);
        }
        if ($name === 'ExpenseCheck') {
            return new $module($factories, new $access($appManager, $users, $services),
                projectTotalsStatus: static fn (): string => 'available');
        }
        if ($name === 'HomeCheck') {
            $session = $stub(IUserSession::class);
            $session->method('getUser')->willReturn($user);
            return new $module($factories, new $access($appManager, $users, $session));
        }
        if ($name === 'DefectCheck') {
            $session = $stub(IUserSession::class);
            $session->method('getUser')->willReturn($user);
            return new $module($factories, new $access($appManager, $users, $session, $services), canSubmit: static fn (): bool => true);
        }
        if (in_array($name, ['TicketCheck', 'DutyCheck', 'BookingCheck', 'TourCheck', 'CareCheck'], true)) {
            $session = $stub(IUserSession::class);
            $session->method('getUser')->willReturn($user);
            return new $module($factories, new $access($appManager, $users, $session, $services));
        }
        return new $module($factories, new $access($appManager, $users, $services));
    }
}
