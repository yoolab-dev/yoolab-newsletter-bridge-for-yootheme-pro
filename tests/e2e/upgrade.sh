#!/usr/bin/env bash
# Upgrade test on the lab's sites, the way a site owner does it:
#   1. the published release FROM is installed and subscribes who ticks a form's box; the zip in dist/ is refused
#      while the CMS says it is one patch older than the minimum of its line, and the installer says what is needed;
#   2. the zip in dist/ is installed over it: still active, the forms' settings kept, new code running;
#   3. a made-up later version is offered by the update file and installed by the CMS's own updater, and a
#      package that does not match its checksum is refused.
# GitHub is played by files on the site itself: WordPress through a must-use plugin that answers for
# github.com, Joomla through the update address in its database. Not covered: GitHub's own redirects.
#
# Usage: bin/build.sh all <version> && VERSION=<version> tests/e2e/upgrade.sh [wordpress|joomla|joomla54|all]   (all: at the same time)
#   FROM=0.3.0 (default) · needs gh to download that release
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54"
version="${VERSION:-0.0.0-dev}"
from="${FROM:-0.3.0}"
declare -A below=([wordpress]=7.1.9 [joomla]=6.2.1 [joomla54]=5.4.11) # one patch below the minimum of the site's own line
declare -A refusal=( # what the installer answers there: what the site runs and what is needed
    [wordpress]='Your WordPress version is 7.1.9, however the uploaded plugin requires 7.2'
    [joomla]='needs Joomla 6.2.2 or newer (this site runs 6.2.1)'
    [joomla54]='needs Joomla 5.4.12 or newer (this site runs 5.4.11)'
)
later=9.9.9
repo="yoolab-dev/$slug"
feed=newsletterbridge-joomla-update.xml
fake=wp-content/mu-plugins/newsletterbridge-github.php
shared="${WORK:-}" # set by the run that fetched and built for every site
if [[ -z "$shared" ]]; then
    shared="$(mktemp -d)"
    trap 'rm -rf "${shared:?}"' EXIT
    [[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all "$version" >/dev/null
    gh release download "v$from" --repo "$repo" --dir "$shared/from" >/dev/null
    (cd "$shared/from" && sha256sum --quiet -c SHA256SUMS)
    DIST="$shared/later" "$root/bin/build.sh" all "$later" >/dev/null
    # The update file a release carries: offered on the two Joomla lines that are maintained, and from 6.2 only.
    check "the built update file is offered on Joomla 5.4 and from 6.2" grep -qF '<targetplatform name="joomla" version="(5\.4|6\.[2-9])\."/>' "$shared/later/$feed"
    check "the built update file for WordPress asks for 7.2 and PHP 8.4" [ "$(jq -r '"\(.requires) \(.requires_php)"' "$shared/later/$slug-wordpress-update.json")" = "7.2 8.4" ]
    [[ $failed == 0 ]] || exit 1
    if [[ "$sites" == *" "* ]]; then
        # shellcheck disable=SC2086 # one word per site
        VERSION="$version" WORK="$shared" side_by_side "$here/upgrade.sh" $sites
        exit
    fi
fi
site="$sites"
[[ -n "${below[$site]:-}" ]] || { echo "upgrade: unknown site '$site' (wordpress, joomla, joomla54)" >&2; exit 2; }
work="$shared/$site" # this site's own files
mkdir -p "$work"
# shellcheck disable=SC2329 # called by the trap
cleanup() {
    older "$site" 0 || true
    compose exec -T "$site" sh -c "rm -rf release-test $fake" || true
    [[ -n "${WORK:-}" ]] || rm -rf "${shared:?}"
}
trap cleanup EXIT

installed() { # <site>: version as the CMS sees it, and whether it is on
    if [[ "$1" == wordpress ]]; then
        echo "$(wp plugin get "$slug" --field=version) $(wp plugin get "$slug" --field=status)"
    else
        sql "$1" "SELECT CONCAT(JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')), IF(enabled = 1, ' active', ' inactive')) FROM #__extensions WHERE element = 'newsletterbridge' AND folder = 'system'"
    fi
}
remove() { # <site>
    if [[ "$1" == wordpress ]]; then
        wp plugin is-installed "$slug" && wp plugin uninstall "$slug" --deactivate >/dev/null
    else
        local id
        id="$(sql "$1" "SELECT extension_id FROM #__extensions WHERE element = 'newsletterbridge' AND folder = 'system'")"
        [[ -z "$id" ]] || compose exec -T -u www-data "$1" php cli/joomla.php extension:remove "$id" -n >/dev/null
    fi
}
older() { # <site> <1|0>: the CMS says it runs a version below the plugin's minimum, or its own again
    local file=wp-includes/version.php edit="s/^\\\$wp_version = .*/\\\$wp_version = '${below[$1]}';/"
    [[ "$1" == wordpress ]] || { file=libraries/src/Version.php edit="s/PATCH_VERSION = .*;/PATCH_VERSION = ${below[$1]##*.};/"; }
    if [[ "$2" == 1 ]]; then
        compose exec -T "$1" sh -c "cp -p $file /tmp/newsletterbridge-version && sed -i \"$edit\" $file"
    else
        compose exec -T "$1" sh -c "[ ! -f /tmp/newsletterbridge-version ] || { cp -p /tmp/newsletterbridge-version $file && rm /tmp/newsletterbridge-version; }"
    fi
}
# shellcheck disable=SC2329 # called through check
signs_up() { # <site> <page>: a visitor ticks the box
    local address="upgrade$RANDOM$RANDOM@nl-e2e.test"
    forget "$1"
    has "$(send "$2" "$address")" '"status":"sent"' && subscribed "$1" "$address"
}
publish() { # <site>: puts the later release where the site will look for it
    compose exec -T "$1" rm -rf release-test
    compose cp "$shared/later" "$1:/var/www/html/release-test" >/dev/null 2>&1
    compose exec -T "$1" chown -R www-data: release-test
}
joomla_update() { # <site>: Extensions → Update, as an administrator; prints the page's messages
    local admin="${base[$1]}/administrator/index.php" jar="$work/cookies" id
    token() { grep -oE 'name="[0-9a-f]{32}"' | head -1 | cut -d'"' -f2; }
    [[ -s "$jar" ]] || curl -s -L -o /dev/null -b "$jar" -c "$jar" --data-urlencode username=admin --data-urlencode passwd=yootheme-local-123 \
        -d option=com_login -d task=login -d "$(curl -s -c "$jar" "$admin" | token)=1" "$admin"
    compose exec -T -u www-data "$1" php cli/joomla.php update:extensions:check -n >/dev/null
    id="$(sql "$1" "SELECT update_id FROM #__updates WHERE element = 'newsletterbridge' AND version = '$later'")"
    [[ -n "$id" ]] || { echo "no update offered"; return; }
    curl -s -L -b "$jar" -c "$jar" -d option=com_installer -d task=update.update -d "cid[]=$id" \
        -d "$(curl -s -b "$jar" -c "$jar" "$admin?option=com_installer&view=update" | token)=1" "$admin?option=com_installer&view=update"
}

# Forms and pages come from the HTTP suite. Uninstalling removes the settings; they are put back below, as saving
# the forms with the old release would have written them.
install_zip "$site" "$(zip_of "$site" "$root/dist" "$version")"
enable "$site"
sleep 3
http_tests "$site"
page="${pages[0]}"
settings "$site" >"$work/settings"
if [[ "$site" == wordpress ]]; then
    remove "$site"
    check "$site uninstall removes the settings" [ -z "$(sql wordpress "SELECT option_name FROM #__options WHERE option_name LIKE '%newsletterbridge%'")" ]
    install_zip "$site" "$(zip_of "$site" "$shared/from" "$from")"
    wp option update newsletterbridge_forms "$(cat "$work/settings")" --format=json --autoload=no >/dev/null
else
    sql "$site" "DROP TABLE IF EXISTS #__nl_kept; CREATE TABLE #__nl_kept AS SELECT * FROM #__newsletterbridge_forms"
    remove "$site"
    check "$site uninstall removes the table" [ -z "$(sql "$site" "SHOW TABLES LIKE '#__newsletterbridge_forms'")" ]
    install_zip "$site" "$(zip_of "$site" "$shared/from" "$from")"
    enable "$site"
    sql "$site" "INSERT INTO #__newsletterbridge_forms SELECT * FROM #__nl_kept; DROP TABLE #__nl_kept"
fi
sleep 3 # OPcache
check "$site $from installed" [ "$(installed "$site")" = "$from active" ]
check "$site $from subscribes" signs_up "$site" "$page"
settings "$site" >"$work/settings"
check "$site there are settings to keep" has "$(cat "$work/settings")" acymailing:

# Refused on one patch below the minimum, accepted right after on the site's real version: same zip, same installer.
older "$site" 1
install_zip "$site" "$(zip_of "$site" "$root/dist" "$version")" 2>/dev/null || true
older "$site" 0
said="$(tr -s '[:space:]' ' ' <<<"$said")" # the Joomla CLI breaks its lines
check "$site on ${below[$site]}, below the minimum: the installer says what it runs and what is needed (${said:0:300})" has "$said" "${refusal[$site]}"
check "$site on ${below[$site]}: $version is refused, $from stays" [ "$(installed "$site")" = "$from active" ]
check "$site on ${below[$site]}: $from still subscribes" signs_up "$site" "$page"
echo "note $site on ${below[$site]} the installer said: ${said:0:240}"

since="$(log_mark "$site")"
install_zip "$site" "$(zip_of "$site" "$root/dist" "$version")"
sleep 3
check "$site $version installed over it, still on" [ "$(installed "$site")" = "$version active" ]
check "$site settings kept" [ "$(settings "$site")" = "$(cat "$work/settings")" ]
check "$site subscribes" signs_up "$site" "$page"
[[ "$site" == wordpress ]] || check "$site schema version recorded" [ -n "$(sql "$site" "SELECT version_id FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'newsletterbridge' AND e.folder = 'system'")" ]

publish "$site"
if [[ "$site" == wordpress ]]; then
    compose exec -T "$site" sh -c "mkdir -p wp-content/mu-plugins && cat >$fake" <<'PHP'
<?php
add_filter('pre_http_request', function ($reply, $args, $url) {
if (!str_starts_with($url, 'https://github.com/yoolab-dev/yoolab-newsletter-bridge-for-yootheme-pro/releases/')) {
    return $reply;
}
$file = ABSPATH . 'release-test/' . basename($url);
if (!empty($args['stream'])) {
    copy($file, $args['filename']);
}
return ['headers' => [], 'body' => empty($args['stream']) ? file_get_contents($file) : '', 'response' => ['code' => is_file($file) ? 200 : 404, 'message' => ''], 'cookies' => [], 'filename' => $args['filename']];
}, 10, 3);
PHP
    wp transient delete update_plugins --network >/dev/null
    check "$site offers $later" [ "$(wp plugin list --name="$slug" --field=update_version)" = "$later" ]
    # Check and row in one request: in this lab the found updates do not outlive "wp plugin list".
    row="$(wp --user=admin eval "require_once ABSPATH . 'wp-admin/includes/admin.php'; wp_update_plugins(); set_current_screen('plugins'); wp_plugin_update_row('$slug/$slug.php', get_plugins()['$slug/$slug.php']);")"
    check "$site shows the notice on the plugins screen" has "$row" 'There is a new version of Yoolab Newsletter Bridge'
    compose exec -T "$site" sh -c "echo changed >> release-test/$slug-wordpress-$later.zip"
    docker exec -i "$lab-wp-cli-1" wp plugin update "$slug" >"$work/out.txt" 2>&1 || true
    check "$site refuses a zip that does not match" has "$(cat "$work/out.txt")" 'does not match the checksum'
    check "$site keeps $version then" [ "$(installed "$site")" = "$version active" ]
    publish "$site"
    wp plugin update "$slug" >/dev/null || true
else
    # Only the addresses change; the file is the one a release would carry.
    compose exec -T "$site" sed -i "s|https://github.com/$repo/releases/download/v$later/|http://localhost/release-test/|" release-test/$feed
    check "$site update address registered" [ "$(sql "$site" "SELECT COUNT(*) FROM #__update_sites WHERE location = 'https://github.com/$repo/releases/latest/download/$feed' AND enabled = 1")" = 1 ]
    sql "$site" "UPDATE #__update_sites SET location = 'http://localhost/release-test/$feed' WHERE location LIKE '%$feed'"
    compose exec -T "$site" sh -c "echo changed >> release-test/$slug-joomla-$later.zip"
    joomla_update "$site" >"$work/out.txt"
    check "$site refuses a zip that does not match" [ "$(installed "$site")" = "$version active" ]
    check "$site had offered $later" lacks "$(cat "$work/out.txt")" 'no update offered'
    compose cp "$shared/later/$slug-joomla-$later.zip" "$site:/var/www/html/release-test/" >/dev/null 2>&1
    joomla_update "$site" >"$work/out.txt"
fi
sleep 3
check "$site updated to $later by the CMS, still on" [ "$(installed "$site")" = "$later active" ]
check "$site settings kept again" [ "$(settings "$site")" = "$(cat "$work/settings")" ]
check "$site subscribes after the update" signs_up "$site" "$page"
silent "$site" "through the upgrade" "$since"
failures="$(log_since "$site" "$since" | grep -F '"event":"failed"' | grep -i newsletter || true)"
check "$site the plugin logged no failure ${failures:0:600}" [ -z "$failures" ]
finish "$site upgrade"
