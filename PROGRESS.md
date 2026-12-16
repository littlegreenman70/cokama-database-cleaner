# Progress

## 2026-11-29

- Repo: https://github.com/littlegreenman70/iworksie-database-cleaner (public)
- PR: https://github.com/littlegreenman70/iworksie-database-cleaner/pull/1 OPEN, not merged
- Final commit: `a0b2a1a3ce28546e0e756a61b296e5e2aed4d0bc`
- CI: all 10 jobs green (PHP 8.3 quality, Integration, Plugin Check, PHP 7.4 syntax, Smoke 7.4/8.0/8.1/8.2/8.3/8.4)
- Local: lint 12 files, PHPStan OK, unit 7/17, integration 2/25
- Plugin Check on unzipped shipped zip: 0 errors, 0 warnings. SHA-256 `51f0fb795027b2efa53a79ca2c888f4ce8085e85487784c722c0bae2cf35a0e6`
- Zip in `~/Downloads/iworksie-database-cleaner.zip` (same SHA). Installed 1.0.0 on www.iworks.new from zip, no `.git`
- Playwright screens in `~/Downloads/iworks-new-plugins/screens/iworksie-database-cleaner/`
- Home headers/robots unchanged after activation (Date only). debug.log mtime still 29 Nov 2026 19:05:25 GMT

## 2026-11-30 (1.0.1 review fixes)

- Starting code-review fix pass on branch `claude/iworksie-database-cleaner-1.0.0` / PR #1.
- Live iworks.ie will not be touched. Target version 1.0.1. PHP 7.4.
- Fixes 1–10 in tree: cursor deletes, term-rel safety, network guards, confirmed cap, SQL related rows, AJAX counts, uninstall/schedule, L1–L9, docs, tests + multisite CI.
- Local: `composer lint` clean, PHPStan OK, PHPCompatibilityWP `7.4-` 12/12, unit 10/31, integration 12/74 single-site (2 skipped), 12/84 multisite.
- Plugin Check on installed unzipped zip: `Success: Checks complete. No errors found.`
- Zip SHA-256 `d17f186c85c2ed0ab75b571234dfc1e2f03e96e92fdaeffdb02880079ed9135d` (Downloads matches `build/`).
- Installed 1.0.1 on www.iworks.new from that zip, no `.git`. Spin: 600 orphaned timeout rows removed, 0 remain.
- Screens: `~/Downloads/iworks-new-plugins/screens/iworksie-database-cleaner/1.0.1/`
- PR #1 not merged. Live iworks.ie not touched.

- Prompt 13: version aligned to 1.2.19 with the rest of the iWorks.ie suite. No functional changes.
- Added `== Screenshots ==` captions for wordpress.org assets.

## v1.2.20 Cokama rename (2026-12-01 Europe/Dublin)

- Renamed to Cokama Database Cleaner (`cokama-database-cleaner`, `COKAMA_DC_`, `cokama_dc_`).
- Shared core 1.3.0 (`cokama/tools-core`).
- Path helpers use WordPress directory APIs. Output escaped late.

## 2026-12-01 (Prompt 15 follow-up)

- Require tagged `cokama/tools-core` ^1.3 so CI can resolve the renamed core on GitHub main.

## Prompt 15: translation pass (2026-12-15)

- Every PHP, JS and user-facing literal wrapped with gettext functions using the literal `cokama-database-cleaner` domain, with `/* translators: */` comments and numbered placeholders where needed.
- `languages/cokama-database-cleaner.pot` regenerated after the core domain rewrite so it includes bundled core strings.
- Draft `de_DE`, `fr_FR`, `es_ES`, `it_IT`, `nl_NL` `.po`, `.mo` and JS `.json` files added; `bin/build-i18n.sh` and `bin/build.php` include `languages/` in builds.
- `bin/check-i18n.sh` added and wired into CI; readme changelog and translate.wordpress.org FAQ entry added under 1.2.21.
- Translation proof PHPUnit integration test added; quick targeted run passed. Next: nightly review (full PHPUnit, Playwright, screenshots, local smoke, Plugin Check, zip build, CI checks).
