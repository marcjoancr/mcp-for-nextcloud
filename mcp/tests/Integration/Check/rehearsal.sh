#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
set -euo pipefail
umask 077

if (($# != 4)); then
    printf 'Usage: %s COMPANIONS_DIRECTORY MCP_ARCHIVE TASKS_ARCHIVE SCENARIO\n' "$0" >&2
    printf 'Scenarios: p0 budget company project contracts inventory payments closing renewal tracking intake statement-chain statement-browser pending scoped-pending profitability margin-review transaction-import specialist-cross specialist-maintenance specialist-defect specialist-expense specialist-expense-104 specialist-reimbursement project-price crm-links asset-files asset-files-browser cash-outlook cash-browser procurement procurement-browser accepted-project billing-batch upgrade-budget upgrade-dossier dossier dossier-base dossier-browser integrity business-audit dossier-audit invoice-workflow contract-workflow\n' >&2
    exit 2
fi
companions=$(realpath -- "$1")
mcp_package=$(realpath -- "$2")
tasks_package=$(realpath -- "$3")
scenario=$4
case "$scenario" in
    p0|budget|company|project|contracts|inventory|payments|closing|renewal|tracking|intake|statement-chain|statement-browser|pending|scoped-pending|profitability|margin-review|transaction-import|specialist-cross|specialist-maintenance|specialist-defect|specialist-expense|specialist-expense-104|specialist-reimbursement|project-price|crm-links|asset-files|asset-files-browser|cash-outlook|cash-browser|procurement|procurement-browser|accepted-project|billing-batch|upgrade-budget|upgrade-dossier|dossier|dossier-base|dossier-browser|integrity|business-audit|dossier-audit|invoice-workflow|contract-workflow) ;;
    *) printf 'Unknown rehearsal: %s\n' "$scenario" >&2; exit 2 ;;
esac
script_dir=$(cd -- "$(dirname -- "$0")" && pwd)
repo_root=$(cd -- "$script_dir/../../../.." && pwd)
if [[ "$scenario" == upgrade-budget ]]; then
    budget_baseline=$(realpath -- "${CHECK_REHEARSAL_BUDGET_BASELINE:?Set CHECK_REHEARSAL_BUDGET_BASELINE to the BudgetCheck 1.6.1.1 rehearsal archive}")
fi
if [[ "$scenario" == upgrade-dossier ]]; then
    customer_baseline=$(realpath -- "${CHECK_REHEARSAL_CUSTOMER_BASELINE:?Set CHECK_REHEARSAL_CUSTOMER_BASELINE to the CustomerCheck 1.7.0.3 rehearsal archive}")
fi
specialist_archives=()
if [[ "$scenario" == specialist-expense-104 ]]; then
    specialists=$(realpath -- "${CHECK_REHEARSAL_SPECIALIST_ARCHIVES:?Set CHECK_REHEARSAL_SPECIALIST_ARCHIVES to the directory containing the official ExpenseCheck 1.0.4 archive}")
    native_archive="$specialists/expensecheck-1.0.4.tar.gz"
    printf '%s  %s\n' 1996c000ad24ab328e6d89640118279f795dae3a7fa15355a4a8d6a6dc2c29d4 "$native_archive" | sha256sum --check
    specialist_archives+=("expensecheck:$native_archive")
elif [[ "$scenario" == specialist-* ]]; then
    specialists=$(realpath -- "${CHECK_REHEARSAL_SPECIALIST_ARCHIVES:?Set CHECK_REHEARSAL_SPECIALIST_ARCHIVES to the four pinned app archives}")
    for artifact in \
        'ticketcheck:2.7.0:685466d50811176e81d42cf14b5dc8786b26bfb50bf470e083f65ada9fa6d444' \
        'defectcheck:1.0.2:49600156e5d393d4d261a2eb041eba54bf8da29026fdedac11781d18a584cd80' \
        'maintenancecheck:1.3.5:36b2f8c9ae4a23cdad846f1e7fb13237ccf14ececaa685cb9729e9c66cc6a4bc' \
        'expensecheck:1.0.3:e8c8aef7ad70fbe0e3a427ac1126b98917aff3b0be026c892f2883d6976c6bab'; do
        IFS=: read -r native version digest <<< "$artifact"
        case "$scenario:$native" in
            specialist-cross:*|specialist-maintenance:maintenancecheck|specialist-defect:ticketcheck|specialist-defect:defectcheck|specialist-expense:expensecheck|specialist-reimbursement:expensecheck) ;;
            *) continue ;;
        esac
        native_archive="$specialists/$native-$version.tar.gz"
        printf '%s  %s\n' "$digest" "$native_archive" | sha256sum --check
        if [[ "$native" == expensecheck && -f "$companions/expensecheck-$version.2.tar.gz" ]]; then
            native_archive="$companions/expensecheck-$version.2.tar.gz"
        elif [[ -f "$companions/$native-$version.1.tar.gz" ]]; then
            native_archive="$companions/$native-$version.1.tar.gz"
        fi
        specialist_archives+=("$native:$native_archive")
    done
fi
cd -- "$repo_root"
audit="$repo_root/mcp/build/check-suite"
mkdir -p -- "$audit"

tag=$(date +%s%N)
app="check-complete-nc-$tag"
db="check-complete-db-$tag"
network="check-complete-$tag"
monitor_pid=
ram() {
    awk '/MemAvailable:/{ram=$2}/SwapTotal:/{total=$2}/SwapFree:/{free=$2}END{print int(ram/1024),int((total-free)/1024),int(free/1024)}' /proc/meminfo
}
guard() {
    read -r available swap swap_free < <(ram)
    printf '%s\t%s\t%s\t%s\t%s\n' "$(date -Is)" fixture "$available" "$swap" "$swap_free" >> "$audit/memory.tsv"
    ((available >= 4096 && swap <= baseline_swap + 256 && swap_free >= 1024))
}
cleanup() {
    code=$?
    trap - EXIT
    if [[ -n "$monitor_pid" ]]; then kill "$monitor_pid" 2>/dev/null || true; fi
    if ((code != 0)); then
        docker exec "$app" sh -c 'tail -n 40 /var/www/html/data/nextcloud.log' > "$audit/$scenario-$tag-nextcloud.private" 2>/dev/null || true
    fi
    docker stop --time 8 "$app" "$db" >/dev/null 2>&1 || true
    docker network rm "$network" >/dev/null 2>&1 || true
    exit "$code"
}
read -r available baseline_swap swap_free < <(ram)
((available >= 6144 && swap_free >= 1280))
exec 9>"$audit/serial.lock"
if ! flock -n 9; then
    printf 'Another Check rehearsal holds the serial lock.\n' >&2
    exit 2
fi
trap cleanup EXIT
trap 'exit 143' TERM
trap 'exit 130' INT
parent_pid=$$
(while guard; do sleep 1; done; printf 'Host memory guard triggered\n' >&2; kill -TERM "$parent_pid") &
monitor_pid=$!
fixture_db_pass=$(openssl rand -hex 24)
fixture_admin_pass=$(openssl rand -hex 24)
fixture_participant_pass=$(openssl rand -hex 24)
docker network create --subnet="${CHECK_REHEARSAL_SUBNET:-10.247.219.0/29}" "$network" >/dev/null
docker run --detach --rm --name "$db" --network="$network" --network-alias=fixture-db --memory=768m --memory-swap=768m \
    --env POSTGRES_DB=checkrelease --env POSTGRES_USER=checkfixture --env POSTGRES_PASSWORD="$fixture_db_pass" \
    postgres@sha256:882236b897e39051d2368c5ccc6cda944904723506b2dfc97f2a8f5bc9afa382 >/dev/null
for attempt in {1..30}; do
    if docker exec "$db" pg_isready -q -h 127.0.0.1; then break; fi
    sleep 1
done
docker exec "$db" pg_isready -q -h 127.0.0.1
docker run --detach --rm --name "$app" --network="$network" --memory=1400m --memory-swap=1400m \
    --publish "127.0.0.1::80" \
    --env CHECK_FIXTURE_PASSWORD="$fixture_db_pass" --env CHECK_FIXTURE_ADMIN="$fixture_admin_pass" \
    nextcloud@sha256:c73d6b4ada5126dc56bbd6357f9c73c9caf99f4a692bd2da4187ea58b9089eec >/dev/null
browser_origin() {
    local address
    address=$(docker port "$app" 80/tcp)
    [[ "$address" =~ ^127\.0\.0\.1:[0-9]+$ ]] || return 1
    printf 'http://%s\n' "$address"
}
origin=$(browser_origin)
occ() { docker exec -u www-data "$app" php -d memory_limit=1G occ "$@"; }
for attempt in {1..45}; do
    if docker exec "$app" curl -fsS http://127.0.0.1/status.php >/dev/null 2>&1; then break; fi
    sleep 1
done
docker exec -u www-data "$app" sh -eu -c '
    cd /var/www/html
    php -d memory_limit=1G occ maintenance:install --database=pgsql --database-host=fixture-db \
      --database-name=checkrelease --database-user=checkfixture --database-pass="$CHECK_FIXTURE_PASSWORD" \
      --admin-user=audit-admin --admin-pass="$CHECK_FIXTURE_ADMIN"
'
occ config:system:set trusted_domains 1 --value 127.0.0.1
budget_version=1.6.1.13
if [[ ! -f "$companions/budgetcheck-$budget_version.tar.gz" ]]; then
    budget_version=1.6.1.12
fi
if [[ ! -f "$companions/budgetcheck-$budget_version.tar.gz" ]]; then
    budget_version=1.6.1.11
fi
if [[ ! -f "$companions/budgetcheck-$budget_version.tar.gz" ]]; then
    budget_version=1.6.1.10
fi
if [[ ! -f "$companions/budgetcheck-$budget_version.tar.gz" ]]; then
    budget_version=1.6.1.9
fi
customer_version=1.7.0.5
if [[ ! -f "$companions/customercheck-$customer_version.tar.gz" ]]; then
    customer_version=1.7.0.4
fi
contract_version=1.0.4.4
if [[ "$scenario" == dossier-base ]]; then
    customer_version=1.7.0.3
    contract_version=1.0.4.3
fi
for pair in "budgetcheck:$budget_version" "customercheck:$customer_version" projectcheck:2.0.108.3 "contractcheck:$contract_version" inventorycheck:1.6.0.6; do
    native=${pair%:*}
    version=${pair#*:}
    if [[ "$scenario" == specialist-reimbursement && "$native" != budgetcheck ]]; then
        continue
    fi
    native_archive="$companions/$native-$version.tar.gz"
    if [[ "$scenario" == upgrade-budget && "$native" == budgetcheck ]]; then
        native_archive=$budget_baseline
    elif [[ "$scenario" == upgrade-dossier && "$native" == customercheck ]]; then
        native_archive=$customer_baseline
    fi
    docker cp "$native_archive" "$app:/tmp/qualified-$native.tgz"
    docker exec "$app" sh -eu -c 'cd /var/www/html/custom_apps && tar -xzf "/tmp/qualified-$1.tgz" && chown -R www-data:www-data "$1"' sh "$native"
    occ app:enable "$native"
done
for artifact in "${specialist_archives[@]}"; do
    native=${artifact%%:*}
    native_archive=${artifact#*:}
    docker cp "$native_archive" "$app:/tmp/qualified-$native.tgz"
    docker exec "$app" sh -eu -c 'cd /var/www/html/custom_apps && tar -xzf "/tmp/qualified-$1.tgz" && chown -R www-data:www-data "$1"' sh "$native"
    occ app:enable "$native"
done
docker cp "$mcp_package" "$app:/tmp/qualified-mcp.tgz"
docker exec "$app" sh -eu -c 'cd /var/www/html/custom_apps && tar -xzf /tmp/qualified-mcp.tgz && chown -R www-data:www-data mcp'
if [[ "$scenario" != specialist-reimbursement ]]; then
    printf '%s  %s\n' 0c988d50531c9bfa246e6c31f3f95369adde1629ba70d15194915ab56e24687b "$tasks_package" | sha256sum --check
    docker cp "$tasks_package" "$app:/tmp/qualified-tasks.tgz"
    docker exec "$app" sh -eu -c 'cd /var/www/html/custom_apps && tar -xzf /tmp/qualified-tasks.tgz && chown -R www-data:www-data tasks'
    occ app:enable tasks
fi
occ app:enable mcp
occ app:disable firstrunwizard
docker exec "$app" mkdir -p /tmp/check-support
for helper in Credential Http LoginFactory McpClient ToolReply; do
    docker cp "mcp/tests/Integration/Support/$helper.php" "$app:/tmp/check-support/$helper.php"
done
docker exec "$app" chown -R www-data:www-data /tmp/check-support
docker cp mcp/tests/Integration/Check/browser-fixture.php "$app:/tmp/browser-fixture.php"
for fixture in browser-fixture composed-fixture transaction-import-fixture specialist-fixture reimbursement-fixture; do
    docker cp "mcp/tests/Integration/Check/$fixture.php" "$app:/tmp/$fixture.php"
    docker exec "$app" chown www-data:www-data "/tmp/$fixture.php"
done

docker exec -u www-data -e OC_PASS="$fixture_participant_pass" "$app" php -d memory_limit=1G occ user:add --password-from-env fixture-party

mcp_case() {
    docker exec -u www-data -e MCP_CHECK_DISPOSABLE=1 "$app" php -d memory_limit=1G /tmp/browser-fixture.php "$@"
}
run_case() {
    local module=$1 mode=$2 test_case=$3 verify=$4 seed result
    printf 'Rehearsal %s\n' "$test_case"
    seed=$(mcp_case "$mode" "$module")
    CHECK_BROWSER_ORIGIN="$origin" CHECK_BROWSER_PASSWORD="$fixture_admin_pass" CHECK_BROWSER_SCREENSHOT="$audit/$test_case-$tag.png" \
      node mcp/tests/Integration/Check/browser-roundtrip.mjs "$test_case" "$seed" > "$audit/$test_case-$tag.json"
    result=$(cat "$audit/$test_case-$tag.json")
    mcp_case "$verify" "$module" "$result"
}
case "$scenario" in
p0)
    for app_id in budgetcheck projectcheck contractcheck inventorycheck; do
        run_case "$app_id" seed "$app_id" verify
    done
    mcp_case expense-splits budgetcheck >/dev/null ;;
budget)
    for rehearsal in 'treasury:treasury:treasury' 'statements:statements:statement' \
        'economic-documents:economic-documents:economic-document' 'annual-plans:annual-plans:annual-plan'; do
        IFS=: read -r mode test_case verify <<< "$rehearsal"
        run_case budgetcheck "$mode" "budgetcheck-$test_case" "verify-ui-$verify"
    done
    mcp_case budget-pending-work budgetcheck ;;
company)
    run_case customercheck customer-terms customercheck-terms verify-ui-customer-terms
    run_case customercheck customer-proposals customercheck-proposals verify-ui-customer-proposals ;;
project)
    run_case projectcheck project-details projectcheck-commercial verify-ui-project-details
    run_case budgetcheck project-links budgetcheck-project-link verify-ui-project-links
    mcp_case project-onboarding projectcheck ;;
contracts)
    run_case contractcheck contract-draft contractcheck-draft verify-ui-contract-draft
    mcp_case contract-economic-link contractcheck ;;
inventory)
    run_case inventorycheck inventory-cycle-count inventorycheck-cycle-count verify-ui-inventory-cycle
    run_case inventorycheck inventory-asset inventorycheck-asset verify-ui-inventory-asset
    mcp_case inventory-operations inventorycheck ;;
payments)
    run_case budgetcheck economic-documents budgetcheck-economic-documents verify-ui-economic-document
    mcp_case budget-payment-void budgetcheck ;;
closing) mcp_case budget-month-close budgetcheck ;;
renewal) mcp_case contract-renewal-task contractcheck ;;
tracking) mcp_case inventory-tracking inventorycheck ;;
intake) mcp_case budget-atomic-intake budgetcheck ;;
statement-chain) mcp_case budget-statement-chain budgetcheck ;;
statement-browser) run_case budgetcheck seed-statement-chain budgetcheck-statement-chain verify-ui-statement-chain ;;
pending) mcp_case budget-pending-work budgetcheck ;;
scoped-pending) mcp_case scoped-pending customercheck ;;
profitability) mcp_case project-profitability budgetcheck ;;
margin-review) mcp_case project-margin-review budgetcheck ;;
transaction-import) mcp_case transaction-import budgetcheck ;;
specialist-cross)
    mcp_case specialist-maintenance inventorycheck
    mcp_case specialist-defect defectcheck
    mcp_case specialist-expense expensecheck ;;
specialist-maintenance) mcp_case specialist-maintenance inventorycheck ;;
specialist-defect) mcp_case specialist-defect defectcheck ;;
specialist-expense) mcp_case specialist-expense expensecheck ;;
specialist-expense-104) mcp_case specialist-expense-104 expensecheck ;;
specialist-reimbursement) mcp_case specialist-reimbursement budgetcheck ;;
project-price) mcp_case project-price-report projectcheck ;;
crm-links) mcp_case customer-project-link customercheck ;;
asset-files) mcp_case inventory-asset-files inventorycheck ;;
asset-files-browser) run_case inventorycheck seed-asset-files inventorycheck-asset-files verify-ui-asset-files ;;
cash-outlook) mcp_case budget-cash-commitments budgetcheck ;;
cash-browser) run_case budgetcheck seed-cash-browser budgetcheck-cash-outlook verify-ui-cash-browser ;;
procurement) mcp_case procurement-link budgetcheck ;;
procurement-browser) run_case budgetcheck seed-procurement-browser budgetcheck-procurement-receipts verify-procurement-browser ;;
accepted-project) mcp_case accepted-proposal-project customercheck ;;
billing-batch) mcp_case project-billing-batch projectcheck ;;
dossier) mcp_case commercial-dossier customercheck ;;
dossier-base) mcp_case commercial-dossier-base customercheck ;;
dossier-browser) run_case customercheck seed-dossier-browser customercheck-dossier verify-dossier-browser ;;
integrity) mcp_case workspace-integrity budgetcheck ;;
business-audit) mcp_case business-audit budgetcheck ;;
dossier-audit) mcp_case commercial-dossier-audit customercheck ;;
invoice-workflow) mcp_case invoice-workflow budgetcheck ;;
contract-workflow) mcp_case contract-workflow contractcheck ;;
upgrade-dossier)
    [[ "$(occ config:app:get customercheck installed_version)" == 1.7.0.3 ]]
    seed=$(mcp_case seed-dossier-upgrade customercheck)
    occ maintenance:mode --on
    docker cp "$companions/customercheck-$customer_version.tar.gz" "$app:/tmp/upgraded-customercheck.tgz"
    docker exec "$app" sh -eu -c 'cd /var/www/html/custom_apps
        mv customercheck /tmp/original-customercheck
        tar -xzf /tmp/upgraded-customercheck.tgz
        chown -R www-data:www-data customercheck'
    occ upgrade
    occ maintenance:mode --off
    [[ "$(occ config:app:get customercheck installed_version)" == "$customer_version" ]]
    docker restart --time 8 "$app" >/dev/null
    origin=$(browser_origin)
    for attempt in {1..30}; do
        if curl -fsS "$origin/status.php" >/dev/null 2>&1; then break; fi
        sleep 1
    done
    curl -fsS "$origin/status.php" >/dev/null
    mcp_case verify-dossier-upgrade customercheck "$seed" ;;
upgrade-budget)
    [[ "$(occ config:app:get budgetcheck installed_version)" == 1.6.1.1 ]]
    seed=$(mcp_case seed-history-upgrade budgetcheck)
    project_fixture=$(mcp_case seed projectcheck)
    occ maintenance:mode --on
    docker cp "$companions/budgetcheck-$budget_version.tar.gz" "$app:/tmp/upgraded-budgetcheck.tgz"
    docker exec "$app" sh -eu -c 'cd /var/www/html/custom_apps
        mv budgetcheck /tmp/original-budgetcheck
        tar -xzf /tmp/upgraded-budgetcheck.tgz
        chown -R www-data:www-data budgetcheck'
    occ upgrade
    occ maintenance:mode --off
    [[ "$(occ config:app:get budgetcheck installed_version)" == "$budget_version" ]]
    docker restart --time 8 "$app" >/dev/null
    origin=$(browser_origin)
    for attempt in {1..30}; do
        if curl -fsS "$origin/status.php" >/dev/null 2>&1; then break; fi
        sleep 1
    done
    curl -fsS "$origin/status.php" >/dev/null
    mcp_case verify-history-upgrade budgetcheck "$seed"
    mcp_case verify-upgrade-project projectcheck "$project_fixture"
    workspace=$(mcp_case seed-ui-debt budgetcheck)
    BUDGETCHECK_TEST_BASE="$origin" BUDGETCHECK_TEST_PASSWORD="$fixture_admin_pass" \
      BUDGETCHECK_TEST_PARTICIPANT_PASSWORD="$fixture_participant_pass" BUDGETCHECK_TEST_WORKSPACE="$workspace" \
      BUDGETCHECK_TEST_SCREENSHOT="$audit/budgetcheck-upgrade-debt-$tag.png" \
      node native/budgetcheck-internal-debts/tests/browser-live.mjs > "$audit/budgetcheck-upgrade-debt-$tag.json"
    result=$(cat "$audit/budgetcheck-upgrade-debt-$tag.json")
    mcp_case verify-ui-debt budgetcheck "$result" ;;
*) printf 'Unknown rehearsal: %s\n' "$scenario" >&2; exit 2 ;;
esac
