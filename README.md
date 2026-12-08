# WordPress MCP Bridge

A small WordPress plugin that exposes a permission-aware, stateless MCP endpoint over the WordPress REST API. It is intended for trusted MCP clients on a private or TLS-protected connection.

## Install

1. Copy this directory to `wp-content/plugins/wordpress-mcp` (or zip the directory and upload it via **Plugins → Add New → Upload Plugin**).
2. Activate **WordPress MCP Bridge**.
3. Create a dedicated WordPress user with only the capabilities needed, then create an **Application Password** under that user's profile. Do not use an administrator account unless its elevated permissions are genuinely required.
4. The MCP endpoint is `https://your-site.example/wp-json/wp-mcp/v1/mcp` and requires an authenticated WordPress user. Require HTTPS; never put credentials in a URL or commit them to source control.

### ChatGPT connection status

The endpoint currently authenticates with WordPress REST authentication (for example, Application Passwords from clients that support HTTP Basic). ChatGPT custom MCP connections use ChatGPT's supported authentication setup, notably OAuth or no authentication; they do not provide a general field for a WordPress Basic username/password. Therefore **this prototype is not yet ready to connect directly to ChatGPT**. Do not make the WordPress endpoint anonymous to work around this.

To make it ChatGPT-ready, the next required piece is a standards-based OAuth authorization flow that authenticates a WordPress account and issues scoped, revocable tokens, or a trusted OAuth-capable gateway in front of the endpoint. This must be implemented and security-tested before publishing the server URL in ChatGPT. ChatGPT's write-action confirmation is client-side and depends on its app/workspace settings; the server must still enforce WordPress capabilities and must never treat the model's text as proof of approval.

## Tools

- `wp_list_content`, `wp_get_content`
- `wp_create_content` (draft by default), `wp_update_content`, `wp_delete_content` (moves to trash)
- `wp_list_categories` (categories and tags)
- `wp_list_media`, `wp_get_media`
- `wp_list_users` (requires `list_users` capability)

Every operation runs as the authenticated WordPress user and checks relevant WordPress capabilities. Content is sanitized using WordPress APIs, result limits are capped at 50, destructive deletion is soft-delete only, and publishing requires publish capability. Start with read-only checks and a least-privilege account. Avoid exposing the endpoint to the public internet without additional network restrictions and monitoring.

### WooCommerce (0.2.0)

Available only when WooCommerce is active. The WordPress account must have product-editing capabilities, including permission to edit each affected product.

- `wp_site_info`: site identity, locale, versions and store currency.
- `wc_list_products`: paginated product listing (limit 1–50), optional SKU filter; use `parent_id` to list variations.
- `wc_get_product`: read a product or variation by ID.
- `wc_update_product_price`: update regular and/or sale price of a simple product or variation; prices are decimal strings in the configured store currency, and an empty sale price removes the discount.
- `wc_update_product_stock`: set absolute quantity on an independently tracked simple product or variation, or set stock status on an untracked product. Parent-managed variations and unsupported product types are rejected for writes.

Always read site currency and product/variation IDs before making changes. Do not assume toman and rial are interchangeable. Read back the saved item and verify storefront behavior. These tools do not yet provide bulk writes or order management. The OAuth connection described above remains unimplemented; live integration testing is required.

## Scope and compatibility

The endpoint implements MCP JSON-RPC initialization, ping, tool discovery, and tool calls using stateless JSON responses. It currently does not implement media upload/edit, taxonomy mutation, user mutation, resources, prompts, or server-initiated notifications. Requires WordPress 6.2+ and PHP 7.4+.

Application Password authentication requires HTTPS on production sites. The normal WordPress REST authentication stack must be enabled; security plugins or hosting firewalls may restrict REST API access. The endpoint path is `wp-json/wp-mcp/v1/mcp` (or the equivalent `?rest_route=/wp-mcp/v1/mcp` on sites without pretty permalinks).
