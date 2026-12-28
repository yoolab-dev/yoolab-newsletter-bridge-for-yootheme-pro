# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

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
