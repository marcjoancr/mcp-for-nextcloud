<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);
namespace OCA\LogCheck\AppInfo {
    final class Application { public const APP_ID = 'logcheck'; }
}
namespace {
    if (PHP_SAPI !== 'cli' || !isset($argv[1]) || !is_dir($argv[1] . '/lib/Service')) {
        fwrite(STDERR, "Pass the extracted and patched HealthCheck 1.4.5 directory.\n");
        exit(2);
    }
    $root = $argv[1];
    require $root . '/lib/Service/FingerprintService.php';
    require $root . '/lib/Service/FilterService.php';
    $service = new \OCA\LogCheck\Service\FingerprintService();
    $filter = new \OCA\LogCheck\Service\FilterService($service);
    $log = ['level' => 3, 'app' => 'example', 'message' => 'An unavailable dependency'];
    $id = $service->fingerprint(3, 'example', 'An unavailable dependency');
    $matching = $filter->evaluate($log, ['mcp_timed_fingerprint_mutes' => [$id => ['expires_at' => time() + 10]]]);
    $expired = $filter->evaluate($log, ['mcp_timed_fingerprint_mutes' => [$id => ['expires_at' => time()]]]);
    $adjacent = $filter->evaluate(array_replace($log, ['app' => 'other']), ['mcp_timed_fingerprint_mutes' => [$id => ['expires_at' => time() + 10]]]);
    $garbled = $filter->evaluate($log, ['mcp_timed_fingerprint_mutes' => [$id => ['expires_at' => 'never']]]);
    $permanent = $filter->evaluate($log, ['mutes' => [['type' => 'app', 'value' => 'example']]]);
    if (!$matching['muted'] || $expired['muted'] || $adjacent['muted'] || $garbled['muted'] || !$permanent['muted']) {
        fwrite(STDERR, "HealthCheck native timed filter capability failed\n");
        exit(1);
    }
    echo "Exact fingerprint suppressed during interval only, independent of cron\n";
}
