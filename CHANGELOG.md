# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [0.2.0] - unreleased

### Security

These affect 0.1.0. An attacker needs nothing but a public form with the newsletter box.

- **A stranger could send their own text to anyone, in an email from your site.** AcyMailing greets with the name, in
  the subject too, and its confirmation email goes to whatever address was typed. A name that holds a link, an email
  address, markup, a line break or a long number is now left out, and a name is cut at 80 characters. The form entry
  keeps what was typed.
- **Somebody else's address could be subscribed.** With the first email field left empty, the next one was used, for
  example "Email of a friend". Now only the first email field counts, as documented.
- **Someone who had left before confirming could be signed up again by a stranger**, and got the confirmation email
  again. AcyMailing's rule "who may change a subscription" now decides for them too, and for a subscriber you switched off.
- **Many requests at the same moment** could send several confirmation emails to one address, and on WordPress a double
  click could write the address and the name to the PHP error log. Requests for one address now wait for each other.

### Fixed

- A name longer than 255 characters no longer costs the subscription.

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
