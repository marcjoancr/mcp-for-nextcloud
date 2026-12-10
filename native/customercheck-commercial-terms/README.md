<!-- SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors -->
<!-- SPDX-License-Identifier: AGPL-3.0-or-later -->

# CustomerCheck commercial terms

This companion applies to CustomerCheck 1.7.0. The archive used for qualification has SHA-256 `fcd7b83ab52b48586dd33a03cdf15d396382095c31af4fc584bf1c9ed03ddd87`. Apply the patch with zero fuzz. The candidate version is 1.7.0.1 and migration 1023 creates the commercial series and its revision history.

A company in a native workspace owns one commercial terms series. Its current revision records EUR price intent, cadence, date certainty and a workspace-authorized billing responsible user. Revision numbers increase under the company lock. History uses a descending cursor. Archived companies retain read access to authorized history and must be restored before further edits. Invoice and license records use their native workflows.

In the rehearsal on Nextcloud 35.0.2 with Postgres, two synthetic companies retained EUR 300 and EUR 350 monthly commitments and their date certainty. The browser added a revision for EUR 351.23, and MCP read the same ID. Archive and restore preserved the original company ID and commercial history. A native agreement remained independently editable and retained its document identity on replay. Keep the prior app package and aligned database snapshot for recovery. Requalify before applying the patch to a different upstream version.
