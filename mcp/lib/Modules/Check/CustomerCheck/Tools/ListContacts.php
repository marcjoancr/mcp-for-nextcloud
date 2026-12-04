<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CustomerCheck\Reading\CustomerCheckReader;
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckResult;

final class ListContacts implements Tool {
    public function __construct(private CustomerCheckReader $reader) {
    }
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_list_contacts',
            'read',
            Translator::t('List or search CustomerCheck contacts for a workspace or one company.'),
            CustomerCheckToolDefinition::company() + CustomerCheckToolDefinition::paging() + [
                'query' => CustomerCheckToolDefinition::query(),
            ],
            ['workspaceId'],
        );
    }
    public function execute(array $arguments, ToolContext $context): array {
        return CustomerCheckResult::structured($this->reader->listContacts($arguments, $context->userId));
    }
}
