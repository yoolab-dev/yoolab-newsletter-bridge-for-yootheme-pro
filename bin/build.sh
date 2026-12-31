#!/usr/bin/env bash
# Builds installable packages into dist/: yoolab-newsletter-bridge-for-yootheme-pro-<cms>-<version>.zip.
# The WordPress zip installs into its slug folder, the Joomla one into plugins/system/newsletterbridge.
#
# Next to them, what a release needs (attach every file, or installed sites never hear about it):
#   newsletterbridge-joomla-update.xml        Joomla's update feed. Its name never changes.
#   yoolab-newsletter-bridge-for-yootheme-pro-wordpress-update.json   the same for WordPress (Updates.php)
#   <zip name>.cdx.json                       SBOM: the list of what is inside (CycloneDX)
#   SHA256SUMS
#
# Usage: bin/build.sh [wordpress|joomla|all|wordpress-org] [version]   (default: all, 0.0.0-dev)
#   wordpress-org: the WordPress package without the update checker, which WordPress.org forbids.
#   DIST=<folder>: write there instead of dist/.
#
# Reproducible: dates and file times come from the last commit and entries are sorted, so the
# same commit gives the same zip bytes.
set -euo pipefail

# zip stores local time: pin the zone so every machine writes the same bytes.
export TZ=UTC

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-0.0.0-dev}"
dist="${DIST:-$root/dist}"
slug=yoolab-newsletter-bridge-for-yootheme-pro
repo="https://github.com/yoolab-dev/$slug"
wp_tested="7.2" # newest WordPress the release was tested on
severity=0      # of the vulnerability this version fixes: 0 none, 1 low, 2 medium, 3 high, 4 critical (Joomla's <security>)
# File times come from the last commit (SOURCE_DATE_EPOCH convention): the same commit gives the
# same bytes, and each release gets new times, so PHP's opcache (which compares mtimes) never keeps
# running the previous version after an update. A tree with uncommitted or untracked files uses "now", and says so:
# two such builds never give the same bytes (a log written into the clone is enough).
if epoch="$(git -C "$root" log -1 --format=%ct 2>/dev/null)" && [[ -z "$(git -C "$root" status --porcelain 2>/dev/null)" ]]; then
    :
else
    epoch="$(date -u +%s)"
    [[ -n "${SOURCE_DATE_EPOCH:-}" ]] || echo 'build: the tree has uncommitted or untracked files, so file times are "now" and the checksums will not repeat' >&2
fi
epoch="${SOURCE_DATE_EPOCH:-$epoch}"
date="$(date -u -d "@$epoch" +%Y-%m-%d)"

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

header() { sed -n "s/^ \* $1: *//p" "$root/build/wordpress/$slug.php"; } # a WordPress plugin header

# update_json: what Updates.php reads; ".../releases/latest/download/<file>" always names the newest.
update_json() {
    jq -n --arg version "$version" --arg sha256 "$(sha256sum "$dist/$slug-wordpress-$version.zip" | cut -d' ' -f1)" \
        --arg requires "$(header 'Requires at least')" --arg php "$(header 'Requires PHP')" --arg tested "$wp_tested" \
        '{version: $version, sha256: $sha256, requires: $requires, requires_php: $php, tested: $tested}' \
        >"$dist/$slug-wordpress-update.json"
    echo "build: $dist/$slug-wordpress-update.json"
}

# sbom <cms>: the runtime packages of composer.lock (none today: vendor/ is only Composer's autoloader).
sbom() {
    local file="$dist/$slug-$1-$version"
    jq --arg name "$slug-$1" --arg version "$version" --arg repo "$repo" \
        --arg sha256 "$(sha256sum "$file.zip" | cut -d' ' -f1)" --arg time "$(date -u -d "@$epoch" +%FT%TZ)" '
        [.packages[] | {type: "library", "bom-ref": "pkg:composer/\(.name)@\(.version)", name, version,
            purl: "pkg:composer/\(.name)@\(.version)", licenses: [(.license // [])[] | {license: {name: .}}]}] as $libraries
        | {bomFormat: "CycloneDX", specVersion: "1.6", version: 1,
            metadata: {timestamp: $time, component: {type: "application", "bom-ref": "plugin", name: $name, version: $version,
                licenses: [{license: {id: "MIT"}}], hashes: [{alg: "SHA-256", content: $sha256}],
                externalReferences: [{type: "vcs", url: $repo}]}},
            components: $libraries,
            dependencies: [{ref: "plugin", dependsOn: [$libraries[]["bom-ref"]]}]}' \
        "$root/composer.lock" >"$file.cdx.json"
    echo "build: $file.cdx.json"
}

# stage <package> <folder> <module...>: copies the plugin files and installs the runtime autoloader.
stage() {
    local package="$1" cms="${1%-org}" folder="$2"
    shift 2
    local dir="$dist/$package/$folder"

    rm -rf "$dir"
    mkdir -p "$dir/modules"
    for module in "$@"; do
        cp -R "$root/modules/$module" "$dir/modules/"
    done
    cp "$root/composer.json" "$root/composer.lock" "$root/LICENSE" "$root/NOTICE" "$dir/"
    # Entry files, with placeholders filled.
    cp -R "$root/build/$cms/." "$dir/"
    while IFS= read -r -d '' file; do
        sed -i -e "s/{{VERSION}}/$version/g" -e "s/{{DATE}}/$date/g" "$file"
    done < <(grep -rlZ '{{VERSION}}\|{{DATE}}' "$dir" --include='*.php' --include='*.xml' || true)

    if [[ "$package" == wordpress-org ]]; then
        rm "$dir/modules/newsletterbridge-wordpress/src/Updates.php"
        sed -i '/^ \* Update URI:/d' "$dir/$slug.php"
    fi

    # No runtime dependencies: this only writes vendor/autoload.php for the plugin's classes.
    # The root version is pinned: Composer would otherwise record the branch or tag name, and the
    # same commit would give different bytes on a branch and on its tag. Without the suffix: Composer
    # rejects ones it does not know, such as CI's 0.0.0-ci.
    (cd "$dir" && COMPOSER_ROOT_VERSION="${version%%-*}" taskset -c 0-7 composer install --no-dev --no-plugins --no-scripts \
        --optimize-autoloader --classmap-authoritative --no-interaction --quiet)
    rm "$dir/composer.json" "$dir/composer.lock"

    local zip="$dist/$slug-$package-$version.zip"
    rm -f "$zip"
    find "$dir" -exec touch -h -d "@$epoch" {} +
    (cd "$dist/$package" && find "$folder" -print | LC_ALL=C sort | zip -qX "$zip" -@)
    echo "build: $zip"
}

# update_xml: the feed the manifest's <updateservers> points to. <targetplatform> is a pattern for the start of the site's
# version: it names the lines Joomla still maintains, 5.4 and 6 from 6.2 on, and no other. The exact patch of each line
# (5.4.12, 6.2.2) is the installer's check (build/joomla/script.php): the feed cannot express it. The last security
# release (bin/last-security-release.xml) stays listed after this one, with the same pattern.
update_xml() {
    local zip="$slug-joomla-$version.zip"
    local sha
    sha="$(sha512sum "$dist/$zip" | cut -d' ' -f1)"
    cat >"$dist/newsletterbridge-joomla-update.xml" <<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
    <update>
        <name>System - Yoolab Newsletter Bridge for YOOtheme Pro</name>
        <description>Yoolab Newsletter Bridge for YOOtheme Pro $version</description>
        <element>newsletterbridge</element>
        <type>plugin</type>
        <folder>system</folder>
        <client>site</client>
        <version>$version</version>
        <infourl title="Release notes">$repo/releases/tag/v$version</infourl>
        <downloads>
            <downloadurl type="full" format="zip">$repo/releases/download/v$version/$zip</downloadurl>
        </downloads>
        <sha512>$sha</sha512>
        <targetplatform name="joomla" version="(5\.4|6\.[2-9])\."/>
        <php_minimum>$(header 'Requires PHP')</php_minimum>
        <security>$severity</security>
    </update>
$(cat "$root/bin/last-security-release.xml" 2>/dev/null || true)
</updates>
XML
    echo "build: $dist/newsletterbridge-joomla-update.xml"
}

# One call per line: behind "&&" a failure inside stage would not stop the build (set -e is off there).
wordpress() {
    stage wordpress "$slug" newsletterbridge newsletterbridge-wordpress
    update_json
    sbom wordpress
}
joomla() {
    stage joomla newsletterbridge newsletterbridge newsletterbridge-joomla
    update_xml
    sbom joomla
}

files=()
case "$target" in
    wordpress | joomla) "$target" ;;
    all)
        wordpress
        joomla
        ;;
    wordpress-org) # for their form, never for a GitHub release: no checksums, no feed
        stage wordpress-org "$slug" newsletterbridge newsletterbridge-wordpress
        exit 0
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all|wordpress-org)" >&2
        exit 2
        ;;
esac

# Checksums of this version's files, for whoever downloads them.
if [[ "$target" != joomla ]]; then files+=("$slug-wordpress-$version.zip" "$slug-wordpress-$version.cdx.json" "$slug-wordpress-update.json"); fi
if [[ "$target" != wordpress ]]; then files+=("$slug-joomla-$version.zip" "$slug-joomla-$version.cdx.json" newsletterbridge-joomla-update.xml); fi
(cd "$dist" && sha256sum "${files[@]}" >SHA256SUMS)
echo "build: $dist/SHA256SUMS"
