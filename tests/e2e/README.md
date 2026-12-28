# End-to-end checks (local WordPress and Joomla)

## WordPress

`python3 -I tests/e2e/e2e_wp.py [path of the Bridged Forms repository]` runs against that repository's
own lab, `dev/wordpress/compose.yml` (http://127.0.0.1:8092), with these active:

- YOOtheme Pro 5.0.60 or newer, and Yoolab Bridged Forms 0.7.0 or newer;
- at least two of Gravity Forms, Contact Form 7 and WPForms;
- AcyMailing (free, from WordPress.org), with its default list;
- this plugin.

It builds one form per form plugin, with a "terms" and a "newsletter" box, and submits it as a visitor.
It leaves its forms, pages and subscribers in the lab: titles start with "NL", addresses end in
`@nl-e2e.test`. It sets a sender address in AcyMailing and gives the web container a `sendmail` that
writes to `/tmp/php-mail.txt`, so no email leaves the machine.

It passes with WPForms Pro or Lite active. Not covered: choosing the list by hand in the YOOtheme editor
(checked with playwright-cli, on both CMSs).

### Static export and multisite

Two more scripts need a **throwaway** WordPress: they add or delete plugins. Same compose file, another project
name, so nothing is shared with the lab (stop the lab first, the port is the same):

```bash
docker compose -p nbtmp -f ../forms/dev/wordpress/compose.yml up -d
# install WordPress at http://127.0.0.1:8092, the theme and the plugins listed above, permalinks /%postname%/
LAB=nbtmp python3 -I tests/e2e/e2e_wp_static.py ../exporter
# deactivate the plugins, `wp core multisite-convert`, multisite .htaccess, a site /two/, network-activate everything
LAB=nbtmp python3 -I tests/e2e/e2e_wp_multisite.py
docker compose -p nbtmp -f ../forms/dev/wordpress/compose.yml down -v
```

`e2e_wp_static.py` exports the site with Bifrost, serves it with `wrangler dev` and signs visitors up while
WordPress answers, while it is stopped, and when it is back. It needs Go and `npm ci` done in the exporter's `worker/`.
`e2e_wp_multisite.py` checks that two sites do not mix lists, settings or subscribers, then deletes the plugin.

## Joomla

`python3 -I tests/e2e/e2e_joomla.py [path of the Bridged Forms repository]` runs against `dev/joomla/compose.yml`
(http://127.0.0.1:8091) with YOOtheme Pro, Convert Forms, Bridged Forms, this plugin and AcyMailing (free) enabled.
Install AcyMailing in the administrator: from Joomla's command line it does not create its confirmation email.

It switches AcyMailing off first (storage, the editor's settings, notices, a form that keeps working), then on
(sign-up, confirmation email and its link, someone who left, a deleted list, email that cannot go out).

Another lab, for example the Joomla 5.4 one described in that compose file: `LAB=<compose project> PORT=8094`.
Not covered: the newsletter on a static export of a Joomla site (the event itself is tested in Bridged Forms).
