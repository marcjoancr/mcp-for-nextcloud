<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\KanzleiCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\KanzleiCheck\Presentation\KanzleiCheckResult;
use OCA\Mcp\Modules\Check\KanzleiCheck\Writing\KanzleiCheckDocumentRequests;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateDocumentRequest implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private KanzleiCheckDocumentRequests $requests) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'kanzleicheck', 'kanzleicheck_create_document_request', 'create',
            'Create an open KanzleiCheck document request after confirmation. Users of the selected organisation will see it, and native reminders may send follow-up email according to the request policy; this action does not send an immediate email.',
            [
                'organisationId' => ['type' => 'integer', 'minimum' => 1],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 190],
                'deadline' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'],
                'items' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 50, 'items' => [
                    'type' => 'object', 'properties' => [
                        'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 190],
                        'kind' => ['type' => 'string', 'enum' => ['upload', 'confirm']],
                    ], 'required' => ['label', 'kind'], 'additionalProperties' => false,
                ]],
            ],
            ['organisationId', 'title', 'items'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->requests->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return KanzleiCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->requests->snapshot(...), $this->requests->apply(...),
            $this->requests->authorize(...), $this->requests->references(...),
        ));
    }
}
