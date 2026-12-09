# WordPress MCP Bridge

A small WordPress plugin that exposes a permission-aware, stateless MCP endpoint over the WordPress REST API. It is intended for trusted MCP clients on a private or TLS-protected connection.

## Install

1. Copy this directory to `wp-content/plugins/wordpress-mcp` (or zip the directory and upload it via **Plugins → Add New → Upload Plugin**).
2. Activate **WordPress MCP Bridge**.
3. Create a dedicated WordPress user with only the capabilities needed, then create an **Application Password** under that user's profile. Do not use an administrator account unless its elevated permissions are genuinely required.
4. The MCP endpoint is `https://your-site.example/wp-json/wp-mcp/v1/mcp` and requires an authenticated WordPress user. Require HTTPS; never put credentials in a URL or commit them to source control.

### ChatGPT OAuth setup (0.3.0 prototype)

Opt-in authorization-code + PKCE S256 for a preconfigured public OAuth client (token auth method none). Dynamic registration, CIMD and security audit are not implemented. Rotating refresh tokens are available from 1.0.0-rc.1. Test on staging; prefer an established OAuth provider for high-risk deployments.

1. Install the entire plugin directory including includes/, visit WordPress admin to initialize the grants table and enable pretty permalinks.
2. Require root-domain HTTPS WordPress, forwarding Authorization headers and routing /.well-known/oauth-authorization-server and /.well-known/oauth-protected-resource (including the MCP path suffix) to WordPress.
3. In the ChatGPT custom MCP setup, choose a preconfigured public OAuth client if supported. Use the exact client ID and callback supplied by the setup. Add to wp-config.php before its final stop-editing comment:

```php
define('WP_MCP_OAUTH_CLIENT_ID', 'YOUR_REGISTERED_CLIENT_ID');
define('WP_MCP_OAUTH_REDIRECT_URI', 'YOUR_EXACT_HTTPS_CALLBACK_URI');
```

4. Settings → WordPress MCP displays the endpoint and OAuth status. Authorize using a dedicated low-privilege WordPress user. Scope wp:read permits reads; wp:write permits writes within the user's WordPress capabilities.
5. Access tokens expire within one hour; refresh tokens rotate up to seven days after initial login. An administrator may revoke all authorization codes and access tokens in Settings → WordPress MCP.
6. Before production, test anonymous calls, invalid/expired/revoked tokens, wrong scopes, wrong PKCE verifier, code replay, and low-privilege accounts.

ChatGPT account compatibility and the live OAuth flow remain unverified. Legacy Application Password authentication is still supported; anonymous discovery never authorizes tool execution.

## Tools

- `wp_list_content`, `wp_get_content`
- `wp_create_content` (draft by default), `wp_update_content`, `wp_delete_content` (moves to trash)
- `wp_list_categories` (categories and tags)
- `wp_list_media`, `wp_get_media`
- `wp_list_users` (requires `list_users` capability)

Every operation runs as the authenticated WordPress user and checks relevant WordPress capabilities. Content is sanitized using WordPress APIs, result limits are capped at 50, destructive deletion is soft-delete only, and publishing requires publish capability. Start with read-only checks and a least-privilege account. Avoid exposing the endpoint to the public internet without additional network restrictions and monitoring.

### WooCommerce (0.2.0)

Available only when WooCommerce is active. The WordPress account must have product-editing capabilities, including permission to edit each affected product.

- `wp_site_info`: site identity, locale, versions and store currency.
- `wc_list_products`: paginated product listing (limit 1–50), optional SKU filter; use `parent_id` to list variations.
- `wc_get_product`: read a product or variation by ID.
- `wc_update_product_price`: update regular and/or sale price of a simple product or variation; prices are decimal strings in the configured store currency, and an empty sale price removes the discount.
- `wc_update_product_stock`: set absolute quantity on an independently tracked simple product or variation, or set stock status on an untracked product. Parent-managed variations and unsupported product types are rejected for writes.

Always read site currency and product/variation IDs before making changes. Do not assume toman and rial are interchangeable. Read back the saved item and verify storefront behavior. These tools do not yet provide bulk writes or order management. OAuth is now a preconfigured-client prototype; live integration testing is required.

### Store and media tools (0.4.0)

- wc_search_products, wc_list_product_categories
- wc_create_simple_product (draft only), wc_update_product_details
- wc_list_orders, wc_get_order, wc_update_order_status (expected_status required; status transitions may trigger stock changes and emails; no refunds)
- wc_list_customers (ID and display name only)
- wp_upload_image (base64 JPEG/PNG/WebP, 5 MiB, 16 MP maximum; no URL fetching)
- wp_update_image, wp_set_featured_image

The Persian RTL dashboard shows OAuth configuration, HTTPS, WooCommerce availability, endpoint URL and unexpired token count. All tools require authenticated access and appropriate WordPress capabilities. No end-to-end WordPress/WooCommerce test has been completed.

## Scope and compatibility

The endpoint implements MCP JSON-RPC initialization, ping, tool discovery, and tool calls using stateless JSON responses. It currently does not implement taxonomy mutation, user mutation, resources, prompts, or server-initiated notifications. Requires WordPress 6.2+ and PHP 7.4+.

Application Password authentication requires HTTPS on production sites. The normal WordPress REST authentication stack must be enabled; security plugins or hosting firewalls may restrict REST API access. The endpoint path is `wp-json/wp-mcp/v1/mcp` (or the equivalent `?rest_route=/wp-mcp/v1/mcp` on sites without pretty permalinks).


## Bundled skills (0.5.0)

Each trusted release can add a folder under skills/<slug>/ containing skill.json and SKILL.md. The PHP catalog loads these files automatically. No arbitrary PHP, shell execution, remote downloads, or user-uploaded skills are supported. Skills are advisory workflows and cannot grant tools, capabilities or OAuth scopes. A client must explicitly discover/read the skills; automatic installation as native ChatGPT skills is not guaranteed.

Use Settings → MCP Skills to enable or disable bundled skills. Disabled IDs persist across plugin upgrades. Dependencies are shown and incompatible skills are omitted from the MCP list.

MCP tools: wp_list_skills and wp_get_skill. Both require read scope and an authenticated WordPress account. Eight initial workflows: content, pricing, stock, orders, media, SEO, site audit and Elementor planning. Elementor editing itself is not yet implemented.

To create a new bundled skill, copy a skill folder, change its unique slug and manifest ID, set version/min_plugin_version, title, description, required_tools and optional requires (woocommerce or elementor). Write Markdown instructions in SKILL.md. Review instructions and referenced tool availability before packaging the next version. Never include secrets.

## Image delivery (0.5.1)
A client with access to actual image bytes may call wp_upload_image with filename, base64, alt, title, caption and description, or POST multipart/form-data to /wp-json/wp-mcp/v1/images with file field image and descriptive alt (required). Use a valid OAuth write bearer token or a WordPress Application Password via HTTP Basic over HTTPS. Both paths use the same validated JPEG/PNG/WebP upload handler (5 MiB, 16 MP). The response contains media ID, URL and SEO metadata. Use the ID in subsequent article creation or featured-image tools. ChatGPT image generation alone does not guarantee its MCP client can transfer the generated bytes; direct native file delivery must be tested. No arbitrary remote URLs are fetched.

## Javid Studio article palettes (0.6.1)
`javid` is the default palette for new styled articles. Its turquoise, blue and green rotating heading panels, quick-look badge, summary and FAQ use the color values and spacing of published Javid Studio articles. `javid-warm` follows the published orange/yellow/blue variant. Six previous palettes remain selectable. Existing articles are not rewritten.


## 1.0.0-rc.1 — consolidated release candidate

- Native editable draft pages: Gutenberg and selected classic Elementor widgets (heading, text, image, button, spacer, divider). Not a full builder replacement. Theme Builder, Elementor V4, Divi and other builder write integrations remain unsupported.
- Site diagnostics, plugin/theme inventory, classic unassigned menus, bounded REST reads, Abilities discovery, public HTML fetch, restricted non-PHP theme source reads, CSS proposals, structured equivalents of four WP-CLI commands.
- Private content revisions, explicit browser approval for revision restore and installed plugin activation/deactivation, bounded metadata-only activity log. No full-site backup or unrestricted file/code editing.
- 35 bundled instructional skills plus up to 50 custom skills, administrator JSON import/edit/delete and manual JSON export by copying the editor. No execution of code in skills.
- Bounded per-site queue for article scheduling and WooCommerce price and stock changes. Requires WP-Cron, stores per-item results, checks existing values, not transactionally atomic. No central multi-site control plane.
- OAuth rotating refresh tokens, fixed seven-day maximum, single preconfigured public client. Dynamic registration, native ChatGPT image delivery and end-to-end authentication still require testing and further integration. HTTPS required for MCP.
- GitHub Actions creates installable ZIP and attempts WordPress 6.9 smoke tests. Passing smoke tests are not a production security audit.

Do not deploy to a production site until plugin, WooCommerce, Elementor, OAuth and restoration tests have been completed in a disposable/staging installation. See Actions for actual test results. Never enable arbitrary shell, PHP or raw SQL execution on a public MCP endpoint.


### Additional CSS review and rollback

Use wp_get_theme_css, wp_create_css_preview (append/replace), wp_get_css_preview and wp_request_css_rollback. Preview requires the same logged-in administrator, expires after 30 minutes and must bypass any CDN or page cache. Publication is a separate nonce-protected WordPress browser action using core Additional CSS, not an edit of theme files. A proposal verifies the original CSS hash before publication; restoration requires the current CSS to match the published proposal. External URLs, CSS imports, escapes and markup are intentionally rejected. Complete theme cloning, PHP editing and block-template editing are not implemented.

### PageSpeed Insights

Set WP_MCP_PAGESPEED_KEY to a Google PageSpeed API key in wp-config.php. wp_pagespeed_audit accepts a public published post ID, mobile/desktop strategy and one Lighthouse category. It sends the public permalink to Google and returns real scores if the external API succeeds. No guessed scores. Google quotas and network timeouts apply. Test with your own key.

### New theme, builder and recovery capabilities

- wp_generate_block_theme creates a native WordPress block-theme ZIP proposal from validated design tokens. Includes theme.json, index, single, page, header and footer. Administrator downloads and installs manually on staging. No arbitrary PHP generation or automatic activation.
- wp_create_elementor_theme_part creates a draft header/footer using the registered Elementor Pro document type, when compatible; display conditions are assigned manually. wp_create_wpbakery_page generates native rows/columns and supported elements when WPBakery is active. Both require live integration tests with the respective commercial plugins. Divi/Bricks and other builder write adapters are not implemented.
- Host-operated encrypted backup and integrity-check scripts are in ops/ (see ops/README.md). These are not remote MCP tools, and restoration is manual on staging. No actual backup of a user site was performed.

### OAuth replay protection and media tests

Rotated refresh tokens remain as hashed spent records until expiry. Reuse invalidates the entire token family, including its access tokens. Existing grants issued before this change require reconnection. Integration CI exercises PKCE token exchange with a seeded authorization code, scope escalation rejection, replay invalidation, real PNG sideload, featured image and article ALT inspection. Browser consent and native ChatGPT transport are not covered.

### Safe existing draft builder edits

wp_append_gutenberg_blocks and wp_append_elementor_widgets append native elements to an existing draft using the SHA-256 returned by wp_get_page_builder. The MCP request lock and hash reduce stale overwrites, but cannot serialize simultaneous editor saves; avoid editing in parallel. Elementor's document API must be verified on a staging installation with Elementor. Published pages and unsupported builder data are intentionally rejected.

### Divi 4 and Bricks inspection

wp_create_divi4_page is available only if a 4.x builder version and required shortcodes are detected, and the Divi 5 converter class is absent. Creates a draft with native legacy shortcodes. No Divi 5 writes. wp_get_page_builder now detects Bricks layout data, Divi legacy and WPBakery; Bricks is read-only. Generic post content replacement rejects detected third-party builder pages to avoid corrupting layouts. Commercial builder live tests are still required.

### Targeted Elementor widget insertion

`wp_elementor_outline` reports element IDs and SHA-256. `wp_elementor_insert_widgets` inserts eight native widget types at an exact anchor or into a new root section/container, with allowlisted responsive typography and style settings verified against registered controls. It preserves existing tree nodes by comparing saved topology and old nodes. Draft pages can be changed directly; published pages require an administrator, private draft preview and explicit nonce-protected browser approval. Existing page ID and Elementor page settings are retained on apply. Preview copies only selected core/Elementor metadata, so page-ID-dependent templates or plugins may look different. The proposal expires in one hour; rollback is available for 30 days if the applied hash still matches. No simultaneous editing in Elementor while applying. Save verification failures attempt native restoration, not a transactional guarantee. Elementor Free integration CI installs the official plugin and tests classic and nested layouts, styling, stale edits, and preview isolation; commercial widgets and browser approval still require staging testing.

### Native editable shop widgets

Three registered MCP Elementor widgets provide a banner, selected WooCommerce product grid or horizontally scrollable carousel, and selected categories. Their controls remain editable in Elementor; WooCommerce core rendering supplies current product prices and purchase controls. Carousel is CSS scroll-snap, not autoplay or a WoodMart slider. Widgets require this plugin to remain active. `wp_elementor_shop_status` discovers WoodMart and its registered widgets; proprietary controls are not yet writable. The shop integration tests install actual WooCommerce and Elementor, verify published catalog selection and render output. WoodMart commercial theme visual integration remains untested.

### Theme-independent design

MCP widgets do not require WoodMart. Theme capability discovery reports the active/parent theme, WooCommerce support and registered Elementor widgets. CI now defines WordPress 6.9 with WooCommerce 10.5.0 and WordPress 7.0 with current WooCommerce; actual matrix results must be checked. Public theme portability checks cover Astra, Hello Elementor, GeneratePress and Blocksy registration, insertion and server rendering (not pixel-level browser tests). Commercial themes remain unverified. Ten new advisory design and maintenance skills bring the bundled catalog to 45. Advanced native controls include device-specific margin/padding/alignment, font weight, entrance motion, hover and shadow where the registered controls allow them. No arbitrary third-party widget writes.

### Skill library v2

All 45 bundled guides contain purpose and compatibility, prerequisites, task-specific workflow, JSON example, error paths, acceptance criteria, safety/reporting and official reference links. Every bundled manifest has version 2.0.0, review date and a 90-day review interval. `wp_check_skill` reports missing tools, dependencies, enablement and review due date. `wp_list_skills` only returns ready skills; readiness is not user authorization, commercial plugin support or a proof of runtime quality. Guides are advisory, not executable scripts. CI validates every guide and example schema where its tool is available; sample write requests are not executed. `ops/check-skills.py` audits structure and due dates; `--check-links` checks reachability only. Monthly review workflow runs automatically only once present on the default branch; it never downloads and replaces instructions. Human/source review is still required. Commercial builder documentation and version-specific adapters must be verified before claims of support.

### Extended WooCommerce administration

Global attributes and terms, categories, variable draft parents, extension of existing global variation dimensions, explicit variation combinations (up to 30 per call) and native draft duplication are exposed through the catalog module. Existing wildcard/duplicate combinations are rejected; parent-managed stock and local custom attributes require manual handling. Hashes and MCP locks reduce stale edits but do not serialize concurrent WooCommerce editor or order operations. Partial creation returns created IDs. Coupon creation/update, built-in flat-rate/local-pickup methods, installed gateway enablement and recording an already-paid external refund require an administrator's separate browser approval. No gateway credentials, actual money transfer, refunds of line items or automated restocking. Reports group paid orders created in the date range by currency, subtract recorded refunds and show only a limited margin for orders with positive recorded COGS and no refunds; never full accounting profit. Shipping/payment provider-specific APIs and live checkout tests remain separate. Integration tests use only disposable WooCommerce data.

Optional gateway refunds are disabled by default. Only a site owner who has tested the installed gateway on staging should set `define('WP_MCP_GATEWAY_REFUNDS_ENABLED', true);` in wp-config.php. `wc_request_gateway_refund` stages a real refund via the original gateway only after separate browser approval. It requires a paid order, original transaction ID, remaining amount and supported gateway. No automatic retry: uncertain failures keep a per-order guard; reconcile actual gateway and WooCommerce records before a site owner clears that option through authorized maintenance. A gateway success response is not proof of settlement. Manual refund recording must never be combined with a gateway refund for the same payment. Live gateway integrations are not tested by CI; the default-disabled path is tested.

Local variable attributes are supported via `wc_extend_local_variable_options` and explicit `local_name`/`local_value` choices in `wc_create_variations`. Existing names and values must match exactly; no new dimension on parents with existing combinations. Advanced coupon restrictions, non-destructive expiry, shipping zone proposals, minimum-order free shipping and native product cost proposals use separate administrator approval. Cost requires enabled native WooCommerce COGS and positive per-unit input. Historical margin excludes refunded orders and orders without positive stored cost for every merchandise line; it is not accounting net profit. Shipping zones can overlap and matching is priority-dependent; review existing zones and test actual checkout before deployment.

### Extended checkout and finance operations

Customer-facing gateway title and description are editable by approval only when actual registered text controls exist; credentials and provider-specific private settings are not exposed. Existing shipping instances including third-party carriers can be enabled or disabled, subject to native WooCommerce REST support. Carrier tariffs, labels, tracking and provider credentials still need specific verified integrations. A monthly operating expense ledger supports positive manually recorded costs, unique references within a month and non-destructive approved voids (500 records/month). Financial overview returns a cohort operating-result estimate only if complete expenses are explicitly declared and all paid orders have positive historical COGS on every merchandise line and no refunds. This is not statutory accounting, cashflow or net profit. Item refund quotes use original merchandise amounts and tax rates, reject unallocated prior refunds, and support integer partial quantities. Manual mode records a refund already returned externally; gateway mode requires the existing opt-in. Restock requires physical return confirmation, recorded stock reduction and native stock management; readback checks WooCommerce restock metadata. Uncertain failures require reconciliation. No real payment provider is contacted by CI.

### Transport and queued-write hardening

The stateless MCP endpoint validates JSON-RPC envelopes, protocol headers, content type, Accept and an 8 MiB request cap. It negotiates Streamable HTTP protocol versions 2025-03-26, 2025-06-18 and 2025-11-25; no legacy SSE or session support. Notifications do not perform tool writes. Database-backed bounded rate counters apply to MCP, OAuth token and consent requests; users behind a shared proxy may share a quota. For actual denial-of-service protection configure web-server limits too. OAuth tool calls restore the prior WordPress request identity. New queued writes require OAuth write authority and store only a family hash and expiry; revoked families stop subsequent items. Application Password users use synchronous tools. Old unbound queued jobs stop rather than execute. Already completed items and native scheduled publication are not undone by token revocation. In-flight records require manual reconciliation; no automatic retry. CI tests real registered WordPress REST routes with synthetic credentials; this is not a native ChatGPT connection or browser OAuth test.

### Simplified ChatGPT connection and native integrations

Settings → WordPress MCP now offers administrator opt-in for the fixed official ChatGPT CIMD client `https://chatgpt.com/oauth/client.json`, public-client PKCE (`none`) and the stable callback `https://chatgpt.com/connector_platform_oauth_redirect`. Manual wp-config constants take precedence. Only that fixed URL is fetched, via safe HTTPS with no redirects and a bounded response, and its metadata is checked and cached for five minutes. This is intentionally not general CIMD or DCR. Requires HTTPS and root-domain pretty permalinks. Compare the exact client ID and redirect URI in ChatGPT's plugin management page before connecting. Reference: https://developers.openai.com/plugins/build/auth. Switching modes revokes previous OAuth grants. The admin can view and individually revoke token families; refresh scope reduction invalidates earlier higher-scope access tokens and queued authority. CI uses mocked official metadata, seeded codes and native WordPress permission tests; it does not prove browser consent or real ChatGPT compatibility.

Owner-reviewed native read integrations are disabled by default. In wp-config.php set `WP_MCP_ALLOWED_REST_READS` and `WP_MCP_ALLOWED_READ_ABILITIES` to arrays of exact route paths and ability names, respectively. All four tools require manage_options. Only GET is supported; query parameters are constrained, native REST permissions apply. Abilities require explicit allowlisting, show_in_rest=true and readonly=true, and execute through the native API. These metadata hints are not a security sandbox: review the installed callback and data returned before enabling an integration. No generic writes, shell, secret retrieval or arbitrary outbound URLs. Reference: https://developer.wordpress.org/apis/abilities-api/.

### Single-site architecture and reviewed writes

Each installation manages only its own WordPress site. Fleet class and tools have been removed; no central dashboard or remote site credentials are used. Remove obsolete WP_MCP_FLEET_SITES configuration from wp-config.php if previously configured. Native write integrations require owner-configured `WP_MCP_ALLOWED_REST_WRITES` (exact strings such as `POST /vendor/v1/items`) or `WP_MCP_ALLOWED_WRITE_ABILITIES` (exact ability names). Administrator submits a proposal; separate nonce-protected browser approval rechecks the allowlist and calls native permissions. Secret-bearing payload keys are blocked; arbitrary response bodies are not persisted. No arbitrary routes or automatic retry; inspect readback separately. Installations must review provider callbacks before enabling them.

### Native image file transfer

`wp_import_chatgpt_image` declares the four required file object properties and `_meta["openai/fileParams"]` for native ChatGPT file input. It downloads actual JPEG/PNG/WebP bytes only from the restricted OpenAI file-serving domain `*.oaiusercontent.com`, with safe HTTPS, no redirects and a 5 MiB limit, then uses the existing native media sideload validation. Temporary signed URLs are not stored or returned. Alternate ChatGPT storage hosts are rejected until verified; multipart upload is the fallback. `wp_import_image_url` is disabled unless the exact host appears in `WP_MCP_ALLOWED_IMAGE_HOSTS`, an owner-configured array. Import public media only with appropriate usage rights. A file parameter integration is not proof that generated images are selectable in every ChatGPT client. Reference: https://developers.openai.com/plugins/reference#file-apis.

### Private theme workspace and plugin packages

An administrator can clone a bounded installed theme or create a basic classic-theme scaffold, list/read/write/delete inert source files with per-file hashes, and export a reviewed ZIP for manual staging installation. No live PHP is executed, no installed theme is overwritten, and no theme is automatically activated. The workspace is limited to 500 files, 8 MiB total, 1 MiB per copied file and 256 KiB per text edit; excluded files are reported and some commercial themes may be incomplete or too large. Review code, licenses and dependencies before installing. Official plugin install/update proposals require exact WordPress.org package version and separate browser approval. Only native WordPress direct filesystem access is supported; no FTP credential collection, no arbitrary ZIP URL, no commercial plugins, no self-update. Test checkout and site health before/after any update; take a backup first. Native package changes are not transactional.

Private theme workspaces now support literal source search (up to 100 matches), non-overwriting same-extension file renames with SHA256 checks, and copying existing local library images into new inert assets. References are not rewritten on rename; verify all imports, includes and links. Image copying is limited to 1 MiB and validates the real file format and upload directory containment.

### Read-only deployment preflight and tested packages

After installation on an authorized HTTPS staging site, enable the restricted CIMD mode and run `python3 ops/check-mcp.py https://YOUR-DOMAIN/wp-json/wp-mcp/v1/mcp`. Add `--bearer` only if you already have a valid short-lived OAuth access token; the token is entered privately, not passed on the command line. The script checks real HTTPS metadata and MCP discovery, no redirects and optional `wp_site_info`. It never writes to the site, performs OAuth consent or imports a real ChatGPT file. CI tests the script with synthetic responses. The integration workflow uploads the installation ZIP and SHA-256 file only after all steps in the corresponding WordPress version job succeed. Check both jobs before choosing a package. Stable publication still requires a genuine authorized ChatGPT connection test and staging review.

### Site settings, classic menus and cache

New reviewed site-setting changes include title, tagline, static homepage and posts-page selection and posts per page; the old page is never deleted. Classic menu tools support complete reorder and hierarchy changes, item labels, public page/product/term or explicit HTTP(S) links, leaf removal, menu rename, and location assignment. The manager must confirm each proposal; state hashes and MCP locks prevent stale sequential edits, not simultaneous external WordPress edits. Block-navigation and proprietary header builders are not modified. Cache adapters support WordPress post-cache invalidation, WP Rocket domain cache, LiteSpeed purge hook and Elementor generated-files cache when installed. Cache invocation is not proof of CDN/browser eviction. No global persistent object-cache flush.

### Content and package recovery

Independent content checkpoints keep up to ten states per supported post/page, up to 2 MiB each, separate from core revision settings. Generic updates/trash and supported builder saves capture prior state. Reviewed restore checks the current hash, permissions, terms, featured image and selected fields; Elementor element-tree restore uses the native document API, with unchanged document settings required. Unsupported proprietary builders, protected posts, future/trash target states, arbitrary postmeta and permanently deleted records are excluded. This is not a full database backup.

For package rollback, the site owner must create a private 0700 directory outside the web root on the same filesystem and define `WP_MCP_RECOVERY_DIR` in wp-config.php. Official plugin updates require a verified complete directory checkpoint before modifying files. Checkpoints include file bytes, paths and SHA256 hashes (128 MiB, 10000 entries, 20 checkpoints, no symlinks); private ZIPs are not encrypted, not publicly downloadable. A restore requires the target plugin/theme (including active parent) to be inactive, exact current fingerprint and administrator approval. Verified staging and directory moves restore the files; current files are checkpointed for undo. Reactivation and health checks are separate. No database schema, options, orders or other plugin-specific changes are reverted. Fatal errors that prevent WordPress from booting require host-level recovery. Do not equate file restoration with complete site rollback.

Official theme install/update tools use exact versioned WordPress.org ZIPs and native Theme_Upgrader. Updates require a verified private package checkpoint. Theme switching requires a separate proposal tied to current active-theme state and target version, and reports the previous theme for a separate switch-back request. Plugin activation/deactivation checks the previously reviewed state under the shared package lock. Switch-back and file rollback do not undo hooks, database migrations, or plugin settings. Test in staging before any live change.

### Default SEO and Schema workflow

The v3 Yoast and Schema skills are explicitly part of MCP initialization instructions for every relevant content/page/product/category task, without requiring the user to request SEO separately. They do not grant new permissions or run autonomously in WordPress. An agent must follow the workflow, use registered native tools and report failures. `wp_seo_output_audit` fetches same-site published HTTPS HTML without redirects, up to 1 MiB, and checks title, description, canonical, robots, social tags, headings, ALT attribute presence and bounded JSON-LD entities/syntax. It is not a browser-rendered audit, a complete Schema.org validator, or a Google indexing/Rich Results check. The tool does not write content. Drafts are audited publicly after publication.

`yoast_apply_page_seo` combines ordinary SEO fields in one hash-guarded request with per-field verification. It prefers registered REST for ordinary fields and Schema types when the installed Yoast editor provides actual type options, falling back to native abilities when available. Unsupported fields are explicitly skipped, uncertain writes are not retried, and the previous changed values and fresh hash are returned for a separate undo request. It never requests changes to canonical, robots, URLs, publication or global SEO settings. CI pins Yoast 28.7 on WP 6.9 and 29.0 on WP 7.0; older local environments may not have native abilities because indexables are disabled. The integration does not install Yoast on customer sites.

Category/tag SEO supports the installed Yoast native taxonomy metadata adapter for category, post_tag, product_cat and product_tag. The adapter passes the complete prior native record to Yoast's own validator while changing only allowlisted ordinary fields; it verifies saved fields, preserves canonical/noindex, reports unexpected changes and returns undo values. It is an internal compatibility adapter (not a promised stable public API), tested against pinned Yoast versions in CI. The shared MCP lock does not serialize edits from the native admin or unrelated plugins. Stored readback is not proof of indexable refresh: use the bounded public archive audit to check actual output. No automatic reindexing or global setting changes.

The product SEO audit compares an inline Product/Offer with real WooCommerce catalog facts only for a simple product and exact nonempty SKU, reports price/currency/availability review differences, and counts ProductGroup entities. Taxes, currency converters, regional display and variant graphs require separate verification. The tool never changes commerce data. Category archive output and product comparison use mocked HTTP HTML with real WordPress/Yoast/WooCommerce fixtures in CI; public rendered output and Google validation remain separate.

Variable product SEO audits now inspect up to 100 children, match only unique explicit variation SKUs (never inherited parent SKU), compare inline Offer price/currency/availability and recognized color/size labels, and report unmatched or ambiguous nodes without guessing. No commerce data is modified. Large catalogs, JSON-LD references, aggregate offers and translated values require separate review.

Native `wp_elementor_copy_section` copies an eligible root section or container from another editable page on this site, with source and destination SHA256 checks, new element/repeater IDs, draft editing or published-page preview approval and full tree readback. Unsupported widgets, explicit custom IDs/CSS, dynamic content and embedded code are refused. This is not a full Elementor template-kit import or Atomic editor adapter.

Native WebP optimization uses the installed WordPress image editor and creates separate verified attachments only when smaller than their local JPEG/PNG source. Up to five images per call, 5 MiB/16 MP source limit, source SHA256 required, quality and width selectable. APNG and protected-parent attachments are excluded. Existing media, product images and page references are never replaced automatically. Generated copies must be selected explicitly; no claim of automatic site-wide compression or unused-media cleanup.

Operational WooCommerce reports use native HPOS-compatible CRUD: gross ordered quantities for currently paid orders created during a 1–31 day local-date range (max 1000 orders, 1000 catalog products, 15000 lines), including current published catalog products with zero matching units. Partial refunds are not subtracted and the number of orders with refunds is reported; not net profit. Low-stock reports are paginated by native stock owner, avoid shared parent stock double counting, and use each native low-stock threshold. Both are read-only and manager-restricted.

Rank Math compatibility uses its installed native `/rankmath/v1/updateMetaBulk` editor route for one editable target, with fresh hash, permissions and readback. Supports post title/description/primary keyword (preserves secondary keywords) and term title/description only. Refuses writes if Yoast is also active. No Rank Math Schema authoring or global settings changes; public output audit remains available. CI installs actual Rank Math separately after Yoast tests. Native route is version-dependent; no arbitrary metadata or generic REST access is exposed.

`wp_audit_internal_links` performs a bounded static HTML internal-link audit using HEAD (up to eight per call), excludes query actions, login/admin/REST, known commerce account/cart/checkout paths and external targets, and follows no redirects. A HEAD 404/410 is a review hint, not proof of GET failure. Administrator-only; no automatic link rewrite or deletion.

The Rank Math adapter additionally supports the known single-object native `/rankmath/v1/updateMeta` route when the bulk editor route is unavailable. It verifies exact provider callback classes/methods, restricts metadata to the three allowlisted fields, preserves the original protected-meta filter after the request and reports stored values. Unknown routes are not invoked.

Global Elementor styles now use the native editable active Kit: read existing system/custom color and typography tokens, inspect registered fonts, and stage selected existing token changes with a fresh settings fingerprint and separate admin browser approval. Only opaque hex colors and existing custom typography font families/weights are supported. Both previous and new font names must exist in Elementor's current registry. No external font file is installed. Previous raw settings are retained in a private bounded last-state record and prior token values are returned for a separate undo proposal. Native normalization is reported. Browser visual QA and font loading remain separate. No Atomic style classes are modified.

Classic widgets: wp_get_widget_layout reads existing registered sidebars and widget assignments without widget option values. wp_request_widget_move stages a move/reorder of one existing registered widget between existing areas, including inactive widgets. It preserves unrelated assignments and returns undo arguments; browser approval and visual checks required. No block-theme template editing or arbitrary widget setting writes. PHP log summary: owner must define WP_MCP_PHP_LOG_FILE as a canonical absolute regular local log path outside public WordPress directories. The administrator-only tool reads at most 256 KiB and returns severity counts, never raw lines, paths or stack traces. This is diagnostic triage, not a complete log viewer or malware scan.

Rank Math 1.0.284 does not register editor REST routes until registration setup is completed or the free plugin's registration step is skipped. CI uses the native skip-registration option on the disposable site only. On actual sites, report registration_setup_required and let the owner finish setup; MCP never changes that setting.

Private same-site section library: save a validated eligible native root section/container snapshot from an editable Elementor page, label it in Persian or other language, choose a category (hero/services/products/categories/CTA/FAQ/contact/other), list snapshots and insert them with fresh IDs. The library stores up to 40 snapshots, each at most 200 KiB, accessible to single-site administrators only. Insertion checks both destination and snapshot hashes and uses the existing draft or published-page preview workflow. Deleting a snapshot does not change pages. This is a private reusable MCP library, not Elementor Cloud, an external kit library, or an importer of arbitrary JSON/Atomic elements; images, links and global styles remain same-site references and may need revalidation before publication.

PHP log summary hardening: the open file descriptor must match the validated regular file (device and inode), and a replaced or truncated log fails closed where detected. The bounded tail preserves a complete first line when the byte window begins on a line boundary and skips only an actual partial first line, including CR-delimited logs. This reduces file-rotation races; it is not a filesystem sandbox or a guarantee against concurrent in-place rewrites. Keep the configured log and its parent directories under trusted owner control.

### Emergency stop and owner tool allowlist

Settings → MCP Security provides a nonce-protected administrator stop/resume switch. Set `define('WP_MCP_EMERGENCY_STOP', true);` in wp-config.php for a host-enforced override. Stop blocks new MCP REST and browser operations and subsequent queue steps, not already running effects or native scheduled publication. Review/revoke connections and inspect pending proposals before resuming. Optional `define('WP_MCP_ALLOWED_TOOLS_BY_USER', array(123 => array('wp_site_info','wp_list_content')));` restricts account 123 to these exact tool names; replace 123 with the real dedicated user ID. All unspecified accounts are denied when configured. Multipart upload requires `wp_upload_image`; queued tools are rechecked. Browser approvals remain a separate explicit administrator action. No change to existing OAuth scope negotiation. Additional fixed-window limits: 600 site-wide MCP requests/minute and 120 authenticated tool calls/account/minute, subject to conservative bucket collisions. Configure host-level body, concurrency and rate controls separately.

### Optional second-factor approval (TOTP)

For sensitive browser approvals, ZIP exports and re-enabling MCP, the owner can require an authenticator code in addition to the signed-in WordPress session and existing CSRF nonce. In protected wp-config.php set `WP_MCP_REQUIRE_TOTP` to true and define `WP_MCP_TOTP_SECRETS` as an array mapping each approved administrator's numeric user ID to a **unique, randomly generated Base32 TOTP secret of at least 160 bits** enrolled in their authenticator (SHA1, six digits, 30 seconds). Never send real secrets or codes through MCP, GitHub or chat. There is no remote enrollment, recovery-code API or secret display. A missing/invalid secret denies sensitive operations when enabled. Current/adjacent 30-second steps are accepted once only using an atomic increasing database counter. At most five verification attempts per account per minute. Disabling via host config is the recovery route; keep host access protected. Emergency stop itself never requires TOTP. This is operation-level step-up, not a replacement for WordPress account MFA, and does not add a second factor to routine direct tools or OAuth consent. Restrict routine tools via the owner allowlist. Reference: https://www.rfc-editor.org/rfc/rfc6238.

### Signed security activity log

New installations and upgrades after the next admin initialization create a dedicated audit events table. Each recorded tool event has an independent unique ID and HMAC using the site's authentication salt; concurrent inserts no longer overwrite the previous shared array. `wp_get_activity_log` returns the latest 200 signed events with per-row integrity verification, manager-restricted; old option-array entries are not imported as authenticated records. Retention is 90 days (bounded cleanup, dependent on cron). This is tamper-evident for changed rows, **not immutable**: database deletion/reordering, key compromise or salt rotation cannot be fully detected locally. For production, connect a trusted host-side collector to the `wp_mcp_signed_audit_event` hook and anchor events in separate append-only storage. This hook does not itself install or deliver to a collector. Failed local logging is reported to the host PHP log; it does not roll back an already-executed operation. Do not rely on this as a complete external security monitoring system.

### Exact OAuth tool scopes (opt-in strict mode)

Set `define('WP_MCP_GRANULAR_OAUTH', true);` in protected wp-config.php to require exact OAuth scopes such as `wp:tool:wp_site_info`, `wp:tool:wp_create_content`, `wp:tool:wp_upload_image` and `wp:tool:wp_queue_article_schedule`. Discovery and tool security metadata advertise available exact scopes; generic `wp:read` and `wp:write` are not accepted in strict mode. Existing broad grants and queued authority are invalid in strict mode; reconnect with a compatible OAuth client. Strict mode does not accept cookie/Application Password fallback on MCP tools or multipart upload. Owner per-account allowlists and native capability checks still apply. Queued operations bind to the exact submitting tool and lose authority if that scope is revoked. Browser approvals are separate human actions. The default remains the existing broad-scope compatibility mode. Before changing modes, revoke old connections and set/increment a site-specific `WP_MCP_OAUTH_POLICY_EPOCH` configuration string to invalidate grants from all previous policy generations (otherwise old legacy grants could become valid again after reverting mode). Real ChatGPT negotiation with exact scopes is not yet verified; test with staging before enabling on a customer site.

## Smart internal linking (render-only, opt-in)

Linking rules: Mohsen Tavoosi, https://mohsentavoosi.com/en/p-en/automate-internal-links-en/.

Settings → MCP لینک‌سازی داخلی includes a validated JSON editor/import/export, title-search exclusion picker and disable switch. MCP tools read configuration, preview explicit fragments or stored editor HTML, and stage a whole configuration replacement using a state hash and browser approval (TOTP where configured). All input is bounded, same-site HTTP(S) only, and writes affect only settings. The engine is disabled by default; no stored posts are modified. The engine implements ordered keyword groups, case-insensitive Unicode matching, space/NBSP and optional ZWNJ equivalence, longest-span reservation, manual anchor rules, per-group/page/paragraph caps, diversity and both shorter-phrase fallback options. The source's 21 regression scenarios are included in tests/internal-linking.php, alongside additional negative tests.

The initial frontend adapter is deliberately limited to recognized main singular content filters, WooCommerce short description and selected category/archive description hooks. It gathers marked fragments in output order, validates that markers are actual DOM comments outside protected regions, processes fragments together, and falls back unchanged when boundaries/budgets fail. It does not claim coverage of every builder, listing-page per-post handling, arbitrary custom HTML areas, phrase matching across separate inline text nodes, or compatibility with all caches. Purge full-page/CDN cache after every setting change or disable; owner-managed cache integration can subscribe to wp_mcp_internal_linking_changed. Do not enable on production until staging checks confirm the exact theme, builder and caching setup. Stored-content mode (S2) is rejected until full backup, per-page before/after and one-click rollback are implemented. The current module is not a claim of full 24-rule compliance or a stable release.

Internal linking frontend follow-up: eligible main-loop listing entries are now grouped by post ID, giving each post its own cap; singular and archive fragments keep their independent budgets. Elementor's final content filter is accepted only under the main-content eligibility check, and enclosing content folds nested markers. Coverage of arbitrary Elementor Theme Builder documents, third-party builders and unrecognized theme hooks still requires real rendered-site verification. Listing and Elementor hooks are not a guarantee of compatibility with every layout.

Internal linking suggestions: wp_suggest_internal_links scans at most 200 recently modified published targets and proposes literal title phrases found in the accessible source content, with a conservative one-link cap. It does not claim semantic relevance, complete site-wide coverage or automatic keyword research. Settings replacement invokes only known local WP Rocket/LiteSpeed cache adapters when available, reports their invocation, and still requires checking full-page/CDN eviction. No global cache flush or shell commands are used.

### Stock concurrency safety (API change)

Tracked inventory writes now require `expected_quantity`, `quantity`, and explicit `mode` on both `wc_update_product_stock` and each `wc_queue_stock_batch` item. `relative_increase` applies the positive delta through native WooCommerce stock increase and reports observed quantity and `needs_review` on drift. It does not promise an exact final target when concurrent native checkout runs. Never retry a drift or uncertain outcome blindly. Decreases and exact absolute counts require `absolute_quiesced` and `WP_MCP_STOCK_WRITERS_QUIESCED=true`, set only by the host owner after disabling and draining checkout, order/refund jobs, imports and all other stock writers across hosts. Remove the flag immediately after maintenance. The plugin cannot prove the host is quiescent. No direct SQL stock writes; native data-store behavior and cache/hooks still require staging validation. Old tracked-stock requests without mode/expected quantity fail closed; existing queued items without mode stop for review. Untracked status-only operation is unchanged. Direct price/stock writes share the product-family mutex. Reference: https://woocommerce.github.io/code-reference/files/woocommerce-includes-wc-stock-functions.html

External owner-allowlisted image downloads now require PHP cURL with CURLOPT_RESOLVE. The verified public IPv4 is pinned to the direct HTTPS request, TLS hostname verification stays enabled, redirects/proxy/fallback are disabled, the peer is checked, and body/headers are bounded. This path conservatively refuses when WordPress external HTTP blocking or a configured proxy is active; use multipart upload for those hosts. It does not use arbitrary WordPress HTTP filters or proxy integrations. ChatGPT's fixed official file-domain path remains on native safe HTTP for compatibility. Network egress restrictions and live controlled DNS rebinding testing are still required.

### Durable request keys (duplicate-effect protection)

Write tool schemas accept `idempotency_key` in `YYYYMMDD-32 lowercase hex` format (current or previous UTC day); multipart image upload accepts the `Idempotency-Key` header. Set `WP_MCP_REQUIRE_IDEMPOTENCY=true` to require keys on all MCP tool writes and multipart uploads; compatibility mode otherwise accepts legacy unkeyed writes without duplicate-effect protection. Use a fresh random key for each intentional operation, reuse the exact same key and arguments only after an uncertain response. A durable per-user receipt is committed before dispatch; concurrent duplicate requests do not execute again, and conflicting arguments are denied. A replay returns receipt status only (not the original result, which may contain private content); `returned` means the tool returned, not that a staged approval/queued job has executed. Inspect native state or original job/proposal before any new request. Uncertain/executing receipts are retained; terminal returned receipts are removed after seven days, after their keys expire. Old keys cannot be used to retry. The site-wide 20000-record admission threshold is conservative, not a transactional hard quota under burst admissions. Host inspection is required if uncertainty accumulates. This does not deduplicate separate intentional keys, native WordPress actions, third-party hooks or a client that omits the key in compatibility mode.

### Optional strict official plugin file verification

Set `WP_MCP_REQUIRE_PLUGIN_SHA256=true` in protected wp-config.php to require the official WordPress.org per-version SHA-256 file manifest for MCP plugin install/update. The native upgrader's extracted source is checked before installation for exact file set, stable bytes, hashes, bounds and absence of symlinks. Missing/incomplete manifests and mismatches fail closed. Compatibility mode is unchanged unless explicitly enabled, and results indicate `official_sha256_verified`. This is not an independent publisher signature, does not verify custom/commercial plugins or themes, and cannot protect against a compromised upstream manifest or native host writers. Use owner-held trusted hashes and staging for themes and commercial packages. Reference: https://developer.wordpress.org/cli/commands/plugin/verify-checksums/.

### Browser account tool policy
In Settings → MCP دسترسی کاربران, administrators can search accounts and set exact tool allowlists, then enable the policy. Disabled by default for compatibility. Enabled mode denies unlisted accounts, including administrators. Host `WP_MCP_ALLOWED_TOOLS_BY_USER` and this policy intersect; OAuth scopes and WordPress capabilities are still required. Changes use a nonce, configured step-up, revision check and database mutex; disabling requires explicit confirmation. No MCP tool can edit this policy. Keep a trusted browser administrator and host recovery access.

### Optional managed authenticator enrollment

For browser-only approval step-up, the host may set `WP_MCP_REQUIRE_TOTP=true`, `WP_MCP_MANAGED_TOTP_USERS` to an explicit array of allowed integer administrator IDs and `WP_MCP_TOTP_ENCRYPTION_KEY` to a protected base64-encoded random 32-byte key (PHP sodium required). Existing host-configured `WP_MCP_TOTP_SECRETS` take precedence, even if malformed. Settings → MCP احراز هویت دومرحله‌ای permits self-enrollment on HTTPS with current password, authenticated browser session, nonce and rate limit. Manual Base32 setup avoids third-party QR services. Pending enrollment expires in ten minutes. Confirmation consumes its TOTP time step and displays ten random recovery codes once; only keyed hashes are stored, and each use is atomically consumed. No password-only reset of active enrollment or remote MCP enrollment. Keep offline recovery codes and trusted host recovery access. This is not WordPress login MFA. Before enabling for an existing installation, ensure each approving administrator can enroll or has a host-managed secret. Never expose the encryption key or recovery codes to chat, GitHub or public files. Host owner must reconcile/reset state offline if all codes are lost; changing/removing the key or allowlist fails closed while step-up is required.

Settings → MCP گزارش امنیتی provides a manager-only security dashboard with bounded 200-record pages, per-page counts, UTC times, user/tool/outcome filters and signature mismatch warnings. It includes local configuration checks. Filters operate within the scanned page, not a global count; empty pages may have older matching events. Invalid signatures do not count as verified success. No raw arguments, secrets, audit deletion or browser exports are provided. This is not a full-site intrusion monitor or independent evidence of log completeness.
