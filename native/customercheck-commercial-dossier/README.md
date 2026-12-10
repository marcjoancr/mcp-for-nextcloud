<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# CustomerCheck commercial dossier links

This companion adds the durable CustomerCheck-owned commercial dossier relation table (migration 1027), its scoped service, and a ContractCheck exact-record inspector callback. Apply `customercheck-1.7.0.patch` to CustomerCheck 1.7.0.3 after the commercial proposals, commercial terms, proposal evidence, and accepted-project-link companions. Apply `contractcheck-1.0.4.patch` to ContractCheck 1.0.4.3. The resulting app versions are CustomerCheck 1.7.0.4 and ContractCheck 1.0.4.4.

The relationship history is append-audited and detach only changes the relation. Opportunity relations are unique per proposal; contract relations are unique per acceptance. Preview hashes bind the exact current native IDs and snapshots. Attach and detach revalidate both ends inside a database transaction while locking the native endpoint rows.

`CommercialDossierLinks::listProjectLinksForCompany()` returns `{items,nextBeforeId,hasMore}`. It uses a descending ID cursor over the accepted-project relation table and calls `AcceptedProposalProjectLinkService::readForWorkspace()` before exposing each item. Invisible project endpoints are omitted. `nextBeforeId` is the last scanned relation ID, including any hidden rows, so pagination cannot repeat or skip visible rows.

CustomerCheck opportunity operations are available when ContractCheck is absent. Contract operations additionally require ContractCheck enabled for the current actor and the ContractCheck inspector facade's current visibility/manager authorization. No contract party identity is inferred from a CRM company ID; the user explicitly binds the exact authorized contract.
