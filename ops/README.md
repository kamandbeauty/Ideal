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
