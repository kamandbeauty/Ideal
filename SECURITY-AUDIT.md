# Targeted security source review — 2026-12-09

## Scope and evidence

Baseline: `9bf4f0ae1fea2d688eb404036498ca7ab773b934`. This is a separate manual static review of selected source paths, not an external firm's audit, penetration test, CVE scan or security certification. Reviewed core MCP request handling, OAuth grant exchange and revocation, multipart image intake, file transfer, integration allowlists, browser approval queue, package/content recovery, and security configuration reporting. No customer site, credentials, actual ChatGPT OAuth flow, commercial extension or live payment provider was tested.

## Findings and remediation

| ID | Severity | Finding | Source | Status |
| --- | --- | --- | --- | --- |
| MCP-S01 | High (data loss) | WordPress core may permanently delete content through wp_trash_post when EMPTY_TRASH_DAYS is zero. | wordpress-mcp.php, wp_delete_content | Guard against disabled trash, verify stored trash state; dedicated disposable WP test added, pending CI. |
| MCP-S02 | Medium (request identity isolation) | Multipart permission callback changes global WordPress user and does not restore it after callback. Impact depends on other callbacks in the same request; no demonstrated cross-request escalation. | includes/class-wp-mcp-image-receiver.php | Nonmutating permission check, reauthorize at execution, try/finally identity restoration; test missing file and authorization. Pending CI. |
| MCP-S03 | Medium (resource exhaustion) | Independent authenticated multipart upload path had no plugin rate limit. | includes/class-wp-mcp-image-receiver.php | Database-backed 30 requests per minute per user bucket, bounded read; server request/body/time limits still required. Pending CI. |
| MCP-S04 | Medium (potential disclosure) | General tool exception handling may return native exception details, including provider-specific messages; no concrete secret disclosure demonstrated. | wordpress-mcp.php, call_tool | Multipart errors now generic; general error handling and third-party error review remain open. |
| MCP-S05 | Medium (operational storage) | Proposal cleanup selects up to 500 options, and intentionally retains executing/needs_review; sustained activity or abandoned records may cause retention/storage issues. | includes/class-wp-mcp-operation-review.php | Open: bounded, fair cleanup and administrator reconciliation, without replay or deleting uncertain operations. |
| MCP-S06 | Low (read-only semantics) | Package recovery readiness invokes root(), which can create a private site directory even for a read-only tool. | includes/class-wp-mcp-package-recovery.php | Open: separate pure validation from storage creation. |

Severities are provisional qualitative impact ratings, not CVSS scores. No exploitation against a live site was performed. No critical finding identified within this limited review does not imply none exists.

## Positive controls observed

- HTTPS and Origin checking, scope-based tool authorization and native role/capability checks.
- Exact OAuth redirect configuration, PKCE S256, expiring hashed tokens, refresh rotation/replay handling and family revocation.
- JSON-RPC envelope/size validation and no-write notifications.
- Exact owner-managed integration allowlists and separate nonce-protected review for sensitive operations.
- Image type/dimension caps, restricted HTTPS downloads without redirects, private package checkpoints, manifest verification and no arbitrary archive extraction.

These are design/code observations, not proof of correct behavior for every configuration.

## Required before release

1. Confirm all CI jobs for this remediation commit, including the dedicated trash-disabled test.
2. Independently test authentication and authorization on an isolated staging instance: every write tool with read token, subscriber/author/editor/admin roles, expired/revoked/malformed grants, concurrent refresh, nested REST dispatch, actual consent and application passwords.
3. Review all tool dispatchers and provider callbacks, static dependencies and WordPress/plugin vulnerability advisories for the actual installed versions; resolve open findings.
4. Test SSRF with a controlled staging DNS environment, upload/parser resource limits, CSRF, stored/reflected XSS, concurrent review and package rollback with host-level backup.
5. Verify real TLS/proxy configuration, server upload limits/rate controls, permissions on private backup/log storage, and disaster recovery. Do not use production for destructive tests.
6. Obtain an independent human security review before a public stable release.

The current review does not authorize or certify production deployment.

## Follow-up hardening

- MCP-S04: general tool error boundary now returns only exact reviewed fixed messages or a generic failure; schema validation no longer relays arbitrary input/provider errors. Remaining specialized asynchronous and browser error paths need separate review. This intentionally reduces detail for unclassified errors.
- MCP-S05: proposal input capped at 64 KiB, bounded cursor-based cleanup avoids starvation, locks protect deletion, uncertain completed attempts may be acknowledged by their original administrator through the existing nonce-protected browser action without replay. Executing records and crash locks still require host-level manual reconciliation. Tests added.
- MCP-S06: readiness checks and recovery proposal preflight no longer create private directories; initialization occurs on checkpoint creation. Test added.
- CI for these changes is not yet verified. No live security test or independent third-party certification performed.

Additional follow-up: batch, commerce and partial catalog failure paths use the same fixed-message error policy; batch and commerce summaries redact legacy stored errors when read. Commerce cleanup retains uncertain outcomes. A regression matrix exercises the central authorization gate for all tools annotated as writes using a read-only OAuth token even when the ambient WordPress user is administrator. This verifies declared write-scope enforcement, not the correctness of every read-only annotation or every tool-specific native capability check. CI and external staging tests remain required.

Browser review and ZIP-export exception boundaries in Elementor, CSS preview, block-theme and private-theme workspace now use the fixed-message policy. Additional file-transfer regression cases verify rejection of non-HTTPS, userinfo, lookalike domains, nonstandard ports, fragments and loopback addresses before HTTP; mocked redirect response is rejected with redirects disabled and TLS verification requested. These checks do not prove DNS rebinding resistance, real TLS, browser CSRF/XSS resistance, nor absence of vulnerabilities in installed dependencies. Full independent dynamic testing remains a release gate.

## Atomic locking follow-up

Timestamp-based option locks in the shared package, approval, refund guard, batch, builder, SEO, workspace, site setting and image optimization paths now use a direct unique-key INSERT IGNORE and owner-conditional DELETE. Existing legacy locks are respected; no automatic stealing or expiration. Stale crash locks require manual reconciliation. Legacy approval cleanup now preserves uncertain and executing records. Batch writes stop if their intended state cannot be confirmed in the database. Tests cover ownership and non-reentry; real multi-process concurrency and interactions with native WooCommerce or third-party writers remain separate release gates. Do not mix old and new plugin workers during deployment.

## Emergency stop and account policy

New browser-only Settings → MCP Security emergency switch, plus a hard wp-config.php override. Blocks fresh MCP REST requests (including uploads and token issuance), MCP browser actions and subsequent queue items. It does not terminate an already executing PHP/provider request, undo effects, cancel native WordPress scheduled posts or revoke existing credentials; review pending proposals and revoke tokens before resuming. Queues stopped by policy are not automatically replayed. Optional WP_MCP_ALLOWED_TOOLS_BY_USER maps numeric user IDs to exact tool names, denies unlisted users, and never grants native permissions. This is per-account policy, not full granular OAuth token scopes. Additional site-wide and authenticated account rate caps complement existing IP/ambient-user throttles. Limits apply after PHP receives the request; server-level limits are still required. CI tests stop and account denial, not full browser or load testing.

## Optional browser step-up

Added opt-in authenticator TOTP for reviewed operation approval/reconciliation, Elementor/CSS publication and rollback, private ZIP export and security resume. Browser CSRF nonce remains required. Per-user secrets are host-configured and never accepted via MCP; verification is rate-limited with an atomic monotonic counter to reject reuse. RFC vector and replay regression added. Not full account MFA or a second factor for every direct MCP write; deployment requires owner enrollment and actual browser testing. No claims of phishing resistance or independent cryptographic audit.

## Dedicated signed event log

Replaced the shared read/modify/write activity option with independently inserted event rows and per-record HMAC. Added fixture verification and tampered-record detection, a 90-day bounded cleanup, and a host-side export hook for externally anchored storage. ZIP export second-factor checks cannot be skipped by supplying an unrelated decision field. Local storage is not immutable; deletion, key compromise, missing events, legacy history, and reliable external delivery still require operational controls. Tests have been added but current CI is pending.

## SQL and web security regression follow-up

Reviewed direct database query call sites across the MCP PHP modules: values are bound using wpdb prepare/typed CRUD, fixed SQL or internally derived table names in the reviewed paths; no direct user-controlled SQL concatenation identified. This does not certify third-party provider code or native WordPress dependencies. Added disposable WordPress negative tests for SQL-like search and route input, stored XSS filtering in the native content path, subscriber draft isolation, invalid nonce on actual browser review handler, and real localhost DNS rejection before HTTP on the owner-allowlisted image-import path. The external image host preflight rejects private/reserved resolved addresses; the fixed ChatGPT-host path still relies on the existing safe WordPress HTTP stack. DNS can change between validation and connection, so enforce host egress rules and test rebinding on staging; these tests are not full pentesting. Backup/verification scripts now require owned 0700 directories, and encrypted restore CI checks the dedicated audit table in the isolated database. No production backup created or live environment accessed.

Independent-process mutex regression: CI now starts two separate WP-CLI/PHP workers against the same disposable database, synchronizes their competing attempts and verifies that exactly one acquires the lock. The winner holds it until both attempts finish. This covers the shared mutex primitive, not races with independent native WooCommerce or third-party operations. No production testing performed.

## Exact OAuth scope follow-up

Added opt-in strict OAuth mode with exact per-tool scopes, matching server/resource metadata, per-tool security schemes, scope parsing, runtime checks, multipart and queue authority. Old broad grants are not valid in strict mode; ambient WordPress authentication cannot bypass strict OAuth for tool calls. Refresh cannot expand scopes, and queued authority is bound to the exact tool. New tests exercise real registered REST calls and PKCE exchange on a disposable install. Existing compatibility mode is unchanged unless explicitly enabled. Mode transitions require token revocation and an owner-set policy epoch to prevent resurrection on rollback. Browser consent and actual ChatGPT scope negotiation remain external verification gates.

## File concurrency follow-up

Bounded stable read helper compares canonical path, inode/device, size and timestamps and reads bytes twice. Theme source and workspace asset reads use it; WebP encoding uses a private snapshot instead of repeatedly decoding the mutable source. Current log reads verify inode and sampled bytes after reading, allow appends, ignore unfinished trailing records, and fail closed on detected rotation/truncation. These checks are best effort against non-cooperating external writers, not filesystem snapshot isolation; same-size same-timestamp changes or adversarial ABA remain possible. Tests include current inode after rotation, incomplete line and stable snapshot. No production log file is touched.

## Interrupted package restore and lock recovery

A persistent journal is committed before the two directory moves, blocking further MCP package writes while an interrupted restore remains. Host-only WP-CLI recovery verifies original/approved target hashes and can put back an intact original when target is absent; unknown states fail closed and private artifacts remain. Explicit host hard-stop/quiescence/reconciliation confirmations and compare-and-delete lock fingerprints replace unsafe expiry-based lock stealing; refund guards need separate gateway confirmation. Independent native WordPress writers and host/storage crashes are not made transactional. Package reads check stable file handles and scan twice for fingerprints. Host-only command testing and crash-injection testing still required.

## Cached operation state and concurrent transition follow-up

MCP-owned operation records are read directly from the options table after lock acquisition, avoiding stale request/object-cache values. Review, commerce, CSS, Elementor and legacy approval transitions use exact serialized byte compare-and-swap before effects and verify persistence after effects. Expiration cleanup rechecks state under the matching lock and preserves uncertain executions. No database or filesystem transaction is claimed for native third-party operations; external writes and DB outages still require reconciliation. Test injects stale cache and attempts an obsolete transition. Skill manifest corrected to meet existing catalog acceptance rules.

Crash-recovery regression added to CI: separate WP-CLI process exits while owning a persistent mutex, competing process is denied, recovery without hard stop or correct fingerprint is denied, authorized host reconciliation permits subsequent acquisition. Package fixture simulates interruption between rename operations and verifies exact original tree recovery. This is a controlled failure-path simulation, not power-loss testing or proof against non-MCP native writers.

## Queue and product-family concurrency follow-up

Removed the remaining legacy catalog mutex and shared its parent-product key with MCP variation, direct product detail, queued stock/price and reviewed COGS writes. Each family is rechecked after acquisition and WordPress post caches are invalidated. Article scheduling shares the MCP builder mutex. Batch state transitions now compare exact previously persisted state, retain an in-flight marker on uncertain effects and prioritize reconciliation over revocation or cancellation. Native WooCommerce checkout, order/refund hooks, other plugins and external writers do not take these MCP mutexes; absolute stock remains a best-effort expected-value check, not a database CAS against checkout. Test added for parent/variation/direct writer collision. No production mutation or native checkout concurrency claim.

Content edits, trash, featured image changes and legacy revision restore now share the builder mutex, including scheduling and native MCP recovery. Direct MCP order-status mutations share the existing refund guard; a failed/uncertain effect keeps the guard for host reconciliation. Added real WooCommerce fixture checks for guarded status mutation and the parent/variation lock, plus a durable batch in-flight state regression after OAuth revocation. These guards do not serialize native checkout callbacks or third-party writers, and an external effect may still require reconciliation.

## Live stock adjustment policy

Direct and queued tracked-stock changes now require a fresh expected count and explicit mode. Native relative positive increases avoid overwriting checkout decrements; observed divergence is reported and halts batches for reconciliation. Absolute counts/decreases require owner-confirmed quiescence. Direct price/stock tools also take the product-family mutex. Added regression injecting a native decrease at the before-stock hook between validation and the increase. This is not a checkout load test or a universal CAS across third-party stores. Host quiescence must be enforced independently. Existing callers must migrate explicit mode and expectation.

## Independent-process stress and real Redis cache

Added a separate disposable WordPress CI workflow with MySQL and Redis. At 10, 50 and 100 synchronized independent PHP workers, exactly one persistent mutex acquisition and exactly one compare-and-swap must succeed. All workers then verify authoritative state despite deliberately injected stale cache; a second run uses the actual Redis Object Cache drop-in. Records wall time, lock p50/p95/max and per-worker peak PHP memory as JSONL artifacts. This tests the mutex/state layer, not HTTP throughput or full production checkout. It is not a shared-filesystem or database-failure drill. New workflow results must be checked before release.

## Database error and contention fault injection

Disposable MySQL CI now uses a real trigger rejecting writes to one generated option key before and after a simulated side effect, verifying no entry before durable state, retention of executing state after final-write failure, and stale replay rejection. A second independent DB session holds an uncommitted unique-key insert; the test session sets a one-second InnoDB lock timeout, verifies failed acquisition without entering the critical section, rolls back the competitor and verifies subsequent acquisition. This does not simulate network disconnection, server crash, implicit commits in third-party providers or distributed DB failover. Production InnoDB wait timeout remains host-controlled.

## CI disconnection and deadlock follow-up

Normalized WordPress's unset external-cache flag to a JSON boolean (previous stress run passed its initial mutex/CAS barriers but failed cache-mode reporting). Added disposable database test killing only dedicated fixture sessions immediately before execution/final state CAS. It accepts verified reconnect or failure with durable pending/executing state; stale replay is denied. Added genuine InnoDB opposing-row deadlock fixture verifying one victim is rolled back and one survivor commits. The deadlock test uses isolated rows, not a production WooCommerce transaction. No arbitrary retry of provider effects. Existing real trigger and lock-wait tests succeeded in run 48242707053; new tests require their own CI confirmation.

## External image DNS pinning

The owner-allowlisted external image path now pins a validated public IPv4 on the actual cURL HTTPS connection, refuses proxy/fallback/redirect and site-level HTTP blocking, bounds headers/body/time, retains certificate and hostname verification, and checks connected IP/port. Rejects malformed DNS labels and backslashes. Private/reserved and mapped IPv6 fixture addresses are rejected. Added regression assertions on transport options and private pin rejection. The fixed ChatGPT file-domain path remains native WordPress HTTP; other providers and a live controlled rebinding experiment are not yet certified. This change intentionally refuses proxy-dependent hosts instead of bypassing network policy.

## Controlled network and browser regressions

Added a separate disposable CI workflow for real TLS socket pinning across a controlled local resolver change. An isolated runner binds two local fixture addresses, swaps its temporary hosts entry from a public-format local alias to loopback, and verifies TLS remains on the original pin, rejects redirect/oversize/wrong hostname and never reaches the private fixture. No external host is contacted by the fixture. The test changes local resolver state, not an authoritative DNS server TTL. Chromium fixtures exercise stored-content XSS sanitization, escaped proposal display, a same-site cross-origin form with invalid CSRF nonce and a legitimate nonce-approved operation. Expanded SQL-like literal/query/schema tests and corrected earlier test to use the registered native integration tool. Mixed-case MCP namespaces are excluded from native REST allowlists and covered by the emergency gate. These regressions do not replace independent pentesting; only after successful CI may individual assertions be counted as verified.

## Host-only external audit archival adapter

Added bounded daily HMAC-verified CLI export, deterministic private local archive, and optional explicitly confirmed S3 Object Lock COMPLIANCE upload with checksum/version/retention readback. No external credentials or bucket configured; no live S3 test. The archive is immutable only after externally verified protected retention, not before. Daily export cannot prove absence of deleted-before-export events or late transactions; reruns preserve changed snapshots separately. Local cleanup can be suspended by a host flag, with storage monitoring required. Added local export tamper and Python archive/retention tests. No network upload is performed in CI.

## Automatic recovery of noncritical maintenance orchestration

Added session-bound zero-wait MySQL advisory locks for only four idempotent maintenance scans (batch, operation, audit and workspace cleanup). These release when the database session ends, including process exit; each record mutation still uses the existing persistent owner-bound mutex. A reconnect is checked before work and cannot justify replay of critical effects. No sensitive lock is automatically stolen. Batch cleanup now pages by immutable option ID, preserves in-flight and unknown states, and marks abandoned non-inflight jobs failed before later retention removes them. New CI exits while owning a maintenance lock and verifies independent reacquisition. Existing persistent locks left by a crash inside an actual record mutation still require reconciliation.

## Private temporary leases and process-kill regression

MCP-owned upload, image conversion and ZIP export temporaries now use private local per-site lease directories (0700, payloads 0600), an allocation mutex and per-lease nonblocking flock. Allocation is bounded to 32 live/abandoned leases with a minimum-free-space check. A maintenance scan only removes recognized files in old leases whose kernel lock is no longer owned; active or unknown contents are preserved. No backup/restore directories are pruned. These are local-host controls, not a hard aggregate filesystem quota or distributed NFS lock guarantee. Added CI with actual SIGKILL of a dedicated package fixture process between journaled moves, active/abandoned temp checks, guarded recovery and exact hash verification, plus four concurrent readers and an atomic replacing writer on a shared local path. This simulates abrupt process death, not server power loss or networked filesystem failure.

## Request idempotency receipts

MCP write tool schemas and multipart uploads now accept dated client-generated request keys, optionally required by host configuration. A unique per-account receipt is inserted before dispatch, with canonical argument HMAC and no raw payload/result. Exact duplicate returns receipt metadata without replay; different arguments/tool conflict; uncertain results remain for investigation. Expired returned records are cleaned after seven days, old keys fail validation, and an admission budget limits growth. The independent two-process regression targets a real post creation and verifies one result, duplicate replay, argument conflict and strict missing-key rejection. Existing unkeyed clients remain compatible unless strict mode is enabled. No guarantee for separate keys or non-MCP native effects.

## Supply chain verification follow-up

Pinned external GitHub Actions and MySQL/Redis service images to immutable revisions/digests observed in successful CI, pinned tested Playwright/greenlet versions, added policy checking for mutable action/container references. Optional strict official WordPress.org plugin manifest verification checks extracted source before native install/update, rejects mismatches/missing/extra files, and reports verification status. Tests exercise native install/update with controlled official-manifest fixtures and modified/extra executable rejection. No claim of independent signatures or complete CVE scan; current-version compatibility fixtures remain deliberately dynamic and official theme/commercial packages lack this manifest path. Strict mode is owner opt-in because not every release has a complete SHA-256 manifest.

## Managed step-up enrollment and recovery
Host-allowlisted self-enrollment requires HTTPS, password, nonce, authenticated session and rate limits. Sodium secretbox encrypts each account-bound seed with a host-held key; confirmation and recovery consumption use exact CAS. No active password-only reset, and host-configured secrets retain precedence. Recovery codes are 96-bit random values stored as HMAC only; ten are displayed once. Local tests cover session/expiry, ciphertext binding, replay, recovery single use and active reset denial. Browser login MFA and host identity proof remain external. No live credentials are configured.

## Browser security dashboard
Administrator-only, read-only bounded audit browsing with per-page statistics and separate integrity failures, filters and cursor pagination, plus local configuration checks. Test covers changed signed record, success filtering, cursor and subscriber denial. No global totals or evidence-completeness claims, no raw payload or secret exposure.

## Operational monitor and guarded acknowledgement
Manager-only metadata inventory, bounded scans, owner-only detail links, explicit acknowledgement of needs_review batch, receipt and commerce records. No executing-state recovery, automatic replay or refund-guard release. Batch cron ignores terminal reconciled state; receipts retain duplicate blocking until dated keys expire. Existing host recovery remains required for abandoned locks and actual effect verification. Regression exercises lock, permission, executing-state denial, payload redaction and replay prevention.

## Scheduled encrypted backup metadata
Added a local host scheduler with nonblocking flock, due-time checks, atomic status, encrypted archive hash and last-success preservation; direct backup script also takes a kernel lock. Browser-only manager inventory is bounded and does not decrypt or hash archives, exposes no absolute paths or credentials, and clearly distinguishes reported creation from recovery verification. CI exercises real encrypted creation, due skip, manager inventory and subscriber denial. Host cron, separate-account permissions, offsite copies, disk quotas, abnormal plaintext staging and shared storage remain operational responsibilities.

## Full fixture database restoration verification
Extended the isolated encrypted backup round trip to compare all base tables present in the disposable source and restored schema via schema definition, exact row count and native extended checksum. Deliberate restored-record alteration must fail the comparison, then correction must pass. Database root is only used for read-only comparison in the disposable runner; actual import uses the restricted new-db user. No production restore or verification of external storage, views/routines/events or later-installed providers.

## Group content recovery
Added bounded five-item group checkpoint restore, deterministic nonblocking shared locks, full preflight and undo capture before content effects, per-item durable journal, partial-state detection and no automatic replay or rollback. Existing checkpoint retention preserves the selected target when creating the undo checkpoint. Tests cover duplicate item, busy second item, stale second item, approved group and explicit undo. Native WordPress writers and cross-item provider side effects cannot be made atomic by this mechanism; interrupted journal and guards require reconciliation. Group journal retention is manual for now.

The initial native CHECKSUM/SHOW CREATE comparison flagged every table on both fixture matrices without identifying which component differed. Replaced that comparison with logical metadata and SHA-256 row multiset verification, preserving exact row counts and reporting mismatch categories. The intentionally changed restored row must still fail. This is a revised test, not yet proof that the original discrepancies were harmless; CI must confirm.

Group restore partial-effect regression now injects a native post-save filter that changes the second restored title, provoking a genuine readback mismatch after a side effect. Asserts first item restored, second uncertain, third untouched, all pre-group checkpoints retained, and subsequent approval rejected. No automatic rollback or replay.

Added explicit per-post persistent linking path, default off and host backup attestation gated, with exact preview/config/content hashes, nonblocking configuration and post locks, undo checkpoint and durable before/after journal. Refuses builder serialization and manual anchor rewrites; independent full backup verification is host responsibility. The automated test uses fixture metadata, not a real backup identity, and tests approval/undo. Added tracked-file physical/nonblank line census to lint CI.

Added bounded local orphan candidate graph, title-based source suggestions, explicit skipped/truncated/ambiguous evidence and manager-only access. Tests check actual incoming anchor and source phrase suggestion. No outbound requests, dynamic shortcode execution, or whole-site orphan certification.

Added explicit trusted main-content provider hook, conservative eligible-response page-cache bypass by default, host opt-in to cached linking, native single-site WP Super Cache purge adapter. Regressions exercise real native blocks and Elementor HTML with controlled main-query/final-response adapter, nested markers, excluded layout, unchanged stored bytes and known cache API fixture invocation. Not a real cache eviction test or all-builder certification; pre-PHP cache/CDN and commercial providers require host checks.

Classified stock helper pre-write errors separately from invoked-provider failures, with explicit observed-drift/verified-target/no-change outcomes; queue preserves uncertainty for invoked writes and stops preflight without replay. Commerce proposal approval rechecks read-only preflight before durable execution, with failed preflight distinguished in monitor. Independent WooCommerce processes exercise real order stock reduction while MCP stock increase is paused after expected-value check, verify both deltas and native order repeat protection. No gateway charge, HTTP checkout or production concurrency claim.

Fixed intermittent draft checkpoint readback failure: native wp_update_post clears a draft date unless edit_date is explicitly set for zero-GMT drafts. Restoration and stored linking now preserve intended date semantics; regression uses distinct historical fixture dates, rather than relying on same-second execution. Reference: https://developer.wordpress.org/reference/functions/wp_update_post/.

Revised Elementor adapter fixture to use the provider's actual persisted native widget renderer, matching the existing Elementor portability test. The complete frontend document API did not provide the expected output in WP-CLI. This verifies widget HTML and MCP adapter behavior, not full HTTP template compatibility.

Recovery checkpoint hardening: group-restore and persistent-link undo snapshots now carry protected index holds, bounded to ten total snapshots per post. Capture reads fresh post state under its mutex, validates index and verifies exact CAS/readback, preserves held and selected targets, and retains the new snapshot on uncertain index persistence. Host-only hold release requires hard stop, quiescence/reconciliation confirmations and exact fingerprint. Added regression for reuse, rotation, full capacity, wrong fingerprint and non-destructive release. Existing historical snapshots are not migrated automatically; orphaned payloads after failed index writes are preserved for host inspection.

Independent recovery journal monitor categories expose only bounded owner metadata and recovery point presence/hold status, including after proposal expiry. Interrupted journals are attention items, and generic archive actions cannot change them. Journals remain deliberately retained; host archive/review still required. Commerce maintenance now pages by immutable option ID with auto-released scan mutex and ordinary record locks; uncertainty remains retained. Added standalone journal fixture including owner isolation and metadata-only view.

Reduced repeated schema construction in registry building: explicit module annotation is carried forward, OAuth enabled state evaluated once per build, duplicate names rejected. No cross-request permission cache. Added regression against every module definition plus fresh idempotency policy schema and resource measurements. CI results must be verified before claiming performance improvement; no measured production baseline yet.

Reduced monitor per-row SQL to batches of ten with SQL-enforced 64 KiB payload ceiling and unchanged ordering/owner scope. Added host-only paginated aggregate option-size inventory, conservative 2000-record admission limit for each retained recovery journal category, and bounded host lock inventory payload. No automatic evidence removal. Tests exercise query budget, oversized record exclusion, cursor/aggregate bytes and simulated full capacity. Admission counts are not atomic quotas; audit table and physical storage measurements remain separate.

Added separate static quality workflow (PHPStan level 2, explicit WordPress extension and stubs, full WordPress PHPCS, Composer dependency advisory scan). Raw reports and exit statuses are retained even on failure. No baseline/suppression of findings, missing/malformed reports fail, and a successful runtime integration run does not imply a clean static report. Exact direct QA package versions; transitive Composer lock is generated and retained as artifact for review, not yet committed. No Composer plugins/scripts and no QA packages shipped. This begins rows 35–36; actual findings and remediation remain to be verified.

Initial quality workflow failed at dependency resolution: Composer blocked PHPCS 3.13.5 and listed 3.13.6 as blocked by PKSA-rdkp-vv9z-mjkg. Preserved security blocking; independent PHPStan and standards jobs now resolve separately. PHPCS 3.13.6 is the attempted upstream security-fix version (https://github.com/PHPCSStandards/PHP_CodeSniffer/discussions/1476); no advisory exceptions. Expanded syntax and actual core-only runtime compatibility matrices across PHP 7.4–8.5 (excluding nonexistent 7.5 etc.); no production support claim pending results. Lifecycle reactivation test is not upgrade or uninstall coverage.

First independent quality reports retrieved and inspected: PHPStan 235 file findings (122 class.notFound, 76 function.notFound, 20 method.notFound, 8 constant.notFound, 4 method.nonObject, 2 property.nonObject, 2 property.notFound, 1 variable.undefined); PHPCS 88,396 errors/3,273 warnings, 89,495 fixable; both dependency audits exit zero. Core-only PHP 7.4 and 8.0–8.5 runtime matrix passed before this patch. Added explicit scanned WC/WP-CLI declaration packages and addressed observed undefined checkpoint variable and unchecked object/comment types. No blanket suppression, no claim of clean static analysis or production-wide compatibility. New tests are the existing provider integration/runtime suites.

Follow-up report triage: the second PHPStan run fell from 235 to 69 findings after adding scanned WC/WP-CLI declarations and defensive type/initialization checks. All seven core PHP runtime jobs passed again. Remaining `WC_Order_Item` method findings identified an unguarded provider-filtered line item type. Sales ranking now refuses an unexpected line item instead of producing an incomplete count, with a native order-item filter regression. Also guarded missing OAuth request method, parameterized the host lock pattern, and escaped the fixed Elementor layout class. The exact configured OAuth callback redirect is intentionally retained; callers of step-up still require their own nonce. PHPCS findings remain open, not globally suppressed. No production changes.

Lifecycle hardening preserves all existing features and data. Normal deactivation rotates the batch generation using a database write/readback and unschedules the batch hook; stale jobs stop before new effects while in-flight markers retain uncertainty. New generation checked at each item boundary and displayed in summaries/monitor. Silent upgrades and already-running effects remain outside this guarantee; drain workers before upgrades. Added seven-PHP disposable lifecycle regression for package replacement, normal reactivation and deletion/reinstallation with retained state. No automatic data purge, no production changes.

Deferred only fourteen reviewed declaration-only modules through an exact static autoload map. All feature/hook registrars remain eager; no tool removed or disabled. Replaced the remaining timestamp-style Elementor global-kit mutex with shared owner-bound atomic lock and database-fresh backup verification. Added core discovery/registration and provider kit contention regressions. Monitor does not offer reconciliation based solely on a virtual lifecycle state. No production benchmark or claim that all module loads are eliminated.

Corrected the kit contention regression to use a fresh hash after the approved undo, rather than expecting the original raw settings and post modification timestamp to be byte-identical after native normalization. The expected lock-denial exception remains mandatory, and before/after hashes of the denied attempt must match. Also clear native post/meta cache before reading the active kit. This correction addresses the failing integration assertion; it does not weaken the earlier token-undo check or claim native external editors are synchronized.

Added pinned Elementor 4.3.3 third-party static declarations, scanned only by PHPStan and excluded from plugin packaging. Runtime Elementor fixture observed at 4.4.3, so any mismatch requires actual provider verification. Increased bounded PHPStan finding detail from 30 to 150 entries. No blanket ignores and no change to diagnostic failure gates; dependency resolution and results pending CI.

Third PHPStan run reduced 67 findings to 11 (all unresolved optional-provider symbols or installation constants). Added runtime capability checks on exact fixed provider callbacks, missing native duplication file/constant, CA bundle and DB_NAME. New core-only incomplete SEO fixture exercises missing callable APIs without native plugin loading; full integration still tests actual providers. No ignoreErrors entries or removal of any features. Latest analysis and runtime results pending.
