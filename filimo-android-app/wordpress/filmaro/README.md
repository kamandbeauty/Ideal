# Filmaro VOD — WordPress foundation (0.1.0)

This independent plugin is not the legacy Symfony backend. Install only on a test WordPress site: copy the filmaro directory into wp-content/plugins, activate, create a movie or series in the Persian editorial menus, and create child seasons/episodes using their parent IDs and sequence numbers. Publish only licensed metadata and artwork. Standard WordPress editorial permissions apply.

Public API: /wp-json/filmaro/v1
- GET /catalog?type=movie|series|all&q=&genre=&collection=&page=1&per_page=20
- GET /catalog/{id}
- GET /catalog/{id}/children
Authenticated WordPress REST API (cookie + REST nonce, or an application password over HTTPS for controlled testing):
- GET /me/follows
- PUT /me/follows/{id}
- DELETE /me/follows/{id}

Only published, non-password-protected metadata and valid published parent chains are exposed. The private Jellyfin identifier is never returned. This version does not issue playback URLs or authorize streaming. Follows are stored per WordPress user with a unique database key; notification delivery is not implemented. Mobile login, native client API migration, role separation, billing, and Jellyfin access control are still pending. Do not configure production payments or publish private media URLs in descriptions or WordPress media uploads. Multisite network activation has not been implemented.

CI tests use a disposable WordPress installation. They cover basic API permissions and catalog/follow behavior, not full security, load or runtime app integration. No production site has been modified.
