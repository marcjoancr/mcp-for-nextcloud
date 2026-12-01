<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OC\Files;

use OCP\Files\Mount\IMountPoint;

/** Native Nextcloud 35 view signatures used by the guarded rename adapter. */
class View {
    public function __construct(string $root = '') {}
    public function getMount($path): IMountPoint {}
    /** @return bool */
    public function changeLock($path, $type, $lockMountPoint = false) {}
}
