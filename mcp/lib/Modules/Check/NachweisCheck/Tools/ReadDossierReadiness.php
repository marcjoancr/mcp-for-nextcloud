<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\NachweisCheck\Presentation\NachweisCheckResult;
use OCA\Mcp\Modules\Check\NachweisCheck\Reading\NachweisCheckReader;

final class ReadDossierReadiness implements Tool {
	public function __construct(private NachweisCheckReader $reader) {}

	public static function definition(): ToolDefinition {
		return NachweisCheckToolDefinition::build(
			'nachweischeck_read_dossier_readiness',
			'Check whether an accessible NachweisCheck project is ready for an evidence dossier and list native gaps by severity and count.',
			['projectId' => ['type' => 'integer', 'minimum' => 1]],
			['projectId'],
		);
	}

	public function execute(array $arguments, ToolContext $context): array {
		return NachweisCheckResult::structured($this->reader->readReadiness($arguments['projectId'], $context->userId));
	}
}
