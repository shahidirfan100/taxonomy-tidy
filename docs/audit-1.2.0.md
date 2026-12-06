# Taxonomy Tidy 1.2.0 — Audit report

Date: 2026-12-06. Reviewed revision: `d2ecbe1` (v1.1.1) with all shipped runtime
files read in full: `taxonomy-tidy.php`, `uninstall.php`, `includes/*`, admin CSS/JS.
No live WordPress, MySQL, Docker, or WP-CLI was available, so runtime checks are
delegated to CI; static findings below are all reproduced from source.

## Confirmed findings

| # | Area | Finding | Status |
|---|---|---|---|
| 1 | Security (low) | Admin notices were rendered from the `notice` query argument, so any crafted link could show an arbitrary "success" notice to an administrator. Escaped, so not XSS — a spoofing/phishing vector. | Fixed: notices are a 5-minute, per-user transient referenced by an opaque `notice_token`. |
| 2 | Security (rejected) | Top-level menu and Activity use the `read` capability. Reviewed: every scan, preview, apply, and rollback call re-checks the taxonomy's own `manage_terms` / `edit_terms` / `delete_terms` capabilities in `Taxonomy_Service::get_authorized()`, so no subscriber can read or change terms. | No change; documented so reviewers do not misread it as missing authorization. |
| 3 | Security (rejected) | Batch rollback is available to any user holding the taxonomy's edit/delete caps, not only the batch owner. | No change: same capability class, and the audit trail names the acting user. |
| 4 | Data safety | No ceiling on affected assignments per reviewed change. A merge of a very large term could exceed the request limit mid-batch; the batch is recoverable but left partially applied. | Fixed: filterable 20,000-assignment limit enforced before the audit row and again before mutation. Nothing changes when exceeded. |
| 5 | Performance | `save_relationship_snapshot()` ran one `SELECT` per affected object (N+1). | Fixed: one membership query per 500 objects. |
| 6 | Performance | Scan used `LIMIT/OFFSET` paging, re-reading rows as it advanced. | Fixed: keyset cursor on `(name, term_id)`. |
| 7 | Performance | Activity loaded 50 batches with no older-page path; export loaded every batch, operation, and snapshot into memory. | Fixed: keyset Activity paging and page-by-page streamed CSV/JSON. |
| 8 | Availability | A failed `dbDelta` upgrade was retried on every request, including front-end. | Fixed: hourly retry throttle, schema check limited to admin/cron, and an actionable admin notice when tables are missing. |
| 9 | Performance | Front-end requests paid an extra `get_option` for the schema version on every page. | Fixed: the upgrade check is registered only in admin and cron. Front-end reads the option only on a 404. |
| 10 | Correctness (copy) | Every empty term claimed "Archive returns 410 Gone", including taxonomies with no public archive, where no route is saved. | Fixed: copy is conditional on a public taxonomy. |
| 11 | Dead code | `assets/js/admin.js` and `assets/css/admin.css` still handled a `.tt-review-form` merge form that no longer exists. | Removed. |
| 12 | UI / a11y | 10px uppercase micro-labels and uppercase table headers contradict WordPress admin conventions; several tables lacked `scope="col"`; 54 spacing declarations sat off the 4px grid. | Fixed: sentence case, 12px minimum for labels, weights capped at 600, scopes added, spacing normalized to the 4px grid, count pill replaced with quiet text. Enforced by `tests/check-admin-css.mjs`. |
| 13 | Code standards | The shipped runtime had not been checked against WordPress-Extra; the first run found 8 errors and 4 warnings (inline keyed arrays, alignment, one missing translators comment). | Fixed; `phpcs` with WordPress-Extra and PHPCompatibilityWP (7.4+) now reports 0 errors and 0 warnings, and runs as a CI gate. |

## Dashboard audit

- Typography: one system font stack, labels at 11px or larger, sentence case, weights 400–600, no webfonts, no italic, no negative tracking on small text.
- Spacing: every padding, margin, and gap value is a multiple of 4 after normalization; grouping follows the WP admin rhythm rather than a decorative card scale.
- Layout: content capped at 1180px, tables scroll inside their wrapper, breakpoints at 782px and 520px, no horizontal page scroll.
- States: visible focus rings, disabled review buttons, empty states for every list, reduced-motion handling; color is never the only status signal (status text and labels are present).
- CSS defects: dead merge-review selectors removed, braces balanced, no gradients, glows, decorative shadows, filters, or animations.

No SQL injection, XSS, CSRF, open redirect, SSRF, privilege escalation, or
unauthenticated mutation path was found. All dynamic SQL uses `$wpdb->prepare()`
with `%i`/`%d`/`%s`; every state change has a nonce; every output is escaped; all
redirects use `wp_safe_redirect`. The 404 route handler is read-only, GET/HEAD
only, same-site only, and skips rows whose source term still exists.

## Performance changes (static query counts, no timing claims)

- Snapshot of a merge with 5,000 assignments: 5,000 membership queries → 10.
- Scan of 50,000 terms: 100 offset queries re-reading 100 × 50,000 rows → 100
  keyset queries reading each row once.
- Activity first paint: unchanged at 50 batches; older pages are now reachable.
- Export of 10,000 batches: one unbounded result set → 200 bounded pages.

## Needs validation (CI covers it, this machine cannot)

- Runtime behavior on WordPress 6.4 and the current release with MySQL/MariaDB. The full suite passes locally on WordPress 7.1.5 with SQLite; the `integration` job in `Plugin checks` repeats it on both cores against MariaDB. PHP 7.4 is covered by syntax and compatibility sniffs, not by a runtime install.
- Benchmarks at 1k / 10k / 50k terms to confirm the scan cursor and choose a real workload budget instead of the current 20,000 default.
- Real HTTP responses for 301/Gone. Route rows and their removal on rollback are tested; the response itself is not exercised from the CLI.

## Accepted risks

- After a plugin update, saved 404 routes are ignored until an administrator
  loads wp-admin once (the schema version check now runs there).
- Restoring a term writes exact rows into `wp_terms`, `wp_term_taxonomy`, and
  `wp_term_relationships`. This is required for ID-preserving rollback and only
  runs from the plugin's own snapshot rows after capability checks.
- The 20,000-assignment default may refuse a legitimate very large merge; the
  filter exists, and the error explains the limit.

## Not changed on purpose

- Plugin slug, text domain, option names, hooks, table schema, and brand colors.
- The existing WordPress-native UI, vanilla admin JS, and green brand colors.
- Automatic cleanup, fuzzy matching, and cross-taxonomy operations (see `ROADMAP.md`, "Won't do").
