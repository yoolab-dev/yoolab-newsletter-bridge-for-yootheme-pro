#!/usr/bin/env bash
# Builds the installable package into dist/: yoolab-newsletter-bridge-for-yootheme-pro-<cms>-<version>.zip.
# WordPress only for now.
#
# Usage: bin/build.sh [wordpress|all] [version]   (default: all, 0.0.0-dev)
#
# Reproducible: dates and file times come from the last commit and entries are sorted, so the
# same commit gives the same zip bytes.
set -euo pipefail

# zip stores local time: pin the zone so every machine writes the same bytes.
export TZ=UTC

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-0.0.0-dev}"
dist="$root/dist"
slug=yoolab-newsletter-bridge-for-yootheme-pro
# File times come from the last commit (SOURCE_DATE_EPOCH convention): the same commit gives the
# same bytes, and each release gets new times, so PHP's opcache (which compares mtimes) never keeps
# running the previous version after an update. A tree with uncommitted changes uses "now".
if epoch="$(git -C "$root" log -1 --format=%ct 2>/dev/null)" && [[ -z "$(git -C "$root" status --porcelain 2>/dev/null)" ]]; then
    :
else
    epoch="$(date -u +%s)"
fi
epoch="${SOURCE_DATE_EPOCH:-$epoch}"
date="$(date -u -d "@$epoch" +%Y-%m-%d)"

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

# stage <cms> <folder> <module...>: copies the plugin files and installs the runtime autoloader.
stage() {
    local cms="$1" folder="$2"
    shift 2
    local dir="$dist/$cms/$folder"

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
    done < <(grep -rlZ '{{VERSION}}\|{{DATE}}' "$dir" --include='*.php' || true)

    # No runtime dependencies: this only writes vendor/autoload.php for the plugin's classes.
    # The root version is pinned: Composer would otherwise record the branch or tag name, and the
    # same commit would give different bytes on a branch and on its tag. Without the suffix: Composer
    # rejects ones it does not know, such as CI's 0.0.0-ci.
    (cd "$dir" && COMPOSER_ROOT_VERSION="${version%%-*}" taskset -c 0-7 composer install --no-dev --no-plugins --no-scripts \
        --optimize-autoloader --classmap-authoritative --no-interaction --quiet)
    rm "$dir/composer.json" "$dir/composer.lock"

    local zip="$dist/$slug-$cms-$version.zip"
    rm -f "$zip"
    find "$dir" -exec touch -h -d "@$epoch" {} +
    (cd "$dist/$cms" && find "$folder" -print | LC_ALL=C sort | zip -qX "$zip" -@)
    echo "build: $dist/$slug-$cms-$version.zip"
}

case "$target" in
    wordpress) stage wordpress "$slug" newsletterbridge newsletterbridge-wordpress ;;
    all)
        stage wordpress "$slug" newsletterbridge newsletterbridge-wordpress
        (cd "$dist" && sha256sum "$slug-wordpress-$version.zip" > SHA256SUMS)
        echo "build: $dist/SHA256SUMS"
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|all)" >&2
        exit 2
        ;;
esac
