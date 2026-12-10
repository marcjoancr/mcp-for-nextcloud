<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckProposalEvidence;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

/** Attach an existing, actor-readable company Files node to one exact revision. */
final class AttachCommercialProposalEvidence implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private CustomerCheckProposalEvidence $evidence) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'customercheck',
            'customercheck_attach_commercial_proposal_evidence',
            'edit',
            Translator::t('Attach an existing company Files document to one exact immutable commercial proposal version. This does not copy or modify the file.'),
            CustomerCheckToolDefinition::company() + [
                'proposalId' => CustomerCheckToolDefinition::id(Translator::t('CustomerCheck commercial proposal ID.')),
                'revision' => ['type' => 'integer', 'minimum' => 1],
                'fileId' => CustomerCheckToolDefinition::id(Translator::t('Existing Nextcloud Files file ID in the company folder.')),
                'expectedEtag' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            ],
            [...array_keys(CustomerCheckToolDefinition::company()), 'proposalId', 'revision', 'fileId', 'expectedEtag'],
            ['files' => ['read']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(
            self::definition(), $arguments, $context->userId,
            $this->evidence->snapshotAttach(...),
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->evidence->snapshotAttach(...),
            $this->evidence->attach(...),
            $this->evidence->authorize(...),
            $this->evidence->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
