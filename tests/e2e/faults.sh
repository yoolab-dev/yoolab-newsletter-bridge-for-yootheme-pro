#!/usr/bin/env bash
# What a visitor sees when something behind the form breaks: the usual message. The entry is kept by the form plugin,
# nobody is subscribed, and the owner finds one log line without an address. Each fault is undone again, also when
# the script stops halfway. PHP must report nothing about the plugin while all is well, and no deprecation at any time.
#
# Usage: tests/e2e/faults.sh <site> <page address>   (run.sh installs the plugin and makes the page)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
site="$1"
url="$2"
plugin="$([[ $site == wordpress* ]] && echo "wp-content/plugins/$slug" || echo plugins/system/newsletterbridge)"
switch=wp-content/mu-plugins/newsletterbridge-fault.php
run="$(date +%s)"
KEPT_FORM="$(mktemp -u)" # one wait of submit.py serves every form sent here
export KEPT_FORM
off() { compose exec -T "$site" mv "$plugin/$1" "$plugin/$1.off"; }
repair() {
    # shellcheck disable=SC2016 # sh expands it
    compose exec -T "$site" sh -c 'find "$1" -name "*.off" | while read -r f; do mv "$f" "${f%.off}"; done' sh "$plugin"
    sql "$site" "RENAME TABLE IF EXISTS #__acym_user_off TO #__acym_user, #__acym_list_off TO #__acym_list"
    if [[ "$site" == wordpress* ]]; then compose exec -T "$site" rm -f "$switch"; else sql "$site" "RENAME TABLE IF EXISTS #__newsletterbridge_forms_off TO #__newsletterbridge_forms"; fi
}
trap 'repair || true; look_at_files "$site" usual; rm -f "$KEPT_FORM"' EXIT
# shellcheck disable=SC2329 # called through check
sent() { has "$1" '200 {"status":"sent"' && has "$1" '"errors":[]}'; } # whole JSON, nothing printed around it
notice() { # what an administrator reads on the dashboard
    if [[ "$site" == wordpress* ]]; then
        wp --user=admin eval 'require_once ABSPATH . "wp-admin/includes/admin.php"; set_current_screen("dashboard"); do_action("admin_notices");'
    else
        local admin="${base[$site]}/administrator/index.php" jar page
        jar="$(mktemp)"
        page="$(curl -s -c "$jar" "$admin")"
        curl -s -L -b "$jar" -c "$jar" -d username=admin -d passwd=yootheme-local-123 -d option=com_login -d task=login \
            -d "$(grep -oE 'name="[0-9a-f]{32}"' <<<"$page" | head -1 | cut -d'"' -f2)=1" "$admin"
        rm -f "$jar"
    fi
}
fault() { # <name> <text in the log>: sends the form while something is broken
    local since address="fault$RANDOM$run@nl-e2e.test"
    since="$(log_mark "$site")"
    check "$site $1: the visitor gets the usual answer" sent "$(send "$url" "$address")"
    logged="$(log_since "$site" "$since")"
    check "$site $1: the log names it" has "$logged" "$2"
    check "$site $1: the log has no address" lacks "$logged" "$address"
    check "$site $1: no PHP fatal error" lacks "$logged" 'PHP Fatal'
    broken="$address"
}

look_at_files "$site" always
start="$(log_mark "$site")"
check "$site healthy: the form is sent" sent "$(send "$url" "healthy$run@nl-e2e.test")"
check "$site healthy: and subscribes" subscribed "$site" "healthy$run@nl-e2e.test"
silent "$site" healthy "$start"

sql "$site" "RENAME TABLE #__acym_user TO #__acym_user_off"
fault "AcyMailing without its subscribers" '"outcome":"failed"'
sql "$site" "RENAME TABLE #__acym_user_off TO #__acym_user"
check "$site AcyMailing without its subscribers: nobody is subscribed" unknown "$site" "$broken"
sql "$site" "RENAME TABLE #__acym_list TO #__acym_list_off"
fault "AcyMailing without its lists" '"event":"subscribe"'
repair

if [[ "$site" == wordpress* ]]; then # our settings cannot be read; the message holds an address, as a database's may
    compose exec -T "$site" sh -c "mkdir -p wp-content/mu-plugins && cat >$switch" <<<'<?php add_filter("option_newsletterbridge_forms", fn() => throw new Error("quoting somebody@nl-e2e.test"));'
else
    sql "$site" "RENAME TABLE #__newsletterbridge_forms TO #__newsletterbridge_forms_off"
fi
fault "settings out of reach" '"where":"submitted"'
check "$site settings out of reach: the log leaves the message out" lacks "$logged" somebody@
repair
check "$site settings out of reach: nobody is subscribed" unknown "$site" "$broken"

off modules/newsletterbridge/src/Subscriptions.php # an update that stopped halfway
fault "one file missing" '"where":"submitted"'
repair

forget "$site"
off vendor/autoload.php
fault "incomplete files" 'Missing file'
check "$site incomplete files: nobody is subscribed" unknown "$site" "$broken"
check "$site incomplete files: the page is served" has "$(curl -s -w '\nstatus=%{http_code}' "$url")" status=200
check "$site incomplete files: the owner is told" has "$(notice)" 'could not start'
repair
check "$site repaired: subscribes again" sent "$(send "$url" "again$run@nl-e2e.test")"
check "$site repaired: and nothing is announced" lacks "$(notice)" 'Newsletter Bridge:'
check "$site repaired: AcyMailing knows the address" subscribed "$site" "again$run@nl-e2e.test"
silent "$site" "through all faults, deprecations" "$start" Deprecated # a missing file explains a warning, never a deprecation
finish "$site faults"
