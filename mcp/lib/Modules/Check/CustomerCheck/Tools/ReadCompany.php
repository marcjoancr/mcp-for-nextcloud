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

final class ReadCompany implements Tool {
    public function __construct(private CustomerCheckReader $reader) {
    }
    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_read_company',
            'read',
            Translator::t('Read a CustomerCheck company in the specified workspace, including its commercial details.'),
            CustomerCheckToolDefinition::company(),
            array_keys(CustomerCheckToolDefinition::company()),
        );
    }
    public function execute(array $arguments, ToolContext $context): array {
        return CustomerCheckResult::structured($this->reader->readCompany($arguments, $context->userId));
    }
}
