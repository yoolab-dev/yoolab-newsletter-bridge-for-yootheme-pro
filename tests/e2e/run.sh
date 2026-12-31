#!/usr/bin/env bash
# The whole suite on the lab's sites, from freshly built zips: over HTTP (e2e_wp.py, e2e_joomla.py), as a visitor in a
# browser (page.e2e.js), then the faults (faults.sh). One run at a time. What needs no browser runs in Chrome's run only:
# Firefox and WebKit visit the pages it left.
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/run.sh [wordpress|joomla|joomla54|all]   (all: at the same time)
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.2.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54"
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
pages=()
[[ "$browser" == chrome ]] || mapfile -t pages < <(left_pages "$site")
[[ ${#pages[@]} -gt 0 ]] || http_tests "$site"
n=0
for page in "${pages[@]}"; do
    n=$((n + 1))
    run="$(date +%s)$n"
    forget "$site"
    code="$(cat "$here/page.e2e.js")"
    code="${code//SITE/$site $n}"
    code="${code//WANTED/$browser}"
    code="${code//RUN/$run}"
    code="${code/\'URL\'/\'"$page"\'}"
    (cd "$work" && "$cli" -s="$session" run-code "$code") >"$work/out.txt" 2>&1 || true
    if ! json="$(grep -m1 -E '^"\[' "$work/out.txt" | jq -r fromjson)" || [[ -z "$json" ]]; then
        echo "FAIL $site $n: no result"
        head -c 1500 "$work/out.txt"
        failed=1
        continue
    fi
    jq -r '.[] | select(.pass | not) | "FAIL \(.name) \(.detail)"' <<<"$json"
    echo "$browser $site $n: $(jq '[.[] | select(.pass)] | length' <<<"$json") of $(jq length <<<"$json")"
    [[ "$(jq 'all(.pass)' <<<"$json")" == true ]] || failed=1
    passed=$((passed + $(jq '[.[] | select(.pass)] | length' <<<"$json")))
    check "$site $n: who left the box empty is not subscribed" unknown "$site" "plain$run@nl-e2e.test"
    check "$site $n: who ticked it is" subscribed "$site" "ticked$run@nl-e2e.test"
    check "$site $n: without JavaScript too" subscribed "$site" "noscript$run@nl-e2e.test"
done
forget "$site"
if [[ "$browser" == chrome ]]; then "$here/faults.sh" "$site" "${pages[0]}" || failed=1; fi
finish "$site"
