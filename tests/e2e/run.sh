#!/usr/bin/env bash
# The whole suite on the lab's sites, from freshly built zips: over HTTP (e2e_wp.py, e2e_joomla.py), as a visitor in a
# browser (page.e2e.js), then the faults (faults.sh). One run at a time. What needs no browser runs in Chrome's run only:
# Firefox and WebKit visit the pages it left. PHP must report nothing about the plugin meanwhile; on the two sites with
# the newest PHP that includes deprecations and notices.
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh [all|"<site> <site>..."]   (several sites: at the same time)
#   Sites: wordpress joomla joomla54 wordpress-php86 joomla-php85 (all: these five)
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.2.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="$all_sites"
version="${VERSION:-0.0.0-dev}"
browser="${BROWSER:-chrome}"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "run: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all "$version" >/dev/null
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    VERSION="$version" side_by_side "$here/run.sh" $sites
    exit
fi
site="$sites"
[[ -n "${base[$site]:-}" ]] || { echo "run: unknown site '$site' (${all_sites// /, })" >&2; exit 2; }
session="newsletterbridge-$$"
work="$(mktemp -d)"
mkdir "$work/.playwright" # own playwright-cli workspace: other projects' browsers are not touched
# shellcheck disable=SC2329 # called by the trap
cleanup() { (cd "$work" && "$cli" -s="$session" close >/dev/null 2>&1) || true; rm -rf "${work:?}"; }
trap cleanup EXIT

(cd "$work" && "$cli" -s="$session" open about:blank >/dev/null)
install_zip "$site" "$(zip_of "$site" "$root/dist" "$version")"
enable "$site"
sleep 3 # OPcache looks at files again every 2 s
echo "runs $(runs "$site")"
since="$(log_mark "$site")"
pages=()
[[ "$browser" == chrome ]] || mapfile -t pages < <(left_pages "$site")
[[ ${#pages[@]} -gt 0 ]] || http_tests "$site"
visit() { # <page> <label> <run>: three visitors in the browser; $json is what they saw. Status 75: void, see page.e2e.js
    local code
    code="$(cat "$here/page.e2e.js")"
    code="${code//SITE/$2}"
    code="${code//WANTED/$browser}"
    code="${code//RUN/$3}"
    code="${code/\'URL\'/\'"$1"\'}"
    (cd "$work" && "$cli" -s="$session" run-code "$code") >"$work/out.txt" 2>&1 || true
    if ! json="$(grep -m1 -E '^"\{' "$work/out.txt" | jq -r fromjson)" || [[ -z "$json" ]]; then
        echo "FAIL $2: no result"
        head -c 1500 "$work/out.txt"
        return 1
    fi
    [[ "$(jq '.dropped | length' <<<"$json")" == 0 ]] || return 75
}
n=0
for page in "${pages[@]}"; do
    n=$((n + 1))
    # Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a network address
    # appears or disappears on this machine, and one does whenever any Docker container starts or stops. A visit that lost
    # a request of the lab this way proves nothing, pass or fail: it is void and is repeated, with new addresses, three
    # times at most. No other failure is repeated.
    for try in 1 2 3; do
        run="$(date +%s)$n$try"
        forget "$site"
        status=0
        visit "$page" "$site $n" "$run" || status=$?
        [[ $status == 75 ]] || break
        echo "note $site $n: void, Chrome dropped $(jq -r '"\(.dropped | length) requests when the network changed, the first \(.dropped[0])"' <<<"$json" | cut -c1-200)$([[ $try == 3 ]] || echo "; run again")"
    done
    if [[ $status == 75 ]]; then
        echo "FAIL $site $n: void three times: too many containers start and stop on this machine"
        failed=1
        continue
    fi
    [[ $status == 0 ]] || { failed=1; continue; }
    jq -r '.results[] | select(.pass | not) | "FAIL \(.name) \(.detail)"' <<<"$json"
    echo "$browser $site $n: $(jq '[.results[] | select(.pass)] | length' <<<"$json") of $(jq '.results | length' <<<"$json")"
    [[ "$(jq '.results | all(.pass)' <<<"$json")" == true ]] || failed=1
    passed=$((passed + $(jq '[.results[] | select(.pass)] | length' <<<"$json")))
    check "$site $n: who left the box empty is not subscribed" unknown "$site" "plain$run@nl-e2e.test"
    check "$site $n: who ticked it is" subscribed "$site" "ticked$run@nl-e2e.test"
    check "$site $n: without JavaScript too" subscribed "$site" "noscript$run@nl-e2e.test"
done
forget "$site"
silent "$site" "over HTTP and in the browser" "$since"
if [[ "$browser" == chrome ]]; then "$here/faults.sh" "$site" "${pages[0]}" || failed=1; fi
finish "$site"
