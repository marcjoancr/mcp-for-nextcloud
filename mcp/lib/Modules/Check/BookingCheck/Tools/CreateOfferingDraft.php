<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\BookingCheck\Presentation\BookingCheckResult;
use OCA\Mcp\Modules\Check\BookingCheck\Writing\BookingCheckOfferingDrafts;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateOfferingDraft implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BookingCheckOfferingDrafts $drafts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'bookingcheck',
            'bookingcheck_create_offering_draft',
            'create',
            'Create an unlisted BookingCheck offering draft after confirmation. No event or booking is created.',
            [
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 190],
                'type' => ['type' => 'string', 'enum' => ['event', 'course', 'timeslot']],
                'priceCents' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 99999999],
                'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                'vatBasisPoints' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                'description' => ['type' => 'string', 'maxLength' => 1000],
            ],
            ['title', 'type', 'priceCents', 'currency', 'vatBasisPoints'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return BookingCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...), $this->drafts->apply(...),
            $this->drafts->authorize(...), $this->drafts->references(...),
        ));
    }
}
