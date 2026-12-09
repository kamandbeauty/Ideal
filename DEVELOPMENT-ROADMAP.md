# WordPress MCP Bridge: feature-first roadmap

This is the single-site implementation roadmap, not a feature-completion claim.
Preserve existing tools, security gates and compatible formats. Put each slice
on the MCP development branch with native behavior, tests, and an honest
record of unavailable providers or unchecked environments. General formatting
and the final release gate come after feature work; capability, approval,
permission, rollback and data-integrity checks are part of every slice.

| Phase | Deliverable and completion check |
| --- | --- |
| 1. MCP and access | Handshake versions and the synchronous 2026-07-28 sessionless path coexist. Verify with a real client in staging. Complete OAuth, registration compatibility, scopes, Abilities, resource and prompt discovery, file transfer, long-running work and reliable readback. Test real ChatGPT authorization, refresh/revocation and one end-to-end file transfer on staging. Static prompts, guidance resources and the synchronous modern transport are now implemented. |
| 2. WordPress core | Finish native management of content types, metadata/ACF, comments, users and roles, menus, widgets and homepage/settings. Verify preview, bounded bulk changes, import/export and post-write results. |
| 3. Media | Complete galleries, controlled replacement, edits, WebP conversion, bulk processing and PDF/video coverage. Detect duplicates and report possible unused assets without deleting them automatically. |
| 4. Builders | Editable native elements and responsive layout: Gutenberg, Elementor and Pro/Atomic, Divi 4 and 5, Bricks, WPBakery, WoodMart, Beaver Builder, Breakdance and Oxygen. Integrate provider-by-provider, with real version fixtures for creation, editing, rendering, manual follow-up editing, and rollback. No silent single-HTML-block substitute. |
| 5. WooCommerce | Preserve existing products, variations, stock, orders and coupons. Close galleries, related products, customer/manual orders, shipping, payments, refunds, invoices, taxes, costs, abandoned carts, SMS, downloads and subscriptions. Test installed providers; do not infer payment success or send real payments from fixtures. |
| 6. SEO | Finish provider-aware Yoast, Rank Math, native SEO and supported AIOSEO/SEOPress adapters, audits, internal links, indexability, sitemap, Search Console, CWV, redirects and 404s. Build on existing Rank Math Schema and redirect work rather than rewriting it. Verify stored and rendered results; avoid competing writes to multiple providers. |
| 7. Schema and Rich Results | Cover content, commerce, business/person, navigation, media, jobs/events, reviews and other requested types. Detect duplicate providers and compare price and availability with the store. Track internal validation separately from official Google Rich Results results. |
| 8. Themes and plugins | Complete version-aware native management, isolated theme/child-theme staging, approved changes, integrity checks, and exact rollback boundaries. Keep arbitrary live PHP execution excluded. |
| 9. Provider integrations | Version-gate ACF, JetEngine/JetWooBuilder/JetSmartFilters, major form tools, cache/security tools, multilingual providers, Redirection, UpdraftPlus, Smush, FluentCRM and selected LMS providers. Depend on documented, installed APIs; absent providers must fail cleanly. |
| 10. Diagnostics | Complete Site Health, PHP/JS errors, host limits, cron/Action Scheduler, database/cache and performance diagnostics, compatibility checks, and reviewed repairs. |
| 11. Skills | Grow guided workflows toward the proposed 190 only where backed by usable tools. Include allowed operations, validation, failure handling and readback. Skills cannot grant permissions. |
| 12. Admin UI | Polish the Persian RTL single-site panel: connection, tools, skills, security, operations, history, backups, diagnostics and configuration. Verify actual administrator and non-administrator views. |
| 13. Recovery | Cover content, builders, products, SEO and package/settings rollback; prove encrypted offsite backup restoration in a disposable environment. Keep uncertain effects explicit; never silently retry or overwrite them. |
| 14. Release | Run formatting and static analysis, independent defensive review, real integration, concurrency, compatibility and recovery tests on the exact candidate. Keep prerelease status until the gates pass; then build and verify the stable ZIP. |

Implementation order begins with phase 1; each new provider or write workflow
gets its own bounded change and verification. The
[release-readiness report](RELEASE-READINESS.md) tracks remaining release gates.
