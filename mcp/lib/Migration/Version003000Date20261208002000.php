<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version003000Date20261208002000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        if ($schema->hasTable('mcp_bc_receipt_links')) {
            return null;
        }
        $links = $schema->createTable('mcp_bc_receipt_links');
        $links->addColumn('workspace_key', Types::STRING, ['length' => 64, 'notnull' => true]);
        $links->addColumn('transaction_id', Types::INTEGER, ['notnull' => true]);
        $links->addColumn('transaction_key', Types::STRING, ['length' => 64, 'notnull' => true]);
        $links->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
        $links->addColumn('file_etag', Types::STRING, ['length' => 255, 'notnull' => true]);
        $links->addColumn('linked_by', Types::STRING, ['length' => 64, 'notnull' => true]);
        $links->addColumn('linked_at', Types::BIGINT, ['notnull' => true]);
        $links->setPrimaryKey(['workspace_key', 'transaction_id', 'transaction_key', 'file_id']);
        return $schema;
    }
}
