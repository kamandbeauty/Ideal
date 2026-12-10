# Serial Lite

Independent single-series Android app and central WordPress plugin.

- `wordpress/serial-lite/`: WordPress plugin v0.3.0, external video URLs, optional episode images, REST API, broken-link dashboard and scheduled checks.
- `android/`: native Android catalog, cached API and playback progress data model; PlayerActivity is not yet implemented. Android build is not ready.
- `tests/check-classifier.php`: eight link classification tests. Run `php tests/check-classifier.php`.

Android settings use a placeholder API URL. Configure `serialApi`, `serialApplicationId`, and `serialName` for each licensed series before building. No video files or credentials are included.

This branch is intentionally isolated from the Ideal application; do not merge it into the main branch.
