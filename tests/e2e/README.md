# End-to-end checks (local WordPress and Joomla)

Needs Docker, `gh`, the YOOtheme Pro zips and, in `plugins-sandbox/` beside them, the zips of Gravity Forms, WPForms,
Convert Forms and AcyMailing 11 (`lab/compose.sh` says where it looks). Everything runs on this machine; email goes to a file.

```bash
tests/e2e/lab/setup.sh        # five sites (below), each with the published Bridged Forms; BRIDGED_FORMS=<version> for another one
tests/e2e/run.sh              # builds the zips; HTTP suite, browser, faults, on all five sites at the same time
tests/e2e/run.sh joomla54     # one site; "wordpress joomla" for two
tests/e2e/upgrade.sh          # published release -> refused below the minimum -> this one -> a later one, through each CMS's own updater
```

| Site | Address | What it is for |
|---|---|---|
| `wordpress` | http://localhost:8830 | WordPress on PHP 8.4, the lowest PHP the plugin runs on |
| `joomla` | http://localhost:8831 | Joomla 6 on PHP 8.4 |
| `joomla54` | http://localhost:8832 | Joomla 5.4, the older line Joomla still maintains, on PHP 8.4 |
| `wordpress-php86` | http://localhost:8833 | WordPress on the newest PHP, which reports everything (`WP_DEBUG`, `E_ALL`) |
| `joomla-php85` | http://localhost:8834 | Joomla 6 on the newest PHP its image has, reporting everything |

`run.sh` prints the versions it met (`runs …`) and fails when PHP reports anything about this plugin: on the first three
sites warnings and errors, on the last two deprecations and notices as well. What PHP says about other plugins there is
printed as a `note`. The upgrade test runs on the first three.

With `BROWSER=firefox` or `webkit` it runs `page.e2e.js` only: the rest needs no browser, so Chrome's run covers it.

Chrome gives up every request that still waits for a connection when a network address appears or disappears on the
machine (`net::ERR_NETWORK_CHANGED`), and one does whenever any Docker container starts or stops. A visit that lost a
request of the lab this way is void: `run.sh` says so in a `note` and repeats it, three times at most. No other failure
is repeated.

| File | What it proves |
|---|---|
| `e2e_wp.py [wordpress\|wordpress-php86]` | One form per form plugin (Gravity Forms, Contact Form 7, WPForms, Fluent Forms): consent, confirmation email, someone who left, what a stranger could try, notices, no address in the log |
| `e2e_joomla.py [joomla\|joomla54\|joomla-php85]` | The same with Convert Forms, from designing the form in the builder to the link in the email; first with AcyMailing switched off |
| `page.e2e.js` | A visitor in Chrome, Firefox or WebKit (`BROWSER`), and one without JavaScript |
| `faults.sh` | A broken table, unreadable settings, a missing file: the visitor still gets the usual answer, and PHP reports no deprecation |
| `stress.sh <wordpress\|joomla\|joomla54>` | Load: visitors open the form page and sign up, compared with the plugin switched off. Says so and stops where the plugin is not installed |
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
