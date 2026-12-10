#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
set -euo pipefail
umask 077

if (($# != 2)); then
    printf 'Usage: %s UPSTREAM_ARCHIVE_DIRECTORY OUTPUT_DIRECTORY\n' "$0" >&2
    exit 2
fi

patches=$(cd -- "$(dirname -- "$0")" && pwd)
upstream=$(cd -- "$1" && pwd)
mkdir -p -- "$2"
output=$(cd -- "$2" && pwd)
stage=$(mktemp -d "$output/.check-companions.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT

build() {
    local app=$1 upstream_version=$2 candidate_version=$3 digest=$4
    shift 4
    local source="$upstream/$app-$upstream_version.tar.gz"
    local package="$app-$candidate_version.tar.gz"
    printf '%s  %s\n' "$digest" "$source" | sha256sum --check
    tar -xzf "$source" --no-same-owner -C "$stage"
    local directory
    for directory in "$@"; do
        patch --batch --forward --fuzz=0 --no-backup-if-mismatch -p1 -d "$stage/$app" < "$patches/$directory/$app-$upstream_version.patch"
    done
    # Patching invalidates the publisher's integrity signature.
    rm -f -- "$stage/$app/appinfo/signature.json"
    local patch_artifact
    patch_artifact=$(find "$stage/$app" -type f \( -name '*.orig' -o -name '*.rej' \) -print -quit)
    if [[ -n "$patch_artifact" ]]; then
        printf 'Unexpected patch artifact in %s: %s\n' "$app" "${patch_artifact#"$stage/$app/"}" >&2
        exit 1
    fi
    tar --sort=name --mtime=@0 --owner=0 --group=0 --numeric-owner -C "$stage" -cf - "$app" \
        | gzip -n > "$stage/$package"
    if ! ln -- "$stage/$package" "$output/$package" 2>/dev/null \
        && ! cmp -s -- "$stage/$package" "$output/$package"; then
        printf 'Output already exists with different contents or cannot be written: %s\n' "$output/$package" >&2
        exit 1
    fi
    sha256sum -- "$output/$package"
}

build budgetcheck 1.6.1 1.6.1.13 b54b34bc18252a154899924bf9428c3ad4ac1d103572995ec042f9892b475a2d \
    budgetcheck-receipt-references budgetcheck-recurring-cadence budgetcheck-internal-debts \
    budgetcheck-ledger-filters budgetcheck-occurrence-history budgetcheck-amount-revisions budgetcheck-expense-splits \
    budgetcheck-treasury budgetcheck-statement-reconciliation budgetcheck-economic-documents budgetcheck-annual-plans \
    budgetcheck-project-workspace-links budgetcheck-month-close contractcheck-budget-document-link budgetcheck-document-payment-ui budgetcheck-document-intake \
    budgetcheck-statement-chain budgetcheck-statement-chain-ui budgetcheck-cash-commitments budgetcheck-cash-commitments-ui budgetcheck-localization-repair budgetcheck-procurement-receipt-link budgetcheck-procurement-receipt-ui budgetcheck-project-margin budgetcheck-transaction-import budgetcheck-expense-reimbursements
build customercheck 1.7.0 1.7.0.5 fcd7b83ab52b48586dd33a03cdf15d396382095c31af4fc584bf1c9ed03ddd87 \
    customercheck-commercial-terms customercheck-commercial-proposals customercheck-proposal-evidence customercheck-accepted-project-link customercheck-commercial-dossier customercheck-commercial-dossier-ui
build projectcheck 2.0.108 2.0.108.3 cd988e951cba6f78e51d6f59f176612a71ba57318f7d7c0453893bbba09dfe63 \
    projectcheck-project-details budgetcheck-project-workspace-links projectcheck-billing-transition projectcheck-missing-prices customercheck-accepted-project-link
build contractcheck 1.0.4 1.0.4.4 24a541451a069f06651ff557198b305f26a704eb92c3f502892dcac128460de9 \
    contractcheck-draft-lifecycle contractcheck-scoped-costs-parties contractcheck-budget-document-link customercheck-commercial-dossier
build inventorycheck 1.6.0 1.6.0.6 75a6f78963a0b73dd958aaba63e950db5085d07fdc27f07b78d70044786545b1 \
    inventorycheck-cycle-count inventorycheck-assets inventorycheck-tracked-movements inventorycheck-tracked-stock-pages inventorycheck-asset-loans inventorycheck-asset-loan-ui inventorycheck-asset-files inventorycheck-asset-files-ui budgetcheck-procurement-receipt-link


if [[ -f "$upstream/expensecheck-1.0.3.tar.gz" ]]; then
    build expensecheck 1.0.3 1.0.3.2 e8c8aef7ad70fbe0e3a427ac1126b98917aff3b0be026c892f2883d6976c6bab \
        expensecheck-project-allocation-totals expensecheck-reimbursable-lines
fi
if [[ -f "$upstream/ticketcheck-2.7.0.tar.gz" ]]; then
    build ticketcheck 2.7.0 2.7.0.1 685466d50811176e81d42cf14b5dc8786b26bfb50bf470e083f65ada9fa6d444 \
        ticketcheck-defect-intake
fi
