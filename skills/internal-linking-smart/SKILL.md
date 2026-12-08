# Smart internal linking
Linking rules: Mohsen Tavoosi, https://mohsentavoosi.com/en/p-en/automate-internal-links-en/

1. Inspect current rules with wp_get_internal_linking. Use real published same-site URLs; verify content intent and avoid linking to the current page. Never invent targets.
2. Suggest ordered keyword groups, including Persian orthographic variants, with a default page cap of one. Reject duplicates across groups. Prefer useful contextual links over volume. Keep existing intentional anchors unless the exact-keyword destination rule applies.
3. Preview candidate JSON and supplied rendered HTML fragments with wp_preview_internal_links; stored editor content is not necessarily the rendered Elementor or commerce output. Check original casing, paragraph caps and cross-area priority.
4. Site-wide replacement or enablement requires wp_request_internal_linking with the current sha256 and explicit browser approval. Do not approve on behalf of the owner. Never request stored-content writes: that mode is intentionally unavailable.
5. On approval, re-read configuration, ask the owner to purge the actual page/CDN cache, and inspect published HTML. Report missing builder hooks, excluded pages, cache limitations and fallback statuses. Do not claim compatibility based on a preview.
6. Existing links, Yoast, Rank Math, schema and indexability remain separate checks. No change to SEO provider settings without authorization.