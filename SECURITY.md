# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting: "Security" tab, then "Report a vulnerability".
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro, Yoolab Bridged Forms and AcyMailing versions, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes. Update before you report, if you can.

## Scope notes

- **What the plugin promises:** nobody is subscribed without ticking the box the site owner connected to
  a list. A way around that is in scope.
- **No endpoint of its own.** It acts only after Yoolab Bridged Forms reports a submission that the form
  plugin accepted; spam protection and rate limits are theirs.
- **An address typed into a public form proves nothing.** An existing subscriber's name is never changed,
  and AcyMailing's own rule decides whether their subscription may change. One address gets at most one
  confirmation email from this plugin in 15 minutes, also when many requests arrive at once (on PostgreSQL such a burst
  may send a few). Only the form's first email field counts.
- **The confirmation email repeats the name**, so a name that could carry a message (link, address, markup, line break,
  long number) is left out. Short plain text cannot be told from a name.
- **Data:** which form subscribes to which list is stored in one WordPress option or one Joomla table, and is never in the page.
  Subscribers are stored by AcyMailing only. The log holds ids and outcomes, never an address, a name or an
  error message. The plugin sets no cookies and makes no external requests.
- **Confirmation (double opt-in)** is AcyMailing's setting. This plugin does not change it.
