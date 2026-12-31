#!/usr/bin/env bash
# Load test, compared with the same site with this plugin switched off. Run run.sh first: it installs the plugin and
# makes the pages. Two parts:
#   1. A busy site: one new sign-up after every 24 page views. All limits of the load test script count but the one on
#      time: it takes the slowest 5% of all answers, and most of those are the sign-ups (4%), which part 2 judges. The same
#      limit is applied to the page views alone instead, over fifteen rounds with the plugin off and on (with five, one slow moment of the machine decided it).
#   2. Only new sign-ups. Each one adds a subscriber and sends a confirmation email before the visitor gets the answer,
#      so it takes longer than the form alone, by design; most of that is AcyMailing preparing the email. The time and
#      memory lines of the script are shown but not counted, all its other limits are. Counted instead:
#      - against the published release FROM (0.3.0) in ten alternating rounds, a sign-up may take at most 10 ms longer
#        (median). The same build differs by more than that from round to round, so fewer rounds decide nothing;
#      - a long run looks for a leak: after 600 more sign-ups the largest process may not have grown by more than 1 MB
#        (it fills up once, a leak goes on). The script counts new processes of the web server as growth.
#
# Usage: STRESS=<path of the load test script> VERSION=<x.y.z> tests/e2e/stress.sh <wordpress|joomla|joomla54> [more options for it]
# The script gets --container, --off, --on and --targets; it runs vegeta and compares errors, times and memory.
# Where the plugin is not installed, or is the made-up version the upgrade test leaves, it says so and stops (status 2).
set -euo pipefail
self="$(readlink -f "${BASH_SOURCE[0]}")"
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "$self")/lib.sh"

largest() { # <site>: memory of the web server's largest process, swapped parts included, in KB
    # shellcheck disable=SC2016 # expanded in the container
    compose exec -T "$1" sh -c 'for p in /proc/[0-9]*; do grep -qs apache2 "$p/comm" && awk "/^(RssAnon|VmSwap):/ { s += \$2 } END { print s }" "$p/status"; done; true' | sort -n | tail -1
}

if [[ "${1:-}" == switch ]]; then # <site> <0|1>: also forgets the subscribers and the rate limits of the last attack
    site="$2"
    ids="SELECT id FROM #__acym_user WHERE email LIKE '%@nl-stress.test'"
    sql "$site" "DELETE FROM #__acym_user_has_list WHERE user_id IN ($ids); DELETE FROM #__acym_history WHERE user_id IN ($ids);
        DELETE FROM #__acym_user WHERE email LIKE '%@nl-stress.test'"
    forget "$site"
    if [[ "$site" == wordpress* ]]; then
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
[[ -n "${base[$site]:-}" ]] || { echo "stress: unknown site '$site' (${all_sites// /, })" >&2; exit 2; }
running() { # the version the site runs, nothing when the plugin is not installed
    if [[ "$site" == wordpress* ]]; then
        wp plugin get "$slug" --field=version || true
    else
        sql "$site" "SELECT JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')) FROM #__extensions WHERE element = 'newsletterbridge' AND folder = 'system'"
    fi
}
# A new lab has no plugin yet, and the upgrade test ends on a made-up version: say so, instead of stopping without a
# word or measuring something else.
runs="$(running)"
[[ -n "$runs" ]] || { echo "stress: the plugin is not installed on $site, run tests/e2e/run.sh $site first" >&2; exit 2; }
[[ "$runs" != 9.9.9 ]] || { echo "stress: $site runs $runs, the made-up version the upgrade test leaves, run tests/e2e/run.sh $site first" >&2; exit 2; }
[[ -x "${STRESS:-}" ]] || { echo "stress: set STRESS to the load test script" >&2; exit 2; }
if [[ "$site" == wordpress* ]]; then # the newest page with the Contact Form 7 form, which keeps no entries of its own
    name="$(sql "$site" "SELECT post_name FROM #__posts WHERE post_type = 'page' AND post_status = 'publish' AND post_title LIKE 'NL page cf7 %' ORDER BY ID DESC LIMIT 1")"
    [[ -n "$name" ]] || { echo "stress: $site has no page with a form yet, run tests/e2e/run.sh $site first" >&2; exit 2; }
    page="${base[$site]}/$name/"
else
    page="${base[$site]}/index.php"
fi
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"; "$self" switch "$site" 1' EXIT
"$self" switch "$site" 1
attack() { # <page views per sign-up> <sign-ups> <options for the script...>
    mkdir "$work/$1"
    send "$page" --targets "$2" "$1" "$work/$1" >"$work/$1.targets"
    "$STRESS" --container "$lab-$site-1" --off "'$self' switch $site 0" --on "'$self' switch $site 1" \
        --targets "$work/$1.targets" "${@:3}" 2>&1 | tee "$work/$1.log" || true
    grep -q '^PASS failed requests in the burst' "$work/$1.log" || failed=1 # the script's last check: it got to the end
    subscribed="$(sql "$site" "SELECT COUNT(*) FROM #__acym_user WHERE email LIKE '%@nl-stress.test'")"
    echo "subscribed by the last attack: $subscribed"
    check "visitors were subscribed" [ "$subscribed" -gt 0 ]
}
echo "== 1 sign-up per 24 page views"
attack 24 40 "$@"
if grep '^FAIL' "$work/24.log" | grep -v 'median p95' >/dev/null; then failed=1; fi
median() { sort -n | awk '{ v[NR] = $1 } END { print int((v[int((NR + 1) / 2)] + v[int(NR / 2) + 1]) / 2) }'; }
pages() { # <0|1>: p95 of the page views alone, in ms, with the plugin off or on
    "$self" switch "$site" "$1"
    vegeta attack -targets "$work/24.targets" -rate 10 -duration 5s >/dev/null # warm up
    "$self" switch "$site" "$1"
    vegeta attack -targets "$work/24.targets" -rate 20 -duration 20s -timeout 15s | vegeta encode -to json |
        jq -s 'if all(.code == 200) then map(select(.method == "GET").latency) | sort | .[length * 0.95 | floor] / 1e6 | round else error("not every request was answered") end'
}
off=() on=()
for round in $(seq 15); do
    if ((round % 2)); then off+=("$(pages 0)"); on+=("$(pages 1)"); else on+=("$(pages 1)"); off+=("$(pages 0)"); fi
done
without="$(printf '%s\n' "${off[@]}" | median)"
with="$(printf '%s\n' "${on[@]}" | median)"
echo "page views alone, p95: ${off[*]} ms with the plugin off, ${on[*]} ms with it on"
check "fifteen rounds each" [ "${#off[@]}${#on[@]}" == 1515 ]
echo "page views take $without ms with the plugin off, $with ms with it on (median p95)"
check "page views are at most 20% or 20 ms slower" [ $((with <= without * 12 / 10 || with <= without + 20)) == 1 ]
echo "== only sign-ups"
attack 0 1000 --rate 10 "$@"
if grep -E '^FAIL' "$work/0.log" | grep -vE 'median p95|extra memory growth' >/dev/null; then failed=1; fi
read -r on off < <(sed -nE 's/.*median p95 with the plugin on: ([0-9]+) ms \(off: ([0-9]+) ms\)/\1 \2/p' "$work/0.log")
echo "a sign-up costs $((on - off)) ms more than the form alone (p95)"

echo "== against the published release"
current="$(zip_of "$site" "$root/dist" "${VERSION:-0.0.0-dev}")"
gh release download "v${FROM:-0.3.0}" --repo "yoolab-dev/$slug" --dir "$work/from" >/dev/null
(cd "$work/from" && sha256sum --quiet -c SHA256SUMS)
published="$(zip_of "$site" "$work/from" "${FROM:-0.3.0}")"
signup() { # <zip>: median time of a sign-up with this version, in ms
    install_zip "$site" "$1"
    enable "$site"
    "$self" switch "$site" 1
    vegeta attack -targets "$work/0.targets" -rate 5 -duration 5s >/dev/null # warm up
    "$self" switch "$site" 1
    vegeta attack -targets "$work/0.targets" -rate 10 -duration 20s -timeout 15s | vegeta report -type json |
        jq -r 'if .status_codes == {"200": 200} then .latencies["50th"] / 1e6 | round else error("not every sign-up was answered") end'
}
old=() new=()
for round in 1 2 3 4 5 6 7 8 9 10; do # alternating order: the machine may get slower or faster meanwhile
    if ((round % 2)); then old+=("$(signup "$published")"); new+=("$(signup "$current")"); else new+=("$(signup "$current")"); old+=("$(signup "$published")"); fi
done
before="$(printf '%s\n' "${old[@]}" | median)"
after="$(printf '%s\n' "${new[@]}" | median)"
echo "published: ${old[*]} ms, this version: ${new[*]} ms"
check "ten rounds each" [ "${#old[@]}${#new[@]}" == 1010 ]
echo "a sign-up takes $before ms with the published release, $after ms with this one (median)"
check "a sign-up takes at most 10 ms longer than with the published release" [ $((after - before)) -le 10 ]
install_zip "$site" "$current"
enable "$site"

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
finish "$site load"
