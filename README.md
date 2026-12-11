# Serial Lite

Reusable Android player for single-title apps with a shared WordPress catalog plugin.

The default build is **دخترکفشدوزکی و گربه سیاه: بیداری – دوبله فارسی** (`com.ladybug.studiojavid`). For another film or series, add a separate catalog in the WordPress plugin, then build with that catalog URL, a unique application ID and its display name. The existing app keeps its application ID and catalog URL for compatible updates. Use the Android launcher resources for each title’s artwork.

- `wordpress/serial-lite/`: v0.8.0, external video URLs, optional episode images, REST API, broken-link dashboard and scheduled checks, bounded CSV import, preview-confirmed hostname replacement, opt-in daily broken-link digest, opt-in anonymous playback statistics restricted to WordPress administrators.
- `android/`: native Android catalog, cached API, Media3 landscape player, resume, source fallback, track selection, gesture controls and optional anonymous telemetry.
- `tests/check-classifier.php`: eight link classification cases. Run `php tests/check-classifier.php`.

Configure the published app slug and HTTPS API URL, package and display name using Gradle properties `serialApi`, `serialApplicationId`, `serialName`. The default URL is a placeholder. No video files or credentials are included.

Use JDK 17, Android SDK 35 and Gradle 8.9: `cd android && gradle :app:assembleDebug :app:lintDebug`. CI produces a debug APK and unsigned release outputs if successful. For a signed local release, use the existing private keystore with the `SERIAL_LITE_KEYSTORE`, `SERIAL_LITE_STORE_PASSWORD`, `SERIAL_LITE_KEY_ALIAS` and `SERIAL_LITE_KEY_PASSWORD` environment variables. Keep the keystore and passwords outside the Git checkout.

Statistics are off by default. When enabled in WordPress, reports count playback attempts, approximate reported watch time, completed playback events and errors. The public endpoint accepts writes only and is not an authoritative analytics source. Configure abuse protection and disclose telemetry appropriately before release. Session rows expire after 90 days. No account or device ID is sent. Network/server logs may still contain IP addresses.

The player UI is a custom approximation; exact Filmaro visual matching, subtitle timing adjustment, full device tests and production release remain pending.

This branch is intentionally isolated from Ideal; do not merge it into main.

Bulk operations are limited to 100 episodes per submission. CSV import defaults to draft; duplicates are checked by application, season and number. Domain replacement requires a 10-minute preview and rechecks previous values before writing. Email alerts are disabled by default; WP-Cron and configured WordPress mail delivery are required.

Adivery is the sole ad provider. Per-app settings configure an optional catalog banner, rewarded pre-play and fullscreen interstitial mid-play placement IDs and switches. The banner is off by default and uses a separate placement. The optional reward is skipping the one mid-play ad for that episode; declining or unavailable inventory never blocks playback. Mid-play defaults to 50% (25–75% configurable), requires at least 10 minutes duration and 2 minutes actual watching, and runs at most once in the current playback session. SDK initialization requires fresh catalog, adult-only eligibility and local opt-in. Child-directed/mixed-audience apps must remain disabled pending SDK and store-policy verification. Ads are SDK fullscreen formats, not stitched VAST video. Production integration, manifest audit, size and ad lifecycle still require testing.

Configure the public Bazaar page URL for sharing and rating. Manual workflow dispatch accepts package, name, HTTPS API and version properties; release builds are unsigned. The branch-only workflow may require equivalent local Gradle invocation.

Link-health discovery runs every 15 minutes. A separate single-event continuation drains due work at one episode per execution; it does not recur when the queue is empty. The old one-minute recurrence is migrated automatically. WP-Cron timing remains dependent on the host. Administrator-only statistics reports use a 30-second cache; incoming atomic statistics writes remain uncached.

Analytics: UTC rolling 1/7/30/90/365-day reports, application/current season/episode filters, and a daily or monthly trend. Daily aggregates are retained for 730 days. Expired raw sessions are transferred transactionally to an InnoDB archive before deletion, up to seven days per cleanup. Previously deleted records cannot be recovered. The report is bounded to 20,000 daily episode rows; narrower filters are required above that limit. The current season filter depends on existing metadata.
