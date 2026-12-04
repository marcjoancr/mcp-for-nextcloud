<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Architecture;

use OCA\Mcp\Access\Grants\GrantMatrix;
use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\AppInfo\Application;
use OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Modules\Check\CheckModuleCatalog;
use PHPUnit\Framework\TestCase;

final class CheckBoundaryTest extends TestCase {
    public function testCheckAppsHaveExplicitNestedCatalogsInRegistryOrder(): void {
        self::assertTrue(class_exists(CheckModuleCatalog::class), 'Check apps need an explicit module catalog.');
        $modules = CheckModuleCatalog::MODULES;
        self::assertNotEmpty($modules);
        self::assertSame($modules, array_values(array_filter(
            Application::MODULES,
            static fn (string $class): bool => str_starts_with($class, 'OCA\\Mcp\\Modules\\Check\\'),
        )));
        foreach ($modules as $module) {
            self::assertTrue(is_subclass_of($module, ToolModule::class));
            self::assertMatchesRegularExpression('/^OCA\\\\Mcp\\\\Modules\\\\Check\\\\([A-Za-z]+)\\\\\1Module$/D', $module);
            $catalog = substr($module, 0, -strlen('Module')) . 'ToolCatalog';
            self::assertTrue(class_exists($catalog), $catalog);
        }
    }

    public function testCheckToolOperationsDenyByDefaultAndUseTheirNativeAppIds(): void {
        $prerequisites = [];
        $catalogs = [];
        foreach (CheckModuleCatalog::MODULES as $module) {
            $catalog = substr($module, 0, -strlen('Module')) . 'ToolCatalog';
            $catalogs[$module] = $catalog::definitions();
        }
        $checkIds = array_merge(...array_map(
            static fn (array $definitions): array => array_column($definitions, 'module'),
            array_values($catalogs),
        ));
        foreach ($catalogs as $definitions) {
            foreach ($definitions as $definition) {
                foreach ($definition['grantAllOf'] ?? [] as $targetModule => $operations) {
                    foreach ($operations as $operation) {
                        $prerequisites[$targetModule][] = $operation;
                        self::assertContains($operation, GrantPolicy::CATALOG[$targetModule]);
                        if (in_array($targetModule, $checkIds, true)) {
                            self::assertFalse(GrantPolicy::defaultGranted($targetModule, $operation));
                        }
                    }
                }
            }
        }

        foreach ($catalogs as $module => $definitions) {
            $moduleIds = array_unique(array_column($definitions, 'module'));
            self::assertCount(1, $moduleIds, $module);
            $moduleId = array_values($moduleIds)[0];
            $class = (new \ReflectionClass($module))->getShortName();
            $app = substr($class, 0, -strlen('Module'));
            $native = substr($module, 0, -strlen($class)) . 'Integration\\' . $app . 'NativeServices';
            self::assertSame($native::APP, GrantMatrix::MODULE_APPS[$moduleId] ?? null);
            self::assertArrayHasKey($moduleId, GrantPolicy::CATALOG);
            self::assertEqualsCanonicalizing(
                GrantPolicy::CATALOG[$moduleId],
                array_values(array_unique([...array_column($definitions, 'operation'), ...($prerequisites[$moduleId] ?? [])])),
                $moduleId,
            );
            foreach ($definitions as $definition) {
                self::assertContains($native::APP, ToolAvailability::requiredApps($definition), $definition['name']);
                self::assertFalse(GrantPolicy::defaultGranted($moduleId, $definition['operation']), $definition['name']);
            }
        }
    }

}
