<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# ContractCheck party and cost companion

Apply this companion after [ContractCheck draft and lifecycle](../contractcheck-draft-lifecycle/README.md). The combined app advertises 1.0.4.2. The reproducible package has SHA-256 `07a65eab85e70ed4b4ae679da1cf6ead13c9898eb566e7178eecbf413aab867b`. This companion uses the existing native schema.

Contract costs have a bounded stable-ID page. The visible parent contract and native cost-viewer role gate read access. Writers need the native manager role and edit access to the parent. Concurrent updates are serialized under a scoped cost row lock, and confirmed MCP updates compare the exact reviewed record while that lock is held. Native write and receipt checkpoint share the Nextcloud database transaction. A cost carries integer cents, its own currency and recurrence, and separate nullable validity dates.

The organization-shared party directory retains the native access rules and identifiers. MCP can create and edit parties as a manager. Native locking and the confirmed before-state comparison likewise protect party changes. The native party list caps results at 500 and signals possible truncation. Contract cost deletion and party archive and restore remain available in the native UI.
