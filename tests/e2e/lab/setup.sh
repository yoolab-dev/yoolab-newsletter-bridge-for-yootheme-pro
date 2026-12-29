#!/usr/bin/env bash
# Starts the e2e lab and installs, on its three sites, YOOtheme Pro, the form plugins, the published Bridged Forms
# and AcyMailing. Safe to run again. Needs gh (Bridged Forms' release), the network (Contact Form 7) and, see
# compose.sh: yootheme_{wp,j}_<version>.zip, gravityforms.zip, wpforms.zip, convert_forms_*.zip,
# acymailing_starter_*_{wordpress,joomla}.zip.
#
# Usage: [YOOTHEME_VERSION=5.0.60] [BRIDGED_FORMS=0.7.1] tests/e2e/lab/setup.sh
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

export YOOTHEME_VERSION="${YOOTHEME_VERSION:-5.0.60}"
packages="$(./compose.sh zips)"
extras="${PLUGIN_ZIPS:-$(dirname "$packages")/plugins-sandbox}"
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT
gh release download "v${BRIDGED_FORMS:-0.7.1}" --repo yoolab-dev/yoolab-bridged-forms-for-yootheme-pro --dir "$work" >/dev/null
(cd "$work" && sha256sum --quiet -c SHA256SUMS)
# shellcheck disable=SC2086 # the pattern must expand
newest() { local f; f="$(printf '%s\n' "$extras"/$1 | sort -V | tail -1)"; [[ -f "$f" ]] || { echo "lab: missing $extras/$1" >&2; exit 2; }; echo "$f"; }
for cms in wp j; do
    if [[ ! -f "$packages/yootheme_${cms}_$YOOTHEME_VERSION.zip" ]]; then
        echo "lab: missing $packages/yootheme_${cms}_$YOOTHEME_VERSION.zip" >&2
        exit 2
    fi
done

wait_for() { # <url>
    for _ in $(seq 60); do
        [[ "$(curl -sL -o /dev/null -w '%{http_code}' "$1")" == 200 ]] && return
        sleep 2
    done
    echo "lab: $1 does not answer" >&2
    exit 2
}

mail_file() { # <service>: PHP's mail() writes to a file; the service's own ini, so CLI and web agree
    ./compose.sh exec -T "$1" sh -c 'printf "#!/bin/sh\ncat >> /tmp/php-mail.txt\n" >/usr/local/bin/mail-sink && chmod 755 /usr/local/bin/mail-sink
        echo "sendmail_path=/usr/local/bin/mail-sink" >/usr/local/etc/php/conf.d/zz-mail-sink.ini
        touch /tmp/php-mail.txt; chmod 666 /tmp/php-mail.txt; apachectl graceful 2>/dev/null'
}

wordpress() {
    wp() { ./compose.sh run --rm -T wp-cli wp "$@" 2>/dev/null; }
    wait_for http://localhost:8830/wp-login.php
    wp core is-installed || wp core install --url=http://localhost:8830 --title="Newsletter Bridge Lab" \
        --admin_user=admin --admin_password=yootheme-local-123 --admin_email=admin@example.test --skip-email
    wp theme install /pkg/yootheme_wp.zip --force --activate >/dev/null
    wp rewrite structure '/%postname%/' >/dev/null
    wp plugin install contact-form-7 --activate >/dev/null
    for zip in gravityforms.zip wpforms.zip "$(basename "$(newest 'acymailing_starter_*_wordpress.zip')")"; do
        wp plugin install "/plugins/$zip" --force --activate >/dev/null
    done
    ./compose.sh cp "$work/yoolab-bridged-forms-for-yootheme-pro-wordpress-${BRIDGED_FORMS:-0.7.1}.zip" wordpress:/var/www/html/forms.zip 2>/dev/null
    wp plugin install /var/www/html/forms.zip --force --activate >/dev/null
    ./compose.sh exec -T wordpress rm -f forms.zip
    mail_file wordpress
    # The form plugins' own mail (wp_mail) always "works", so a test can break AcyMailing's alone.
    ./compose.sh exec -T wordpress sh -c 'mkdir -p wp-content/mu-plugins && cat >wp-content/mu-plugins/lab-wp-mail.php' \
        <<<'<?php add_filter("pre_wp_mail", "__return_true");'
    echo "lab: WordPress $(wp core version), YOOtheme $(wp theme get yootheme --field=version)"
    wp plugin list --fields=name,status,version
}

joomla() { # <service> <port> <database>
    local admin="http://localhost:$2/administrator/index.php" jar="$work/$1.cookies"
    sql() { ./compose.sh exec -T db mariadb -uroot -plab-local "$1" -N -e "$2"; }
    token() { grep -oE 'name="[0-9a-f]{32}"' | head -1 | cut -d'"' -f2; }
    package() { # <service> <zip>: the Joomla 6 CLI refuses packages outside the site root
        ./compose.sh cp "$2" "$1:/var/www/html/tmp/package.zip" 2>/dev/null
        ./compose.sh exec -T "$1" chown www-data:www-data tmp/package.zip
        ./compose.sh exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/package.zip -n >/dev/null
        ./compose.sh exec -T "$1" rm -f tmp/package.zip
    }
    wait_for "$admin"
    package "$1" "$packages/yootheme_j_$YOOTHEME_VERSION.zip"
    package "$1" "$(newest 'convert_forms_*.zip')"
    package "$1" "$work/yoolab-bridged-forms-for-yootheme-pro-joomla-${BRIDGED_FORMS:-0.7.1}.zip"
    sql "$3" "UPDATE jl_template_styles SET home = IF(template = 'yootheme', '1', '0') WHERE client_id = 0;
        UPDATE jl_extensions SET enabled = 1 WHERE type = 'plugin' AND element IN ('bfforms', 'convertforms')"
    # In the administrator: from the command line AcyMailing does not create its confirmation email.
    if [[ -z "$(sql "$3" "SELECT 1 FROM jl_extensions WHERE element = 'com_acym'")" ]]; then
        curl -s -L -o /dev/null -b "$jar" -c "$jar" -d username=admin --data-urlencode passwd=yootheme-local-123 \
            -d option=com_login -d task=login -d "$(curl -s -c "$jar" "$admin" | token)=1" "$admin"
        # From a folder: the package is larger than the image's upload limit.
        ./compose.sh cp "$(newest 'acymailing_starter_*_joomla.zip')" "$1:/tmp/acy.zip" 2>/dev/null
        ./compose.sh exec -T "$1" sh -c 'mkdir -p tmp/acy && php -r "\$z = new ZipArchive; \$z->open(\"/tmp/acy.zip\"); \$z->extractTo(\"tmp/acy\");" && chown -R www-data: tmp/acy'
        curl -s -L -o /dev/null -b "$jar" -c "$jar" -d installtype=folder -d install_directory=/var/www/html/tmp/acy \
            -d "$(curl -s -b "$jar" -c "$jar" "$admin?option=com_installer&view=install" | token)=1" "$admin?option=com_installer&task=install.install"
        ./compose.sh exec -T "$1" rm -rf tmp/acy /tmp/acy.zip
        curl -s -L -o /dev/null -b "$jar" "$admin?option=com_acym" # its first screen finishes the installation
    fi
    mail_file "$1"
    echo "lab: $1 $(./compose.sh exec -T -u www-data "$1" php cli/joomla.php --version -n | tr -d '\n'), YOOtheme style $(sql "$3" "SELECT id FROM jl_template_styles WHERE template = 'yootheme' AND home = '1'"), AcyMailing mails $(sql "$3" "SELECT COUNT(*) FROM jl_acym_mail WHERE name = 'acy_confirm'")"
}

taskset -c 0-7 ./compose.sh up -d --build --wait db wordpress joomla joomla54 >/dev/null 2>&1
failed=0
wordpress & wp_pid=$!
joomla joomla 8831 joomla6 & j6_pid=$!
joomla joomla54 8832 joomla54 & j54_pid=$!
for pid in "$wp_pid" "$j6_pid" "$j54_pid"; do wait "$pid" || failed=1; done
exit "$failed"
