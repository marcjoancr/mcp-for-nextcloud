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

final class PrepareDocumentRequest implements Tool {
    public function __construct(private KanzleiCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'kanzleicheck', 'kanzleicheck_prepare_document_request', 'read',
            'Prepare a document request for an authorized KanzleiCheck organisation for review before submission in the native app.',
            [
                'organisationId' => ['type' => 'integer', 'minimum' => 1],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 190],
                'deadline' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'],
                'items' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => 50,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 190],
                            'kind' => ['type' => 'string', 'enum' => ['upload', 'confirm']],
                        ],
                        'required' => ['label', 'kind'], 'additionalProperties' => false,
                    ],
                ],
            ],
            ['organisationId', 'title', 'items'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return KanzleiCheckResult::structured($this->reader->prepareRequest($arguments, $context->userId));
    }
}
