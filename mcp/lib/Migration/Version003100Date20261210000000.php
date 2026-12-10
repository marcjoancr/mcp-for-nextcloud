<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Private stable calendar selection for ContractCheck renewal VTODOs. */
final class Version003100Date20261210000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if ($schema->hasTable('mcp_cc_renewal_tasks')) {
            return null;
        }
        $table = $schema->createTable('mcp_cc_renewal_tasks');
        $table->addColumn('actor_key', Types::STRING, ['length' => 64, 'notnull' => true]);
        $table->addColumn('contract_id', Types::INTEGER, ['notnull' => true]);
        $table->addColumn('calendar_id', Types::INTEGER, ['notnull' => true]);
        $table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
        $table->setPrimaryKey(['actor_key', 'contract_id']);
        $table->addIndex(['calendar_id'], 'mcp_cc_renewal_calendar');
        return $schema;
    }
}
