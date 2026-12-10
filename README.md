# Serial Lite

Independent single-series Android app and central WordPress plugin.

- `wordpress/serial-lite/`: v0.6.0, external video URLs, optional episode images, REST API, broken-link dashboard and scheduled checks, bounded CSV import, preview-confirmed hostname replacement, opt-in daily broken-link digest, opt-in anonymous playback statistics restricted to WordPress administrators.
- `android/`: native Android catalog, cached API, Media3 landscape player, resume, source fallback, track selection, gesture controls and optional anonymous telemetry.
- `tests/check-classifier.php`: eight link classification cases. Run `php tests/check-classifier.php`.

Configure the published app slug and HTTPS API URL, package and display name using Gradle properties `serialApi`, `serialApplicationId`, `serialName`. The default URL is a placeholder. No video files or credentials are included.

Use JDK 17, Android SDK 35 and Gradle 8.9: `cd android && gradle :app:assembleDebug :app:lintDebug`. CI produces a debug APK and unsigned release outputs if successful. Production signing is not configured.

Statistics are off by default. When enabled in WordPress, reports count playback attempts, approximate reported watch time, completed playback events and errors. The public endpoint accepts writes only and is not an authoritative analytics source. Configure abuse protection and disclose telemetry appropriately before release. Session rows expire after 90 days. No account or device ID is sent. Network/server logs may still contain IP addresses.

The player UI is a custom approximation; exact Filmaro visual matching, subtitle timing adjustment, full device tests and production release remain pending.

This branch is intentionally isolated from Ideal; do not merge it into main.

Bulk operations are limited to 100 episodes per submission. CSV import defaults to draft; duplicates are checked by application, season and number. Domain replacement requires a 10-minute preview and rechecks previous values before writing. Email alerts are disabled by default; WP-Cron and configured WordPress mail delivery are required.

Per-app promotion settings provide a clearly labeled first-party text banner with an HTTPS external destination. No ad SDK, tracking or video interruption is included; network ad monetization is not implemented. Configure the public Bazaar page URL to enable sharing and rating navigation. Manual workflow dispatch accepts package, name, HTTPS API and version properties; release builds are unsigned. Since the workflow exists only on the feature branch, manual dispatch may require adding the workflow to the default branch or using the equivalent local Gradle command. Do not merge this isolated project into Ideal main.
