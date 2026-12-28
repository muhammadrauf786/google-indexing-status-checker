# Contributing

Thanks for your interest in the google-indexing-status-checker plugin.

## Setup

- WordPress 6.0 or higher, PHP 8.0 or higher
- A disposable test site and a dedicated read only service account, or stub the WordPress and HTTP layers in tests
- Invented properties and URLs in tests, no real Search Console data
- Never commit a service account JSON or private key

## Pull requests

- Explain what changed and how it was tested
- Cover settings saves per tab, counter reset, queue claiming and capability checks
- Keep honest limits explicit, especially anything touching credentials or quota
