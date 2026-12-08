# Iran-only playback

At splash startup the app checks active VPN transport and calls the first-party HTTPS region endpoint. A foreign result shows exactly:
برای استفاده از امکانات برنامه لطفا vpn خود را خاموش کنید

VPN transport is checked only at splash startup and when the user explicitly retries that startup warning. Playback checks are country-only; no VPN detection occurs inside the player or when returning from the background. The user can retry or continue browsing. Unknown results show a separate connectivity error; no video starts until the region endpoint allows it. Movie/series source launches and native player preparation have country checks. The native player rechecks the server every 30 seconds, stops loading on a detected active-network change (Android 6+), and verifies country again when returning to the foreground. An unknown or denied result stops playback and offers retry; the previous position is retained. These are UX checks, not a security boundary.

## Required production configuration

1. Deploy the Filmaro WordPress plugin on the operator's own HTTPS domain.
2. Install and maintain a trusted GeoIP country database or provider at the CDN/reverse proxy. Determine the country of the actual client connection, accepting forwarded IP only from explicitly trusted proxies. Resolve IPv4 and IPv6. Strip client-supplied country headers.
3. Set the trusted server-side PHP environment/server parameter FILMARO_COUNTRY_CODE to the resolved ISO country code (IR for Iran). Do not populate it directly from an arbitrary HTTP header. If lookup fails, leave unset. The public endpoint /wp-json/filmaro/v1/playback-region returns 200 allowed for IR, 403 blocked for other countries and 503 unknown. Do not cache region decisions.
4. Configure the Android build: -PVOD_REGION_URL=https://YOUR-DOMAIN/wp-json/filmaro/v1/playback-region . The default example.invalid intentionally denies playback until configured. Configure the real VOD_API_URL separately.
5. Apply the same deny-by-default regional rule at the CDN/media origin on every manifest, segment, MP4 byte-range request, download and playback-token issuance. Restrict direct access to the origin and Jellyfin, and use short-lived authorized links. A client-side check cannot prevent direct use of an unprotected URL, remote Cast playback or a network switch mid-stream.
6. Test from Iranian and non-Iranian IPs, VPN on/off, unknown country, offline connection, IPv6, network switches, and forged headers. An Iranian VPN exit may look geographically Iranian; VPN detection is best effort, and IP location is not proof of nationality or physical presence.

Automated verification: Android build and tests passed in run 48023729394; WordPress integration tests (including spoofed country header, IR and NL cases) passed in run 48023721367. The revised startup-only VPN policy and country-only foreground/network monitor still require their own CI and physical-device tests.

No production server or CDN is configured by these commits. The geographic policy is not yet a deployed access-control boundary.
