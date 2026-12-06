# Taxonomy Tidy 1.2.0 — Release QA

Prepared: 2026-12-06

## Scope

1.2.0 implements the reliability and scale items from `ROADMAP.md`. No feature
changes, no schema change (schema version stays `1.1.0`), and no change to the
plugin slug, text domain, options, hooks, or tables.

## Release artifact

- No install ZIP is committed. The GitHub Actions release workflow builds `taxonomy-tidy-1.2.0.zip` from the tagged commit, verifies its contents against the source, checks version parity, runs Plugin Check, and attaches the archive to the GitHub release.
- The WordPress.org publish workflow downloads that released archive instead of rebuilding it, verifies the version and that `tests/` and `docs/` are absent, then updates SVN `trunk` and `tags/1.2.0`.
- Contents of the archive: 14 install files under `taxonomy-tidy/` (main file, readme, license, uninstall, `includes/`, `assets/`).

## Verification performed in the working tree

- `php -l` on every tracked PHP file, including the test scripts: PASS on PHP 8.5.10.
- PHPCS 3.x with `WordPress-Extra` and `PHPCompatibilityWP` (`testVersion 7.4-`) from `composer.json` and `.phpcs.xml.dist`: 0 errors, 0 warnings on the shipped runtime.
- `node --check assets/js/admin.js` and `node --check tests/capture-screenshots.mjs`: PASS.
- `node tests/check-admin-css.mjs`: PASS — 174 rule blocks, 4px spacing, 11px type floor, no uppercase labels, no gradients/shadows/filters/animations, brand colors present, 782px breakpoint present.
- `node tests/check-readme.mjs`: PASS — header/constant/stable-tag parity, required sections, changelog order, five-tag limit, four screenshot files present.
- Workflow YAML and `.wp-env.json` parse with PyYAML/JSON.
- Full runtime suite executed on a real local WordPress 7.1.5 install (PHP 8.5, SQLite): `taxonomy-flows-smoke`, `admin-screens-smoke`, `routes-and-capabilities-smoke`, `uninstall-preserve`, and `uninstall-delete` all PASS.
- The four listing screenshots were captured from that install by `tests/capture-screenshots.mjs` driving the real admin UI (scan, batch review with a 301 redirect, applied batch in Activity, Settings).
- Static review of every entry point (admin-post handlers, the front-end 404
  route handler, `init` schema hook, uninstall): no new unauthenticated path,
  every mutation still rechecks taxonomy capabilities inside `Audit`.
- Dead code removed: `.tt-review-form` selectors (no markup remained) in CSS and JS.
- Version parity in the working tree: plugin header `1.2.0`, `TAXONOMY_TIDY_VERSION` `1.2.0`, readme `Stable tag` `1.2.0`.

## Verification that runs in CI before publishing

The `Plugin checks` workflow runs on push and must be green on the exact tagged
commit:

- PHP syntax on 7.4 and 8.5.
- PHPCS (`WordPress-Extra` plus PHP 7.4 compatibility).
- Plugin Check in strict mode against a clean build directory.
- JavaScript syntax, admin CSS rules, and readme validation.
- `wp-env` integration on the current WordPress release and on WordPress 6.4, with MySQL/MariaDB:
  - `taxonomy-flows-smoke.php`: duplicate/empty detection, reviewed merge, rollback with original term IDs and assignments, and the workload guard.
  - `admin-screens-smoke.php`: Dashboard, Activity, Settings, merge preview, and bulk preview render with escaped hostile term names and no plugin PHP diagnostic.
  - `routes-and-capabilities-smoke.php`: path normalization, 301/Gone rule lifecycle, subscriber denial, default-term protection, rename round trip, bulk removal round trip, and the export contract (no snapshot leakage, stable pagination).
  - `uninstall-preserve.php` and `uninstall-delete.php`: default uninstall keeps tables and options; opt-in uninstall removes them.
- `Listing screenshots` captures the four 1600px screenshots from a real wp-env install and uploads them as an artifact.

The publish workflow only runs after the GitHub release exists for the version,
which the release workflow creates only after this workflow passes.


## GitHub Actions evidence

- **Plugin checks** on `edc8e74`: [run 47654451581](https://github.com/shahidirfan100/taxonomy-tidy/actions/runs/47654451581) — PHP 7.4/8.5 syntax, PHPCS, static checks, strict Plugin Check, WordPress latest integration, and WordPress 6.4 integration all succeeded.
- **Listing screenshots** on `edc8e74`: [run 47654451671](https://github.com/shahidirfan100/taxonomy-tidy/actions/runs/47654451671) — captured the four PNGs from a real wp-env install with Playwright; those artifact files are the committed `wordpress-org-assets/screenshot-1..4.png`.
- The captures hide the WordPress admin bar/footer, disable admin view transitions, and size the viewport to the page, so there is no cross-fade ghosting and no white strip beside the fixed menu. Seeding removes leftover test terms and resets the audit tables, so the Activity screen shows only the demo merge.

## Release notes for users

See the 1.2.0 changelog in `readme.txt`. The one behavior change is the default
20,000-assignment limit per reviewed change, documented in the upgrade notice.
