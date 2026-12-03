<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\KanzleiCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\KanzleiCheck\Presentation\KanzleiCheckResult;
use OCA\Mcp\Modules\Check\KanzleiCheck\Reading\KanzleiCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListDocumentRequests implements Tool {
    public function __construct(private KanzleiCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'kanzleicheck',
            'kanzleicheck_list_document_requests',
            'read',
            'List the latest KanzleiCheck document requests for an authorised organisation, with request status and deadline.',
            [
                'organisationId' => ['type' => 'integer', 'minimum' => 1],
                'state' => ['type' => 'string', 'enum' => ['open', 'complete', 'closed']],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ],
            ['organisationId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return KanzleiCheckResult::structured($this->reader->listRequests($arguments, $context->userId));
    }
}
