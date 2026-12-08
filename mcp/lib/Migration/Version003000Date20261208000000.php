<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version003000Date20261208000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if (!$schema->hasTable('mcp_bc_debts')) {
            $debts = $schema->createTable('mcp_bc_debts');
            $debts->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
            $debts->addColumn('workspace_id', Types::INTEGER, ['notnull' => true]);
            $debts->addColumn('workspace_key', Types::STRING, ['length' => 64, 'notnull' => true]);
            $debts->addColumn('title', Types::STRING, ['length' => 200, 'notnull' => true]);
            $debts->addColumn('debtor_uid', Types::STRING, ['length' => 64, 'notnull' => true]);
            $debts->addColumn('creditor_uid', Types::STRING, ['length' => 64, 'notnull' => true]);
            $debts->addColumn('currency_code', Types::STRING, ['length' => 3, 'notnull' => true]);
            $debts->addColumn('currency_decimals', Types::SMALLINT, ['notnull' => true]);
            $debts->addColumn('amount_minor', Types::BIGINT, ['notnull' => true]);
            $debts->addColumn('settled_minor', Types::BIGINT, ['default' => 0, 'notnull' => true]);
            $debts->addColumn('incurred_on', Types::STRING, ['length' => 10, 'notnull' => true]);
            $debts->addColumn('created_by', Types::STRING, ['length' => 64, 'notnull' => true]);
            $debts->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
            $debts->addColumn('cancelled_by', Types::STRING, ['length' => 64, 'notnull' => false]);
            $debts->addColumn('cancelled_at', Types::BIGINT, ['notnull' => false]);
            $debts->addColumn('cancel_reason', Types::STRING, ['length' => 200, 'notnull' => false]);
            $debts->setPrimaryKey(['id']);
            $debts->addIndex(['workspace_id', 'workspace_key', 'id'], 'mcp_bc_debts_workspace');
        }
        if (!$schema->hasTable('mcp_bc_settlements')) {
            $settlements = $schema->createTable('mcp_bc_settlements');
            $settlements->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
            $settlements->addColumn('debt_id', Types::INTEGER, ['notnull' => true]);
            $settlements->addColumn('amount_minor', Types::BIGINT, ['notnull' => true]);
            $settlements->addColumn('paid_on', Types::STRING, ['length' => 10, 'notnull' => true]);
            $settlements->addColumn('created_by', Types::STRING, ['length' => 64, 'notnull' => true]);
            $settlements->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
            $settlements->setPrimaryKey(['id']);
            $settlements->addIndex(['debt_id', 'id'], 'mcp_bc_settlements_debt');
        }
        return $schema;
    }
}
