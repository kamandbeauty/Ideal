# WordPress MCP Bridge — feature-first roadmap

Goal: manage a single WordPress site through ChatGPT over MCP, with native editable output, real operations, permission checks, readback and recoverability. Preserve existing capabilities. No central multisite dashboard.

Status is evidence-based: implemented, partial, missing, verified. Do not equate implementation with live compatibility. Keep essential security and regression tests in every phase; defer bulk cosmetic PHPCS work to phase 14.

| Phase | Scope | Remaining acceptance criteria |
|---|---|---|
| 1 | MCP transport, OAuth, resources, prompts, abilities, file delivery | Synchronous 2026-07-28 path exists; verify client interoperability, dynamic registration options, native ability discovery, long operations, actual ChatGPT OAuth and file delivery. Preserve legacy handshake. |
| 2 | WordPress administration | Complete scoped CPT, custom fields/ACF, comments, users/roles, menus/widgets, site settings, bulk content, import/export with checkpoints. |
| 3 | Media | Native gallery, image replacement, resize/crop, WebP, deduplication, unused-media review, PDF/video with bounded upload. |
| 4 | Builders | Native editable Gutenberg, Elementor classic/Pro/Atomic, Divi 4/5, Bricks, WPBakery, WoodMart; evaluate Beaver, Breakdance, Oxygen. Preserve layout, responsive controls and preview/rollback. No raw HTML substitute. |
| 5 | Commerce | Complete product/variation, gallery, upsell, order, tax, shipping, payments, refunds, invoices, stock, accounting and optional subscription adapters. Verify real providers separately. |
| 6 | SEO | Yoast, Rank Math, native SEO; evaluate AIOSEO/SEOPress and premium adapters. Titles, social metadata, indexability, sitemap, links, redirects/404, content conflicts, Search Console and performance. |
| 7 | Schema/Rich Results | Native schema lifecycle and validation for articles, products, offers, organizations, businesses, people, breadcrumbs, FAQ, reviews, video, recipes, events, jobs, software, services and other supported types. Distinguish heuristic audit from Google verdict. |
| 8 | Themes/plugins | Reviewed install/update/remove, commercial packages, child themes, native settings, private workspace, verified recovery. No arbitrary live PHP or shell execution. |
| 9 | Provider adapters | ACF, JetEngine/JetWooBuilder/JetSmartFilters, forms, cache, security, multilingual, backups, CRM, LMS. Discover actual APIs; no guessed private data formats. |
| 10 | Diagnostics | Site Health, PHP/JS errors, memory, cron, Action Scheduler, database/cache, SSL, REST, conflicts, performance and controlled repair. |
| 11 | Skills | Expand the existing 46 workflows toward proposed 190 only where backed by real tools; include prerequisites, errors, acceptance and readback. |
| 12 | Admin UI | Persian RTL single-site dashboard, connection, tools, skills, security, operations, history, backup, health, settings. |
| 13 | Recovery | Content, builders, products, SEO, packages, files, DB, crash recovery; prove restore in disposable environment, not production. |
| 14 | Release | Full PHPStan/PHPCS, security, concurrency, crash, cache, log rotation, load and provider matrix; external staging and ChatGPT tests; signed-off ZIP and stable tag. |

## Development rules

- Every mutation must use native APIs or a verified provider adapter, enforce scopes/capabilities/tool policy, validate input, bound resources and verify stored state.
- Sensitive operations retain administrator approval or explicit host policy, idempotency and recovery as applicable.
- Each feature requires positive, denied, stale and failure-path tests where applicable; commercial features need an actual licensed staging installation.
- Track unavailable provider features honestly. Never weaken a quality gate to claim completion.
- Current transport implementation at a641bf9 supports synchronous modern requests; full protocol/client interoperability not certified.
- This is a development roadmap, not a release approval. See RELEASE-READINESS.md for measured evidence.
