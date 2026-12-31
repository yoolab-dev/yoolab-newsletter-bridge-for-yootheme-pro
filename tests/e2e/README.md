# End-to-end checks (local WordPress and Joomla)

Needs Docker, `gh`, the YOOtheme Pro zips and, in `plugins-sandbox/` beside them, the zips of Gravity Forms, WPForms,
Convert Forms and AcyMailing 11 (`lab/compose.sh` says where it looks). Everything runs on this machine; email goes to a file.

```bash
tests/e2e/lab/setup.sh        # WordPress :8830, Joomla 6 :8831, Joomla 5.4 :8832, with the published Bridged Forms
tests/e2e/run.sh              # builds the zips; HTTP suite, browser, faults, on all three sites at the same time
tests/e2e/upgrade.sh          # published release -> this one -> a later one, through each CMS's own updater
```

With `BROWSER=firefox` or `webkit` it runs `page.e2e.js` only: the rest needs no browser, so Chrome's run covers it.

| File | What it proves |
|---|---|
| `e2e_wp.py` | One form per form plugin (Gravity Forms, Contact Form 7, WPForms): consent, confirmation email, someone who left, what a stranger could try, notices, no address in the log |
| `e2e_joomla.py [joomla\|joomla54]` | The same with Convert Forms, from designing the form in the builder to the link in the email; first with AcyMailing switched off |
| `page.e2e.js` | A visitor in Chrome, Firefox or WebKit (`BROWSER`), and one without JavaScript |
| `faults.sh` | A broken table, unreadable settings, a missing file: the visitor still gets the usual answer |
| `stress.sh <wordpress\|joomla>` | Load: visitors open the form page and sign up, compared with the plugin switched off |
| `submit.py` | Sends one form; with `--targets` it writes the load test's requests |

The suites leave their forms, pages and subscribers in the lab ("NL ...", `*@nl-e2e.test`). AcyMailing is installed in
Joomla's administrator: from the command line it does not create its confirmation email.

Not covered: choosing the list by hand in the YOOtheme editor, the newsletter on a static export of a Joomla site,
PostgreSQL.

## Static export and multisite (WordPress)

Two more scripts need a **throwaway** WordPress: they add or delete plugins. They use the compose file of the
Bridged Forms repository under another project name:

```bash
docker compose -p nbtmp -f ../forms/dev/wordpress/compose.yml up -d
# install WordPress at http://127.0.0.1:8092, the theme and the plugins of `lab/setup.sh`, permalinks /%postname%/
LAB=nbtmp python3 -I tests/e2e/e2e_wp_static.py ../exporter
# deactivate the plugins, `wp core multisite-convert`, multisite .htaccess, a site /two/, network-activate everything
LAB=nbtmp python3 -I tests/e2e/e2e_wp_multisite.py
docker compose -p nbtmp -f ../forms/dev/wordpress/compose.yml down -v
```

`e2e_wp_static.py` exports the site with Bifrost, serves it with `wrangler dev` and signs visitors up while
WordPress answers, while it is stopped, and when it is back. It needs Go and `npm ci` done in the exporter's `worker/`.
`e2e_wp_multisite.py` checks that two sites do not mix lists, settings or subscribers, then deletes the plugin.
