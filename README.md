# Taxonomy Tidy

Taxonomy Tidy is a preview-first WordPress term cleanup plugin. It scans registered taxonomies for empty terms, repeated labels, and formatting variants; previews impact; records changes locally; and offers a guarded rollback.

## Safety model

- Scans are read-only and scoped to taxonomies available to the current user.
- Every change requires a separate preview and a checked confirmation.
- Select multiple duplicate groups or empty terms and inspect one consolidated impact preview before applying a batch.
- The preview is fingerprinted and rejected if its source assignments or hierarchy changes before application.
- A durable audit record is written before each mutation.
- One reviewed change may alter up to 20,000 object assignments by default. Larger changes are refused before anything is touched; raise the limit with the `taxonomy_tidy_max_batch_assignments` filter.
- Each batch can be rolled back together; interrupted partial batches retain an Activity recovery action.
- Merges add the chosen canonical term before deleting the source, which avoids a default category being inserted during category cleanup.
- Merge redirects are optional, same-site 301 rules; removed empty-term archives return HTTP 410 Gone. Both URL rules are removed when the associated operation is rolled back.
- Rollback restores saved term and taxonomy IDs, metadata, relationships, and parent links. It refuses a conflicting reused ID.
- All data remains local to the current site; no analytics, accounts, or remote services are used.

## Supported operations

- Merge all non-canonical terms in selected duplicate groups into the chosen term in the same taxonomy.
- Remove multiple empty terms in one reviewed batch.
- Rename a term after reviewing affected objects and its prospective archive URL.
- Remove a term only when its assignment table is empty.
- Export the audit summary to CSV or JSON.

Similarity detection compares case-, accent-, whitespace-, and punctuation-normalized labels. It does not infer typos.

## Development

The plugin uses WordPress APIs, core admin libraries, PHP 7.4+, and per-site audit tables. Start with `taxonomy-tidy.php`; implementation is in `includes/`. WordPress.org listing assets are prepared separately from the install ZIP.

- Code standards: `composer install` then `vendor/bin/phpcs` (WordPress-Extra plus PHP 7.4 compatibility).
- Runtime checks: `npm install --global @wordpress/env`, `wp-env start`, then run each `tests/*.php` file with `wp-env run cli wp eval-file "/var/www/html/wp-content/plugins/taxonomy-tidy/tests/<file>.php"`.
- Static checks: `node --check assets/js/admin.js`, `node tests/check-admin-css.mjs`, `node tests/check-readme.mjs`.
- Listing screenshots: `npm ci && npx playwright install chromium`, seed with `tests/screenshot-data.php`, then `WP_URL=http://localhost:8888 node tests/capture-screenshots.mjs`. The `Listing screenshots` workflow does the same on GitHub and uploads the PNGs.

## License

GPL-2.0-or-later.

## Release files

- Release packages are built, verified, and attached by the GitHub Actions release workflow; no build output is committed to the repository.
- Next-release plan: [ROADMAP.md](ROADMAP.md).
- Audit, release QA, and product plan: [docs/](docs/).
- WordPress.org listing graphics and real admin screenshots: [wordpress-org-assets/](wordpress-org-assets/).
- The install ZIP intentionally contains only the plugin files; the listing assets and release documents stay outside it.
