# Apartano database backups

The WordPress administrator chooses a policy under مدیریت ساختمان → پشتیبان‌گیری. The default is off. Save a policy once to initialize both options. The worker runs on the server independently of page traffic. It is not included in the plugin ZIP.

## Server setup

Use Linux with Python 3.9+, WP-CLI and the MySQL/MariaDB dump utilities. Use the same non-root service account for the cron job and the backup folder. Keep the script outside the web root and install it from scripts/apartano-backup.py. Use a dedicated encrypted volume outside **all** web roots, aliases and shared upload folders. The worker checks for owner-only directory permissions and rejects locations inside the WordPress installation. It cannot detect web aliases. The gzip file itself is not encrypted.

Example paths to adapt on the target server:

```sh
install -d -m 700 /srv/private/apartano-db
python3 /opt/apartano/apartano-backup.py --wp /srv/www/apartano --private-dir /srv/private/apartano-db
```

Set the user's crontab PATH so wp, python3, mysql and mysqldump are available. Run hourly, keeping errors visible to the server operator:

```cron
17 * * * * /usr/bin/python3 /opt/apartano/apartano-backup.py --wp /srv/www/apartano --private-dir /srv/private/apartano-db
```

## Operating checks

- The next eligible run is 24 or 168 hours after the last success. The first enabled tick runs immediately. Tehran time is used for display. A warning appears if there has been no heartbeat for two hours. An absent worker cannot report its own failure. Monitor cron exit status separately.
- A single private folder lock excludes concurrent workers on the same host. Use one worker and folder per installation. The SQL export covers the configured database. Use transactional tables, avoid concurrent schema changes and reserve space for SQL, compressed output and existing backups.
- Before publishing, the worker requires the four application table definitions and checks the decompressed bytes against the original SHA-256 digest. The filename includes that digest. This checks file integrity, not logical recoverability. Test restores independently.
- Keep 3, 7, 14 or 30 successful versions. Only names for the current site URL and database are considered. Older files are rechecked before deletion. Changes to site identity can leave prior files for manual review. Disabling the policy preserves files. Changing retention takes effect on the next verified backup.
- On a failure inspect free space, directory ownership, CLI path, database permissions and table availability. Never expose database logs or dumps publicly. Keep a separate encrypted off-site copy, WordPress files, uploads, configuration and salts. If a host is lost the local directory alone is insufficient.
- For recovery, start on a separate offline host with outbound email, messaging, payments and scheduled workers disabled. Check the digest, import into an empty isolated database and verify the actual connected database before any writes. Compare the four application tables, archive boundaries, permissions, image reads and a disposable archived replay. Reset inherited worker settings before bringing a clone online. Production cutover requires a separate release decision.
