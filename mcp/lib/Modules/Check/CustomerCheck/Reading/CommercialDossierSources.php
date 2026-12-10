<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckDossierLinks;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;

final class CommercialDossierSources {
    public function __construct(
        private CheckSourceReader $reader,
        private CustomerCheckDossierLinks $dossierLinks,
    ) {}

    public function links(string $kind, array $args, string $uid): ?array {
        $sourceTools = match ($kind) {
            'project' => ['customercheck_read_accepted_proposal_project', 'projectcheck_read_project'],
            'contract' => ['customercheck_read_commercial_proposal', 'contractcheck_read_contract'],
            'opportunity' => ['customercheck_list_deals', 'customercheck_list_commercial_proposals'],
        };
        foreach ($sourceTools as $name) {
            if (!$this->reader->allows($uid, $name)) {
                return null;
            }
        }
        try {
            return $this->dossierLinks->listForCompany($args, $uid, $kind, $args['beforeId'], $args['limit']);
        } catch (ToolFailure) {
            return null;
        }
    }
}
