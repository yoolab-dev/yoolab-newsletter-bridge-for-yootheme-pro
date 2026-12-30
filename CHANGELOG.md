# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [0.3.0] - 2026-12-30

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- Joomla's list of updates marks releases that fix a security flaw.
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

### Added

- WordPress: a suggested text for your privacy policy, under *Settings → Privacy → Policy Guide*.

## [0.2.0] - 2026-12-29

**This version needs PHP 8.4 or newer.** On Joomla, look under *System → System Information*; on WordPress, under
*Tools → Site Health → Info → Server*. With PHP 8.3, ask your host to switch the site to 8.4 first. Until then your site
stays on 0.1.1, which keeps working but gets no more updates, security fixes included.

### Changed

- **PHP 8.4 or newer is required** (it was 8.3). Neither CMS installs this version on an older PHP.
- Yoolab Bridged Forms 0.7.1 or newer is asked for, and the administrator is told when an older one is active: 0.7.0
  could pass on addresses that Gravity Forms had not checked. Take the latest one: 0.7.2 and later close flaws of its own.

### Added

- **Notice of new versions on WordPress.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or nothing
  is installed. Versions 0.1.0 and 0.1.1 do not look for updates: on WordPress install this one by hand, once. Joomla
  already shows new releases.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format).

### Fixed

- **A fault in the plugin or in AcyMailing no longer reaches the visitor or the page**: a damaged table, an interrupted
  update, a warning printed in the middle of the form's answer. The form is sent as usual, nobody is subscribed, and the
  PHP error log gets one line without personal data. The administrator is told when the plugin cannot start or
  AcyMailing does not answer. Running out of memory or time cannot be caught this way.
- With double opt-in switched off, a new visitor who ticked two newsletter boxes joined only the first list.
- Joomla: saving a form replaces its settings in one step, so a sign-up in the same moment cannot miss them.

## [0.1.1] - 2026-12-29

### Security

**Who is affected:** every site that runs 0.1.0 and has a public form with the newsletter box. Whoever can open the form
could do the following, without an account. No subscriber data could be read.

- **Your site could send a stranger's text to anyone.** AcyMailing repeats the visitor's name in its confirmation email,
  which goes to the address typed in the form. Someone could write an advert or a link where the name belongs, and your
  site would mail it. A name that holds a link, an email address, markup, a line break or a long number is now left out
  of AcyMailing. The form entry keeps what was typed.
- **Somebody else's address could be subscribed.** When the first email field was left empty, the next one was used, for
  example "Email of a friend". Now only the first email field counts, as documented.
- **Someone who had left a list before confirming could be signed up again by somebody else**, and got the confirmation
  email again. AcyMailing's setting "who may change a subscription" now protects them too, and subscribers you switched
  off.
- **The same form sent many times at once** could send several confirmation emails to one address. On WordPress it could
  also write the address and the name to the PHP error log. Requests for one address now wait for each other. On a Joomla
  site with PostgreSQL there is no such wait, so a few emails may still go out.

**What to do:** update. On Joomla: *System → Update → Extensions*. On WordPress: download the zip and upload it under
*Plugins → Add New*, because this plugin does not announce updates there yet. Your settings stay. If you cannot update
now, deactivate the plugin: your forms keep working, but nobody joins the newsletter through them. On WordPress, look in
the PHP error log for lines with "WordPress database error" and `acym_user`: they may hold addresses.

### Fixed

- A very long name (more than 255 characters) no longer costs the subscription: it is cut at 80 characters.

## [0.1.0] - 2026-12-28

### Added

- First version, for WordPress and Joomla, with AcyMailing.
- A **Newsletter** setting on the Consent field of a Yoolab Bridged Forms form: visitors who tick the box are
  subscribed to the chosen AcyMailing list.
- A Text or Name field can be used as the subscriber's name.
- Notices in the admin when Yoolab Bridged Forms, AcyMailing or its sender address is missing.
- German, Spanish, French and Brazilian Portuguese.

### Good to know

- Double opt-in and "who may change a subscription" stay AcyMailing's decision: with its defaults a new address has
  to confirm, and nobody can sign up again someone who left.
- An address gets at most one confirmation email in 15 minutes. Addresses are never written to the log.
- Needs Yoolab Bridged Forms 0.7.0 or newer, YOOtheme Pro 5.0.60 or newer and PHP 8.3 or newer.
- Tested with AcyMailing 11.3.1 (free): on WordPress 7.2 with Gravity Forms 3.2.2, Contact Form 7 6.2.7 and
  WPForms Pro 2.0.5.3 and Lite 2.0.6, a network of two sites and a static copy of the site; on Joomla 6.2.2 and
  5.4.12 with Convert Forms 5.2.7 (free). Not tested: a static copy of a Joomla site, PostgreSQL.
