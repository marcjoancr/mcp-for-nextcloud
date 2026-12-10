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
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckResult;
use OCA\Mcp\Modules\Check\CustomerCheck\Reading\CustomerCheckReader;

final class ReadAgreement implements Tool {
    public function __construct(private CustomerCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_read_agreement',
            'read',
            Translator::t('Read an agreement scoped to its company and workspace, including the native amount, term dates and revision.'),
            CustomerCheckToolDefinition::company() + ['agreementId' => CustomerCheckToolDefinition::id(Translator::t('Agreement ID belonging to this company.'))],
            [...array_keys(CustomerCheckToolDefinition::company()), 'agreementId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return CustomerCheckResult::structured($this->reader->readAgreement($arguments, $context->userId));
    }
}
