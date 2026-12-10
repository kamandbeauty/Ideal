# WordPress MCP Bridge 1.0.0-rc.1 release readiness

This is a release candidate, not an approval to deploy. Record the tested tree,
environment and evidence when closing a gate. An unrun check is not a pass.

| Area | Evidence on this candidate | Still needed |
| --- | --- | --- |
| MCP request handling | Disposable WordPress: initialize, malformed handshake validation, exact request IDs, tool discovery, scoped calls, and actual zero-byte HTTP 202 notification serialization. Python preflight checks the complete handshake and sends the negotiated MCP protocol header after initialization. | Verify real TLS, reverse proxy, browser-based ChatGPT OAuth and file import on a disposable external staging site. The synchronous 2026-07-28 path shares the existing APIs and requires real-client staging verification. |
| Core WordPress | Packaged ZIP installed and activated on WordPress 6.9 with PHP 8.4 and a SQLite test adapter. Core smoke, recovery, internal linking, deferred modules and optional-provider fallback passed there. | Run the exact candidate through the existing PHP 7.4–8.5 matrix on MySQL; confirm upgrade and reactivation on supported environments. |
| Builders, SEO and commerce | Existing tools retained. The local suite checked native Gutenberg and installed core-only paths; no third-party compatibility certification. | Check actual WooCommerce, Elementor, Yoast and Rank Math against the candidate. Validate gateway/carrier integrations independently. Native write support for commercial Divi 5/Bricks and full commercial provider coverage are not complete. |
| Recovery | Local content recovery suite passed. No production recovery operation was run. | Verify MySQL concurrency, crash recovery, exact restore and offsite backup. Do not equate content recovery with full arbitrary plugin/theme/configuration rollback. |
| Quality and security | Lint and PHPStan pass; formatting-only commit was checked against the exact significant PHP token stream, including comments/strings and line-sensitive constants. | Retain full PHPCS error/warning reporting until clean. Review remaining query, request/nonce and escaping diagnostics individually. Independently validate authorization, browser approvals and permissions in staging. |
| Delivery | Source and test changes belong on the MCP branch; no production site change. | Review CI for the exact published commit. Do not merge or tag a stable release based on a local smoke result alone. |

## Measured result

- PHP lint: 110 files; PHPStan level 2: zero findings. Composer audits: zero advisories and zero abandoned packages in both QA graphs at the time of this check.
- WordPress on PHP 8.4 / SQLite test adapter: 251 successful assertions across smoke, HTTP notification, module boot, incomplete providers, content recovery, internal linking and step-up enrollment. The SQLite adapter is not evidence about MySQL-specific behavior.
- Python: 11 passing tests. Bundled skills: 46 validated.
- WordPress Coding Standards 3.4.1 / PHP_CodeSniffer 3.13.6, same production file scope: 9,309 before this iteration and 2,536 after (2,132 errors and 404 warnings). No baseline or new suppression. The standards gate is still failing.

## Follow-up formatting check

The formatting pass reduced the same PHPCS report from **2,536 to 2,239**
(1,863 errors and 376 warnings). The number marked fixable by PHPCS went from
378 to 102; the inline control-structure finding went from 141 to zero. No
checks were disabled. This is separate from application security and rollout.

The PHP 7.4-target parser comparison preserved the program structure,
comments, and inline HTML, allowing only the equivalent spelling of standalone
plain-variable counters. PHP lint, PHPStan and all 11 Python tests passed.
The rebuilt package passed 255 assertions on disposable WordPress 6.9 / PHP 8.4 with the SQLite test adapter, including internal linking, SEO output, and actual notification serialization.
Four reported loose comparisons were deliberately not rewritten as strict
comparisons: that can change application behavior. Direct DB reads, cache
policy, SQL parameter binding, and nonce and input warnings still need
individual review. Do not treat PHPCS counts as a vulnerability count.

## Repeat the checks

- With the lockfiles, run `composer --working-dir=qa install --no-plugins --no-scripts`
  and the equivalent command for `qa/wpcs`. Audit both with `composer audit --locked`.
- Run `qa/vendor/bin/phpstan analyse --configuration=qa/phpstan.neon` and
  `qa/wpcs/vendor/bin/phpcs wordpress-mcp.php includes --standard=WordPress`
  after registering the WordPress coding standards as in the quality workflow.
- Run `python3 -m unittest discover -s tests -p 'test_*.py'` and
  `python3 ops/check-skills.py`.
- Install and activate the plugin ZIP on a fresh disposable local WordPress with
  the test administrator `mcp-test-admin` and canonical HTTPS URL. Run
  `wp eval-file tests/smoke.php` and `wp eval-file tests/transport-wire.php` in
  separate WP-CLI invocations. The latter must verify an empty body, not the
  JSON literal `null`.

## Sessionless deployment preflight

On an authorized disposable HTTPS staging site, run:

```sh
python3 ops/check-mcp.py https://staging.example/wp-json/wp-mcp/v1/mcp --modern --bearer
```

The optional modern probe checks the candidate's 2026-07-28 routing metadata,
server discovery, tool/prompt/resource listings, ping, exact RPC IDs, server
identity, rejection of mismatched method headers, and the scoped read-only
site-information call. It does not perform writes or browser OAuth consent.
Without a token, the authenticated check is explicitly skipped. Legacy
preflight remains enabled. Unit fixtures are not external interoperability
evidence; record the actual HTTPS test before closing the release gate.
