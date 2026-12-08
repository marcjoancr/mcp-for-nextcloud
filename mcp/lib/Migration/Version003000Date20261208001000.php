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

final class Version003000Date20261208001000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if (!$schema->hasTable('mcp_bc_settlement_reversals')) {
            $table = $schema->createTable('mcp_bc_settlement_reversals');
            $table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('settlement_id', Types::INTEGER, ['notnull' => true]);
            $table->addColumn('reason', Types::STRING, ['length' => 200, 'notnull' => true]);
            $table->addColumn('reversed_by', Types::STRING, ['length' => 64, 'notnull' => true]);
            $table->addColumn('reversed_at', Types::BIGINT, ['notnull' => true]);
            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex(['settlement_id'], 'mcp_bc_reversal_settlement');
        }
        return $schema;
    }
}
