#!/usr/bin/env bash
# Upgrade test on the lab's sites, the way a site owner does it:
#   1. the published release FROM is installed and subscribes who ticks a form's box;
#   2. the zip in dist/ is installed over it: still active, the forms' settings kept, new code running;
#   3. a made-up later version is offered by the update file and installed by the CMS's own updater, and a
#      package that does not match its checksum is refused.
# GitHub is played by files on the site itself: WordPress through a must-use plugin that answers for
# github.com, Joomla through the update address in its database. Not covered: GitHub's own redirects.
#
# Usage: bin/build.sh all <version> && VERSION=<version> tests/e2e/upgrade.sh [wordpress|joomla|joomla54|all]
#   FROM=0.2.0 (default) · needs gh to download that release
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54"
version="${VERSION:-0.0.0-dev}"
from="${FROM:-0.2.0}"
later=9.9.9
repo="yoolab-dev/$slug"
work="$(mktemp -d)"
fake=wp-content/mu-plugins/newsletterbridge-github.php
# shellcheck disable=SC2329 # called by the trap
cleanup() {
    compose exec -T wordpress sh -c "rm -rf release-test $fake" || true
    for site in joomla joomla54; do compose exec -T "$site" rm -rf release-test || true; done
    rm -rf "${work:?}"
}
trap cleanup EXIT

[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all "$version" >/dev/null
gh release download "v$from" --repo "$repo" --dir "$work/from" >/dev/null
(cd "$work/from" && sha256sum --quiet -c SHA256SUMS)
DIST="$work/later" "$root/bin/build.sh" all "$later" >/dev/null

installed() { # <site>: version as the CMS sees it, and whether it is on
    if [[ "$1" == wordpress ]]; then
        echo "$(wp plugin get "$slug" --field=version) $(wp plugin get "$slug" --field=status)"
    else
        sql "$1" "SELECT CONCAT(JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')), IF(enabled = 1, ' active', ' inactive')) FROM #__extensions WHERE element = 'newsletterbridge' AND folder = 'system'"
    fi
}
settings() { # <site>: which box of which form subscribes to which list
    if [[ "$1" == wordpress ]]; then wp option get newsletterbridge_forms --format=json; else sql "$1" "SELECT form, settings FROM #__newsletterbridge_forms ORDER BY form"; fi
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
signs_up() { # <site> <page>: a visitor ticks the box
    local address="upgrade$RANDOM$RANDOM@nl-e2e.test"
    forget "$1"
    has "$(send "$2" "$address")" '"status":"sent"' && subscribed "$1" "$address"
}
publish() { # <site>: puts the later release where the site will look for it
    compose exec -T "$1" rm -rf release-test
    compose cp "$work/later" "$1:/var/www/html/release-test" >/dev/null 2>&1
    compose exec -T "$1" chown -R www-data: release-test
}
joomla_update() { # <site>: Extensions → Update, as an administrator; prints the page's messages
    local admin="${base[$1]}/administrator/index.php" jar="$work/$1.cookies" id
    token() { grep -oE 'name="[0-9a-f]{32}"' | head -1 | cut -d'"' -f2; }
    [[ -s "$jar" ]] || curl -s -L -o /dev/null -b "$jar" -c "$jar" --data-urlencode username=admin --data-urlencode passwd=yootheme-local-123 \
        -d option=com_login -d task=login -d "$(curl -s -c "$jar" "$admin" | token)=1" "$admin"
    compose exec -T -u www-data "$1" php cli/joomla.php update:extensions:check -n >/dev/null
    id="$(sql "$1" "SELECT update_id FROM #__updates WHERE element = 'newsletterbridge' AND version = '$later'")"
    [[ -n "$id" ]] || { echo "no update offered"; return; }
    curl -s -L -b "$jar" -c "$jar" -d option=com_installer -d task=update.update -d "cid[]=$id" \
        -d "$(curl -s -b "$jar" -c "$jar" "$admin?option=com_installer&view=update" | token)=1" "$admin?option=com_installer&view=update"
}

for site in $sites; do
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
        install_zip "$site" "$(zip_of "$site" "$work/from" "$from")"
        wp option update newsletterbridge_forms "$(cat "$work/settings")" --format=json --autoload=no >/dev/null
    else
        sql "$site" "DROP TABLE IF EXISTS #__nl_kept; CREATE TABLE #__nl_kept AS SELECT * FROM #__newsletterbridge_forms"
        remove "$site"
        check "$site uninstall removes the table" [ -z "$(sql "$site" "SHOW TABLES LIKE '#__newsletterbridge_forms'")" ]
        install_zip "$site" "$(zip_of "$site" "$work/from" "$from")"
        enable "$site"
        sql "$site" "INSERT INTO #__newsletterbridge_forms SELECT * FROM #__nl_kept; DROP TABLE #__nl_kept"
    fi
    sleep 3 # OPcache
    check "$site $from installed" [ "$(installed "$site")" = "$from active" ]
    check "$site $from subscribes" signs_up "$site" "$page"
    settings "$site" >"$work/settings"
    check "$site there are settings to keep" has "$(cat "$work/settings")" acymailing:

    since="$(now)"
    install_zip "$site" "$(zip_of "$site" "$root/dist" "$version")"
    sleep 3
    check "$site $version installed over it, still on" [ "$(installed "$site")" = "$version active" ]
    check "$site settings kept" [ "$(settings "$site")" = "$(cat "$work/settings")" ]
    check "$site subscribes" signs_up "$site" "$page"
    [[ "$site" == wordpress ]] || check "$site schema version recorded" [ -n "$(sql "$site" "SELECT version_id FROM #__schemas s JOIN #__extensions e USING (extension_id) WHERE e.element = 'newsletterbridge' AND e.folder = 'system'")" ]

    publish "$site"
    if [[ "$site" == wordpress ]]; then
        compose exec -T wordpress sh -c "mkdir -p wp-content/mu-plugins && cat >$fake" <<'PHP'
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
        compose exec -T wordpress sh -c "echo changed >> release-test/$slug-wordpress-$later.zip"
        compose run --rm -T wp-cli wp plugin update "$slug" >"$work/out.txt" 2>&1 || true
        check "$site refuses a zip that does not match" has "$(cat "$work/out.txt")" 'does not match the checksum'
        check "$site keeps $version then" [ "$(installed "$site")" = "$version active" ]
        publish "$site"
        wp plugin update "$slug" >/dev/null || true
    else
        # Only the addresses change; the file is the one a release would carry.
        compose exec -T "$site" sed -i "s|https://github.com/$repo/releases/download/v$later/|http://localhost/release-test/|" release-test/newsletterbridge-joomla-update.xml
        check "$site update address registered" [ "$(sql "$site" "SELECT COUNT(*) FROM #__update_sites WHERE location = 'https://github.com/$repo/releases/latest/download/newsletterbridge-joomla-update.xml' AND enabled = 1")" = 1 ]
        sql "$site" "UPDATE #__update_sites SET location = 'http://localhost/release-test/newsletterbridge-joomla-update.xml' WHERE location LIKE '%newsletterbridge-joomla-update.xml'"
        compose exec -T "$site" sh -c "echo changed >> release-test/$slug-joomla-$later.zip"
        joomla_update "$site" >"$work/out.txt"
        check "$site refuses a zip that does not match" [ "$(installed "$site")" = "$version active" ]
        check "$site had offered $later" lacks "$(cat "$work/out.txt")" 'no update offered'
        compose cp "$work/later/$slug-joomla-$later.zip" "$site:/var/www/html/release-test/" >/dev/null 2>&1
        joomla_update "$site" >"$work/out.txt"
    fi
    sleep 3
    check "$site updated to $later by the CMS, still on" [ "$(installed "$site")" = "$later active" ]
    check "$site settings kept again" [ "$(settings "$site")" = "$(cat "$work/settings")" ]
    check "$site subscribes after the update" signs_up "$site" "$page"
    # A "failed" event is the plugin's own; the rest is PHP's.
    errors="$(log_since "$site" "$since" | grep -E 'PHP (Fatal|Warning|Parse|Deprecated|Notice)|"event":"failed"' | grep -i newsletter || true)"
    check "$site no PHP errors from the plugin ${errors:0:600}" [ -z "$errors" ]
done
finish
