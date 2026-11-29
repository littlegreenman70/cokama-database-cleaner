# Decisions

| Date (Europe/Dublin) | Decision | Reason |
|----------------------|----------|--------|
| 2026-11-29 | Prefix `iwiedc` / `IWIEDC`, namespace `IWorksIE\DatabaseCleaner` | Prompt 12. |
| 2026-11-29 | No custom table in 1.0.0 | Scan and log fit in options; uninstall then has no table to drop. |
| 2026-11-29 | No `OPTIMIZE TABLE` in 1.0.0 | It locks tables on shared hosting. Overhead is report-only. |
| 2026-11-29 | SQL download is the recommended undo | Prompt DC4: default and recommended is download first. |
| 2026-11-29 | Capability is `manage_options` even on multisite | Prompt: every screen and AJAX handler checks `manage_options`; works per site. |
| 2026-11-29 | Rate link still points at wordpress.org/plugins/iworksie-database-cleaner/ | Matches the rest of the suite footer. Not submitted from this work. |
| 2026-11-29 | Tested up to 7.1 | Latest WordPress tag is 7.1.5. |
| 2026-11-29 | Network activation runs install for each site | Version option only; installing still deletes nothing. |
| 2026-11-29 | Expired transients deleted with `delete_transient()` per row, not `delete_expired_transients()` | The core helper is all-or-nothing; DC5 requires batches of 500. |
