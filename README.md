# google-indexing-status-checker: WordPress Index Status Plugin, Honest Limits

A WordPress plugin that shows Google indexing status inside the dashboard: an Index Status column in the posts list, an editor meta box, status filter links, bulk queueing, WP Cron background checks and a dashboard widget, all fed by the official Google Search Console URL Inspection API with a service account. One property only, not multiple domains.

Write-up with honest limits: https://muhammadrauf.com/google-indexing-status-checker-wordpress-plugin/

## Honest scope

- Credit: read only Search Console scope, hand signed RS256 JWT with no Composer dependency, token cached 55 minutes, fifteen coverage states mapped with a verdict fallback, a 429 pauses the queue for an hour, a 403 clears the cached token, queue cooldown and deduplication, nonce and capability checks on settings and every AJAX action, escaped output, and an uninstall that drops the queue table, meta, options and cron hooks.
- The settings tabs eat each other. The form only renders the active tab fields, but the save handler rewrites every setting with defaults for anything missing. Saving the Schedule tab clears the Search Console property and resets batch size, cooldown, daily limit and post types, verified by simulating the handler. Saving the General tab disables auto check and resets the schedule to daily, verified. Configure once on the General tab and avoid saving from the Schedule tab until this is fixed.
- The service account JSON, private key included, is stored unencrypted in the WordPress options table with no autoload flag and no warning. Use a dedicated read only service account, and treat every database backup as containing a Google credential. A JSON file holding a bare number, string or boolean passes the null check and fatals against the array typed validator, verified. The token address inside the JSON is never checked against Google.
- The daily API counter never resets under regular use. Every increment rewrites the transient with a fresh 24 hour expiry, so the count climbs until the plugin sits idle for a full day, verified over ten simulated days. Connection tests and failed requests are not counted, and the counter update is not atomic.
- The queue processes one batch per hour, ten URLs by default, about 240 checks a day, verified arithmetic, whatever the daily limit says. There is no atomic claiming, so overlapping cron runs can double process, and a row stuck in processing after a crash can never be requeued. Done and failed rows are never pruned. Enqueue all loads every published post ID at once.
- Every AJAX action requires manage_options, but the meta box and list column show Check Now buttons to editors and authors who will only get a permissions error. Manual checks also inspect drafts and private posts. Bulk actions and filters are hardcoded to posts and pages even when custom post types are tracked, and sorting by status hides never checked posts.
- Dashboard counts and the trend line measure different things, the trend can record duplicate dates, Chart.js loads from a CDN with no integrity hash, last crawl and fetch state are never stored, and the canonical shown can simply be the inspected address itself.
- Identity placeholders remain: plugin header author and address are placeholders, readme contributor is a placeholder, five listed screenshots do not exist, header says PHP 7.4 while the code needs PHP 8, and the licence story differs across plugin header, readme and LICENSE file.

## Installation

```bash
git clone https://github.com/muhammadrauf786/google-indexing-status-checker.git
cd google-indexing-status-checker
```

Copy the folder into a WordPress plugins directory and activate it. WordPress 6.0 or higher and PHP 8.0 or higher in practice. Create a dedicated Google Cloud service account, enable the Search Console API, add its email as a reader on your property, upload the JSON key in plugin settings and enter the property. Read the settings tab warning above before saving anything.

## Testing

Checked 28 December 2026. There is no test suite, no Composer file and no PHPUnit configuration, and PHP is not available in the checking environment, so no PHP was executed and no WordPress site, Search Console property or service account was touched. The admin JavaScript passes a syntax check. Verified claims come from simulating the settings save defaults per tab, the counter expiry arithmetic, default queue throughput and the JSON scalar validation path. The rest is a static trace.

## Build order

1. Fix the settings save so each tab only updates its own fields.
2. Encrypt the service account key at rest, keep it out of autoloaded options, validate key parsing and token address, and warn about dedicated read only accounts.
3. Replace the sliding counter with a dated, atomic counter that counts tests and failures.
4. Atomic queue claiming, stale processing recovery, pruning, and oldest first auto enqueue with a cap.
5. Honest throughput defaults and a visible checks per day figure.
6. Align capabilities with the buttons, skip drafts and private posts, extend bulk and filters to tracked types, keep unchecked posts visible when sorting.
7. Store crawl and fetch details, stop presenting the inspected address as a Google canonical, bundle or drop Chart.js, guard trend dates.
8. Real author, plugin address, PHP requirement, screenshots and one licence story. Add stubbed WordPress tests.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Keep honest limits explicit in any change, and never commit a real service account JSON, private key or Search Console data.

## License

MIT, see [LICENSE](LICENSE). The existing licence holder line is unchanged. Note the plugin header and readme text file currently state GPL, which should be reconciled.
