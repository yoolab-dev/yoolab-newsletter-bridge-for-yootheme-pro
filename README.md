# Yoolab Newsletter Bridge for YOOtheme Pro

Let the visitors of a form built with [Yoolab Bridged Forms](https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro)
join your newsletter: they tick a box, and they are on the list.

**Website:** [yoolab.dev/plugins/newsletter-bridge](https://yoolab.dev/plugins/newsletter-bridge/) · **Guide:** [yoolab.dev/docs/newsletter-bridge](https://yoolab.dev/docs/newsletter-bridge/)

- **Versions:** see [`CHANGELOG.md`](CHANGELOG.md). Tested with AcyMailing 11.3.1 (free) on WordPress 7.2, Joomla 6.2.2 and Joomla 5.4.12.
- **Needs:** YOOtheme Pro 5.0 (5.0.60 or newer), Yoolab Bridged Forms 0.7.1 or newer (tested with 0.11.0; 0.7.0 could subscribe an address without Gravity Forms' own checks), AcyMailing (the free edition is enough), PHP 8.4 or newer, and WordPress 7.2 or newer or Joomla 5.4.12 / 6.2.2 or newer.
- **Form plugins:** the ones Bridged Forms writes to: Gravity Forms, Contact Form 7, WPForms and, with Bridged Forms 0.11.0 or newer, the free Fluent Forms (WordPress); Convert Forms (Joomla).
- **Licence:** MIT. YOOtheme Pro, AcyMailing and the form plugins are not included; see `NOTICE`.

## Set it up

1. In AcyMailing, finish its first-run screen (it asks for the **sender address**) and create a list.
2. In the YOOtheme builder, open your **Form** element and add a field of type **Consent**. Say what it
   does in its label, for example "Send me the newsletter".
3. In that field, choose the list under **Newsletter**.
4. Optional: in the field that asks for the name, tick **Use as the newsletter subscriber's name**.
5. Save the layout.

The address comes from the form's first email field; if the visitor leaves it empty, nobody is subscribed. There is
nothing else to map. A name that could carry a message to a stranger (a link, an address, markup, a long number) stays
out of AcyMailing, because its confirmation email repeats the name.

## What happens when a visitor sends the form

| Visitor | Result |
|---|---|
| Did not tick the box, or ticked another one ("I accept the terms") | Not subscribed |
| New address | Subscribed; AcyMailing sends its confirmation email if your site asks for one (its default) |
| Waiting for confirmation | The email is sent again, at most once in 15 minutes |
| Already a confirmed subscriber, or left a list before confirming | AcyMailing's rule "who may change a subscription" decides. By default nobody can through a form, so someone who left is not signed up again by a stranger. The same rule stops a subscriber from joining a second list through a form |

The form itself is never affected: if AcyMailing is off or fails, the entry is saved as usual and the
visitor sees the usual message. The reason is written to the PHP error log, one JSON line per attempt
(`"plugin":"newsletterbridge"`), without the address.

## Privacy

- AcyMailing stores the address and the name, on your own site. This plugin keeps only a code made from the address with
  the site's secret key, for 15 minutes, so that the confirmation email is not sent again and again.
- The PHP error log never holds an address or a name.
- WordPress: a text to copy is under *Settings → Privacy → Policy Guide*.

## Updates

- **WordPress:** new releases appear on the plugins screen, like any other plugin's. WordPress asks GitHub for them, and
  installs a file only when it matches the checksum published with the release.
- **Joomla:** under *System → Update → Extensions*.
- To check where a file was built: `gh attestation verify <file> --repo yoolab-dev/yoolab-newsletter-bridge-for-yootheme-pro`
  (releases from 0.2.0 on).

## Good to know

- Forms saved before this plugin was installed need one more save after you choose the list.
- AcyMailing sends with its own mail settings, not through `wp_mail()`: an SMTP plugin does not cover it (WordPress).
- Joomla: install AcyMailing in the administrator, not with Joomla's command line. From there AcyMailing 11.3.1 does
  not create its own emails, so visitors are subscribed but never receive the confirmation. Installing it again in the
  administrator repairs that.
- Keep AcyMailing up to date: versions before 11.3.0 have published security flaws of their own.
- WordPress network (multisite): activate AcyMailing from Network Admin. Activated with WP-CLI, AcyMailing
  creates its tables on the main site only, and the other sites have no list to choose.
- A static copy of a WordPress site made with Bifrost works too. A form sent while WordPress is down is delivered
  later: the subscription and the confirmation email then carry the time of delivery.
- Not covered: Bridged Forms' embed mode and Bridged Form elements bound to a form made in the plugin.

## Layout

```
modules/newsletterbridge/            core: the two settings, consent, AcyMailing. No WordPress calls
modules/newsletterbridge-{wordpress,joomla}/  storage, resend limit and notices
build/{wordpress,joomla}/            plugin entry files (from the YOOtheme Starter Plugin, MIT; see NOTICE)
stubs/                               signatures for PHPStan of what no package has: YOOtheme Pro, AcyMailing, Bridged Forms
tests/Unit/ · tests/mutation/ · tests/e2e/   unit tests · are they any good? · five real sites
```

## Develop

Requires PHP ≥ 8.4 and Composer.

```bash
composer install
composer check                # Pint, PHPStan level 10, Pest; a deprecation or a notice fails the unit tests, on every PHP
composer mutate               # do the unit tests notice a wrong core? About 15 seconds, see below
bin/build.sh all 0.0.0-dev    # dist/: zips, update files, SBOM, SHA256SUMS
tests/e2e/lab/setup.sh        # five sites with YOOtheme Pro (needs its zips): WordPress, Joomla 6 and 5.4, two more on the newest PHP
tests/e2e/run.sh              # forms sent over HTTP and in a browser, then injected faults; PHP must report nothing about the plugin
tests/e2e/upgrade.sh          # published release → refused below the minimum → this one → a later one, through each CMS's updater
```

All commands are pinned to CPU cores 0-7 (`taskset`). End-to-end tests: [`tests/e2e/README.md`](tests/e2e/README.md).

PHPStan checks the code against the CMSs' own code, and a call to a function they have deprecated fails the check
(`phpstan/phpstan-deprecation-rules`). Signatures written by hand exist only for what no package has: YOOtheme Pro and
AcyMailing, which are not ours to ship, Bridged Forms' two payloads, and constants that each site sets itself (`stubs/`).

- **WordPress:** `php-stubs/wordpress-stubs`, generated from WordPress's code. Its version is the WordPress version.
- **Joomla:** `composer analyse` first runs `bin/joomla-source.sh`, which downloads the official packages once (58 MB, refused
  unless their SHA-256 is the one pinned in the script) and keeps their `libraries/` in `vendor/joomla-cms/` (70 MB).
  The Joomla code is checked twice: against the newest line (`phpstan.neon`) and against the oldest one supported
  (`phpstan.joomla5.neon`), so an API that only one of them has is found.
- **At a release:** `composer require --dev php-stubs/wordpress-stubs:<the WordPress version>`, and the version and checksum of
  each Joomla line at the top of `bin/joomla-source.sh`, which says where Joomla publishes them. That script, the mutation
  runner and the tests of the update notice are the same files in every Yoolab plugin, generated from one source.

**Mutation testing.** `composer mutate` changes the core and the update notice one detail at a time (`>` becomes `>=`, a
call is removed) and runs the unit tests against each of some 530 changes. The score is the share the tests noticed: 94 %
today, and a run below the minimum in `tests/mutation/settings` fails. When it falls, a change came without a test that
would notice it going wrong; the run names each change that got through. How to read it, and which ones are known to
stay: [`tests/mutation/README.md`](tests/mutation/README.md). It runs before every push of plugin code, and CI runs
it in its own job.

`bin/build.sh` builds the same bytes from the same commit. With uncommitted or untracked files in the tree it takes the
time of the build for the files and says so in one line; set `SOURCE_DATE_EPOCH` to choose the time yourself.

## Not affiliated

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with, endorsed by
or sponsored by YOOtheme GmbH or AcyMailing.

## License

MIT; see `LICENSE` and `NOTICE`.
