# Security Policy

Supported version: v0.1.0, the initial public release.

Known limits: the service account private key is stored unencrypted in the WordPress options table, saving one settings tab overwrites values from the others, and the daily API counter does not reset under regular use. Use a dedicated read only service account, protect database backups, and rotate the key if a backup or database copy may have leaked.

Report vulnerabilities through the repository issue tracker without sensitive details, or contact the maintainer through his public profile. Never paste a service account JSON into an issue.
