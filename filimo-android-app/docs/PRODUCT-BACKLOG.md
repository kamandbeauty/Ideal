# VOD product backlog

The user-supplied Filmack feature list is a functional benchmark, not a source-code dependency. Implement independently; do not copy proprietary assets or branding. Existing Apache-licensed repository does not establish rights to all upstream commercial components or media.

## Android / experience
- [x] Initial dark cinematic palette and RTL refinements
- [ ] Full visual redesign, accessibility, responsive layouts and device QA
- [x] Existing content rating field and display in movie/series detail (verify with backend)
- [x] Local per-account resume, playback speed, adaptive quality ceiling (automated baseline build passed)
- [x] Resume/start-over prompt before first playback (source implementation, CI/device QA pending)
- [x] Local SRT/VTT/ASS/SSA import via Android document picker, max 5 MiB, temporary private cache (source implementation, CI/device QA pending)
- [x] Next episode button and navigation through existing access checks (new code, QA pending)
- [x] Local search history with deletion and Persian voice search via installed recognizer (new code, QA pending)
- [ ] Search normalization, advanced filters, pagination, ranking and server-backed suggestions
- [x] Cancellable next-episode autoplay countdown and persistent preference (implementation, QA pending)
- [x] Skip intro/recap with validated WordPress marker metadata and explicit legacy ID mapping (implementation; CI and device QA pending)
- [x] Audio track selection on current ExoPlayer engine (implementation, QA pending)
- [ ] Media3 migration, adaptive HLS/DASH and full subtitle/device QA
- [x] Vertical subtitle drag adjustment and saved position (source implementation, device QA pending)
- [x] Android separate subtitle export via SAF, HTTPS and bounded download, explicit download_allowed flag (source implementation)
- [ ] Server-side subtitle export entitlement and signed URL issuance; verify export on device
- [ ] Protected offline download manager: pause/resume/retry/delete, storage quota and expiry
- [ ] Actor shelves, social links and accurate comment counts
- [ ] Kids content mode and parental limits (without multiple family profiles)

## WordPress backend / commercial
- [x] Initial versioned public metadata REST API and authenticated follow endpoints (WordPress smoke CI pending)
- [ ] Mobile authentication, custom user roles and audit trail
- [ ] Email/OTP login options; provider settings and rate limits
- [x] Initial WordPress catalog admin and API: movies, series, seasons, episodes, genres, collections, cast, age rating (source implementation)
- [ ] Metadata imports using authorized TMDB/IMDb/Opra data sources and applicable terms; no unauthorized scraping
- [x] Per-user follow/unfollow database and REST API (source implementation)
- [ ] Android follow UI/API migration, notifications for new episodes/seasons, update labels and publication scheduling
- [ ] Server-side subscription and transaction verification; idempotent callbacks; market payments
- [ ] Licensed streaming rights windows and territorial availability (subscription model, no individual title sales or rentals)
- [ ] First-party pre-roll ad scheduler, frequency caps, reporting and consent
- [ ] Server-configurable branding and watermark with safe defaults
- [ ] Administrator activity log, catalog and revenue analytics
- [ ] Geolocation policy enforced on server/CDN, not by client claims
- [ ] Jellyfin integration for authorized streaming; no public administrative credentials
- [ ] Signed short-lived playback URLs, account entitlement verification, device limits
- [ ] QR TV pairing: short-lived single-use code, explicit pairing approval, revocation, browser TV client
- [ ] TV native client and web/PWA for iOS

## Explicitly excluded

Owner decision: do not implement music, short-video/reels feed, news/blog, family/multiple profiles, or individual movie purchase/rental. Keep the main movie/series streaming and subscription model. Kids mode, age ratings and parental restrictions remain separate from family profiles. Do not add excluded modules to navigation, backend or future roadmap.

## Release gates
- [x] Debug assembly and automated tests/lint passed for commit f927cc25aef0b406b4268445dc77efe37d052702, run 48016315294
- [x] Debug assembly, unit tests and lint passed for search and next-episode implementation, run 48019052055
- [x] Debug assembly, unit tests and lint passed for autoplay and audio track changes, run 48019949164
- [x] WordPress smoke integration CI passed: 48023721367
- [x] Android build passed with startup-only VPN detection: 48046286128
- [x] Resume/import/drag/export Android CI passed: 48632665096
- [ ] Native client migration and new marker CI verification
- [ ] Physical device and emulator smoke tests (minimum and modern Android)
- [ ] Configure own HTTPS API; never use another operator's service credentials
- [ ] Remove inherited push/analytics identifiers; verify privacy settings
- [ ] Review all billing flows before enabling real payments
- [ ] Raise target SDK after compatibility migration; release signing and AAB
- [ ] Verify rights, dependency provenance and content licenses before public distribution

A checked box is a source implementation or explicitly stated verified baseline, not a claim of end-to-end production readiness.
