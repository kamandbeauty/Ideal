# Serial Lite

Independent single-series Android app and central WordPress plugin.

- `wordpress/serial-lite/`: v0.7.0, external video URLs, optional episode images, REST API, broken-link dashboard and scheduled checks, bounded CSV import, preview-confirmed hostname replacement, opt-in daily broken-link digest, opt-in anonymous playback statistics restricted to WordPress administrators.
- `android/`: native Android catalog, cached API, Media3 landscape player, resume, source fallback, track selection, gesture controls and optional anonymous telemetry.
- `tests/check-classifier.php`: eight link classification cases. Run `php tests/check-classifier.php`.

Configure the published app slug and HTTPS API URL, package and display name using Gradle properties `serialApi`, `serialApplicationId`, `serialName`. The default URL is a placeholder. No video files or credentials are included.

Use JDK 17, Android SDK 35 and Gradle 8.9: `cd android && gradle :app:assembleDebug :app:lintDebug`. CI produces a debug APK and unsigned release outputs if successful. Production signing is not configured.

Statistics are off by default. When enabled in WordPress, reports count playback attempts, approximate reported watch time, completed playback events and errors. The public endpoint accepts writes only and is not an authoritative analytics source. Configure abuse protection and disclose telemetry appropriately before release. Session rows expire after 90 days. No account or device ID is sent. Network/server logs may still contain IP addresses.

The player UI is a custom approximation; exact Filmaro visual matching, subtitle timing adjustment, full device tests and production release remain pending.

This branch is intentionally isolated from Ideal; do not merge it into main.

Bulk operations are limited to 100 episodes per submission. CSV import defaults to draft; duplicates are checked by application, season and number. Domain replacement requires a 10-minute preview and rechecks previous values before writing. Email alerts are disabled by default; WP-Cron and configured WordPress mail delivery are required.

Adivery is the sole advertising provider for all generated Serial Lite apps. Direct promotions are disabled. Each app has its own public SDK app ID and banner placement ID, entered in WordPress. The SDK initializes once per process and only after fresh configuration, explicit adult-only app eligibility and local user opt-in. The banner is outside playback; failure must not block watching. Child-directed and mixed-audience apps must keep advertising disabled until suitability, SDK data handling, consent and store rules have been verified. Production SDK integration, manifest audit, policy checks, size and ad delivery are not yet verified. No publisher credentials or test IDs are embedded.

Configure the public Bazaar page URL for sharing and rating. Manual workflow dispatch accepts package, name, HTTPS API and version properties; release builds are unsigned. The branch-only workflow may require equivalent local Gradle invocation.
