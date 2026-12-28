# Roadmap

## WordPress.org priorities for 12 December 2026

GitHub readme stable tag **1.2.1**. [Directory snapshot](https://wordpress.org/plugins/taxonomy-tidy/) **1.2.1**, fewer than 10 active installations.

Show agencies the relationships that will change and how to recover a reviewed batch. Automatic tagging serves a different user need.

### Alternatives a user might consider

| Directory listing | Documented workflow | Active installs |
| --- | --- | --- |
| [Listing](https://wordpress.org/plugins/term-management-tools/) | Term Management Tools offers bulk merging and hierarchy changes. | 10,000+ |
| [Listing](https://wordpress.org/plugins/simple-tags/) | PublishPress Taxonomies covers management, automatic tagging and taxonomy organization. | 40,000+ |

These are published descriptions and rounded install bands observed on the review date. They do not measure search position or comparative performance.

### Next two decisions

1. **First release check** — Build a read-only rollback preview before expanding bulk operations. Compare the proposed relationship counts with the restored snapshot. Require intervening edits to be identified before confirmation.
2. **Next milestone** — Measure 1,000, 10,000 and 50,000 terms while respecting the 20,000-assignment limit. Test a hierarchical category and a custom taxonomy. Check redirects after recovery.

### Listing experiment

- **Proposed short description** — Preview duplicate tags and empty categories, review affected content and restore a cleanup batch from local history.
- **First screenshot** — Use two similar tags on overlapping posts. Show the unique affected count, merge preview and Activity entry in sequence.
- **FAQ to answer** — What happens if someone edits a term after the merge?

Record the first 20 WordPress.org results for “WordPress merge duplicate tags undo” in the same locale each week for eight weeks. Record absence as outside the first 20. Keep the slug fixed. Compare four weeks before and after the description change, log release dates and track the public install band. Treat 10+ active installs as a planning target, not a prediction. If visibility improves without a band change, observe five first-time users attempting the pictured task before adding features.

## Previous plan and supporting evidence

Source: `docs/product-and-build-plan.md` (2026-10-29) plus the 1.2.0 code audit.
The product stays local, preview-first, and reversible. Slug, text domain, option
names, hooks, and table schema are frozen for audit releases.

## Shipped in 1.2.0

- Keyset scan paging, batched snapshot membership checks, the 20,000-assignment
  workload limit, Activity pagination, streamed CSV/JSON exports, schema failure
  notice and retry throttle, per-user notices, dashboard typography/spacing pass,
  PHPCS + CSS/readme + wp-env integration gates.

## Now (1.3.0)

- Add a WordPress integration suite (PHPUnit against core's test library) for apply, rollback, interrupted recovery, schema upgrade, and opt-in uninstall. Evidence: plan Stage 1; CI currently runs only two `wp eval-file` smoke checks.
- Run PHPCS with WordPress-Extra in CI and test runtime behavior on the declared minimum (WP 6.4, PHP 7.4) and current stable, on MySQL and MariaDB. Evidence: plan Stage 1 and 1.2.0 QA note.
- Benchmark scan, preview, apply, rollback, Activity, and export at 1,000 / 10,000 / 50,000 terms; record query counts, peak memory, and wall time, then set pass limits from the runner baseline. Evidence: plan Stage 2.
- Add a read-only rollback preflight that lists conflicts before the administrator confirms restoration. Evidence: plan Stage 3; `Audit::restore_operation()` already returns conflict codes.

## Next (1.4.0)

- Activity filters for status, taxonomy, and date. Evidence: plan Stage 3; Activity now pages 50 batches but cannot filter.
- Stop retaining one key per unique normalized term name during a scan if the benchmark shows it matters; keep the conservative match rules. Evidence: plan Stage 2.1.
- Measure the front-end 404 route lookup and cache a "no rules" fast path only if traffic makes it material. Evidence: plan table row "Front-end 404 path".
- Add scan progress and cancellation only if large-taxonomy benchmarks exceed a safe request duration. Evidence: plan Stage 2.5 / Stage 3.

## Later (no date)

- Optional read-only WP-CLI scan and export for agency workflows. Evidence: plan MVP option C. Mutations would still require preview and confirmation.
- Resumable, idempotent apply steps if measured requests remain too long after the workload limit. Evidence: plan Stage 2.5.

## Won't do (and why)

- Fuzzy or typo-based automatic matches: they can merge terms users meant to keep separate.
- Automatic or scheduled merges/removals: the safety model depends on review and confirmation.
- Cross-taxonomy operations: identical names mean different things in different taxonomies.
- Cloud accounts, remote analytics, or telemetry: conflicts with the site-local promise and adds a privacy surface.
- Automatic audit pruning: it would delete the only rollback record.
- Renaming the product, slug, text domain, hooks, options, or tables inside an audit release.

## Browser QA release gate (December 2026)

- Require real Chrome browser flow checks for scan, merge preview, apply, rollback, settings persistence, invalid nonce, subscriber denial and front-end asset scoping; 320/390/768/1440 px checks, DevTools metrics, network and console error gates, trace/screenshot artifacts. Run the original integration tests plus the declared minimum PHP 7.4 and a modern PHP 8.4 combination.
- Preserve the existing GitHub release workflow's exact-commit CI dependency. A failed browser step blocks release; retain diagnostics for investigation and confirm a green rerun before merging. These tests are isolated fixtures, not production performance benchmarks or a complete accessibility audit.

- Initial Chrome runs on WordPress 6.4/PHP 7.4 and 7.2/PHP 8.4 found a real 390px dashboard overflow (429–433px document width). The captured screenshot shows the Rename a term input spilling beyond its panel. Let labels shrink at tablet sizes and stack the form on narrow phone screens. Retest all screens and preserve desktop layout. A runtime CSS change requires a coordinated version/readme bump before an approved merge and release.

- A subsequent live category scan exposed another 390px overflow (487px document width) plus excessive vertical spacing in the bulk toolbar. The captured DOM shows absolutely positioned WordPress screen-reader labels in horizontally scrolling table cells; establish the scroll wrapper as their containing block without hiding page overflow or removing labels. Reset the redirect control's horizontal flex basis when the toolbar stacks. Verify all stages at narrow widths before merge.
