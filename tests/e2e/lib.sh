# shellcheck shell=bash disable=SC2034,SC2016
# Shared by run.sh, faults.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-newsletter-bridge-for-yootheme-pro
declare -A base=([wordpress]=http://localhost:8830 [joomla]=http://localhost:8831 [joomla54]=http://localhost:8832)
declare -A database=([wordpress]=wordpress [joomla]=joomla6 [joomla54]=joomla54)
declare -A prefix=([wordpress]=wp_ [joomla]=jl_ [joomla54]=jl_)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { compose run --rm -T wp-cli wp "$@" 2>/dev/null; }
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N --raw -e "${2//#__/${prefix[$1]}}"; }
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

zip_of() { # <site> <folder> <version>
    echo "$2/$slug-$([[ $1 == wordpress ]] && echo wordpress || echo joomla)-$3.zip"
}
install_zip() { # <site> <zip on this machine>, through the CMS's own installer
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/plugin-test.zip >/dev/null 2>&1
        wp plugin install /var/www/html/plugin-test.zip --force --activate >/dev/null
        compose exec -T wordpress rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n >/dev/null
    fi
}
enable() { # <site>: Joomla installs a plugin switched off
    [[ "$1" == wordpress ]] || sql "$1" "UPDATE #__extensions SET enabled = 1 WHERE element = 'newsletterbridge' AND folder = 'system'"
}
http_tests() { # <site>: the HTTP suite, which also makes forms and pages. Its page addresses end up in $pages
    local out
    out="$(if [[ "$1" == wordpress ]]; then python3 -I "$here/e2e_wp.py"; else python3 -I "$here/e2e_joomla.py" "$1"; fi 2>&1)" || failed=1
    grep -v -E '^(ok|page) ' <<<"$out" || true
    passed=$((passed + $(grep -c '^ok ' <<<"$out" || true)))
    mapfile -t pages < <(sed -n 's/^page //p' <<<"$out")
    [[ ${#pages[@]} -gt 0 ]] || { echo "FAIL $1: the HTTP suite did not finish"; exit 1; }
}
forget() { # <site>: rate limits and recent emails, so that suites can follow each other
    if [[ "$1" == wordpress ]]; then
        sql wordpress "DELETE FROM #__options WHERE option_name LIKE '%\\_bfforms\\_rl%' OR option_name LIKE '%\\_transient%newsletterbridge\\_%'"
    else
        compose exec -T "$1" rm -rf {,administrator/}cache/newsletterbridge
        sql "$1" "DELETE FROM #__bfforms_limits"
    fi
}
subscribed() { [[ "$(sql "$1" "SELECT COUNT(*) FROM #__acym_user u JOIN #__acym_user_has_list l ON l.user_id = u.id AND l.status = 1 WHERE u.email = '$2'")" == 1 ]]; } # <site> <address>
unknown() { [[ "$(sql "$1" "SELECT COUNT(*) FROM #__acym_user WHERE email = '$2'")" == 0 ]]; }
send() { python3 -I "$here/submit.py" "$@"; } # <page> <address> [plain]
log_since() { compose logs --since "$2" "$1" 2>&1; } # <site> <time>: the web server's and PHP's log
now() { date -u +%FT%TZ; }
