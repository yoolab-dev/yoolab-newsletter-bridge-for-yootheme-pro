# shellcheck shell=bash disable=SC2034,SC2016
# Shared by run.sh, faults.sh and upgrade.sh. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-newsletter-bridge-for-yootheme-pro
lab=newsletterbridge-lab
# A name that starts with "wordpress" is a WordPress site, any other a Joomla site. The last two run the newest PHP.
all_sites="wordpress joomla joomla54 wordpress-php86 joomla-php85"
declare -A base=([wordpress]=http://localhost:8830 [joomla]=http://localhost:8831 [joomla54]=http://localhost:8832
    [wordpress-php86]=http://localhost:8833 [joomla-php85]=http://localhost:8834)
declare -A database=([wordpress]=wordpress [wordpress-php86]=wordpress86 [joomla]=joomla6 [joomla54]=joomla54 [joomla-php85]=joomla85)
declare -A prefix=([wordpress]=wp_ [wordpress-php86]=wp_ [joomla]=jl_ [joomla54]=jl_ [joomla-php85]=jl_)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { wp_on "${site:-wordpress}" "$@"; } # on the site the script works on
wp_on() { docker exec -i "$lab-wp-cli${1#wordpress}-1" wp "${@:2}" 2>/dev/null; } # <site> <arguments>; wp-cli stays on: a new container per command takes a second
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N --raw -e "${2//#__/${prefix[$1]}}"; }
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "$1: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

zip_of() { # <site> <folder> <version>
    echo "$2/$slug-$([[ $1 == wordpress* ]] && echo wordpress || echo joomla)-$3.zip"
}
install_zip() { # <site> <zip on this machine>, through the CMS's own installer; $said is what the installer answered
    local refused=0
    said=
    if [[ "$1" == wordpress* ]]; then
        compose cp "$2" "$1:/var/www/html/plugin-test.zip" >/dev/null 2>&1
        said="$(docker exec -i "$lab-wp-cli${1#wordpress}-1" wp plugin install /var/www/html/plugin-test.zip --force --activate 2>&1)" || refused=1
        compose exec -T "$1" rm -f plugin-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        # A file copied into the container by hand belongs to another user, and the installer then fails without a word.
        compose exec -T "$1" sh -c 'chown -R www-data: tmp; [ ! -d plugins/system/newsletterbridge ] || chown -R www-data: plugins/system/newsletterbridge'
        said="$(compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n 2>&1)" || refused=1
    fi
    [[ $refused == 0 ]] || { echo "FAIL $1: could not install $2" >&2; return 1; }
}
enable() { # <site>: Joomla installs a plugin switched off
    [[ "$1" == wordpress* ]] || sql "$1" "UPDATE #__extensions SET enabled = 1 WHERE element = 'newsletterbridge' AND folder = 'system'"
}
installed_here() { # <site>: the plugin is installed (switched on or not)
    if [[ "$1" == wordpress* ]]; then
        wp_on "$1" plugin is-installed "$slug"
    else
        [[ "$(sql "$1" "SELECT COUNT(*) FROM #__extensions WHERE element = 'newsletterbridge' AND folder = 'system'")" == 1 ]]
    fi
}
runs() { # <site>: the versions under test, for the record of a run
    if [[ "$1" == wordpress* ]]; then
        echo "$1: WordPress $(wp_on "$1" core version), YOOtheme Pro $(wp_on "$1" theme get yootheme --field=version), PHP $(compose exec -T "$1" php -r 'echo PHP_VERSION;'), $(wp_on "$1" plugin list --status=active --fields=name,version --format=csv | grep -E '^(yoolab-bridged-forms|acymailing|contact-form-7|fluentform|gravityforms|wpforms)' | tr ',\n' '  ')"
    else
        compose exec -T "$1" php -r 'define("_JEXEC", 1); require "libraries/src/Version.php";
            $v = fn(string $file): string => (string) simplexml_load_file($file)->version;
            echo $argv[1], ": Joomla ", (new Joomla\CMS\Version())->getShortVersion(), ", YOOtheme Pro ", $v("templates/yootheme/templateDetails.xml"), ", PHP ", PHP_VERSION,
                ", Bridged Forms ", $v("plugins/system/bfforms/bfforms.xml"), ", AcyMailing ", $v("administrator/components/com_acym/acym.xml"),
                ", Convert Forms ", $v("administrator/components/com_convertforms/convertforms.xml"), "\n";' "$1"
    fi
}
http_tests() { # <site>: the HTTP suite, which also makes forms and pages. Its page addresses end up in $pages
    local out
    out="$(if [[ "$1" == wordpress* ]]; then python3 -I "$here/e2e_wp.py" "$1"; else python3 -I "$here/e2e_joomla.py" "$1"; fi 2>&1)" || failed=1
    grep -v -E '^(ok|page) ' <<<"$out" || true
    passed=$((passed + $(grep -c '^ok ' <<<"$out" || true)))
    mapfile -t pages < <(sed -n 's/^page //p' <<<"$out")
    [[ ${#pages[@]} -gt 0 ]] || { echo "FAIL $1: the HTTP suite did not finish"; exit 1; }
}
left_pages() { # <site>: the pages the HTTP suite left, with their forms' settings; nothing when there are none
    [[ "$(settings "$1")" == *acymailing:* ]] || return 0
    if [[ "$1" == wordpress* ]]; then
        sql "$1" "SELECT CONCAT('${base[$1]}/', post_name, '/') FROM #__posts WHERE ID IN (SELECT MAX(ID) FROM #__posts WHERE post_type = 'page' AND post_status = 'publish'
            AND post_title LIKE 'NL page %' AND post_title NOT LIKE 'NL page friend %' GROUP BY SUBSTRING_INDEX(post_title, ' ', 3)) ORDER BY ID"
    else
        sql "$1" "SELECT '${base[$1]}/index.php' FROM #__modules WHERE published = 1 AND title LIKE 'NL page %' LIMIT 1"
    fi
}
settings() { # <site>: which box of which form subscribes to which list
    if [[ "$1" == wordpress* ]]; then wp_on "$1" option get newsletterbridge_forms --format=json || true; else sql "$1" "SELECT form, settings FROM #__newsletterbridge_forms ORDER BY form"; fi
}
forget() { # <site>: rate limits and recent emails, so that suites can follow each other
    if [[ "$1" == wordpress* ]]; then
        sql "$1" "DELETE FROM #__options WHERE option_name LIKE '%\\_bfforms\\_rl%' OR option_name LIKE '%\\_transient%newsletterbridge\\_%'"
    else
        compose exec -T "$1" rm -rf {,administrator/}cache/newsletterbridge
        sql "$1" "DELETE FROM #__bfforms_limits"
    fi
}
subscribed() { [[ "$(sql "$1" "SELECT COUNT(*) FROM #__acym_user u JOIN #__acym_user_has_list l ON l.user_id = u.id AND l.status = 1 WHERE u.email = '$2'")" == 1 ]]; } # <site> <address>
unknown() { [[ "$(sql "$1" "SELECT COUNT(*) FROM #__acym_user WHERE email = '$2'")" == 0 ]]; }
send() { python3 -I "$here/submit.py" "$@"; } # <page> <address> [plain]
log_mark() { # <site>: writes a line of its own into the site's log, and prints it
    local line="e2e-$EPOCHSECONDS-$RANDOM$RANDOM$RANDOM"
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c 'echo "$1" >/proc/1/fd/2' sh "$line"
    echo "$line"
}
log_since() { # <site> <that line>: what the web server and PHP logged after it. Docker collects the output with a delay: a second line, written now, shows that nothing is missing
    local end from="${2#e2e-}" text
    end="$(log_mark "$1")"
    for _ in $(seq 200); do
        if text="$(docker logs --since "${from%%-*}" "$lab-$1-1" 2>&1 | awk -v from="$2" -v to="$end" \
            'index($0, to) { end = 1 } start && !end { print } index($0, from) { start = 1 } END { exit !(start && end) }')"; then
            echo "$text"
            return
        fi
        sleep 0.05
    done
    echo "FAIL $1: the log does not show the lines written into it" >&2
    return 1
}
silent() { # <site> <when> <a line of log_mark> [kinds]: since then PHP reported nothing about this plugin (its files, its name).
    # Counted: every kind, or only those named. What PHP says about other code is printed as a note. Only the sites on the
    # newest PHP report everything; the others keep their images' list, without notices and deprecations.
    local said ours kinds="${4:-Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error}"
    said="$(log_since "$1" "$3" | { grep -oE 'PHP (Deprecated|Notice|Warning|Fatal error|Parse error|Recoverable fatal error):.*' || true; } | sed -E 's/, referer: .*//' | sort | uniq -c | sort -rn)"
    ours="$({ grep -iE 'newsletterbridge|newsletter-bridge' || true; } <<<"$said" | { grep -E "PHP ($kinds):" || true; })"
    # Other code: one line per kind and file, with how often.
    { grep -viE 'newsletterbridge|newsletter-bridge' || true; } <<<"$said" | sed -E '/^$/d; s/^ *([0-9]+) PHP ([A-Za-z ]+):.* in ([^ :]+)( on line [0-9]+|:[0-9]+).*$/\1 \2 in \3/' | cut -c1-300 \
        | awk '{ n = $1; $1 = ""; count[$0] += n } END { for (line in count) print count[line] line }' | sort -rn \
        | sed -E "s/^([0-9]+) /note $1 $2, PHP about other code, \\1 times: /"
    check "$1 $2: PHP reports nothing about the plugin" [ -z "$ours" ]
    [[ -z "$ours" ]] || sed -E 's/^ *([0-9]+) /    \1 times: /' <<<"$ours" | cut -c1-600
}
look_at_files() { # <site> <always|usual>: PHP looks at changed files every 2 s; a script that changes them all the time lets it look at every request.
    # Everything else runs with that default, as real sites do: it counts in the load test and in an update.
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c '
        old="$(cat /proc/1/task/1/children)" ini=/usr/local/etc/php/conf.d/zz-e2e.ini
        if [ "$1" = always ]; then echo opcache.revalidate_freq=0 >"$ini"; else rm -f "$ini"; fi
        apache2ctl graceful 2>/dev/null
        for process in $old; do # done when the last process with the old setting is gone
            n=0
            while [ -d "/proc/$process" ] && [ "$n" -lt 200 ]; do n=$((n + 1)); sleep 0.05; done
        done' sh "$2"
}
side_by_side() { # <script> <sites...>: one job per site, each with its own container, database and browser; the output comes site by site
    local script="$1" out site status=0
    local -A jobs=()
    shift
    out="$(mktemp -d)"
    # Cut off: stops every process of each job, then waits until the site is cleaned up.
    trap 'kill -- "${jobs[@]/#/-}" 2>/dev/null; while kill -0 -- "${jobs[@]/#/-}" 2>/dev/null; do sleep 0.2; done; exit 1' INT TERM
    for site in "$@"; do
        setsid "$script" "$site" </dev/null >"$out/$site" 2>&1 &
        jobs[$site]=$!
    done
    for site in "$@"; do
        wait "${jobs[$site]}" || status=1
        cat "$out/$site"
    done
    rm -rf "${out:?}"
    return "$status"
}
