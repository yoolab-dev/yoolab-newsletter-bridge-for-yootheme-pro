#!/usr/bin/env bash
# Load test, compared with the same site with this plugin switched off. Run run.sh first: it installs the plugin and
# makes the pages. Two parts:
#   1. A busy site: one new sign-up after every 24 page views. All limits of the load test script count.
#   2. Only new sign-ups. Each one adds a subscriber and sends a confirmation email before the visitor gets the answer,
#      so it takes longer than the form alone, by design. Here that may cost LIMIT ms (150); the script's own lines
#      about p95 and memory are shown but not counted, all its other limits are. Longer requests overlap, so the web
#      server keeps more processes, and the script counts those as growth. Instead a long run looks for a leak: after
#      600 more sign-ups the largest process may not have grown by more than 1 MB (it fills up once, a leak goes on).
#
# Usage: STRESS=<path of the load test script> tests/e2e/stress.sh <wordpress|joomla|joomla54> [more options for it]
# The script gets --container, --off, --on and --targets; it runs vegeta and compares errors, times and memory.
set -euo pipefail
self="$(readlink -f "${BASH_SOURCE[0]}")"
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "$self")/lib.sh"

largest() { # <site>: memory of the web server's largest process, swapped parts included, in KB
    # shellcheck disable=SC2016 # expanded in the container
    compose exec -T "$1" sh -c 'for p in /proc/[0-9]*; do grep -qs apache2 "$p/comm" && awk "/^(RssAnon|VmSwap):/ { s += \$2 } END { print s }" "$p/status"; done' | sort -n | tail -1
}

if [[ "${1:-}" == switch ]]; then # <site> <0|1>: also forgets the subscribers and the rate limits of the last attack
    site="$2"
    ids="SELECT id FROM #__acym_user WHERE email LIKE '%@nl-stress.test'"
    sql "$site" "DELETE FROM #__acym_user_has_list WHERE user_id IN ($ids); DELETE FROM #__acym_history WHERE user_id IN ($ids);
        DELETE FROM #__acym_user WHERE email LIKE '%@nl-stress.test'"
    forget "$site"
    if [[ "$site" == wordpress ]]; then
        wp plugin "$([[ $3 == 1 ]] && echo activate || echo deactivate)" "$slug" >/dev/null
    else
        sql "$site" "UPDATE #__extensions SET enabled = $3 WHERE element = 'newsletterbridge' AND folder = 'system'"
        compose exec -T "$site" rm -rf {,administrator/}cache/{com_plugins,_system}
    fi
    sleep 3
    exit
fi

site="${1:?wordpress, joomla or joomla54}"
shift
[[ -x "${STRESS:-}" ]] || { echo "stress: set STRESS to the load test script" >&2; exit 2; }
if [[ "$site" == wordpress ]]; then # the newest page with the Contact Form 7 form, which keeps no entries of its own
    page="${base[$site]}/$(sql wordpress "SELECT post_name FROM #__posts WHERE post_type = 'page' AND post_status = 'publish' AND post_title LIKE 'NL page cf7 %' ORDER BY ID DESC LIMIT 1")/"
else
    page="${base[$site]}/index.php"
fi
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"; "$self" switch "$site" 1' EXIT
"$self" switch "$site" 1
attack() { # <page views per sign-up> <sign-ups> <options for the script...>
    mkdir "$work/$1"
    send "$page" --targets "$2" "$1" "$work/$1" >"$work/$1.targets"
    "$STRESS" --container "newsletterbridge-lab-$site-1" --off "'$self' switch $site 0" --on "'$self' switch $site 1" \
        --targets "$work/$1.targets" "${@:3}" 2>&1 | tee "$work/$1.log" || true
    grep -q '^PASS failed requests in the burst' "$work/$1.log" || failed=1 # the script's last check: it got to the end
    subscribed="$(sql "$site" "SELECT COUNT(*) FROM #__acym_user WHERE email LIKE '%@nl-stress.test'")"
    echo "subscribed by the last attack: $subscribed"
    check "visitors were subscribed" [ "$subscribed" -gt 0 ]
}
echo "== 1 sign-up per 24 page views"
attack 24 40 "$@"
if grep -q '^FAIL' "$work/24.log"; then failed=1; fi
echo "== only sign-ups"
attack 0 1000 --rate 10 "$@"
if grep -E '^FAIL' "$work/0.log" | grep -vE 'median p95|extra memory growth' >/dev/null; then failed=1; fi
read -r on off < <(sed -nE 's/.*median p95 with the plugin on: ([0-9]+) ms \(off: ([0-9]+) ms\)/\1 \2/p' "$work/0.log")
echo "a sign-up costs $((on - off)) ms more than the form alone (p95)"
check "a sign-up costs at most ${LIMIT:-150} ms more" [ $((on - off)) -le "${LIMIT:-150}" ]
echo "== long run"
sizes=()
for _ in 1 2 3 4; do
    "$self" switch "$site" 1
    code="$(vegeta attack -targets "$work/0.targets" -rate 10 -duration 20s -timeout 15s | vegeta report -type json | jq -c .status_codes)"
    check "long run: every sign-up is answered with 200, got $code" [ "$code" == '{"200":200}' ]
    subscribed="$(sql "$site" "SELECT COUNT(*) FROM #__acym_user WHERE email LIKE '%@nl-stress.test'")"
    check "long run: each one is subscribed, got $subscribed of 200" [ "$subscribed" == 200 ]
    sizes+=("$(largest "$site")")
done
echo "largest process after each 200 sign-ups: ${sizes[*]} KB"
check "long run: no memory leak" [ $((sizes[3] - sizes[0])) -le 1024 ]
finish
