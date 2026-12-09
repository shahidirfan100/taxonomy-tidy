# Roadmap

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

## WordPress 7.2 compatibility and next audit priority

[Term Management Tools](https://wordpress.org/plugins/term-management-tools/): Term Management Tools offers bulk merge and hierarchy changes. Prioritize preview accuracy and recoverability; record impacted term relationships before bulk operations and demonstrate preserved counts on large hierarchical fixtures.

Keep WordPress compatibility claims tied to the exact release and checkout exercised by GitHub Actions. Runtime, security, and performance evidence should be reported separately.
