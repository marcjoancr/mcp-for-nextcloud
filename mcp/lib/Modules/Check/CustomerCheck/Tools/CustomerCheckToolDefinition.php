<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\ToolDefinition;

/** Shared schema fragments and constructor for CustomerCheck tool definitions. */
final class CustomerCheckToolDefinition {
    public static function build(string $name, string $operation, string $description, array $properties, array $required): ToolDefinition {
        if ($operation !== 'read') {
            $properties[PlanState::ARGUMENT] = PlanState::property();
            $properties['operation_id'] = OperationJournal::property();
        }
        $schema = ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        return new ToolDefinition($name, 'customercheck', $operation, $description, $schema, 'customercheck');
    }

    public static function workspace(): array {
        return ['workspaceId' => self::id(Translator::t('CustomerCheck workspace ID.'))];
    }
    public static function company(): array {
        return self::workspace() + ['companyId' => self::id(Translator::t('CustomerCheck company ID.'))];
    }
    public static function contact(): array {
        return self::company() + ['contactId' => self::id(Translator::t('CustomerCheck contact ID.'))];
    }
    public static function deal(): array {
        return self::company() + ['dealId' => self::id(Translator::t('CustomerCheck opportunity ID.'))];
    }
    public static function activity(): array {
        return self::company() + ['activityId' => self::id(Translator::t('CustomerCheck activity ID.'))];
    }
    public static function paging(): array {
        return [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
        ];
    }
    public static function query(): array {
        return self::text(255);
    }
    public static function stage(): array {
        return self::choices(['lead', 'contacted', 'quoted', 'negotiation', 'won', 'lost']);
    }
    public static function status(): array {
        return self::choices(['lead', 'active', 'paused', 'churned']);
    }
    public static function companyFields(): array {
        return [
            'name' => self::text(255), 'status' => self::status(), 'country' => ['type' => 'string', 'pattern' => '^[A-Za-z]{2}$'],
            'lang' => self::choices(['de', 'en']), 'website' => self::text(255, true),
            'vatId' => self::text(32, true), 'addrStreet' => self::text(255, true),
            'addrZip' => self::text(16, true), 'addrCity' => self::text(128, true), 'notes' => self::text(10000, true),
        ];
    }
    public static function contactFields(): array {
        return [
            'name' => self::text(255), 'email' => self::text(255, true), 'phone' => self::text(64, true),
            'role' => self::text(128, true), 'notes' => self::text(4000, true),
        ];
    }
    public static function text(int $limit, bool $allowEmpty = false): array {
        return ['type' => 'string', 'minLength' => $allowEmpty ? 0 : 1, 'maxLength' => $limit];
    }
    public static function id(string $description): array {
        return ['type' => 'integer', 'minimum' => 1, 'description' => $description];
    }
    public static function choices(array $values): array {
        return ['type' => 'string', 'enum' => $values];
    }
    public static function date(): array {
        return ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => Translator::t('Date in YYYY-MM-DD format.')];
    }
}
