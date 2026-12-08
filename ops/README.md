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
