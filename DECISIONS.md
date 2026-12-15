# Decisions

| Date (Europe/Dublin) | Decision | Reason |
|----------------------|----------|--------|
| 2026-12-01 | Rename to Cokama Database Cleaner 1.2.21 (`cokama-database-cleaner`). | wordpress.org pending review: iWorks.ie overlaps another publisher. |
| 2026-11-29 | Prefix `iwiedc` / `IWIEDC`, namespace `IWorksIE\DatabaseCleaner` | Prompt 12. |
| 2026-11-29 | No custom table in 1.0.0 | Scan and log fit in options; uninstall then has no table to drop. |
| 2026-11-29 | No `OPTIMIZE TABLE` in 1.0.0 | It locks tables on shared hosting. Overhead is report-only. |
| 2026-11-29 | SQL download is an undo file, not a full backup | Prompt: default is download first, after a real database backup. |
| 2026-11-29 | Rate link still points at wordpress.org/plugins/iworksie-database-cleaner/ | Matches the rest of the suite footer. Not submitted from this work. |
| 2026-11-29 | Tested up to 7.1 | Latest WordPress tag is 7.1.5. |
| 2026-11-29 | Network activation runs install for each site | Version option only; installing still deletes nothing. |
| 2026-11-30 | Expired transients are deleted with prepared `DELETE` of both timeout and value rows, then `wp_cache_delete()` in the `options` group | `delete_transient()` skips `wp_options` when an object cache is active, so the old loop never finished. |
| 2026-11-30 | On multisite, orphaned user meta and expired site transients are network-admin on the main site only | `wp_users`, `wp_usermeta` and `wp_sitemeta` are shared. `manage_options` is not enough. |
| 2026-11-30 | Weekly schedule is expired transients, expired oEmbed, and spam older than 15 days only | Those are the low-risk categories. A weekly run will not start while a manual job is unfinished. |
| 2026-11-30 | A category stops if a batch removes 0 rows, or if the live count exceeds the confirmed count plus 10% (minimum 10 rows) | Stops infinite loops and deletes the user did not confirm. |
| 2026-11-30 | Bump plugin and `Installer::VERSION` to 1.2.19 | Align with the suite. No functional changes. |

## Prompt 15: translation pass (2026-12-15)

- Shipped draft translations for de_DE, fr_FR, es_ES, it_IT and nl_NL; Irish (ga_IE) excluded for v1. Every .po header carries `X-Generator: Cokama draft` and a translator comment asking for a native speaker review.
- Core text domain is the literal `cokama-tools-core` in `cokama-tools-core` source; the build/Strauss post-step rewrites it to the plugin slug in bundled `vendor-prefixed`, so the plugin POT includes core strings and core strings translate under the plugin domain.
- Free wordpress.org plugins do not call `load_plugin_textdomain()`; `Domain Path: /languages` is kept. JavaScript uses `wp.i18n`, `wp_set_script_translations()` and `wp i18n make-json --no-purge`.
- `bin/check-i18n.sh` skips `build/` artifacts so prebuilt bundles are not scanned as source.
- Version stays 1.2.21, Stable tag unchanged. No zip built or replaced, no SVN commit and no wordpress.org submission in this prompt.
- `cokama-database-cleaner` had a stale `.pot` from an earlier regeneration; regenerated and committed with this pass.
