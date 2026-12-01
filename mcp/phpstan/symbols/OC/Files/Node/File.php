<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OC\Files\Node;

use OC\Files\View;
use OCP\Files\FileInfo;
use OCP\Files\IRootFolder;
use OCP\Files\Node;

/** Native Nextcloud 35 file signatures used by the guarded rename adapter. */
class File implements \OCP\Files\File {
    public function __construct(IRootFolder $root, View $view, $path, ?FileInfo $fileInfo = null, ?Node $parent = null, bool $infoHasSubMountsIncluded = true) {}
    /** @return FileInfo */
    public function getFileInfo(bool $includeMountPoint = true) {}
}
