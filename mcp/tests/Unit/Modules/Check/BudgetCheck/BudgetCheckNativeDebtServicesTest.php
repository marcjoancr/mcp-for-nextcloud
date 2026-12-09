<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckDebtAccess;
use OCP\App\IAppManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class BudgetCheckNativeDebtServicesTest extends TestCase {
    public function testDebtCapabilityRequiresThePinnedNativeFacadeToAdvertiseSupport(): void {
        $native = new BudgetCheckNativeServices(static fn (string $service): object => new class {
            public function supportsInternalDebts(): bool { return true; }
        });

        self::assertTrue($native->supportsInternalDebts());
    }

    public function testDebtAccessExposesOnlyTheCapabilityCheckedNativeDomainService(): void {
        $service = new class {
            public function supportsInternalDebts(): bool { return true; }
        };
        $native = new BudgetCheckNativeServices(static fn (string $name): object => str_ends_with($name, '\\InternalDebtService') ? $service : new \stdClass());
        $apps = $this->createStub(IAppManager::class);
        $users = $this->createStub(IUserManager::class);
        $boundary = new BudgetCheckDebtAccess(new BudgetCheckAccess($apps, $users, $native), $native);

        self::assertTrue($boundary->supportsNativeDebts());
        self::assertSame($service, $boundary->nativeDebts());
    }

    public function testDebtCapabilityFailsClosedWhenTheNativeFacadeIsMissingOrDoesNotAdvertiseSupport(): void {
        $missingMethod = new BudgetCheckNativeServices(static fn (string $service): object => new \stdClass());
        $throws = new BudgetCheckNativeServices(static function (string $service): object {
            throw new \RuntimeException('Native service unavailable');
        });

        self::assertFalse($missingMethod->supportsInternalDebts());
        self::assertFalse($throws->supportsInternalDebts());
    }
}
