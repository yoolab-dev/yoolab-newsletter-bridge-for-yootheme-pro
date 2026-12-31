# Yoolab Newsletter Bridge for YOOtheme Pro

Let the visitors of a form built with [Yoolab Bridged Forms](https://github.com/yoolab-dev/yoolab-bridged-forms-for-yootheme-pro)
join your newsletter: they tick a box, and they are on the list.

**Website:** [yoolab.dev/plugins/newsletter-bridge](https://yoolab.dev/plugins/newsletter-bridge/) · **Guide:** [yoolab.dev/docs/newsletter-bridge](https://yoolab.dev/docs/newsletter-bridge/)

- **Versions:** see [`CHANGELOG.md`](CHANGELOG.md). Tested with AcyMailing 11.3.1 (free) on WordPress 7.2 and 6.7.12, Joomla 6.2.2 and Joomla 5.4.12.
- **Needs:** YOOtheme Pro 5.0 (5.0.60 or newer), Yoolab Bridged Forms 0.7.1 or newer (tested with 0.8.0 and 0.9.0; 0.7.0 could subscribe an address without Gravity Forms' own checks), AcyMailing (the free edition is enough), PHP 8.4 or newer, and WordPress 6.7 or newer or Joomla 5.4.12 / 6.2.2 or newer.
- **Form plugins:** the ones Bridged Forms writes to: Gravity Forms, Contact Form 7, WPForms (WordPress); Convert Forms (Joomla).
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
stubs/                               signatures for PHPStan only
```

## Develop

Requires PHP ≥ 8.4 and Composer.

```bash
composer install
composer check                       # pint --test, phpstan (level 10), pest
bin/build.sh all 0.0.0-dev           # dist/: zips, update files, SBOM, SHA256SUMS
```

End-to-end test: [`tests/e2e/README.md`](tests/e2e/README.md).

## Not affiliated

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This project is not affiliated with, endorsed by
or sponsored by YOOtheme GmbH or AcyMailing.

## License

MIT; see `LICENSE` and `NOTICE`.
