<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\TourCheck\Presentation\TourCheckResult;
use OCA\Mcp\Modules\Check\TourCheck\Reading\TourCheckReader;

final class ReadRoundSummary implements Tool {
    public function __construct(private TourCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return new ToolDefinition(
            'tourcheck_read_round_summary',
            'tourcheck',
            'read',
            'Read a TourCheck round summary you are allowed to view.',
            [
                'type' => 'object',
                'properties' => ['roundId' => ['type' => 'integer', 'minimum' => 1]],
                'required' => ['roundId'],
                'additionalProperties' => false,
            ],
            'tourcheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return TourCheckResult::structured($this->reader->readRoundSummary($arguments['roundId'], $context->userId));
    }
}
