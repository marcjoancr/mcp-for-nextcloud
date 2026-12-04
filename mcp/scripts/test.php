<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

/** @param list<string> $arguments */
function runPhpUnit(array $arguments): void {
    $command = [
        PHP_BINARY, '-d', 'memory_limit=1G', '-d', 'post_max_size=1G', '-d', 'upload_max_filesize=1G',
        'vendor/bin/phpunit', '--fail-on-empty-test-suite', ...$arguments,
    ];
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
    if (!is_resource($process)) {
        fwrite(STDERR, "Cannot start PHPUnit.\n");
        exit(1);
    }

    $status = proc_close($process);
    if ($status !== 0) {
        exit($status < 0 ? 1 : $status);
    }
}

$arguments = array_slice($argv, 1);
if ($arguments !== []) {
    runPhpUnit($arguments);
    return;
}

// Release PHPUnit's retained allocations between the same suites CI runs separately.
foreach (['unit-core', 'tools-list-contract', 'shared-migration-compatibility', 'developer-commands'] as $suite) {
    fwrite(STDOUT, "PHPUnit suite: $suite\n");
    runPhpUnit(['--testsuite=' . $suite]);
}
