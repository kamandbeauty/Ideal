# Owner-operated encrypted backup and recovery

These scripts are for a trusted host terminal, not for execution through the remote MCP API. Install WP-CLI, the database export utility it requires, GNU tar and age. Create a private backup directory outside **all** web document roots, with permissions 0700, enough free space and restricted host access. Use an age public recipient created by the owner; keep the private identity separately and offline.

Run:
```bash
bash ops/backup.sh /srv/www/example /srv/private/backups age1YOUR_PUBLIC_RECIPIENT
bash ops/verify-backup.sh /srv/private/backups/ARCHIVE.tar.age /srv/private/identity.txt /srv/private/verification
```

Backup contains the database, WordPress root (plugins, themes, uploads, hidden files), wp-config.php and checksums. Credentials and private customer data are present inside the encrypted archive; do not upload it to ChatGPT, GitHub or a public folder. Plaintext staging is temporary, stored under the private backup directory, and removed on normal exit; disk encryption and monitoring are still recommended. The database export uses a single transaction for transactional tables; it is not an atomic filesystem/database snapshot. Use a maintenance window or a host-level consistent snapshot for an active store. External object storage, external symlink targets, server configuration, DNS, mail and other databases require separate backup. Never run on an untrusted shell or as root just to bypass permissions.

Restoration: verify the encrypted archive first. On an isolated disposable host, decrypt with the owner-held key, inspect archive members, extract only trusted regular files into a new empty directory, review any symlinks, configure an isolated database and credentials, import database.sql using WP-CLI, set the staging URL as appropriate, disable outgoing email/payment webhooks, and verify login, media, products, orders, pages and scheduled jobs. Only then plan a controlled production recovery. These scripts intentionally do not automate destructive restoration into an existing live site.

If a backup command fails, do not treat a partial archive as successful. Retention and off-site copies should be managed by the site owner. A successful integrity check is not a successful restoration test.

## Image transfer example

A file-capable client can send an actual generated JPEG/PNG/WebP through HTTPS using:

```bash
python3 ops/send-image.py https://site.example/wp-json/wp-mcp/v1/images ./image.webp --alt 'Descriptive image ALT' --title 'Image title'
```

Enter the OAuth write token at the prompt. The example refuses redirects and does not print credentials. Native ChatGPT access to generated image bytes and end-to-end OAuth compatibility remain unverified. The plugin cannot retrieve images from a private chat by itself.

## Prepare a complete isolated restoration

`python3 ops/prepare-restore.py ARCHIVE.tar.age /private/age-identity /private/new-restore` decrypts and verifies checksums, then extracts trusted regular files into a **new private directory**, keeping the original configuration and SQL dump separate from the WordPress root. It rejects symlinks, hardlinks, traversal, special files and duplicate paths rather than following them. It does not execute PHP or import SQL. Use a parent directory with 0700 permissions and keep it outside public web roots. The original configuration is renamed `private/original-wp-config.php.txt`; do not install it as wp-config.php. Before booting staging, create a new isolated DB/user, new configuration and salts, review drop-ins and mu-plugins, disable outward network side effects and cron, invalidate copied OAuth tokens and application passwords, and verify recovery. CI separately imports a disposable SQL dump into a fresh restricted database and compares recovered plugin bytes; that is not a production failover drill. Full production recovery still requires owner review to avoid overwriting new orders and payments.

The backup and verification shell scripts now enforce owner-only mode 0700 on their staging parent directories. The owner must still ensure those directories are outside every web server document root and accessible only to trusted host processes. This is host-side recovery, not an MCP database export endpoint.

## Interrupted operations / crash recovery

Use `wp mcp-recovery status` from the trusted site shell to inspect recognized lock fingerprints and the durable package restore journal. Before *any* recovery mutation set `WP_MCP_EMERGENCY_STOP=true` in wp-config.php, stop accepting web requests and drain all PHP workers, stop WP-Cron and external queue workers/native package updates on all hosts sharing the DB. Take a verified backup and reconcile affected order, package and proposal state. No timeout can prove a process is dead; never delete a lock solely because it is old. `wp mcp-recovery reconcile-package JOURNAL_ID --confirm-quiesced=yes` verifies the original/approved target and restores the original directory only if the target is missing and the private original hash matches. It never overwrites an existing target; remaining private artifacts are retained. For a known abandoned lock: `wp mcp-recovery release-lock LOCK_KEY FINGERPRINT --confirm-quiesced=yes --confirm-reconciled=yes`. Refund guards additionally require `--confirm-gateway-reconciled=yes` after checking the actual payment provider and order. The CLI trusts the host owner's confirmation; it cannot prove the other hosts are quiescent. No automatic replay. Package swaps still comprise two atomic individual renames, not one atomic multi-directory transaction. A host crash before journal commit or storage failure may require manual restore from the undo archive. Do not remove private artifacts before verifying them. Resume only after manually reviewing executing/inflight/needs_review records.

Concurrency CI (`.github/workflows/concurrency.yml`) uses disposable MySQL and actual Redis Object Cache. `tests/stress-concurrency.py` runs 10/50/100 independent PHP processes and emits JSONL timing and memory metrics. Do not run this harness on a live site. It does not measure HTTP capacity or prove shared-storage crash safety.

## External signed audit archive (optional)

The host-only `wp mcp-audit export-day YYYY-MM-DD` command verifies each row HMAC and exports bounded ascending pages for a completed UTC day. `python3 ops/archive-audit.py --root /srv/www/site --day YYYY-MM-DD --output-dir /srv/private/audit` assembles a deterministic content-addressed JSON archive in an owner-only 0700 directory outside all web roots. It stops on count changes, malformed records or invalid HMAC. A delayed rerun with changed records produces a distinct archive; compare earlier externally retained copies. Gaps in auto-increment IDs alone do not prove deletion. Long-running transactions, deletion before export, key compromise or salt rotation can still cause missing/unverifiable events. Protect and monitor the source database.

Optional AWS CLI v2 external storage: the owner provisions a private S3 bucket in a separately controlled account with Object Lock enabled, least-privilege writer/verification role, no delete permissions, and appropriate retention/privacy policy. Supply `--bucket BUCKET --bucket-owner ACCOUNT_ID --retention-days 90 --confirm-compliance-retention` to the script. It uses conditional create, server-side encryption, SHA256 checksum and explicit COMPLIANCE retention, then verifies object version, checksum, size and retention using HeadObject. This is intentionally opt-in: compliance retention cannot normally be shortened and storage incurs cost. The script does not provision accounts, buckets, credentials or cron and never removes local logs. Set `WP_MCP_AUDIT_PRESERVE_LOCAL=true` only with storage monitoring if you must suspend local cleanup until an external collector is verified. Schedule archival from a trusted host outside MCP, monitor failed exports and retain remote copies. No live S3 upload has been tested by CI; the local export and verifier are tested with fixtures. Official docs: https://docs.aws.amazon.com/AmazonS3/latest/userguide/object-lock.html and https://docs.aws.amazon.com/cli/latest/reference/s3api/put-object.html.

Noncritical maintenance scan orchestration uses a session-bound MySQL advisory lock with zero wait and automatic release on connection close. It is not a replacement for persistent per-record/refund/package locks, and no existing persistent lock is released solely because of age. If a database proxy or provider does not support named locks, these scans may be skipped; monitor maintenance health and consult the host. A process killed during a critical record mutation still requires the guarded host recovery procedure.
