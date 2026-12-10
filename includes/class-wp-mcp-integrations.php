<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Explicit owner allowlists. No arbitrary REST proxy or arbitrary PHP execution. */
final class WP_MCP_Integrations {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$tax = array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$' );
		$tid = array( 'type' => 'integer', 'minimum' => 1 );
		$term_ids = array( 'type' => 'array', 'maxItems' => 100, 'uniqueItems' => true, 'items' => $tid );
		$term_fields = array(
			'name' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ),
			'description' => array( 'type' => 'string', 'maxLength' => 5000 ),
			'parent' => array( 'type' => 'integer', 'minimum' => 0 ),
		);
		$name = array(
			'type'      => 'string',
			'maxLength' => 180,
		);
		$json = array(
			'type'      => 'string',
			'maxLength' => 30000,
		);
		return array(
			array( 'wp_get_native_user', 'Read basic single-site user profile, role and state checksum; excludes contact details, credentials and metadata.', self::schema( array( 'id' => $tid ), array( 'id' ) ), true ),
			array( 'wp_list_native_roles', 'List registered roles and whether each is eligible for restricted MCP assignment. No capability changes.', self::schema( array() ), true ),
			array( 'wp_request_user_role_change', 'Request browser-reviewed role replacement for an existing non-privileged user. Only explicitly allowed standard low-privilege roles; no self, administrator, custom role or multisite changes.', self::schema( array( 'id' => $tid, 'role' => array( 'type' => 'string', 'enum' => array( 'subscriber', 'contributor', 'author', 'customer' ) ), 'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ) ), array( 'id', 'role', 'expected_sha256' ) ), false ),
			array( 'wp_list_native_comments', 'List comments by approved moderation state, without email, IP address or private metadata. Administrator only.', self::schema( array( 'status' => array( 'type' => 'string', 'enum' => array( 'approve', 'hold', 'spam', 'trash' ) ), 'post_id' => $tid, 'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ) ), array( 'status' ) ), true ),
			array( 'wp_get_native_comment', 'Read an authorized comment and moderation state checksum, excluding contact and network identifiers.', self::schema( array( 'id' => $tid ), array( 'id' ) ), true ),
			array( 'wp_request_comment_moderation', 'Stage one native comment approval, hold, spam, trash or restore-to-hold operation for browser approval. No permanent deletion.', self::schema( array( 'id' => $tid, 'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'action' => array( 'type' => 'string', 'enum' => array( 'approve', 'hold', 'spam', 'trash', 'restore' ) ) ), array( 'id', 'expected_sha256', 'action' ) ), false ),
			array( 'wp_list_editable_custom_fields', 'Discover explicitly allowed registered scalar post metadata and supported ACF fields for one editable draft. Never returns protected keys or unrelated plugin data.', self::schema( array( 'id' => $tid ), array( 'id' ) ), true ),
			array( 'wp_get_editable_custom_field', 'Read an allowlisted scalar field and its current checksum. Provider must be native or acf.', self::schema( array( 'id' => $tid, 'provider' => array( 'type' => 'string', 'enum' => array( 'native', 'acf' ) ), 'field' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z][a-zA-Z0-9_-]{0,99}$' ) ), array( 'id', 'provider', 'field' ) ), true ),
			array( 'wp_update_editable_custom_field', 'Update an existing allowed scalar field on a draft, with current checksum. No arbitrary metadata, serialized objects, repeater or relationship writes.', self::schema( array( 'id' => $tid, 'provider' => array( 'type' => 'string', 'enum' => array( 'native', 'acf' ) ), 'field' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z][a-zA-Z0-9_-]{0,99}$' ), 'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'value_json' => array( 'type' => 'string', 'maxLength' => 10000 ) ), array( 'id', 'provider', 'field', 'expected_sha256', 'value_json' ) ), false ),
			array( 'wp_preview_native_term_merge', 'Preview transferring all relationships from a source term to a target term, preserving unrelated terms. At most 20 objects. Does not delete the source term.', self::schema( array( 'taxonomy' => $tax, 'source_id' => $tid, 'target_id' => $tid ), array( 'taxonomy', 'source_id', 'target_id' ) ), true ),
			array( 'wp_request_native_term_merge', 'Request reviewed transfer of all source relationships to a target using the exact preview checksum. Source term is retained; no automatic deletion or redirects.', self::schema( array( 'taxonomy' => $tax, 'source_id' => $tid, 'target_id' => $tid, 'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ) ), array( 'taxonomy', 'source_id', 'target_id', 'expected_sha256' ) ), false ),
			array( 'wp_request_native_term_batch', 'Request reviewed replacement of term assignments for up to 20 explicit content records, with expected existing IDs per item. Independent writes, stop on first uncertain result.', self::schema( array( 'taxonomy' => $tax, 'items' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => self::schema( array( 'post_id' => $tid, 'expected_term_ids' => $term_ids, 'term_ids' => $term_ids ), array( 'post_id', 'expected_term_ids', 'term_ids' ) ) ) ), array( 'taxonomy', 'items' ) ), false ),
			array( 'wp_request_native_term_structure', 'Request a reviewed term slug or parent change, or deletion of an unused leaf term. Explicit host maintenance required for deletion. Does not create redirects or merge terms.', self::schema( array(
				'taxonomy' => $tax, 'id' => $tid,
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'action' => array( 'type' => 'string', 'enum' => array( 'move', 'rename_slug', 'delete_empty' ) ),
				'parent' => $term_fields['parent'],
				'slug' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ),
			), array( 'taxonomy', 'id', 'expected_sha256', 'action' ) ), false ),
			array( 'wp_list_native_terms', 'List native terms in an explicitly owner-allowlisted non-commerce taxonomy.', self::schema( array( 'taxonomy' => $tax, 'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ) ), array( 'taxonomy' ) ), true ),
			array( 'wp_get_native_term', 'Read native term metadata and current state checksum.', self::schema( array( 'taxonomy' => $tax, 'id' => $tid ), array( 'taxonomy', 'id' ) ), true ),
			array( 'wp_create_native_term', 'Create a native term in an explicitly writable taxonomy; optional existing parent and slug.', self::schema( $term_fields + array( 'taxonomy' => $tax, 'slug' => array( 'type' => 'string', 'maxLength' => 200 ) ), array( 'taxonomy', 'name' ) ), false ),
			array( 'wp_update_native_term', 'Update name or description with expected checksum; URL and parent changes require a separate reviewed workflow.', self::schema( array( 'taxonomy' => $tax, 'id' => $tid, 'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'name' => $term_fields['name'], 'description' => $term_fields['description'] ), array( 'taxonomy', 'id', 'expected_sha256' ) ), false ),
			array( 'wp_get_native_term_assignments', 'Read current term IDs for an authorized post and allowlisted taxonomy.', self::schema( array( 'taxonomy' => $tax, 'post_id' => $tid ), array( 'taxonomy', 'post_id' ) ), true ),
			array( 'wp_set_native_term_assignments', 'Replace term assignments for an authorized post using exact expected existing term IDs. Never creates terms implicitly.', self::schema( array( 'taxonomy' => $tax, 'post_id' => $tid, 'expected_term_ids' => $term_ids, 'term_ids' => $term_ids ), array( 'taxonomy', 'post_id', 'expected_term_ids', 'term_ids' ) ), false ),
			array( 'wp_list_native_content_types', 'Discover native WordPress post types and associated taxonomies with supported fields and current user capabilities. Administrator only; no custom field values.', self::schema( array() ), true ),
			array( 'wp_list_custom_content', 'List bounded metadata of a custom post type explicitly allowlisted by the site owner. Enforces per-record read permissions; does not expose raw private custom fields.', self::schema( array(
				'type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			), array( 'type' ) ), true ),
			array( 'wp_get_custom_content', 'Read an exact owner-allowlisted custom post, including bounded editable fields and a state checksum. Administrator only.', self::schema( array(
				'id' => array( 'type' => 'integer', 'minimum' => 1 ),
			), array( 'id' ) ), true ),
			array( 'wp_create_custom_content', 'Create a draft in an explicitly owner-allowlisted native custom post type. Does not create types, protected metadata or builder layouts.', self::schema( array(
				'type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
				'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 500 ),
				'content' => array( 'type' => 'string', 'maxLength' => 50000 ),
				'excerpt' => array( 'type' => 'string', 'maxLength' => 2000 ),
			), array( 'type', 'title' ) ), false ),
			array( 'wp_update_custom_content', 'Update only the title, plain text body or excerpt of an allowlisted draft custom post. Requires current state checksum; never changes publication state or native builder data.', self::schema( array(
				'id' => array( 'type' => 'integer', 'minimum' => 1 ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 500 ),
				'content' => array( 'type' => 'string', 'maxLength' => 50000 ),
				'excerpt' => array( 'type' => 'string', 'maxLength' => 2000 ),
			), array( 'id', 'expected_sha256' ) ), false ),
			array( 'wp_request_custom_content_status', 'Request native publish, trash or restore of one explicitly writable custom content record. Requires current record checksum and separate administrator browser approval. Restore always returns to draft; no permanent deletion.', self::schema( array(
				'id' => array( 'type' => 'integer', 'minimum' => 1 ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'action' => array( 'type' => 'string', 'enum' => array( 'publish', 'trash', 'restore' ) ),
			), array( 'id', 'expected_sha256', 'action' ) ), false ),
			array( 'wp_request_mcp_connection_revocation', 'Request revocation of one exact connection from wp_list_mcp_connections. Requires separate browser approval by the administrator; never submit tokens or token hashes.', self::schema( array(
				'connection_ref' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'user_id' => array( 'type' => 'integer', 'minimum' => 1 ),
				'client_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 256 ),
				'expires_utc' => array( 'type' => 'string', 'minLength' => 25, 'maxLength' => 25 ),
			), array( 'connection_ref', 'user_id', 'client_id', 'expires_utc' ) ), false ),
			array( 'wp_get_mcp_client_activity', 'Read signed, paginated authenticated tool outcomes for one public OAuth client ID. Administrator only; no request payloads or credentials.', self::schema( array(
				'client_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 256 ),
				'before' => array( 'type' => 'integer', 'minimum' => 0 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			), array( 'client_id' ) ), true ),
			array( 'wp_list_mcp_connections', 'List current active OAuth connection metadata for administrators. Returns opaque review references, not credentials or token hashes; revocation requires separate browser approval.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_discover_rest_routes', 'Inventory registered REST route patterns and supported HTTP methods, without invoking handlers. Administrator only; does not grant execution.', self::schema( array(
				'namespace' => array( 'type' => 'string', 'maxLength' => 100, 'pattern' => '^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$' ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_request_elementor_mcp_activation', 'Stage explicit administrator-reviewed activation of the installed official Elementor MCP exposure switch. HTTPS single-site only. No account or password creation. Separate browser approval required.', self::schema( array(
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'acknowledge_external_access' => array( 'type' => 'boolean' ),
			), array( 'expected_sha256', 'acknowledge_external_access' ) ), false ),
			array( 'wp_elementor_mcp_status', 'Discover native Elementor MCP abilities for V3/V4, design systems and resources, including exact REST exposure and owner approval state. No activation or remote proxy calls.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_elementor_mcp_components', 'List native Elementor components or inspect selected component override schemas. Owner-allowlisted native read and post permissions required.', self::schema( array(
				'component_ids' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'uniqueItems' => true, 'items' => $tid ),
			) ), true ),
			array( 'wp_request_elementor_component_draft', 'Create one new native Atomic component as a draft from bounded XML. Requires native component permissions, explicit owner allowlist and browser approval; never publishes or updates shared live components.', self::schema( array(
				'input_json' => $json,
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'input_json', 'expected_sha256' ) ), false ),
			array( 'wp_elementor_mcp_interactions_schema', 'Read official Elementor V4 interaction schema from the owner-allowlisted resource. Code effects are not supported by the guarded native edit adapter.', self::schema( array() ), true ),
			array( 'wp_elementor_registered_dynamic_tags', 'List registered Elementor dynamic tag metadata without resolving data or rendering. Exact owner allowlist controls eligibility for future binding.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_elementor_dynamic_bindings', 'Inspect existing persisted dynamic binding identities on one draft, without resolving values or exposing raw settings. Includes exact layout and registry checksums.', self::schema( array(
				'id' => $tid,
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			), array( 'id' ) ), true ),
			array( 'wp_elementor_preview_dynamic_binding', 'Inspect compatibility of one registered dynamic tag and exact widget control on an editable draft. No tag resolution, settings changes or binding writes.', self::schema( array(
				'id' => $tid,
				'element_id' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,64}$' ),
				'control' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9][a-zA-Z0-9_-]{0,149}$' ),
				'tag' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,120}$' ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'id', 'element_id', 'control', 'tag', 'expected_sha256' ) ), true ),
			array( 'wp_elementor_mcp_dynamic_tags', 'Read native Elementor dynamic tag schema through the exact owner-allowlisted resource URI. Does not resolve tag values or read private data.', self::schema( array() ), true ),
			array( 'wp_elementor_mcp_default_styles', 'Read native Atomic default styles for a single supported HTML tag on the active kit, with exact CSS checksum. Owner-allowlisted native ability required.', self::schema( array(
				'tag' => array( 'type' => 'string', 'enum' => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'a', 'button', 'div', 'section' ) ),
			), array( 'tag' ) ), true ),
			array( 'wp_elementor_mcp_breakpoints', 'Inspect active native Elementor responsive breakpoint names and sizes; never changes the active kit.', self::schema( array() ), true ),
			array( 'wp_elementor_mcp_design_tokens', 'Read native Elementor global variables or class inventory from the active kit with an exact checksum. Requires owner-allowlisted resource URI and native read ability.', self::schema( array(
				'kind' => array( 'type' => 'string', 'enum' => array( 'variables', 'classes' ) ),
			), array( 'kind' ) ), true ),
			array( 'wp_elementor_preview_design_restore', 'Inspect a stored design snapshot and preview restoring one existing supported variable through the normal reviewed token update. Does not execute a restore.', self::schema( array(
				'snapshot' => array( 'type' => 'string', 'pattern' => '^wp_mcp_design_snapshot_[a-f0-9]{32}$' ),
				'id' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,100}$' ),
			), array( 'snapshot', 'id' ) ), true ),
			array( 'wp_request_elementor_design_token', 'Stage creation of a native global color/font/size variable or CSS class, or update an existing supported variable by ID. Administrator approval required; no deletion or replacement of global classes.', self::schema( array(
				'kind' => array( 'type' => 'string', 'enum' => array( 'variables', 'classes' ) ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'input_json' => $json,
				'acknowledge_sitewide_effect' => array( 'type' => 'boolean' ),
			), array( 'kind', 'expected_sha256', 'input_json', 'acknowledge_sitewide_effect' ) ), false ),
			array( 'wp_elementor_pro_templates', 'List native Elementor Pro theme templates and popups with bounded pagination. Published templates are inventory-only; no assignment or activation changes.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
				'status' => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'all' ) ),
			) ), true ),
			array( 'wp_elementor_pro_display_rules', 'Inspect stored Pro template draft condition paths and safe popup trigger/rule metadata. No changes or frontend evaluation.', self::schema( array( 'id' => $tid ), array( 'id' ) ), true ),
			array( 'wp_elementor_pro_native_capabilities', 'Discover registered public Elementor abilities relevant to templates, display conditions and popups. Returns exact names and schema fingerprints, not execution or automatic authorization.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_elementor_pro_preview_popup_rules', 'Preview changes to already stored safe scalar popup trigger or timing fields. Preserves unknown fields; no native save, activation or runtime evaluation.', self::schema( array(
				'id' => $tid,
				'expected_template_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'changes_json' => $json,
			), array( 'id', 'expected_template_sha256', 'changes_json' ) ), true ),
			array( 'wp_elementor_pro_preview_display_rules', 'Preview replacing a draft template condition list, validate a limited set of condition paths and report potential conflicts with published templates. Does not save, approve or activate.', self::schema( array(
				'id' => $tid,
				'expected_template_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'conditions' => array( 'type' => 'array', 'maxItems' => 20, 'uniqueItems' => true, 'items' => array( 'type' => 'string', 'maxLength' => 150 ) ),
			), array( 'id', 'expected_template_sha256', 'conditions' ) ), true ),
			array( 'wp_elementor_pro_template_state', 'Read native draft template layout and activation metadata checksums for safe reviewed native content edits. No condition values, publication or activation.', self::schema( array( 'id' => $tid ), array( 'id' ) ), true ),
			array( 'wp_elementor_mcp_document_state', 'Inspect an editable Elementor draft page, full recovery-state checksum and recent native MCP undo points. No public preview token or mutation.', self::schema( array( 'id' => $tid ), array( 'id' ) ), true ),
			array( 'wp_request_elementor_native_publish', 'Request publication of one persisted Elementor draft page with exact recovery-state checksum and separate administrator approval. No autosave promotion or theme template activation.', self::schema( array(
				'id' => $tid,
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'acknowledge_publication' => array( 'type' => 'boolean' ),
			), array( 'id', 'expected_sha256', 'acknowledge_publication' ) ), false ),
			array( 'wp_request_elementor_native_undo', 'Request restoration of an existing native Elementor MCP undo point on a persisted draft page. Requires both document and revision checksums and separate browser approval.', self::schema( array(
				'id' => $tid,
				'revision_id' => $tid,
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'expected_revision_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'id', 'revision_id', 'expected_sha256', 'expected_revision_sha256' ) ), false ),
			array( 'wp_request_elementor_native_edit', 'Stage a native Elementor element edit, append-only composition, single registered widget or owner-enabled addition, replacement or removal of a restricted dynamic binding on a draft. Exact checksum, native validation, recovery and browser approval required.', self::schema( array(
				'id' => $tid,
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'expected_template_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'operation' => array( 'type' => 'string', 'enum' => array( 'append_composition', 'append_widget', 'edit_element', 'remove_dynamic_binding', 'set_dynamic_binding' ) ),
				'input_json' => $json,
			), array( 'id', 'expected_sha256', 'operation', 'input_json' ) ), false ),
			array( 'wp_elementor_mcp_get_structure', 'Read native Elementor V3/V4 page structure using the registered Elementor get-page-structure ability. Requires explicit owner read allowlist and native edit permission. Returns a persisted layout checksum separately from staged data.', self::schema( array(
				'id' => $tid,
				'element_id' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,64}$' ),
				'include_content' => array( 'type' => 'boolean' ),
			), array( 'id' ) ), true ),
			array( 'wp_elementor_mcp_list_resources', 'Read the native Elementor MCP resource catalog through its owner-allowlisted public ability. Does not execute individual resources.', self::schema( array() ), true ),
			array( 'wp_elementor_mcp_read_resource', 'Read an exact owner-allowlisted elementor:// resource through the native public Elementor read-resource ability and native permission checks.', self::schema( array(
				'uri' => array( 'type' => 'string', 'maxLength' => 250, 'pattern' => '^elementor://[a-zA-Z0-9_/-]+$' ),
			), array( 'uri' ) ), true ),
			array( 'wp_elementor_mcp_ability_info', 'Inspect a public registered Elementor native ability and its exact input/output schemas. Does not grant execution permission.', self::schema( array( 'name' => $name ), array( 'name' ) ), true ),
			array( 'wp_elementor_registered_widgets', 'Discover actually registered Elementor widgets, optionally filtered to WoodMart candidates. Read-only metadata; registration does not establish document compatibility.', self::schema( array(
				'provider' => array( 'type' => 'string', 'enum' => array( 'all', 'woodmart' ) ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_elementor_registered_widget_controls', 'Inspect safe control metadata of one exact registered Elementor widget, including WoodMart candidates. No settings values, rendering, mutation or document compatibility claim.', self::schema( array(
				'widget' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,120}$' ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			), array( 'widget' ) ), true ),
			array( 'wp_woodmart_library_read', 'Inspect official WoodMart Gutenberg template search, template details, block inventory or block schemas. Exact installed schema and owner read allowlist required.', self::schema( array(
				'kind' => array( 'type' => 'string', 'enum' => array( 'templates', 'template', 'blocks', 'block_schema', 'attribute_groups' ) ),
				'input_json' => $json,
			), array( 'kind' ) ), true ),
			array( 'wp_woodmart_html_blocks', 'List editable native HTML Blocks with bounded pagination and their content checksums.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_request_woodmart_html_block_draft', 'Create one empty native WoodMart HTML Block draft after separate browser approval. No live assignment or template import.', self::schema( array(
				'title' => array( 'type' => 'string', 'maxLength' => 180 ),
			), array( 'title' ) ), false ),
			array( 'wp_woodmart_queue_status', 'Inspect one native WoodMart Gutenberg batch and distinguish queued from finalized. Does not enable finalization or assert frontend success.', self::schema( array(
				'batch_id' => array( 'type' => 'string', 'maxLength' => 100, 'pattern' => '^[a-zA-Z0-9_-]+$' ),
				'target_id' => $tid,
			), array( 'batch_id', 'target_id' ) ), true ),
			array( 'wp_request_woodmart_layout_draft', 'Create one native WoodMart layout as a draft, empty or from a predefined native template. Requires exact type inventory checksum and administrator approval.', self::schema( array(
				'layout_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_]{1,60}$' ),
				'title' => array( 'type' => 'string', 'maxLength' => 180 ),
				'predefined_name' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,100}$' ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'layout_type', 'title', 'expected_sha256' ) ), false ),
			array( 'wp_woodmart_layout_state', 'Inspect one editable native WoodMart draft layout and its stored assignment conditions using an explicit inventory page.', self::schema( array(
				'id' => $tid,
				'layout_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_]{1,60}$' ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
			), array( 'id', 'layout_type' ) ), true ),
			array( 'wp_request_woodmart_layout_conditions', 'Stage replacement of the full condition set of one WoodMart draft layout. Existing live assignments are not modified.', self::schema( array(
				'id' => $tid,
				'layout_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_]{1,60}$' ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'conditions_json' => $json,
			), array( 'id', 'layout_type', 'expected_sha256', 'conditions_json' ) ), false ),
			array( 'wp_woodmart_layout_inventory', 'Read official WoodMart layout types or saved layout inventory through the exact owner-allowlisted native ability and installed input schema. No layout assignment changes.', self::schema( array(
				'kind' => array( 'type' => 'string', 'enum' => array( 'types', 'layouts' ) ),
				'input_json' => $json,
			), array( 'kind' ) ), true ),
			array( 'wp_woodmart_header_logo_info', 'Inspect the native global header logo ability and optionally preflight an existing raster image attachment. No mutation or header readback. The vendor operation affects all saved headers.', self::schema( array( 'media_id' => $tid ) ), true ),
			array( 'wp_woodmart_theme_setting_state', 'Read a single explicitly owner-approved WoodMart theme setting using the registered native get-theme-setting ability. Supports scalar values only; returns a checksum.', self::schema( array(
				'key' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,100}$' ),
			), array( 'key' ) ), true ),
			array( 'wp_request_woodmart_theme_setting', 'Stage a reviewed update of one owner-approved scalar WoodMart theme setting. Requires exact prior value checksum and acknowledgement of sitewide impact. No arbitrary option updates.', self::schema( array(
				'key' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,100}$' ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'value_json' => array( 'type' => 'string', 'maxLength' => 1000 ),
				'acknowledge_sitewide_effect' => array( 'type' => 'boolean' ),
			), array( 'key', 'expected_sha256', 'value_json', 'acknowledge_sitewide_effect' ) ), false ),
			array( 'wp_request_woodmart_mcp_activation', 'Request browser-reviewed activation of an already-installed WoodMart MCP plugin. Does not install companion plugins, create credentials, or enable arbitrary abilities.', self::schema( array(
				'plugin' => array( 'type' => 'string', 'maxLength' => 180 ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'acknowledge_external_access' => array( 'type' => 'boolean' ),
			), array( 'plugin', 'expected_sha256', 'acknowledge_external_access' ) ), false ),
			array( 'wp_woodmart_mcp_status', 'Discover local WoodMart theme, companion MCP plugins, native block types and registered public WoodMart-named abilities. No remote connection or activation.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_woodmart_mcp_ability_info', 'Inspect the exact schema and approval status of a registered public WoodMart-named native ability. Discovery does not grant execution permission.', self::schema( array( 'name' => $name ), array( 'name' ) ), true ),
			array( 'wp_discover_native_abilities', 'Discover registered public REST abilities and their read/write annotations; discovery does not grant execution access.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_list_allowed_integrations', 'Discover the exact owner-allowlisted REST read routes and native read abilities.', self::schema( array() ), true ),
			array(
				'wp_integration_rest_read',
				'Invoke an exact owner-allowlisted GET route using native REST permissions; bounded response.',
				self::schema(
					array(
						'route'      => $name,
						'query_json' => $json,
					),
					array( 'route' )
				),
				true,
			),
			array( 'wp_integration_ability_info', 'Get a registered and owner-allowlisted read ability schema.', self::schema( array( 'name' => $name ), array( 'name' ) ), true ),
			array(
				'wp_integration_run_read_ability',
				'Execute a specifically owner-reviewed read-only WordPress ability with native input validation and permission callback.',
				self::schema(
					array(
						'name'       => $name,
						'input_json' => $json,
					),
					array( 'name' )
				),
				true,
			),
			array(
				'wp_request_rest_write',
				'Stage an exact owner-allowlisted REST mutation for separate administrator browser approval.',
				self::schema(
					array(
						'route'     => $name,
						'method'    => array(
							'type' => 'string',
							'enum' => array( 'POST', 'PUT', 'PATCH', 'DELETE' ),
						),
						'body_json' => $json,
					),
					array( 'route', 'method', 'body_json' )
				),
				false,
			),
			array(
				'wp_request_ability_write',
				'Stage an explicitly owner-allowlisted native write ability for separate administrator browser approval.',
				self::schema(
					array(
						'name'       => $name,
						'input_json' => $json,
					),
					array( 'name' )
				),
				false,
			),
		);
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}
		return null;}
	private static function cap() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}}
	private static function config( $constant, $pattern ) {
		if ( ! defined( $constant ) ) {
			return array();
		}
		$raw = constant( $constant );
		if ( ! is_array( $raw ) || count( $raw ) > 100 ) {
			throw new Exception( 'Invalid integration allowlist.' );
		}
		$out = array();
		foreach ( $raw as $v ) {
			if ( is_string( $v ) && preg_match( $pattern, $v ) ) {
				$out[] = $v;
			}
		}
		return array_values( array_unique( $out ) );
	}
	private static function routes() {
		// Exact literal paths only. No wildcards, URLs, query strings, encoded
		// paths, or access to the MCP endpoints themselves.
		$routes = self::config( 'WP_MCP_ALLOWED_REST_READS', '~^/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+){1,9}$~D' );
		return array_values(
			array_filter(
				$routes,
				function ( $r ) {
					return stripos( $r, '/wp-mcp/' ) !== 0;
				}
			)
		);
	}
	private static function abilities() {
		return self::config( 'WP_MCP_ALLOWED_READ_ABILITIES', '~^[a-z0-9-]+/[a-z0-9-]+$~D' );}
	private static function decode( $json, $object = false ) {
		if ( ! is_string( $json ) || strlen( $json ) > 30000 ) {
			throw new Exception( 'Invalid JSON input.' );
		}
		$value = json_decode( $json, false, 24 );
		if ( json_last_error() !== JSON_ERROR_NONE || ( $object && ! is_object( $value ) ) ) {
			throw new Exception( 'Invalid JSON object.' );
		}
		return json_decode( $json, true, 24 );
	}
	private static function bounded( $data ) {
		if ( is_wp_error( $data ) ) {
			throw new Exception( 'Native operation failed: ' . $data->get_error_code() );
		}
		$json = wp_json_encode( $data );
		if ( ! is_string( $json ) || strlen( $json ) > 300000 ) {
			throw new Exception( 'Response exceeds 300 KB.' );
		}
		return $data;
	}
	private static function ability( $name ) {
		if ( ! in_array( $name, self::abilities(), true ) || ! function_exists( 'wp_get_ability' ) || ! ( $a = wp_get_ability( $name ) ) ) {
			throw new Exception( 'Ability not installed or not explicitly allowlisted.' );
		}
		// Require native read-only annotation as well as operator review.
		$meta = $a->get_meta();
		if ( ( $meta['show_in_rest'] ?? false ) !== true || ( $meta['annotations']['readonly'] ?? null ) !== true ) {
			throw new Exception( 'Ability lacks a native read-only annotation.' );
		}
		return $a;
	}
	private static function write_routes() {
		$r = self::config( 'WP_MCP_ALLOWED_REST_WRITES', '~^(POST|PUT|PATCH|DELETE) /[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+){1,9}$~D' );
		return array_values(
			array_filter(
				$r,
				function ( $x ) {
					return stripos( explode( ' ', $x, 2 )[1], '/wp-mcp/' ) !== 0;
				}
			)
		);
	}
	private static function write_abilities() {
		return self::config( 'WP_MCP_ALLOWED_WRITE_ABILITIES', '~^[a-z0-9-]+/[a-z0-9-]+$~D' );}
	private static function safe_payload( $v, $depth = 0 ) {
		if ( $depth > 16 ) {
			throw new Exception( 'Payload too deeply nested.' );
		}
		if ( is_array( $v ) ) {
			foreach ( $v as $k => $x ) {
				if ( is_string( $k ) && ( preg_match( '/^_|(?:password|passwd|secret|token|api[_-]?key|authorization|credential)/i', $k ) || in_array( strtolower( $k ), array( 'rest_route', 'method_override' ), true ) ) ) {
					throw new Exception( 'Transport and secret-bearing fields are prohibited.' );
				}
				self::safe_payload( $x, $depth + 1 );
			}
		}
	}
	/** Prevent the generic write bridge from bypassing the header-specific safety gate. */
	private static function woodmart_global_header_write( $name ) {
		return self::woodmart_name( $name ) && 'replace-header-logo' === substr( $name, strpos( $name, '/' ) + 1 );
	}

	public static function review_operation( $kind, $a, $write ) {
		self::cap();
		if ( $kind === 'rest_write' ) {
			// The core Abilities REST runner must not bypass a dedicated safety gate.
			if ( preg_match( '~(?:^|/)((?:woodmart(?:-[a-z0-9-]+)?|xtemos(?:-[a-z0-9-]+)?|wd-mcp)/replace-header-logo)(?:/|$)~iD', $a['route'] ) ) {
				throw new Exception( 'Global WoodMart header logo changes require native header backups and verified readback; use the manual Header Builder.' );
			}
			if ( ! in_array( $a['method'] . ' ' . $a['route'], self::write_routes(), true ) ) {
				throw new Exception( 'Exact REST method and route not allowlisted.' );
			}
			$body = self::decode( $a['body_json'], true );
			self::safe_payload( $body );
			$found = false;
			foreach ( rest_get_server()->get_routes() as $pattern => $handlers ) {
				if ( ! preg_match( '@^' . $pattern . '$@i', $a['route'] ) ) {
					continue;
				}
				foreach ( $handlers as $h ) {
					if ( ! empty( $h['methods'][ $a['method'] ] ) && isset( $h['permission_callback'] ) && is_callable( $h['permission_callback'] ) ) {
						$found = true;
						break 2;}
				}
			}
			if ( ! $found ) {
				throw new Exception( 'Native write route not registered.' );
			}
			if ( ! $write ) {
				return;
			}
			$req = new WP_REST_Request( $a['method'], $a['route'] );
			$req->set_body_params( $body );
			$res = rest_do_request( $req );
			if ( $res->is_error() || $res->get_status() < 200 || $res->get_status() >= 300 ) {
				throw new Exception( 'Native REST operation rejected.' );
			}
			// Do not store or relay arbitrary potentially sensitive response bodies.
			return array(
				'method'            => $a['method'],
				'route'             => $a['route'],
				'http_status'       => $res->get_status(),
				'readback_required' => true,
			);
		}
		if ( $kind === 'ability_write' ) {
			if ( self::woodmart_global_header_write( $a['name'] ) ) {
				throw new Exception( 'Global WoodMart header logo changes require native header backups and verified readback; use the manual Header Builder.' );
			}
			if ( ! in_array( $a['name'], self::write_abilities(), true ) || ! function_exists( 'wp_get_ability' ) || ! ( $ab = wp_get_ability( $a['name'] ) ) ) {
				throw new Exception( 'Write ability not installed or allowlisted.' );
			}
			$meta = $ab->get_meta();
			if ( ( $meta['show_in_rest'] ?? false ) !== true || ( $meta['annotations']['readonly'] ?? null ) !== false ) {
				throw new Exception( 'Explicit native write annotation required.' );
			}
			$input = isset( $a['input_json'] ) ? self::decode( $a['input_json'] ) : null;
			self::safe_payload( $input );
			$schema = $ab->get_input_schema();
			if ( $schema ) {
				$valid = rest_validate_value_from_schema( $input, $schema, 'input' );
				if ( is_wp_error( $valid ) ) {
					throw new Exception( 'Invalid ability input.' );
				}
			}
			if ( ! $write ) {
				return;
			}
			$result = $ab->execute( $input );
			if ( is_wp_error( $result ) ) {
				throw new Exception( 'Native ability rejected the operation.' );
			}
			return array(
				'ability'                   => $a['name'],
				'native_execution_returned' => true,
				'readback_required'         => true,
			);
		}
		throw new Exception( 'Unknown integration operation.' );
	}
	/**
	 * Inventory publicly registered ability descriptions without executing them.
	 *
	 * @param array $args Pagination.
	 * @return array Bounded discovery report.
	 */
	/** Identify candidate provider namespaces, not a proof of code provenance. */
	private static function elementor_mcp_record( $name, $ability ) {
		if ( ! is_string( $name ) || ! preg_match( '~^elementor/[a-z0-9-]+$~D', $name ) || ! is_object( $ability ) || ! is_callable( array( $ability, 'get_meta' ) ) ) {
			return null;
		}
		$meta = $ability->get_meta();
		$public = true === ( $meta['show_in_rest'] ?? false );
		$readonly = $meta['annotations']['readonly'] ?? null;
		$resource = $meta['mcp'] ?? array();
		$uri = is_array( $resource ) ? ( $resource['uri'] ?? null ) : null;
		$resource_uri = is_string( $uri ) && strlen( $uri ) <= 250 && preg_match( '~^elementor://[a-zA-Z0-9_/-]+$~D', $uri ) ? $uri : null;
		return array(
			'name' => $name,
			'public_rest' => $public,
			'read_only' => is_bool( $readonly ) ? $readonly : null,
			'description' => $public ? wp_check_invalid_utf8( substr( wp_strip_all_tags( $ability->get_description() ), 0, 1000 ), true ) : null,
			'mcp_resource_uri' => $resource_uri,
			'owner_allowlisted_read' => $public && true === $readonly && in_array( $name, self::abilities(), true ),
			'owner_allowlisted_write' => $public && false === $readonly && in_array( $name, self::write_abilities(), true ),
			'provider_identity' => 'namespace_candidate',
		);
	}

	/** Read the vendor's switch rather than inferring enablement from ability count. */
	private static function elementor_activation_state() {
		$module = '\Elementor\Modules\Mcp\Module';
		$controller = '\Elementor\MCP\Composer\Admin\McpSettingsController';
		$page = '\Elementor\MCP\Composer\Admin\Page';
		$available = defined( 'ELEMENTOR_VERSION' ) && did_action( 'elementor/loaded' ) && class_exists( $module ) && class_exists( $controller ) && is_callable( array( $module, 'is_active' ) ) && is_callable( array( $controller, 'is_enabled' ) );
		$enabled = $available ? (bool) call_user_func( array( $controller, 'is_enabled' ) ) : null;
		$ready = $available && (bool) call_user_func( array( $module, 'is_active' ) );
		$option = get_option( 'elementor_mcp_enabled', false );
		$known = in_array( $option, array( false, true, '', '0', '1', 0, 1 ), true );
		$version = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null;
		$https = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) && 'https' === wp_parse_url( site_url(), PHP_URL_SCHEME );
		$native_url = null;
		if ( $available && class_exists( $page ) && is_callable( array( $page, 'instance' ) ) ) {
			$admin = call_user_func( array( $page, 'instance' ) );
			if ( is_object( $admin ) && is_callable( array( $admin, 'get_slug' ) ) ) {
				$slug = $admin->get_slug();
				if ( is_string( $slug ) && preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $slug ) ) {
					$native_url = admin_url( 'admin.php?page=' . $slug );
				}
			}
		}
		$state = array(
			'vendor_switch_available' => (bool) $available,
			'enabled' => $enabled,
			'dependencies_ready' => (bool) $ready,
			'elementor_version' => $version,
			'https_configured' => $https,
			'single_site' => ! is_multisite(),
			'known_option_format' => $known,
			'option_agrees_with_vendor' => $known && $available && (bool) $option === $enabled,
		);
		$state['sha256'] = hash( 'sha256', wp_json_encode( array( $state, $option ) ) );
		$state['activation_supported'] = $ready && $https && ! is_multisite() && $state['option_agrees_with_vendor'] && is_string( $version ) && version_compare( $version, '4.3.0', '>=' ) && version_compare( $version, '5.0.0', '<' );
		$state['native_settings_url'] = $native_url;
		$state['browser_approval_required'] = true;
		$state['connection_created'] = false;
		return $state;
	}

	/** Narrow switch adapter, verified against the installed vendor reader. */
	public static function review_elementor_mcp_activation( $a, $write ) {
		self::cap();
		if ( true !== ( $a['acknowledge_external_access'] ?? null ) || ! is_string( $a['expected_sha256'] ?? null ) ) {
			throw new Exception( 'Explicit acknowledgement of external MCP exposure and expected state required.' );
		}
		$key = 'wp_mcp_elementor_activation_lock';
		if ( $write && ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Elementor MCP activation busy.' );
		}
		try {
			$state = self::elementor_activation_state();
			if ( ! $state['activation_supported'] || ! hash_equals( $state['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Elementor activation prerequisites or state changed. Use the vendor settings screen.' );
			}
			if ( ! $write ) {
				return;
			}
			if ( ! is_ssl() ) {
				throw new Exception( 'Administrator approval must use HTTPS.' );
			}
			if ( ! $state['enabled'] ) {
				// Elementor 4.x reads this setting on initialization. Do not
				// manually register its abilities or change adapter filters.
				$old = get_option( 'elementor_mcp_enabled', false );
				update_option( 'elementor_mcp_enabled', true );
				$after = self::elementor_activation_state();
				if ( true !== $after['enabled'] || ! $after['option_agrees_with_vendor'] ) {
					// Only undo our known switch value; never overwrite a different
					// concurrent value from the vendor settings screen.
					if ( in_array( get_option( 'elementor_mcp_enabled', false ), array( true, '1', 1 ), true ) ) {
						if ( false === $old ) {
							delete_option( 'elementor_mcp_enabled' );
						} else {
							update_option( 'elementor_mcp_enabled', $old );
						}
					}
					throw new Exception( 'Vendor did not confirm the switch; inspect native settings before retrying.' );
				}
			}
			return array( 'enabled' => true, 'vendor_switch_verified' => true, 'fresh_request_required' => true, 'endpoint_verified' => false, 'connection_created' => false, 'owner_allowlists_unchanged' => true );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $key );
			}
		}
	}

	private static function elementor_mcp_status( $args ) {
		$loaded = defined( 'ELEMENTOR_VERSION' ) && did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' );
		$rows = array();
		if ( $loaded && function_exists( 'wp_get_abilities' ) ) {
			foreach ( wp_get_abilities() as $name => $ability ) {
				$row = self::elementor_mcp_record( $name, $ability );
				if ( null !== $row ) {
					$rows[ $name ] = $row;
				}
			}
		}
		ksort( $rows, SORT_STRING );
		$features = array(
			'page_structure' => 'elementor/get-page-structure',
			'composition' => 'elementor/build-composition',
			'edit_elements' => 'elementor/manage-elements',
			'global_classes' => 'elementor/manage-classes',
			'global_variables' => 'elementor/manage-global-variable',
			'default_styles_read' => 'elementor/get-default-styles',
			'default_styles_write' => 'elementor/manage-default-styles',
			'components_inventory' => 'elementor/list-components',
			'components_management' => 'elementor/manage-component',
			'widget_schemas' => 'elementor/list-widget-schemas',
			'dynamic_tags' => 'elementor/list-dynamic-tags',
			'resource_catalog' => 'elementor/list-resources',
			'resource_reader' => 'elementor/read-resource',
		);
		$feature_status = array();
		foreach ( $features as $feature => $name ) {
			$feature_status[ $feature ] = array( 'ability' => $name, 'registered' => isset( $rows[ $name ] ), 'public_rest' => $rows[ $name ]['public_rest'] ?? false, 'read_allowed' => $rows[ $name ]['owner_allowlisted_read'] ?? false, 'write_review_allowed' => $rows[ $name ]['owner_allowlisted_write'] ?? false );
		}
		$page = max( 1, min( 1000, (int) ( $args['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $args['limit'] ?? 20 ) ) );
		return array(
			'elementor_loaded' => (bool) $loaded,
			'activation' => self::elementor_activation_state(),
			'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
			'elementor_pro_version' => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : null,
			'native_abilities_available' => function_exists( 'wp_get_abilities' ),
			'mcp_adapter_loaded' => class_exists( '\WP\MCP\Core\McpAdapter', false ),
			'abilities_total' => count( $rows ),
			'page' => $page,
			'limit' => $limit,
			'abilities' => array_values( array_slice( $rows, ( $page - 1 ) * $limit, $limit ) ),
			'features' => $feature_status,
			'read_tool' => 'wp_integration_run_read_ability',
			'write_review_tool' => 'wp_request_ability_write',
			'legacy_editor_preserved' => true,
			'native_resource_tools' => array( 'wp_elementor_mcp_list_resources', 'wp_elementor_mcp_read_resource' ),
			'native_structure_tool' => 'wp_elementor_mcp_get_structure',
			'pro_template_inventory_tool' => 'wp_elementor_pro_templates',
			'pro_template_state_tool' => 'wp_elementor_pro_template_state',
			'registered_dynamic_tags_tool' => 'wp_elementor_registered_dynamic_tags',
			'dynamic_binding_inventory_tool' => 'wp_elementor_dynamic_bindings',
			'dynamic_unbind_owner_enabled' => defined( 'WP_MCP_ALLOW_ELEMENTOR_DYNAMIC_UNBIND' ) && true === WP_MCP_ALLOW_ELEMENTOR_DYNAMIC_UNBIND,
			'dynamic_bind_owner_enabled' => defined( 'WP_MCP_ALLOW_ELEMENTOR_DYNAMIC_BIND' ) && true === WP_MCP_ALLOW_ELEMENTOR_DYNAMIC_BIND,
			'dynamic_bind_supported_tags' => array( 'post-title', 'site-title' ),
			'dynamic_binding_preview_tool' => 'wp_elementor_preview_dynamic_binding',
			'pro_display_rules_tool' => 'wp_elementor_pro_display_rules',
			'pro_display_rules_preview_tool' => 'wp_elementor_pro_preview_display_rules',
			'pro_native_capabilities_tool' => 'wp_elementor_pro_native_capabilities',
			'pro_popup_rules_preview_tool' => 'wp_elementor_pro_preview_popup_rules',
			'registered_widget_inventory_tool' => 'wp_elementor_registered_widgets',
			'registered_widget_controls_tool' => 'wp_elementor_registered_widget_controls',
			'resource_uri_allowlist' => self::elementor_resource_uris(),
			'automatic_allowlisting' => false,
			'remote_mcp_connection' => false,
			'scope' => 'Registration metadata only. Non-public resources and unknown annotations cannot execute through this bridge. Native MCP activation and frontend behavior are not verified.',
		);
	}

	/** Use the public WordPress ability wrapper, never call a private vendor registry directly. */
	/** Use exact, bounded native edits of a persisted draft; never publish or replace a whole page. */
	private static function elementor_revision_state( $id, $revision_id ) {
		if ( ! is_int( $revision_id ) || $revision_id < 1 || (int) wp_is_post_revision( $revision_id ) !== $id || wp_is_post_autosave( $revision_id ) || ! metadata_exists( 'post', $revision_id, '_mcp_undo_point' ) ) {
			throw new Exception( 'Native MCP undo revision unavailable.' );
		}
		$meta = array();
		foreach ( array( '_elementor_data', '_elementor_page_settings', '_wp_page_template', '_mcp_undo_point' ) as $key ) {
			$meta[ $key ] = get_post_meta( $revision_id, $key, false );
		}
		$json = wp_json_encode( $meta );
		if ( ! is_string( $json ) || strlen( $json ) > 2000000 ) {
			throw new Exception( 'Native revision exceeds inspection limit.' );
		}
		return array( 'id' => $revision_id, 'sha256' => hash( 'sha256', $json ), 'meta' => $meta );
	}

	private static function elementor_pro_manager() {
		self::cap();
		if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) || ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) || ! current_user_can( 'edit_theme_options' ) ) {
			throw new Exception( 'Native Elementor Pro and theme edit permission required.' );
		}
		$manager = \Elementor\Plugin::$instance->documents ?? null;
		if ( ! is_object( $manager ) || ! is_callable( array( $manager, 'get_document_types' ) ) ) {
			throw new Exception( 'Native document type registry unavailable.' );
		}
		return $manager;
	}

	private static function elementor_pro_template_type( $manager, $id, $registered ) {
		$doc = $manager->get( $id );
		if ( ! is_object( $doc ) || ! is_callable( array( $doc, 'get_name' ) ) || ! is_callable( array( $doc, 'is_editable_by_current_user' ) ) || ! $doc->is_editable_by_current_user() ) {
			return null;
		}
		$type = $doc->get_name();
		return is_string( $type ) && in_array( $type, array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'product', 'product-archive', 'popup', 'error-404', 'search-results' ), true ) && isset( $registered[ $type ] ) ? $type : null;
	}

	private static function elementor_pro_templates( $a ) {
		$manager = self::elementor_pro_manager();
		$registered = $manager->get_document_types();
		if ( ! is_array( $registered ) ) {
			throw new Exception( 'Native Pro document types unavailable.' );
		}
		list( $page, $limit ) = self::registered_widget_page( $a );
		$status = $a['status'] ?? 'all';
		if ( ! in_array( $status, array( 'draft', 'publish', 'all' ), true ) ) {
			throw new Exception( 'Unsupported template status.' );
		}
		$query = new WP_Query( array( 'post_type' => 'elementor_library', 'post_status' => 'all' === $status ? array( 'draft', 'publish' ) : array( $status ), 'posts_per_page' => $limit, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC', 'no_found_rows' => false ) );
		$items = array();
		foreach ( $query->posts as $p ) {
			if ( ! $p instanceof WP_Post || '' !== $p->post_password || ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$type = self::elementor_pro_template_type( $manager, (int) $p->ID, $registered );
			if ( null === $type ) {
				continue;
			}
			$items[] = array( 'id' => (int) $p->ID, 'title' => sanitize_text_field( $p->post_title ), 'type' => $type, 'status' => $p->post_status, 'edit_url' => admin_url( 'post.php?post=' . $p->ID . '&action=elementor' ), 'native_draft_edit_candidate' => 'draft' === $p->post_status && class_exists( 'WP_MCP_Elementor_Editor' ) && WP_MCP_Elementor_Editor::is_editable_pro_draft( $p ), 'frontend_assignment_verified' => false );
		}
		return self::bounded( array( 'items' => $items, 'page' => $page, 'limit' => $limit, 'library_pages_before_filtering' => (int) $query->max_num_pages, 'has_next_library_page' => $page < (int) $query->max_num_pages, 'filtered_page_may_be_empty' => true, 'publication_supported' => false, 'assignment_write_supported' => false ) );
	}

	private static function elementor_pro_template_state( $id ) {
		if ( ! is_int( $id ) || $id < 1 ) {
			throw new Exception( 'Exact positive template ID required.' );
		}
		$manager = self::elementor_pro_manager();
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$p = get_post( $id );
		if ( ! class_exists( 'WP_MCP_Elementor_Editor' ) || ! WP_MCP_Elementor_Editor::is_editable_pro_draft( $p ) ) {
			throw new Exception( 'Editable native Pro template draft required.' );
		}
		$registered = $manager->get_document_types();
		$type = is_array( $registered ) ? self::elementor_pro_template_type( $manager, $id, $registered ) : null;
		$raw = get_post_meta( $id, '_elementor_data', true );
		if ( null === $type || ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 1000000 || ! is_array( json_decode( $raw, true, 96 ) ) ) {
			throw new Exception( 'Supported persisted Pro template layout required.' );
		}
		$meta = array();
		foreach ( array( '_elementor_conditions', '_elementor_template_type', '_elementor_page_settings', '_elementor_popup_display_settings', '_elementor_popup_settings', '_elementor_edit_mode' ) as $key ) {
			$meta[ $key ] = get_post_meta( $id, $key, false );
		}
		$encoded = wp_json_encode( $meta );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 500000 ) {
			throw new Exception( 'Pro template activation metadata exceeds limit.' );
		}
		$state = array( 'id' => $id, 'type' => $type, 'status' => 'draft', 'title' => $p->post_title, 'activation_sha256' => hash( 'sha256', $encoded ), 'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null, 'elementor_pro_version' => ELEMENTOR_PRO_VERSION );
		$state['template_sha256'] = hash( 'sha256', wp_json_encode( $state ) );
		return self::bounded( $state + array( 'persisted_layout_sha256' => hash( 'sha256', $raw ), 'autosave_present' => (bool) wp_get_post_autosave( $id ), 'assignment_write_supported' => false, 'frontend_verified' => false ) );
	}

	/** Stored condition paths are inspection data, not a native evaluation result. */
	private static function elementor_pro_condition_paths( $id ) {
		$rows = get_post_meta( $id, '_elementor_conditions', false );
		if ( ! is_array( $rows ) || count( $rows ) > 1 || ( $rows && ( ! is_array( $rows[0] ) || array_values( $rows[0] ) !== $rows[0] || count( $rows[0] ) > 100 ) ) ) {
			throw new Exception( 'Unsupported stored native condition format.' );
		}
		$paths = $rows ? $rows[0] : array();
		foreach ( $paths as $path ) {
			if ( ! is_string( $path ) || strlen( $path ) > 150 || ! preg_match( '~^(?:include|exclude)/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+){0,3}$~D', $path ) ) {
				throw new Exception( 'Stored condition contains unsupported path data; inspect native editor.' );
			}
		}
		return $paths;
	}

	private static function elementor_pro_popup_rule_summary( $id ) {
		$rows = get_post_meta( $id, '_elementor_popup_display_settings', false );
		if ( ! is_array( $rows ) || count( $rows ) > 1 || ( $rows && ! is_array( $rows[0] ) ) ) {
			throw new Exception( 'Unsupported stored popup display settings.' );
		}
		$data = $rows ? $rows[0] : array();
		$encoded = wp_json_encode( $data );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 100000 ) {
			throw new Exception( 'Popup settings exceed inspection limit.' );
		}
		$groups = array();
		foreach ( array( 'triggers', 'timing' ) as $group ) {
			$fields = $data[ $group ] ?? array();
			if ( ! is_array( $fields ) || count( $fields ) > 100 ) {
				throw new Exception( 'Unsupported popup rule group.' );
			}
			$items = array();
			foreach ( $fields as $key => $value ) {
				if ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $key ) || preg_match( '/password|secret|token|credential|api[_-]?key|authorization/i', $key ) ) {
					continue;
				}
				$item = array( 'key' => $key, 'value_type' => gettype( $value ) );
				if ( is_bool( $value ) || ( is_int( $value ) && abs( $value ) <= 1000000 ) || ( is_string( $value ) && in_array( $value, array( '', 'yes', 'no', 'on', 'off' ), true ) ) ) {
					$item['stored_value'] = $value;
				}
				$items[] = $item;
			}
			$groups[ $group ] = $items;
		}
		return array( 'groups' => $groups, 'stored_sha256' => hash( 'sha256', $encoded ), 'raw_values_included' => false, 'native_runtime_evaluated' => false );
	}

	private static function elementor_pro_display_rules( $id ) {
		$state = self::elementor_pro_template_state( $id );
		$paths = self::elementor_pro_condition_paths( $id );
		$popup = 'popup' === $state['type'] ? self::elementor_pro_popup_rule_summary( $id ) : null;
		if ( self::elementor_pro_template_state( $id ) !== $state ) {
			throw new Exception( 'Template changed during display rule inspection.' );
		}
		return self::bounded( array( 'id' => $id, 'type' => $state['type'], 'template_sha256' => $state['template_sha256'], 'conditions' => $paths, 'popup_rules' => $popup, 'assignment_write_supported' => false, 'frontend_verified' => false ) );
	}

	/** Inspect installed public ability metadata without executing any ability. */
	private static function elementor_pro_native_capabilities( $a ) {
		self::elementor_pro_manager();
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			throw new Exception( 'Native WordPress ability registry unavailable.' );
		}
		list( $page, $limit ) = self::registered_widget_page( $a );
		$abilities = wp_get_abilities();
		if ( ! is_array( $abilities ) || count( $abilities ) > 5000 ) {
			throw new Exception( 'Unsupported or oversized ability registry.' );
		}
		$rows = array();
		foreach ( $abilities as $name => $ability ) {
			if ( ! is_string( $name ) || ! preg_match( '~^elementor/[a-z0-9-]+$~D', $name ) || ! preg_match( '/(?:^|[-\/])(?:popup|popups|template|templates|condition|conditions|trigger|triggers|theme-builder|display-rules|advanced-rules)(?:-|$)/', $name ) ) {
				continue;
			}
			$row = self::elementor_mcp_record( $name, $ability );
			if ( null === $row || ! $row['public_rest'] ) {
				continue;
			}
			$schema = $ability->get_input_schema();
			$output = $ability->get_output_schema();
			$encoded = wp_json_encode( array( $schema, $output ) );
			if ( ! is_string( $encoded ) || strlen( $encoded ) > 100000 ) {
				throw new Exception( 'Native ability schema exceeds inspection limit.' );
			}
			$rows[ $name ] = array(
				'name' => $name,
				'read_only' => $row['read_only'],
				'owner_allowlisted_read' => $row['owner_allowlisted_read'],
				'owner_allowlisted_write' => $row['owner_allowlisted_write'],
				'schema_sha256' => hash( 'sha256', $encoded ),
				'input_fields' => is_array( $schema['properties'] ?? null ) ? array_slice( array_keys( $schema['properties'] ), 0, 50 ) : array(),
				'provider_identity' => 'namespace_candidate',
				'dedicated_safe_write_adapter_verified' => false,
			);
		}
		ksort( $rows, SORT_STRING );
		return self::bounded( array( 'items' => array_values( array_slice( $rows, ( $page - 1 ) * $limit, $limit ) ), 'total' => count( $rows ), 'page' => $page, 'limit' => $limit, 'registry_sha256' => hash( 'sha256', wp_json_encode( $rows ) ), 'exact_schema_tool' => 'wp_elementor_mcp_ability_info', 'name_filter_is_heuristic' => true, 'executed' => false ) );
	}

	/** Preview only existing safe scalar fields, without inventing vendor keys. */
	private static function elementor_pro_preview_popup_rules( $a ) {
		$id = $a['id'] ?? null;
		$before = self::elementor_pro_display_rules( $id );
		if ( 'popup' !== $before['type'] || ! is_string( $a['expected_template_sha256'] ?? null ) || ! hash_equals( $before['template_sha256'], $a['expected_template_sha256'] ) ) {
			throw new Exception( 'Exact editable popup draft and template checksum required.' );
		}
		$changes = self::decode( $a['changes_json'], true );
		if ( ! $changes || array_diff( array_keys( $changes ), array( 'triggers', 'timing' ) ) ) {
			throw new Exception( 'Only existing trigger and timing groups may be previewed.' );
		}
		$plan = array();
		foreach ( $changes as $group => $fields ) {
			if ( ! is_array( $fields ) || ! $fields || count( $fields ) > 10 ) {
				throw new Exception( 'Provide a bounded group of existing fields.' );
			}
			$known = array_column( $before['popup_rules']['groups'][ $group ], null, 'key' );
			foreach ( $fields as $key => $value ) {
				$record = is_string( $key ) ? ( $known[ $key ] ?? null ) : null;
				if ( ! is_array( $record ) || ! array_key_exists( 'stored_value', $record ) || gettype( $value ) !== gettype( $record['stored_value'] ) ) {
					throw new Exception( 'Unknown, redacted or mismatched popup field type.' );
				}
				if ( is_string( $value ) && ! in_array( $value, array( '', 'yes', 'no', 'on', 'off' ), true ) ) {
					throw new Exception( 'Unsupported popup flag.' );
				}
				if ( is_int( $value ) && ( $value < 0 || $value > 1000000 ) ) {
					throw new Exception( 'Popup integer outside preview limit.' );
				}
				$plan[] = array( 'group' => $group, 'field' => $key, 'before' => $record['stored_value'], 'proposed' => $value, 'changed' => $value !== $record['stored_value'] );
			}
		}
		if ( self::elementor_pro_display_rules( $id ) !== $before ) {
			throw new Exception( 'Popup changed during rule preview.' );
		}
		return self::bounded( array( 'id' => $id, 'template_sha256' => $before['template_sha256'], 'popup_rules_sha256' => $before['popup_rules']['stored_sha256'], 'changes' => $plan, 'unknown_fields_preserved_in_plan' => true, 'native_range_and_dependencies_verified' => false, 'saved' => false, 'activation_supported' => false ) );
	}

	/** Conservative preview of common condition paths; no vendor cache writes. */
	private static function elementor_pro_preview_display_rules( $a ) {
		$id = $a['id'] ?? null;
		$before = self::elementor_pro_display_rules( $id );
		if ( ! is_string( $a['expected_template_sha256'] ?? null ) || ! hash_equals( $before['template_sha256'], $a['expected_template_sha256'] ) ) {
			throw new Exception( 'Template display state changed; inspect it again.' );
		}
		$paths = $a['conditions'] ?? null;
		if ( ! is_array( $paths ) || array_values( $paths ) !== $paths || count( $paths ) > 20 ) {
			throw new Exception( 'A bounded replacement condition list is required.' );
		}
		$seen = array();
		$include = array();
		foreach ( $paths as $path ) {
			if ( ! is_string( $path ) || ! preg_match( '~^(include|exclude)/(general|singular|singular/front_page|singular/post|singular/page|singular/product|archive)$~D', $path, $parts ) || isset( $seen[ $path ] ) ) {
				throw new Exception( 'Only unique common condition paths can be previewed; use native editor for advanced rules.' );
			}
			$opposite = ( 'include' === $parts[1] ? 'exclude/' : 'include/' ) . $parts[2];
			if ( isset( $seen[ $opposite ] ) || ( 'exclude' === $parts[1] && 'general' === $parts[2] ) ) {
				throw new Exception( 'Contradictory or entirely excluded condition list.' );
			}
			$seen[ $path ] = true;
			if ( 'include' === $parts[1] ) {
				$include[] = $parts[2];
			}
			if ( 'singular/product' === $parts[2] && ! post_type_exists( 'product' ) ) {
				throw new Exception( 'Product display requires a registered product post type.' );
			}
		}
		if ( $paths && ! $include ) {
			throw new Exception( 'At least one include condition is required for a nonempty preview.' );
		}
		$manager = self::elementor_pro_manager();
		$registered = $manager->get_document_types();
		if ( ! is_array( $registered ) ) {
			throw new Exception( 'Native Pro document types unavailable.' );
		}
		$query = new WP_Query( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'posts_per_page' => 101, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true, 'cache_results' => false ) );
		$candidates = array();
		$unknown = count( $query->posts ) > 100;
		foreach ( array_slice( $query->posts, 0, 100 ) as $post ) {
			if ( ! $post instanceof WP_Post || '' !== $post->post_password || ! current_user_can( 'edit_post', $post->ID ) ) {
				$unknown = true;
				continue;
			}
			$type = self::elementor_pro_template_type( $manager, (int) $post->ID, $registered );
			if ( null === $type ) {
				$unknown = true;
				continue;
			}
			// Different template families may still overlap; only exact types are compared here.
			if ( $type !== $before['type'] || ! $include ) {
				continue;
			}
			try {
				$existing = self::elementor_pro_condition_paths( (int) $post->ID );
			} catch ( Exception $e ) {
				$unknown = true;
				continue;
			}
			$overlap = false;
			foreach ( $existing as $rule ) {
				if ( 0 !== strpos( $rule, 'include/' ) ) {
					continue;
				}
				$other = substr( $rule, 8 );
				foreach ( $include as $scope ) {
					if ( 'general' === $scope || 'general' === $other || $scope === $other || 0 === strpos( $scope, $other . '/' ) || 0 === strpos( $other, $scope . '/' ) ) {
						$overlap = true;
					}
				}
				if ( ! in_array( $other, array( 'general', 'singular', 'singular/front_page', 'singular/post', 'singular/page', 'singular/product', 'archive' ), true ) ) {
					$unknown = true;
				}
			}
			if ( $overlap ) {
				$candidates[] = array( 'id' => (int) $post->ID, 'type' => $type, 'potential_overlap' => true );
			}
		}
		if ( self::elementor_pro_display_rules( $id ) !== $before ) {
			throw new Exception( 'Target display rules changed during preview.' );
		}
		return self::bounded( array( 'id' => $id, 'type' => $before['type'], 'template_sha256' => $before['template_sha256'], 'before' => $before['conditions'], 'proposed' => $paths, 'added' => array_values( array_diff( $paths, $before['conditions'] ) ), 'removed' => array_values( array_diff( $before['conditions'], $paths ) ), 'potential_conflicts' => $candidates, 'inventory_may_be_incomplete' => $unknown, 'native_conflict_check_performed' => false, 'cross_type_and_exclusion_logic_evaluated' => false, 'saved' => false, 'approval_created' => false, 'activation_supported' => false ) );
	}

	private static function elementor_native_edit_draft_allowed( $p ) {
		return $p instanceof WP_Post && 'draft' === $p->post_status && '' === $p->post_password && current_user_can( 'edit_post', $p->ID ) && ( 'page' === $p->post_type || ( class_exists( 'WP_MCP_Elementor_Editor' ) && WP_MCP_Elementor_Editor::is_editable_pro_draft( $p ) ) );
	}

	private static function elementor_document_state( $id ) {
		$p = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		if ( ! $p instanceof WP_Post || 'page' !== $p->post_type || 'draft' !== $p->post_status || '' !== $p->post_password || ! current_user_can( 'edit_post', $id ) || ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			throw new Exception( 'Editable Elementor draft page required.' );
		}
		$doc = \Elementor\Plugin::$instance->documents->get( $id );
		if ( ! $doc || ! is_callable( array( $doc, 'is_built_with_elementor' ) ) || ! $doc->is_built_with_elementor() ) {
			throw new Exception( 'Native Elementor document required.' );
		}
		$state = WP_MCP_Content_Recovery::dispatch( 'wp_get_content_checkpoint_state', array( 'id' => $id ) );
		if ( 'elementor' !== ( $state['builder'] ?? null ) ) {
			throw new Exception( 'Supported recovery state required.' );
		}
		// Native publication promotes the current user's autosave. Reject ALL
		// autosaves to avoid silently publishing or overwriting another edit.
		$autosave = (bool) wp_get_post_autosave( $id );
		$revisions = array();
		foreach ( wp_get_post_revisions( $id, array( 'posts_per_page' => 10, 'orderby' => 'ID', 'order' => 'DESC' ) ) as $revision ) {
			if ( wp_is_post_autosave( $revision->ID ) || ! metadata_exists( 'post', $revision->ID, '_mcp_undo_point' ) ) {
				continue;
			}
			$row = self::elementor_revision_state( $id, (int) $revision->ID );
			$revisions[] = array( 'id' => $row['id'], 'sha256' => $row['sha256'], 'date_gmt' => $revision->post_modified_gmt );
		}
		return array( 'id' => $id, 'status' => 'draft', 'sha256' => $state['sha256'], 'autosave_present' => $autosave, 'undo_points' => $revisions, 'edit_url' => admin_url( 'post.php?post=' . $id . '&action=elementor' ), 'anonymous_preview_created' => false );
	}

	public static function review_elementor_document_operation( $kind, $a, $write ) {
		self::cap();
		$id = $a['id'] ?? null;
		$publish = 'elementor_native_publish' === $kind;
		if ( ! is_int( $id ) || $id < 1 || ! is_string( $a['expected_sha256'] ?? null ) || ( $publish && ( true !== ( $a['acknowledge_publication'] ?? null ) || ! current_user_can( 'publish_pages' ) ) ) ) {
			throw new Exception( 'Explicit publication acknowledgement, permissions and checksum required.' );
		}
		$name = $publish ? 'elementor/publish-document' : 'elementor/manage-revisions';
		if ( ! function_exists( 'wp_get_ability' ) || ! in_array( $name, self::write_abilities(), true ) || ! ( $ability = wp_get_ability( $name ) ) ) {
			throw new Exception( 'Native document ability not registered or owner-allowlisted.' );
		}
		$meta = $ability->get_meta();
		if ( true !== ( $meta['show_in_rest'] ?? false ) || false !== ( $meta['annotations']['readonly'] ?? null ) ) {
			throw new Exception( 'Public native write annotation required.' );
		}
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( $write && ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Document busy.' );
		}
		try {
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			$before = self::elementor_document_state( $id );
			if ( $before['autosave_present'] || ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Draft changed or has pending autosave.' );
			}
			$input = array( 'post_id' => $id );
			$revision = null;
			if ( ! $publish ) {
				$rid = $a['revision_id'] ?? null;
				$revision = self::elementor_revision_state( $id, $rid );
				if ( ! is_string( $a['expected_revision_sha256'] ?? null ) || ! hash_equals( $revision['sha256'], $a['expected_revision_sha256'] ) ) {
					throw new Exception( 'Native undo revision changed.' );
				}
				$input += array( 'action' => 'restore', 'revision_id' => $rid );
			}
			$schema = $ability->get_input_schema();
			if ( ! is_array( $schema ) || is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
				throw new Exception( 'Native document schema rejected input.' );
			}
			if ( ! $write ) {
				return;
			}
			require_once ABSPATH . 'wp-admin/includes/post.php';
			if ( wp_check_post_lock( $id ) ) {
				throw new Exception( 'Document is open in another editor.' );
			}
			$checkpoint = WP_MCP_Content_Recovery::capture( $id, 'before_' . $kind );
			if ( ! hash_equals( $checkpoint['sha256'], $before['sha256'] ) || wp_get_post_autosave( $id ) ) {
				throw new Exception( 'Draft changed before execution.' );
			}
			$raw = get_post_meta( $id, '_elementor_data', true );
			$result = $ability->execute( $input );
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			if ( ! is_array( $result ) || (int) ( $result['post_id'] ?? 0 ) !== $id ) {
				throw new Exception( 'Native document operation uncertain; inspect checkpoint.' );
			}
			if ( $publish ) {
				if ( 'publish' !== get_post_status( $id ) || 'publish' !== ( $result['status'] ?? null ) || 'draft' !== ( $result['previous_status'] ?? null ) || $raw !== get_post_meta( $id, '_elementor_data', true ) ) {
					throw new Exception( 'Publication readback differs; inspect before retrying.' );
				}
			} else {
				if ( 'draft' !== get_post_status( $id ) || false !== ( $result['staged'] ?? null ) || (int) ( $result['restored_revision_id'] ?? 0 ) !== $revision['id'] ) {
					throw new Exception( 'Native restore readback differs.' );
				}
				foreach ( array( '_elementor_data', '_elementor_page_settings', '_wp_page_template' ) as $key ) {
					if ( get_post_meta( $id, $key, false ) !== $revision['meta'][ $key ] ) {
						throw new Exception( 'Native revision contents differ; inspect checkpoint before retrying.' );
					}
				}
			}
			return array( 'id' => $id, 'status' => get_post_status( $id ), 'checkpoint_id' => $checkpoint['checkpoint_id'], 'native_readback_verified' => true, 'visual_verified' => false, 'undo_revision_id' => is_int( $result['undo_revision_id'] ?? null ) ? $result['undo_revision_id'] : null );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}

	/** Locate a persisted element exactly once, with bounded tree traversal. */
	private static function elementor_target_path( $nodes, $id, &$matches, &$visited, $path = array(), $depth = 0 ) {
		if ( ! is_array( $nodes ) || array_values( $nodes ) !== $nodes || $depth > 40 ) {
			throw new Exception( 'Unsupported Elementor element tree.' );
		}
		foreach ( $nodes as $index => $node ) {
			if ( ++$visited > 10000 || ! is_array( $node ) || ! is_string( $node['id'] ?? null ) ) {
				throw new Exception( 'Invalid or oversized Elementor element tree.' );
			}
			$current = array_merge( $path, array( $index ) );
			if ( $id === $node['id'] ) {
				$matches[] = $current;
			}
			if ( isset( $node['elements'] ) ) {
				self::elementor_target_path( $node['elements'], $id, $matches, $visited, array_merge( $current, array( 'elements' ) ), $depth + 1 );
			}
		}
	}

	/** Accept only existing, accessible raster media with the exact native attachment URL. */
	private static function elementor_validate_widget_media( $value ) {
		if ( ! is_array( $value ) || count( $value ) !== 2 || ! is_int( $value['id'] ?? null ) || $value['id'] < 1 || ! is_string( $value['url'] ?? null ) ) {
			throw new Exception( 'Exact image attachment ID and URL required.' );
		}
		$id = $value['id'];
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$post = get_post( $id );
		$mime = get_post_mime_type( $id );
		$url = wp_get_attachment_url( $id );
		if ( ! $post instanceof WP_Post || 'attachment' !== $post->post_type || 'inherit' !== $post->post_status || '' !== $post->post_password || ! current_user_can( 'edit_post', $id ) || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif' ), true ) || ! wp_attachment_is_image( $id ) || ! is_string( $url ) || $url !== $value['url'] || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || preg_match( '/[\x00-\x20\x7f<>"\x27]/', $url ) ) {
			throw new Exception( 'Accessible raster image with exact native URL required.' );
		}
	}

	private static function elementor_validate_widget_measure( $value, $range ) {
		if ( ( ! is_int( $value ) && ! is_float( $value ) ) || ! is_finite( (float) $value ) || abs( $value ) > 10000 || ( is_numeric( $range['min'] ?? null ) && $value < $range['min'] ) || ( is_numeric( $range['max'] ?? null ) && $value > $range['max'] ) ) {
			throw new Exception( 'Widget measurement outside supported bounds.' );
		}
	}

	private static function elementor_validate_widget_units( $value, $control ) {
		$unit = is_array( $value ) ? ( $value['unit'] ?? null ) : null;
		$units = $control['size_units'] ?? array( 'px' );
		if ( ! is_string( $unit ) || ! is_array( $units ) || ! in_array( $unit, $units, true ) || ! in_array( $unit, array( 'px', '%', 'em', 'rem', 'vh', 'vw', 'vmin', 'vmax', 'deg', 's', 'ms' ), true ) ) {
			throw new Exception( 'Only registered standard measurement units are supported.' );
		}
		$range = $control['range'][ $unit ] ?? array();
		return is_array( $range ) ? $range : array();
	}

	/** Site owners must explicitly map a vendor control to its actual stored ID format.
	 * Never infer a product query from a label or execute arbitrary query arguments.
	 */
	private static function elementor_woo_reference_map( $widget ) {
		$map = defined( 'WP_MCP_WOO_WIDGET_REFERENCES' ) ? WP_MCP_WOO_WIDGET_REFERENCES : array();
		if ( ! is_array( $map ) || count( $map ) > 100 ) {
			throw new Exception( 'Invalid WooCommerce widget reference allowlist.' );
		}
		$out = array();
		foreach ( $map as $key => $rule ) {
			if ( ! is_string( $key ) || ! preg_match( '~^[a-zA-Z0-9_-]{1,120}/[a-zA-Z0-9][a-zA-Z0-9_-]{0,149}$~D', $key ) || ! is_array( $rule ) || array_diff( array_keys( $rule ), array( 'kind', 'format', 'multiple', 'control_type' ) ) || ! in_array( $rule['kind'] ?? null, array( 'product', 'product_cat', 'product_tag' ), true ) || ! in_array( $rule['format'] ?? null, array( 'integer', 'string' ), true ) || ! is_bool( $rule['multiple'] ?? null ) || ! is_string( $rule['control_type'] ?? null ) || ! in_array( $rule['control_type'], array( 'select', 'select2', 'autocomplete', 'query', 'wd_autocomplete' ), true ) ) {
				throw new Exception( 'Invalid exact WooCommerce widget reference rule.' );
			}
			list( $name, $control ) = explode( '/', $key, 2 );
			if ( $widget === $name ) {
				$out[ $control ] = $rule;
			}
		}
		return $out;
	}

	private static function elementor_validate_woo_reference( $value, $control, $rule ) {
		if ( ! function_exists( 'wc_get_product' ) || ! post_type_exists( 'product' ) || ( $control['type'] ?? null ) !== $rule['control_type'] || ( ! empty( $control['multiple'] ) ) !== $rule['multiple'] ) {
			throw new Exception( 'WooCommerce reference control type or multiplicity differs from owner rule.' );
		}
		$values = $rule['multiple'] ? $value : array( $value );
		if ( ! is_array( $values ) || array_values( $values ) !== $values || count( $values ) > 30 ) {
			throw new Exception( 'Only a bounded list of WooCommerce IDs is supported.' );
		}
		$seen = array();
		foreach ( $values as $entry ) {
			if ( 'integer' === $rule['format'] ) {
				if ( ! is_int( $entry ) || $entry < 1 ) {
					throw new Exception( 'Positive integer WooCommerce ID required.' );
				}
			} elseif ( ! is_string( $entry ) || ! preg_match( '/^[1-9][0-9]{0,17}$/D', $entry ) || (string) (int) $entry !== $entry ) {
				throw new Exception( 'Canonical positive decimal WooCommerce ID required.' );
			}
			$id = (int) $entry;
			if ( isset( $seen[ $id ] ) ) {
				throw new Exception( 'Duplicate WooCommerce reference.' );
			}
			$seen[ $id ] = true;
			if ( 'product' === $rule['kind'] ) {
				clean_post_cache( $id );
				wp_cache_delete( $id, 'post_meta' );
				$post = get_post( $id );
				$product = wc_get_product( $id );
				if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password || ! current_user_can( 'edit_post', $id ) || ! $product instanceof WC_Product || 'hidden' === $product->get_catalog_visibility() || 'search' === $product->get_catalog_visibility() ) {
					throw new Exception( 'Only accessible, published catalog-visible products may be referenced.' );
				}
			} else {
				$taxonomy = get_taxonomy( $rule['kind'] );
				if ( ! $taxonomy || ! in_array( 'product', $taxonomy->object_type, true ) || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
					throw new Exception( 'Product taxonomy assignment permission required.' );
				}
				clean_term_cache( $id, $rule['kind'] );
				$term = get_term( $id, $rule['kind'] );
				if ( ! $term instanceof WP_Term || $term->taxonomy !== $rule['kind'] ) {
					throw new Exception( 'Exact existing WooCommerce term required.' );
				}
			}
		}
	}

	/** Validate native URL controls without fetching a URL or accepting raw attributes. */
	private static function elementor_validate_widget_link( $value ) {
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'url', 'is_external', 'nofollow' ) ) || ! is_string( $value['url'] ?? null ) || strlen( $value['url'] ) > 2048 ) {
			throw new Exception( 'Only a bounded native link control is supported.' );
		}
		foreach ( array( 'is_external', 'nofollow' ) as $flag ) {
			if ( isset( $value[ $flag ] ) && ! in_array( $value[ $flag ], array( '', 'on', false, true ), true ) ) {
				throw new Exception( 'Invalid link flag.' );
			}
		}
		$url = $value['url'];
		if ( '' === $url ) {
			return;
		}
		if ( preg_match( '/[\x00-\x20\x7f<>"\x27\\\\]/', $url ) || preg_match( '/%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $url ) ) {
			throw new Exception( 'Unsafe link characters.' );
		}
		if ( preg_match( '~^/(?!/)~D', $url ) || preg_match( '/^#[a-zA-Z0-9_-]{1,120}$/D', $url ) ) {
			return;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! in_array( $parts['scheme'] ?? null, array( 'http', 'https' ), true ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || esc_url_raw( $url, array( 'http', 'https' ) ) !== $url ) {
			throw new Exception( 'Only explicit HTTP(S), site-relative paths or simple anchors are supported.' );
		}
	}

	/** Identify a registered responsive variant, not an arbitrary suffixed setting. */
	private static function elementor_widget_responsive_device( $key, $controls ) {
		if ( ! is_string( $key ) || ! isset( $controls[ $key ] ) ) {
			return null;
		}
		$devices = array( 'desktop', 'widescreen', 'laptop', 'tablet_extra', 'tablet', 'mobile_extra', 'mobile' );
		foreach ( $devices as $device ) {
			$suffix = '_' . $device;
			if ( substr( $key, -strlen( $suffix ) ) !== $suffix ) {
				continue;
			}
			$base = substr( $key, 0, -strlen( $suffix ) );
			if ( is_array( $controls[ $base ] ?? null ) && ( ! empty( $controls[ $base ]['responsive'] ) || ! empty( $controls[ $key ]['responsive'] ) ) && ( $controls[ $base ]['type'] ?? null ) === ( $controls[ $key ]['type'] ?? null ) ) {
				return $device;
			}
		}
		return null;
	}

	/** Read exact native repeater fields; do not infer IDs, execute callbacks or permit nested repeaters. */
	private static function elementor_repeater_fields( $control ) {
		$fields = $control['fields'] ?? null;
		if ( ! is_array( $fields ) || ! $fields || count( $fields ) > 100 ) {
			throw new Exception( 'Unsupported native repeater field inventory.' );
		}
		$out = array();
		foreach ( $fields as $key => $field ) {
			$name = is_array( $field ) ? ( $field['name'] ?? ( is_string( $key ) ? $key : null ) ) : null;
			if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,149}$/D', $name ) || isset( $out[ $name ] ) || ! is_string( $field['type'] ?? null ) ) {
				throw new Exception( 'Ambiguous native repeater field schema.' );
			}
			$out[ $name ] = $field;
		}
		return $out;
	}

	private static function elementor_safe_widget_control_key( $key, $control ) {
		return is_string( $key ) && is_array( $control ) && (bool) preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,149}$/D', $key ) && ! preg_match( '/password|passwd|secret|token|api[_-]?key|authorization|credential|(?:^|_)(?:html|css|script|shortcode|query|callback)(?:_|$)/i', $key ) && ( ! preg_match( '/(?:^|_)url(?:_|$)/i', $key ) || 'url' === ( $control['type'] ?? null ) );
	}

	private static function elementor_validate_repeater( $value, $control, $previous ) {
		if ( ! is_array( $value ) || array_values( $value ) !== $value || count( $value ) > 20 || ! is_array( $previous ) || array_values( $previous ) !== $previous || count( $previous ) > 100 ) {
			throw new Exception( 'Repeater requires a bounded ordered row list.' );
		}
		$fields = self::elementor_repeater_fields( $control );
		$old = array();
		foreach ( $previous as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['_id'] ?? null ) || isset( $old[ $row['_id'] ] ) ) {
				throw new Exception( 'Existing repeater row identities are ambiguous.' );
			}
			$old[ $row['_id'] ] = $row;
		}
		$seen = array();
		foreach ( $value as $row ) {
			$id = is_array( $row ) ? ( $row['_id'] ?? null ) : null;
			if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{7}$/D', $id ) || isset( $seen[ $id ] ) || count( $row ) < 2 || count( $row ) > 31 ) {
				throw new Exception( 'Each repeater row requires a unique seven-character hex ID and bounded fields.' );
			}
			$seen[ $id ] = true;
			$prior = $old[ $id ] ?? array();
			// Preserve existing uneditable data exactly; removal of a row is an explicit reviewed operation.
			foreach ( $prior as $key => $entry ) {
				if ( ! array_key_exists( $key, $row ) ) {
					throw new Exception( 'Existing repeater fields may not be silently removed.' );
				}
			}
			foreach ( $row as $key => $entry ) {
				if ( '_id' === $key ) {
					continue;
				}
				$field = $fields[ $key ] ?? null;
				if ( ! self::elementor_safe_widget_control_key( $key, $field ) || 'repeater' === ( $field['type'] ?? null ) ) {
					throw new Exception( 'Unsupported repeater field; use a dedicated adapter.' );
				}
				if ( ! empty( $prior['__dynamic__'][ $key ] ) || ! empty( $prior['__globals__'][ $key ] ) ) {
					throw new Exception( 'Bound repeater controls require a dedicated adapter.' );
				}
				self::elementor_validate_widget_control_value( $entry, $field );
			}
		}
	}

	private static function elementor_validate_widget_control_value( $value, $control, $woo_rule = null ) {
		self::safe_payload( $value );
		$type = $control['type'] ?? null;
		if ( null !== $woo_rule ) {
			self::elementor_validate_woo_reference( $value, $control, $woo_rule );
		} elseif ( 'text' === $type || 'textarea' === $type ) {
			if ( ! is_string( $value ) || strlen( $value ) > 2000 || sanitize_textarea_field( $value ) !== $value || preg_match( '/[<>\[\]]/', $value ) ) {
				throw new Exception( 'Only bounded plain text widget controls are supported.' );
			}
		} elseif ( 'url' === $type ) {
			self::elementor_validate_widget_link( $value );
		} elseif ( 'media' === $type ) {
			self::elementor_validate_widget_media( $value );
		} elseif ( 'gallery' === $type ) {
			if ( ! is_array( $value ) || array_values( $value ) !== $value || count( $value ) > 20 ) {
				throw new Exception( 'Gallery requires a list of at most twenty registered images.' );
			}
			$seen = array();
			foreach ( $value as $image ) {
				self::elementor_validate_widget_media( $image );
				if ( isset( $seen[ $image['id'] ] ) ) {
					throw new Exception( 'Duplicate gallery attachment.' );
				}
				$seen[ $image['id'] ] = true;
			}
		} elseif ( 'slider' === $type ) {
			$range = self::elementor_validate_widget_units( $value, $control );
			if ( count( $value ) !== 2 || ! array_key_exists( 'size', $value ) ) {
				throw new Exception( 'Slider requires exactly size and unit.' );
			}
			self::elementor_validate_widget_measure( $value['size'], $range );
		} elseif ( 'dimensions' === $type ) {
			$range = self::elementor_validate_widget_units( $value, $control );
			if ( count( $value ) !== 6 || ! is_bool( $value['isLinked'] ?? null ) ) {
				throw new Exception( 'Four dimensions, unit and boolean link flag required.' );
			}
			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				self::elementor_validate_widget_measure( $value[ $side ] ?? null, $range );
				if ( $value['isLinked'] && $value[ $side ] !== $value['top'] ) {
					throw new Exception( 'Linked dimensions must match.' );
				}
			}
		} elseif ( 'select2' === $type && true === ( $control['multiple'] ?? false ) ) {
			if ( ! is_array( $value ) || array_values( $value ) !== $value || count( $value ) > 30 || ! is_array( $control['options'] ?? null ) ) {
				throw new Exception( 'Bounded multi-select option list required.' );
			}
			$seen = array();
			foreach ( $value as $option ) {
				if ( ! is_string( $option ) || ! array_key_exists( $option, $control['options'] ) || isset( $seen[ $option ] ) ) {
					throw new Exception( 'Unknown or duplicate multi-select option.' );
				}
				$seen[ $option ] = true;
			}
		} elseif ( in_array( $type, array( 'select', 'choose', 'select2' ), true ) ) {
			if ( ! is_string( $value ) || ! is_array( $control['options'] ?? null ) || ! array_key_exists( $value, $control['options'] ) ) {
				throw new Exception( 'Select one exact registered widget option.' );
			}
		} elseif ( 'switcher' === $type ) {
			$on = $control['return_value'] ?? 'yes';
			if ( ! is_string( $on ) || ! is_string( $value ) || ! in_array( $value, array( '', $on ), true ) ) {
				throw new Exception( 'Unsupported switcher value.' );
			}
		} elseif ( 'number' === $type ) {
			if ( ( ! is_int( $value ) && ! is_float( $value ) ) || ! is_finite( (float) $value ) || abs( $value ) > 1000000 || ( is_numeric( $control['min'] ?? null ) && $value < $control['min'] ) || ( is_numeric( $control['max'] ?? null ) && $value > $control['max'] ) ) {
				throw new Exception( 'Widget number outside supported bounds.' );
			}
		} elseif ( 'color' === $type ) {
			if ( ! is_string( $value ) || ! preg_match( '/^#[a-fA-F0-9]{6}(?:[a-fA-F0-9]{2})?$/D', $value ) ) {
				throw new Exception( 'Use an explicit hexadecimal widget color.' );
			}
		} else {
			throw new Exception( 'Widget control type requires a dedicated adapter.' );
		}
	}

	/** For settings-only V3 widget updates, verify registry controls and the complete expected tree. */
	private static function elementor_widget_expected_tree( $raw, $op ) {
		$tree = json_decode( $raw, true, 96 );
		$matches = array();
		$visited = 0;
		self::elementor_target_path( $tree, $op['element_id'], $matches, $visited );
		if ( count( $matches ) !== 1 ) {
			throw new Exception( 'Exactly one persisted Elementor target required.' );
		}
		$node = &$tree;
		foreach ( $matches[0] as $part ) {
			$node = &$node[ $part ];
		}
		if ( 'update' !== $op['action'] || ! array_key_exists( 'settings', $op ) || 'widget' !== ( $node['elType'] ?? null ) ) {
			unset( $node );
			return null;
		}
		if ( ! is_array( $op['settings'] ) || ! $op['settings'] || count( $op['settings'] ) > 30 || array_diff( array_keys( $op ), array( 'action', 'element_id', 'settings' ) ) || ! is_array( $node['settings'] ?? null ) ) {
			throw new Exception( 'Use a separate settings-only operation for registered widget controls.' );
		}
		$name = $node['widgetType'] ?? null;
		$widgets = self::registered_elementor_widgets();
		$widget = is_string( $name ) ? ( $widgets[ $name ] ?? null ) : null;
		if ( null === self::registered_widget_record( $name, $widget ) || ! is_callable( array( $widget, 'get_controls' ) ) ) {
			throw new Exception( 'Persisted widget type is not registered.' );
		}
		$controls = $widget->get_controls();
		if ( ! is_array( $controls ) || count( $controls ) > 5000 ) {
			throw new Exception( 'Widget control registry unavailable.' );
		}
		$woo_rules = self::elementor_woo_reference_map( $name );
		$active_devices = null;
		foreach ( $op['settings'] as $key => $value ) {
			$control = is_string( $key ) ? ( $controls[ $key ] ?? null ) : null;
			if ( ! is_array( $control ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,149}$/D', $key ) || preg_match( '/password|passwd|secret|token|api[_-]?key|authorization|credential|(?:^|_)(?:html|css|script|shortcode|query|callback)(?:_|$)/i', $key ) || ( preg_match( '/(?:^|_)url(?:_|$)/i', $key ) && 'url' !== ( $control['type'] ?? null ) ) ) {
				throw new Exception( 'Unknown or unsupported registered widget control.' );
			}
			$type = $control['type'] ?? null;
			$device = self::elementor_widget_responsive_device( $key, $controls );
			if ( null !== $device && 'desktop' !== $device ) {
				if ( null === $active_devices ) {
					$active_devices = array_column( self::elementor_breakpoints()['breakpoints'], 'name' );
				}
				if ( ! in_array( $device, $active_devices, true ) ) {
					throw new Exception( 'Responsive control targets an inactive breakpoint.' );
				}
			}
			if ( 'repeater' === $type ) {
				if ( isset( $woo_rules[ $key ] ) ) {
					throw new Exception( 'Repeater reference mappings are unsupported.' );
				}
				self::elementor_validate_repeater( $value, $control, $node['settings'][ $key ] ?? array() );
			} else {
				self::elementor_validate_widget_control_value( $value, $control, $woo_rules[ $key ] ?? null );
			}
			if ( ! empty( $node['settings']['__dynamic__'][ $key ] ) || ! empty( $node['settings']['__globals__'][ $key ] ) ) {
				throw new Exception( 'Dynamic or global widget binding requires a dedicated adapter.' );
			}
			$node['settings'][ $key ] = $value;
		}
		unset( $node );
		return $tree;
	}

	/** Return the unique container path used for append-only readback. */
	private static function elementor_append_parent_path( $tree, $parent ) {
		if ( 'document' === $parent ) {
			return array();
		}
		if ( ! is_string( $parent ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $parent ) ) {
			throw new Exception( 'Exact append parent required.' );
		}
		$matches = array();
		$visited = 0;
		self::elementor_target_path( $tree, $parent, $matches, $visited );
		if ( count( $matches ) !== 1 ) {
			throw new Exception( 'Append parent is missing or ambiguous.' );
		}
		$node = $tree;
		foreach ( $matches[0] as $part ) {
			$node = $node[ $part ];
		}
		if ( ! is_array( $node['elements'] ?? null ) || array_values( $node['elements'] ) !== $node['elements'] ) {
			throw new Exception( 'Append parent has no persisted child list.' );
		}
		return array_merge( $matches[0], array( 'elements' ) );
	}

	/** Validate the entire persisted element tree in one bounded traversal. */
	private static function elementor_tree_ids( $nodes, &$seen, $depth = 0 ) {
		if ( ! is_array( $nodes ) || array_values( $nodes ) !== $nodes || $depth > 40 ) {
			throw new Exception( 'Unsupported Elementor element tree.' );
		}
		foreach ( $nodes as $node ) {
			$id = is_array( $node ) ? ( $node['id'] ?? null ) : null;
			if ( ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $id ) || isset( $seen[ $id ] ) || count( $seen ) >= 10000 ) {
				throw new Exception( 'Invalid, duplicate or excessive Elementor element IDs.' );
			}
			$seen[ $id ] = true;
			if ( array_key_exists( 'elements', $node ) ) {
				self::elementor_tree_ids( $node['elements'], $seen, $depth + 1 );
			}
		}
	}

	/** Revalidate the selected native widget and every proposed control. */
	private static function elementor_validate_append_widget( $widget_name, $widget_settings ) {
		$widgets = self::registered_elementor_widgets();
		if ( null === self::registered_widget_record( $widget_name, $widgets[ $widget_name ] ?? null ) ) {
			throw new Exception( 'Requested widget is not registered.' );
		}
		if ( $widget_settings ) {
			$test_tree = array( array( 'id' => 'mcp-test', 'elType' => 'widget', 'widgetType' => $widget_name, 'settings' => array(), 'elements' => array() ) );
			self::elementor_widget_expected_tree( wp_json_encode( $test_tree ), array( 'action' => 'update', 'element_id' => 'mcp-test', 'settings' => $widget_settings ) );
		}
	}

	private static function elementor_append_readback( $raw, $after, $parent, $ids, $widget = null, $settings = array() ) {
		$before = json_decode( $raw, true, 96 );
		$actual = json_decode( $after, true, 96 );
		if ( ! is_array( $before ) || array_values( $before ) !== $before || ! is_array( $actual ) || array_values( $actual ) !== $actual || ! is_array( $ids ) || array_values( $ids ) !== $ids || ! $ids || count( $ids ) > 100 ) {
			throw new Exception( 'Unsupported append readback.' );
		}
		$before_ids = array();
		$actual_ids = array();
		self::elementor_tree_ids( $before, $before_ids );
		self::elementor_tree_ids( $actual, $actual_ids );
		$path = self::elementor_append_parent_path( $before, $parent );
		if ( self::elementor_append_parent_path( $actual, $parent ) !== $path ) {
			throw new Exception( 'Append parent moved unexpectedly.' );
		}
		$old_children = $before;
		$children = &$actual;
		foreach ( $path as $part ) {
			$old_children = $old_children[ $part ];
			$children = &$children[ $part ];
		}
		$added = array_slice( $children, count( $old_children ) );
		if ( count( $added ) !== count( $ids ) ) {
			throw new Exception( 'Unexpected number of appended elements.' );
		}
		$seen = array();
		foreach ( $ids as $i => $id ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $id ) || isset( $seen[ $id ] ) || ( $added[ $i ]['id'] ?? null ) !== $id ) {
				throw new Exception( 'Native appended element IDs differ from persisted IDs.' );
			}
			$seen[ $id ] = true;
			if ( isset( $before_ids[ $id ] ) || ! isset( $actual_ids[ $id ] ) ) {
				throw new Exception( 'Appended element ID is not a new unique ID.' );
			}
		}
		if ( null !== $widget ) {
			if ( count( $added ) !== 1 || 'widget' !== ( $added[0]['elType'] ?? null ) || $widget !== ( $added[0]['widgetType'] ?? null ) ) {
				throw new Exception( 'Persisted widget type differs from request.' );
			}
			foreach ( $settings as $key => $value ) {
				if ( ! array_key_exists( $key, $added[0]['settings'] ?? array() ) || $added[0]['settings'][ $key ] !== $value ) {
					throw new Exception( 'Persisted new widget settings differ from request.' );
				}
			}
		}
		$children = array_slice( $children, 0, count( $old_children ) );
		unset( $children );
		if ( $actual !== $before ) {
			throw new Exception( 'Append unexpectedly modified existing elements; inspect recovery checkpoint.' );
		}
	}

	private static function elementor_native_edit_safe_payload( $input, $depth = 0 ) {
		if ( $depth > 16 ) {
			throw new Exception( 'Native edit payload too deeply nested.' );
		}
		if ( ! is_array( $input ) ) {
			return;
		}
		foreach ( $input as $key => $value ) {
			if ( '_id' === $key ) {
				if ( ! is_string( $value ) || ! preg_match( '/^[a-f0-9]{7}$/D', $value ) ) {
					throw new Exception( 'Invalid native repeater row ID.' );
				}
				continue;
			}
			// Reuse the generic key validator without bypassing other reserved fields.
			self::safe_payload( array( $key => null ) );
			self::elementor_native_edit_safe_payload( $value, $depth + 1 );
		}
	}

	/**
	 * Remove one existing element-level dynamic binding via the native document
	 * save path. No tag creation, arbitrary reserved keys or raw metadata writes.
	 */
	private static function elementor_unbind_plan( $a ) {
		$set = 'set_dynamic_binding' === ( $a['operation'] ?? null );
		$enabled = $set ? ( defined( 'WP_MCP_ALLOW_ELEMENTOR_DYNAMIC_BIND' ) && true === WP_MCP_ALLOW_ELEMENTOR_DYNAMIC_BIND ) : ( defined( 'WP_MCP_ALLOW_ELEMENTOR_DYNAMIC_UNBIND' ) && true === WP_MCP_ALLOW_ELEMENTOR_DYNAMIC_UNBIND );
		if ( ! $enabled || ! did_action( 'elementor/loaded' ) || ! class_exists( 'WP_MCP_Elementor_Editor' ) || WP_MCP_Security_Policy::stopped() ) {
			throw new Exception( 'Dynamic binding changes require explicit host opt-in and native editor availability.' );
		}
		$id = $a['id'] ?? null;
		$input = self::decode( $a['input_json'], true );
		$element = $input['element_id'] ?? null;
		$key = $input['control'] ?? null;
		$tag = $input['expected_tag'] ?? null;
		$new_tag = $set ? ( $input['tag'] ?? null ) : null;
		if ( $set && ( ! is_string( $new_tag ) || ! in_array( $new_tag, array( 'post-title', 'site-title' ), true ) ) ) {
			throw new Exception( 'Only explicitly supported title tags can be bound; arbitrary tag settings are unsupported.' );
		}
		if ( ! is_int( $id ) || $id < 1 || array_diff( array_keys( $input ), $set ? array( 'element_id', 'control', 'expected_tag', 'tag' ) : array( 'element_id', 'control', 'expected_tag' ) ) || ! is_string( $element ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $element ) || ! is_string( $key ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,149}$/D', $key ) || ! is_string( $tag ) || ( ! ( $set && '' === $tag ) && ! preg_match( '/^[a-zA-Z0-9_-]{1,120}$/D', $tag ) ) || ! is_string( $a['expected_sha256'] ?? null ) ) {
			throw new Exception( 'Exact element, control, expected tag and draft checksum required.' );
		}
		require_once ABSPATH . 'wp-admin/includes/post.php';
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$p = get_post( $id );
		$raw = get_post_meta( $id, '_elementor_data', true );
		if ( ! self::elementor_native_edit_draft_allowed( $p ) || ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 1000000 || ! hash_equals( hash( 'sha256', $raw ), $a['expected_sha256'] ) || wp_get_post_autosave( $id ) || wp_check_post_lock( $id ) ) {
			throw new Exception( 'Unchanged editable draft without autosave or editor lock required.' );
		}
		$template = 'elementor_library' === $p->post_type ? self::elementor_pro_template_state( $id ) : null;
		if ( null !== $template ? ( ! is_string( $a['expected_template_sha256'] ?? null ) || ! hash_equals( $template['template_sha256'], $a['expected_template_sha256'] ) ) : isset( $a['expected_template_sha256'] ) ) {
			throw new Exception( 'Exact applicable Pro template checksum required.' );
		}
		$tree = json_decode( $raw, true, 96 );
		$ids = array();
		self::elementor_tree_ids( $tree, $ids );
		$matches = array();
		$visited = 0;
		self::elementor_target_path( $tree, $element, $matches, $visited );
		if ( count( $matches ) !== 1 ) {
			throw new Exception( 'Exact existing widget required.' );
		}
		$node = &$tree;
		foreach ( $matches[0] as $part ) {
			$node = &$node[ $part ];
		}
		$name = $node['widgetType'] ?? null;
		$widgets = self::registered_elementor_widgets();
		$widget = is_string( $name ) ? ( $widgets[ $name ] ?? null ) : null;
		if ( 'widget' !== ( $node['elType'] ?? null ) || null === self::registered_widget_record( $name, $widget ) || ! is_callable( array( $widget, 'get_controls' ) ) || ! is_array( $node['settings'] ?? null ) ) {
			throw new Exception( 'Registered native widget and persisted settings required.' );
		}
		$controls = $widget->get_controls();
		$control = is_array( $controls ) ? ( $controls[ $key ] ?? null ) : null;
		$settings = &$node['settings'];
		$bindings = $settings['__dynamic__'] ?? array();
		if ( ! is_array( $bindings ) || count( $bindings ) > 100 || ! self::elementor_safe_widget_control_key( $key, $control ) || ! empty( $settings['__globals__'][ $key ] ) || ! array_key_exists( $key, $settings ) ) {
			throw new Exception( 'Valid native binding map and explicit static fallback required.' );
		}
		$binding = $bindings[ $key ] ?? null;
		if ( $set && '' === $tag ) {
			if ( array_key_exists( $key, $bindings ) ) {
				throw new Exception( 'Expected an unbound control; read current state again.' );
			}
		} elseif ( ! is_string( $binding ) || strlen( $binding ) > 16384 || ! preg_match( '~^\[elementor-tag id="[a-zA-Z0-9_-]{1,64}" name="([a-zA-Z0-9_-]{1,120})" settings="[^"\r\n]*"\]$~D', $binding, $match ) || $match[1] !== $tag ) {
			throw new Exception( 'Expected dynamic binding differs from the persisted binding.' );
		}
		// Only reveal an already stored fallback that passes the ordinary
		// safe widget-control validator; no arbitrary tag settings are read.
		$rules = self::elementor_woo_reference_map( $name );
		self::elementor_validate_widget_control_value( $settings[ $key ], $control, $rules[ $key ] ?? null );
		if ( $set ) {
			$dynamic = $control['dynamic'] ?? array();
			$registry = self::elementor_registered_dynamic_tags();
			$categories = is_array( $dynamic ) ? self::elementor_dynamic_categories( $dynamic['categories'] ?? array() ) : array();
			if ( ! in_array( $control['type'] ?? null, array( 'text', 'textarea' ), true ) || ! is_array( $dynamic ) || true !== ( $dynamic['active'] ?? false ) || empty( $registry[ $new_tag ]['owner_allowlisted'] ) || ! array_intersect( $categories, $registry[ $new_tag ]['categories'] ) ) {
				throw new Exception( 'An owner-allowlisted compatible native text tag is required.' );
			}
			$manager = \Elementor\Plugin::$instance->dynamic_tags ?? null;
			if ( ! is_object( $manager ) || ! is_callable( array( $manager, 'create_tag' ) ) || ! is_callable( array( $manager, 'tag_to_text' ) ) ) {
				throw new Exception( 'Native tag serialization unavailable.' );
			}
			// Deterministic identity keeps the reviewed plan identical on recheck.
			$tag_id = substr( hash( 'sha256', $a['expected_sha256'] . '|' . $element . '|' . $key . '|' . $new_tag ), 0, 7 );
			if ( false !== strpos( $raw, $tag_id ) ) {
				throw new Exception( 'Tag identity collision; use native editor.' );
			}
			$native = $manager->create_tag( $tag_id, $new_tag, array() );
			if ( ! $native instanceof \Elementor\Core\DynamicTags\Base_Tag || $native->get_name() !== $new_tag || ! is_callable( array( $native, 'is_settings_required' ) ) || $native->is_settings_required() ) {
				throw new Exception( 'Only native tags without required settings are supported.' );
			}
			$text = $manager->tag_to_text( $native );
			if ( ! is_string( $text ) || ! preg_match( '~^\[elementor-tag id="([a-f0-9]{7})" name="([a-zA-Z0-9_-]{1,120})" settings="([^"\r\n]*)"\]$~D', $text, $parts ) || $parts[1] !== $tag_id || $parts[2] !== $new_tag || strlen( $parts[3] ) > 2000 || '{}' !== urldecode( $parts[3] ) ) {
				throw new Exception( 'Tag has unsupported default settings; use native editor.' );
			}
			$settings['__dynamic__'][ $key ] = $text;
		} else {
			unset( $settings['__dynamic__'][ $key ] );
			if ( ! $settings['__dynamic__'] ) {
				unset( $settings['__dynamic__'] );
			}
		}
		unset( $settings, $node );
		$planned = wp_json_encode( $tree );
		if ( ! is_string( $planned ) || strlen( $planned ) > 1000000 ) {
			throw new Exception( 'Invalid planned layout.' );
		}
		WP_MCP_Elementor_Editor::validate_checkpoint( $id, $raw );
		WP_MCP_Elementor_Editor::validate_checkpoint( $id, $planned );
		return array( 'id' => $id, 'raw' => $raw, 'planned' => $planned, 'template' => $template, 'element_id' => $element, 'control' => $key, 'removed_tag' => '' === $tag ? null : $tag, 'new_tag' => $new_tag );
	}

	private static function review_elementor_unbind( $a, $write ) {
		$id = $a['id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 ) {
			throw new Exception( 'Exact positive draft ID required.' );
		}
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( $write && ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Elementor layout busy.' );
		}
		try {
			$plan = self::elementor_unbind_plan( $a );
			if ( ! $write ) {
				return;
			}
			$checkpoint = WP_MCP_Content_Recovery::capture( $id, 'before_elementor_dynamic_binding', null, true );
			if ( empty( $checkpoint['checkpoint_id'] ) || empty( $checkpoint['protected'] ) || self::elementor_unbind_plan( $a ) !== $plan ) {
				throw new Exception( 'Recovery checkpoint unavailable or draft changed.' );
			}
			// Existing native document save helper verifies the complete tree
			// and Pro assignment fingerprint. Never blindly roll back on error.
			WP_MCP_Elementor_Editor::restore_checkpoint( $id, $plan['planned'] );
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			$after = get_post_meta( $id, '_elementor_data', true );
			if ( ! self::elementor_native_edit_draft_allowed( get_post( $id ) ) || ! is_string( $after ) || strlen( $after ) > 1000000 || wp_get_post_autosave( $id ) || ( null !== $plan['template'] && self::elementor_pro_template_state( $id )['template_sha256'] !== $plan['template']['template_sha256'] ) ) {
				throw new Exception( 'Dynamic unbind outcome uncertain; inspect protected checkpoint.' );
			}
			return array( 'id' => $id, 'element_id' => $plan['element_id'], 'control' => $plan['control'], 'removed_tag' => $plan['removed_tag'], 'new_tag' => $plan['new_tag'], 'checkpoint_id' => $checkpoint['checkpoint_id'], 'checkpoint_protected' => true, 'persisted_layout_sha256' => hash( 'sha256', $after ), 'native_tree_readback_verified' => true, 'visual_verified' => false );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}

	public static function review_elementor_native_edit( $a, $write ) {
		self::cap();
		if ( in_array( $a['operation'] ?? null, array( 'remove_dynamic_binding', 'set_dynamic_binding' ), true ) ) {
			return self::review_elementor_unbind( $a, $write );
		}
		$id = $a['id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! did_action( 'elementor/loaded' ) || ! function_exists( 'wp_get_ability' ) || ! is_string( $a['expected_sha256'] ?? null ) ) {
			throw new Exception( 'Native Elementor edit prerequisites missing.' );
		}
		$operation = $a['operation'] ?? null;
		$name = in_array( $operation, array( 'append_composition', 'append_widget' ), true ) ? 'elementor/build-composition' : ( 'edit_element' === $operation ? 'elementor/manage-elements' : '' );
		if ( ! in_array( $name, self::write_abilities(), true ) || ! ( $ability = wp_get_ability( $name ) ) ) {
			throw new Exception( 'Exact native write ability not owner-allowlisted or registered.' );
		}
		$meta = $ability->get_meta();
		if ( true !== ( $meta['show_in_rest'] ?? false ) || false !== ( $meta['annotations']['readonly'] ?? null ) ) {
			throw new Exception( 'Native write annotation required.' );
		}
		$input = self::decode( $a['input_json'], true );
		// Native repeater row IDs are the sole reserved-key exception in this adapter.
		// Validate them later against the exact registered repeater schema.
		self::elementor_native_edit_safe_payload( $input );
		$widget_name = null;
		$widget_settings = array();
		if ( 'append_widget' === $operation ) {
			$widget_name = $input['widget'] ?? null;
			$parent = $input['parent_id'] ?? null;
			$widget_settings = $input['settings'] ?? array();
			if ( array_diff( array_keys( $input ), array( 'widget', 'parent_id', 'settings' ) ) || ! is_string( $widget_name ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,119}$/D', $widget_name ) || ! is_string( $parent ) || 'document' === $parent || ! is_array( $widget_settings ) ) {
				throw new Exception( 'Exact registered widget, existing parent and settings object required.' );
			}
			self::elementor_validate_append_widget( $widget_name, $widget_settings );
			$input = array( 'xml_structure' => '<' . $widget_name . ' configuration-id="mcp-new-widget"></' . $widget_name . '>', 'parent_id' => $parent );
			if ( $widget_settings ) {
				$input['element_config'] = array( 'mcp-new-widget' => $widget_settings );
			}
		}
		if ( 'elementor/build-composition' === $name ) {
			$keys = array( 'xml_structure', 'element_config', 'style', 'classes', 'parent_id', 'interactions' );
			if ( array_key_exists( 'interactions', $input ) ) {
				if ( ! is_array( $input['interactions'] ) || count( $input['interactions'] ) > 20 ) {
					throw new Exception( 'Too many interaction targets.' );
				}
				foreach ( $input['interactions'] as $config_id => $items ) {
					if ( ! is_string( $config_id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $config_id ) ) {
						throw new Exception( 'Invalid interaction target.' );
					}
					self::validate_elementor_interactions( $items );
				}
			}
			$xml = $input['xml_structure'] ?? null;
			if ( ! is_string( $xml ) || '' === trim( $xml ) || strlen( $xml ) > 20000 || preg_match( '/<!|<\?/i', $xml ) ) {
				throw new Exception( 'Bounded native XML without declarations or entities required.' );
			}
			if ( array_diff( array_keys( $input ), $keys ) ) {
				throw new Exception( 'Only append composition inputs are supported.' );
			}
			self::elementor_validate_component_xml( $xml );
			self::elementor_validate_atomic_style_fields( $input );
			$input['mode'] = 'append';
		} else {
			if ( array_diff( array_keys( $input ), array( 'operations' ) ) || ! is_array( $input['operations'] ?? null ) || count( $input['operations'] ) !== 1 || ! is_array( $input['operations'][0] ?? null ) ) {
				throw new Exception( 'Exactly one native element operation is required.' );
			}
			$op = $input['operations'][0];
			if ( ! in_array( $op['action'] ?? null, array( 'update', 'move', 'duplicate', 'delete' ), true ) || ! is_string( $op['element_id'] ?? null ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $op['element_id'] ) ) {
				throw new Exception( 'Invalid native element operation.' );
			}
			if ( array_diff( array_keys( $op ), array( 'action', 'element_id', 'settings', 'editor_settings', 'style', 'style_apply_mode', 'classes', 'new_parent_id', 'index', 'interactions' ) ) ) {
				throw new Exception( 'Unsupported native operation field.' );
			}
			self::elementor_validate_atomic_style_fields( $op );
			if ( ( array_key_exists( 'style', $op ) || array_key_exists( 'classes', $op ) || array_key_exists( 'style_apply_mode', $op ) ) && 'update' !== $op['action'] ) {
				throw new Exception( 'Atomic style fields require an update operation.' );
			}
			if ( array_key_exists( 'interactions', $op ) ) {
				if ( 'update' !== $op['action'] ) {
					throw new Exception( 'Interactions require an update operation.' );
				}
				self::validate_elementor_interactions( $op['interactions'] );
			}
		}
		$input['post_id'] = $id;
		$schema = $ability->get_input_schema();
		if ( ! is_array( $schema ) || is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Native Elementor input schema rejected the request.' );
		}
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( $write && ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Elementor layout busy.' );
		}
		try {
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			$p = get_post( $id );
			$raw = get_post_meta( $id, '_elementor_data', true );
			if ( ! self::elementor_native_edit_draft_allowed( $p ) || ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 1000000 || ! hash_equals( hash( 'sha256', $raw ), $a['expected_sha256'] ) || wp_get_post_autosave( $id ) ) {
				throw new Exception( 'Editable persisted draft without autosave and exact checksum required.' );
			}
			$template = 'elementor_library' === $p->post_type ? self::elementor_pro_template_state( $id ) : null;
			if ( null !== $template && ( ! is_string( $a['expected_template_sha256'] ?? null ) || ! hash_equals( $template['template_sha256'], $a['expected_template_sha256'] ) || $template['persisted_layout_sha256'] !== hash( 'sha256', $raw ) || $template['autosave_present'] ) ) {
				throw new Exception( 'Exact Pro template and layout checksums required.' );
			}
			if ( null === $template && isset( $a['expected_template_sha256'] ) ) {
				throw new Exception( 'Unexpected template checksum for a normal page.' );
			}
			$expected_tree = 'elementor/manage-elements' === $name ? self::elementor_widget_expected_tree( $raw, $input['operations'][0] ) : null;
			if ( null === $expected_tree && null === $widget_name ) {
				self::safe_payload( $input );
			}
			$dry_input = null;
			if ( 'elementor/build-composition' === $name ) {
				$tree = json_decode( $raw, true, 96 );
				if ( ! is_array( $tree ) || array_values( $tree ) !== $tree ) {
					throw new Exception( 'Valid persisted Elementor tree required.' );
				}
				$tree_ids = array();
				self::elementor_tree_ids( $tree, $tree_ids );
				self::elementor_append_parent_path( $tree, $input['parent_id'] ?? 'document' );
				$dry_input = $input + array( 'dry_run' => true );
				if ( ! isset( $schema['properties']['dry_run'] ) || is_wp_error( rest_validate_value_from_schema( $dry_input, $schema, 'input' ) ) ) {
					throw new Exception( 'Installed native composition does not support verified dry run.' );
				}
			}
			if ( ! $write ) {
				return;
			}
			require_once ABSPATH . 'wp-admin/includes/post.php';
			if ( wp_check_post_lock( $id ) ) {
				throw new Exception( 'Page is open in another editor.' );
			}
			$checkpoint = WP_MCP_Content_Recovery::capture( $id, 'before_elementor_native_mcp' );
			if ( ! is_array( $checkpoint ) || empty( $checkpoint['checkpoint_id'] ) ) {
				throw new Exception( 'Recovery checkpoint unavailable.' );
			}
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			$current_post = get_post( $id );
			if ( ! self::elementor_native_edit_draft_allowed( $current_post ) || $current_post->post_type !== $p->post_type || $raw !== get_post_meta( $id, '_elementor_data', true ) || wp_get_post_autosave( $id ) || wp_check_post_lock( $id ) ) {
				throw new Exception( 'Draft or editor state changed during checkpoint creation.' );
			}
			if ( null !== $template && self::elementor_pro_template_state( $id ) !== $template ) {
				throw new Exception( 'Pro template changed during checkpoint creation.' );
			}
			$fresh_ability = wp_get_ability( $name );
			$fresh_meta = $fresh_ability ? $fresh_ability->get_meta() : array();
			if ( ! $fresh_ability || ! in_array( $name, self::write_abilities(), true ) || true !== ( $fresh_meta['show_in_rest'] ?? false ) || false !== ( $fresh_meta['annotations']['readonly'] ?? null ) || $fresh_ability->get_input_schema() !== $schema ) {
				throw new Exception( 'Native edit registration changed during checkpoint creation.' );
			}
			if ( 'elementor/build-composition' === $name ) {
				self::elementor_validate_atomic_style_fields( $input );
				foreach ( $input['interactions'] ?? array() as $items ) {
					self::validate_elementor_interactions( $items );
				}
			} else {
				self::elementor_validate_atomic_style_fields( $input['operations'][0] );
				if ( isset( $input['operations'][0]['interactions'] ) ) {
					self::validate_elementor_interactions( $input['operations'][0]['interactions'] );
				}
			}
			if ( 'elementor/manage-elements' === $name && self::elementor_widget_expected_tree( $raw, $input['operations'][0] ) !== $expected_tree ) {
				throw new Exception( 'Widget control registry changed before execution.' );
			}
			if ( 'elementor/build-composition' === $name ) {
				if ( ! is_array( $dry_input ) || true !== ( $dry_input['dry_run'] ?? null ) ) {
					throw new Exception( 'Validated native dry run input is unavailable.' );
				}
				if ( null !== $widget_name ) {
					self::elementor_validate_append_widget( $widget_name, $widget_settings );
				}
				$dry = $fresh_ability->execute( $dry_input );
				clean_post_cache( $id );
				wp_cache_delete( $id, 'post_meta' );
				if ( ! is_array( $dry ) || true !== ( $dry['success'] ?? null ) || ! empty( $dry['warnings'] ) || ! empty( $dry['warning_details'] ) || ! empty( $dry['omitted'] ) || ! empty( $dry['root_element_ids'] ) || $raw !== get_post_meta( $id, '_elementor_data', true ) || 'draft' !== get_post_status( $id ) || ! current_user_can( 'edit_post', $id ) || wp_get_post_autosave( $id ) || wp_check_post_lock( $id ) ) {
					throw new Exception( 'Native append dry run failed or document changed; inspect checkpoint.' );
				}
			}
			if ( null !== $template && self::elementor_pro_template_state( $id ) !== $template ) {
				throw new Exception( 'Pro template activation state changed before execution.' );
			}
			if ( null !== $widget_name ) {
				self::elementor_validate_append_widget( $widget_name, $widget_settings );
			}
			$final_ability = wp_get_ability( $name );
			$final_meta = $final_ability ? $final_ability->get_meta() : array();
			if ( WP_MCP_Security_Policy::stopped() || ! self::elementor_native_edit_draft_allowed( get_post( $id ) ) || ! $final_ability || ! in_array( $name, self::write_abilities(), true ) || true !== ( $final_meta['show_in_rest'] ?? false ) || false !== ( $final_meta['annotations']['readonly'] ?? null ) || $final_ability->get_input_schema() !== $schema || $raw !== get_post_meta( $id, '_elementor_data', true ) || wp_get_post_autosave( $id ) || wp_check_post_lock( $id ) ) {
				throw new Exception( 'Native edit preconditions changed before execution.' );
			}
			$result = $final_ability->execute( $input );
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			$after = get_post_meta( $id, '_elementor_data', true );
			if ( null !== $template ) {
				$current_template = self::elementor_pro_template_state( $id );
				if ( ! hash_equals( $template['template_sha256'], $current_template['template_sha256'] ) || $current_template['autosave_present'] ) {
					throw new Exception( 'Pro template activation metadata changed unexpectedly; inspect checkpoint.' );
				}
			}
			$ok = is_array( $result ) && (int) ( $result['post_id'] ?? 0 ) === $id && false === ( $result['staged'] ?? null );
			if ( 'elementor/build-composition' === $name ) {
				$ok = $ok && true === ( $result['success'] ?? null ) && ! empty( $result['root_element_ids'] ) && empty( $result['omitted'] );
			} else {
				$ok = $ok && 'ok' === ( $result['status'] ?? null ) && 'ok' === ( $result['results'][0]['status'] ?? null );
			}
			if ( ! $ok || 'draft' !== get_post_status( $id ) || ! is_string( $after ) || strlen( $after ) > 1000000 || ! is_array( json_decode( $after, true ) ) || ! empty( $result['warnings'] ) || ! empty( $result['warning_details'] ) || ! empty( $result['results'][0]['warnings'] ) ) {
				throw new Exception( 'Native edit uncertain or partially applied; inspect recovery checkpoint and current layout before retrying.' );
			}
			if ( 'elementor/build-composition' === $name ) {
				self::elementor_append_readback( $raw, $after, $input['parent_id'] ?? 'document', $result['root_element_ids'], $widget_name, $widget_settings );
			}
			if ( null !== $expected_tree && json_decode( $after, true, 96 ) !== $expected_tree ) {
				throw new Exception( 'Persisted widget tree differs from the requested settings-only edit; inspect the recovery checkpoint before retrying.' );
			}
			return array( 'id' => $id, 'ability' => $name, 'checkpoint_id' => $checkpoint['checkpoint_id'], 'persisted_layout_sha256' => hash( 'sha256', $after ), 'widget_settings_readback_verified' => null !== $expected_tree || null !== $widget_name, 'append_readback_verified' => 'elementor/build-composition' === $name, 'pro_template_activation_metadata_unchanged' => null !== $template, 'created_element_ids' => 'elementor/build-composition' === $name ? $result['root_element_ids'] : array(), 'media_bytes_verified' => false, 'atomic_style_readback_verified' => false, 'interaction_render_verified' => false, 'native_success' => true, 'undo_revision_id' => is_int( $result['undo_revision_id'] ?? null ) ? $result['undo_revision_id'] : null, 'layout_changed' => $after !== $raw, 'visual_verified' => false, 'readback_required' => true );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}

	/** Read exact native design-token resources through the existing permission bridge. */
	private static function elementor_components( $args ) {
		$input = array();
		if ( isset( $args['component_ids'] ) ) {
			$ids = $args['component_ids'];
			if ( ! is_array( $ids ) || ! $ids || count( $ids ) > 20 || count( array_unique( $ids, SORT_REGULAR ) ) !== count( $ids ) ) {
				throw new Exception( 'One to twenty unique component IDs required.' );
			}
			foreach ( $ids as $id ) {
				if ( ! is_int( $id ) || $id < 1 || ! current_user_can( 'edit_post', $id ) ) {
					throw new Exception( 'Component edit permission required.' );
				}
			}
			$input['component_ids'] = $ids;
		}
		$result = self::elementor_native_read( 'elementor/list-components', $input );
		if ( ! is_array( $result ) || ! is_array( $result['components'] ?? null ) || count( $result['components'] ) > 500 ) {
			throw new Exception( 'Native component inventory unavailable or exceeds limit.' );
		}
		$rows = array();
		$seen = array();
		foreach ( $result['components'] as $row ) {
			if ( ! is_array( $row ) || ! is_int( $row['id'] ?? null ) || $row['id'] < 1 || ! is_string( $row['name'] ?? null ) ) {
				throw new Exception( 'Unexpected native component record.' );
			}
			if ( isset( $seen[ $row['id'] ] ) || ( isset( $ids ) && ! in_array( $row['id'], $ids, true ) ) ) {
				throw new Exception( 'Duplicate or unexpected native component identity.' );
			}
			$seen[ $row['id'] ] = true;
			if ( current_user_can( 'edit_post', $row['id'] ) ) {
				$rows[] = $row;
			}
		}
		usort( $rows, function ( $a, $b ) { return $a['id'] <=> $b['id']; } );
		$complete = count( $rows ) === count( $result['components'] ) && ( ! isset( $ids ) || count( $rows ) === count( $ids ) );
		return self::bounded( array( 'components' => $rows, 'capabilities' => $result['capabilities'] ?? array(), 'sha256' => hash( 'sha256', wp_json_encode( $rows ) ), 'inventory_complete' => $complete, 'scope' => isset( $input['component_ids'] ) ? 'selected' : 'active_inventory' ) );
	}

	/** Validate XML locally without resolving entities, network resources or vendor callbacks. */
	private static function elementor_validate_component_xml( $xml ) {
		if ( ! class_exists( 'DOMDocument' ) || ! class_exists( 'DOMElement' ) ) {
			throw new Exception( 'Safe component XML validation requires the PHP DOM extension.' );
		}
		$doc = new DOMDocument();
		$doc->resolveExternals = false;
		$doc->substituteEntities = false;
		$doc->validateOnParse = false;
		$previous = libxml_use_internal_errors( true );
		try {
			$ok = $doc->loadXML( $xml, LIBXML_NONET );
			if ( ! $ok || $doc->doctype || ! $doc->documentElement instanceof DOMElement ) {
				throw new Exception( 'Valid single-root component XML required.' );
			}
			$stack = array( array( $doc->documentElement, 1 ) );
			$count = 0;
			while ( $stack ) {
				list( $node, $depth ) = array_pop( $stack );
				if ( ++$count > 300 || $depth > 20 || $node->namespaceURI || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,119}$/D', $node->tagName ) || preg_match( '/^(?:script|iframe|object|embed|link|meta|style|html)$/iD', $node->tagName ) || $node->attributes->length > 20 ) {
					throw new Exception( 'Unsupported or oversized component XML element.' );
				}
				foreach ( $node->attributes as $attr ) {
					if ( $attr->namespaceURI || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,119}$/D', $attr->name ) || preg_match( '/^on|^(?:srcdoc|style)$/i', $attr->name ) || strlen( $attr->value ) > 2000 || preg_match( '~(?:javascript|vbscript|data)\s*:~i', $attr->value ) ) {
						throw new Exception( 'Unsupported component XML attribute.' );
					}
				}
				foreach ( $node->childNodes as $child ) {
					if ( $child instanceof DOMElement ) {
						$stack[] = array( $child, $depth + 1 );
					} elseif ( XML_TEXT_NODE !== $child->nodeType && XML_COMMENT_NODE !== $child->nodeType ) {
						throw new Exception( 'Unsupported component XML node.' );
					}
				}
			}
			return $count;
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
	}

	public static function review_elementor_component_draft( $a, $write ) {
		self::cap();
		$name = 'elementor/manage-component';
		if ( ! did_action( 'elementor/loaded' ) || ! function_exists( 'wp_get_ability' ) || ! in_array( $name, self::write_abilities(), true ) || ! ( $ability = wp_get_ability( $name ) ) ) {
			throw new Exception( 'Native component ability not registered or owner-allowlisted.' );
		}
		$meta = $ability->get_meta();
		if ( true !== ( $meta['show_in_rest'] ?? false ) || false !== ( $meta['annotations']['readonly'] ?? null ) ) {
			throw new Exception( 'Explicit public native write annotation required.' );
		}
		$input = self::decode( $a['input_json'], true );
		self::safe_payload( $input );
		$title = $input['title'] ?? null;
		$xml = $input['xml_structure'] ?? null;
		if ( array_diff( array_keys( $input ), array( 'title', 'xml_structure', 'element_config', 'style', 'classes', 'overridable_props' ) ) || ! is_string( $title ) || strlen( $title ) < 2 || strlen( $title ) > 200 || trim( $title ) !== $title || sanitize_text_field( $title ) !== $title || ! is_string( $xml ) || '' === trim( $xml ) || strlen( $xml ) > 20000 || preg_match( '/<!|<\?/i', $xml ) ) {
			throw new Exception( 'Bounded single-root component XML and plain title required.' );
		}
		$node_count = self::elementor_validate_component_xml( $xml );
		self::elementor_validate_atomic_style_fields( $input );
		$input['action'] = 'create';
		$input['publish_status'] = 'draft';
		$schema = $ability->get_input_schema();
		if ( ! is_array( $schema ) || is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Native component schema rejected input.' );
		}
		$key = 'wp_mcp_elementor_component_create';
		if ( $write && ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Component creation busy.' );
		}
		try {
			$before = self::elementor_components( array() );
			if ( empty( $before['inventory_complete'] ) || true !== ( $before['capabilities']['can_create'] ?? null ) || ! is_string( $a['expected_sha256'] ?? null ) || ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Component inventory changed or native creation unavailable.' );
			}
			foreach ( $before['components'] as $row ) {
				if ( 0 === strcasecmp( $title, $row['name'] ) ) {
					throw new Exception( 'Component title already exists.' );
				}
			}
			if ( ! $write ) {
				return;
			}
			$snapshot = 'wp_mcp_component_inventory_' . bin2hex( random_bytes( 16 ) );
			if ( ! add_option( $snapshot, $before, '', false ) || WP_MCP_Lock::fresh_option( $snapshot ) !== $before ) {
				throw new Exception( 'Cannot persist component inventory snapshot.' );
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			if ( self::elementor_components( array() ) !== $before ) {
				throw new Exception( 'Component inventory changed during snapshot creation.' );
			}
			$fresh = wp_get_ability( $name );
			$fresh_meta = $fresh ? $fresh->get_meta() : array();
			if ( ! $fresh || ! in_array( $name, self::write_abilities(), true ) || true !== ( $fresh_meta['show_in_rest'] ?? false ) || false !== ( $fresh_meta['annotations']['readonly'] ?? null ) || $fresh->get_input_schema() !== $schema ) {
				throw new Exception( 'Native component write registration changed.' );
			}
			$result = $fresh->execute( $input );
			$id = is_array( $result ) ? ( $result['component_id'] ?? null ) : null;
			if ( ! is_int( $id ) || $id < 1 || true !== ( $result['success'] ?? null ) || in_array( $id, array_column( $before['components'], 'id' ), true ) ) {
				throw new Exception( 'Native component creation uncertain; inspect library before retrying.' );
			}
			clean_post_cache( $id );
			$p = get_post( $id );
			if ( ! $p instanceof WP_Post || 'draft' !== $p->post_status || '' !== $p->post_password || $title !== $p->post_title || ! current_user_can( 'edit_post', $id ) ) {
				throw new Exception( 'Native component draft readback differs; inspect library.' );
			}
			$detail = self::elementor_components( array( 'component_ids' => array( $id ) ) );
			if ( count( $detail['components'] ) !== 1 || $id !== $detail['components'][0]['id'] || ! empty( $detail['components'][0]['is_archived'] ) || ! empty( $result['warnings'] ) || ! empty( $result['warning_details'] ) ) {
				throw new Exception( 'Component schema or warnings require manual inspection.' );
			}
			$after = self::elementor_components( array() );
			$existing = array_values( array_filter( $after['components'], function ( $row ) use ( $id ) { return $id !== $row['id']; } ) );
			if ( empty( $after['inventory_complete'] ) || $existing !== $before['components'] ) {
				throw new Exception( 'Existing component inventory changed; inspect snapshot before retrying.' );
			}
			$raw = get_post_meta( $id, '_elementor_data', true );
			$layout = is_string( $raw ) && strlen( $raw ) <= 1000000 ? json_decode( $raw, true, 96 ) : null;
			if ( ! is_array( $layout ) || count( $layout ) !== 1 || ! is_array( $layout[0] ?? null ) ) {
				throw new Exception( 'Persisted single-root component layout not verified.' );
			}
			return array( 'id' => $id, 'status' => 'draft', 'verified' => true, 'component' => $detail['components'][0], 'published' => false, 'visual_verified' => false, 'input_xml_nodes' => $node_count, 'persisted_layout_sha256' => hash( 'sha256', $raw ), 'inventory_snapshot' => $snapshot, 'existing_inventory_unchanged' => true, 'automatic_restore_supported' => false );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $key );
			}
		}
	}

	private static function elementor_default_styles( $a ) {
		$tag = $a['tag'] ?? '';
		if ( ! in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'a', 'button', 'div', 'section' ), true ) || ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			throw new Exception( 'Supported Elementor wrapper tag required.' );
		}
		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
		if ( ! is_object( $kit ) || ! is_callable( array( $kit, 'get_main_id' ) ) || ! current_user_can( 'edit_post', $kit->get_main_id() ) ) {
			throw new Exception( 'Active kit edit permission required.' );
		}
		$id = (int) $kit->get_main_id();
		$result = self::elementor_native_read( 'elementor/get-default-styles', array( 'tag' => $tag ) );
		if ( ! is_array( $result ) || ( $result['tag'] ?? null ) !== $tag || ! is_string( $result['default_styles'] ?? null ) || strlen( $result['default_styles'] ) > 60000 ) {
			throw new Exception( 'Unexpected native default style response.' );
		}
		return array( 'kit_id' => $id, 'tag' => $tag, 'default_styles' => $result['default_styles'], 'sha256' => hash( 'sha256', $id . ':' . $tag . ':' . $result['default_styles'] ), 'scope' => 'Atomic active kit defaults, not widget-specific or computed frontend styles.' );
	}

	private static function elementor_breakpoints() {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			throw new Exception( 'Elementor unavailable.' );
		}
		$plugin = \Elementor\Plugin::$instance;
		$kit = $plugin->kits_manager->get_active_kit();
		if ( ! is_object( $kit ) || ! is_callable( array( $kit, 'get_main_id' ) ) || ! current_user_can( 'edit_post', $kit->get_main_id() ) ) {
			throw new Exception( 'Active kit edit permission required.' );
		}
		$manager = $plugin->breakpoints ?? null;
		if ( ! is_object( $manager ) || ! is_callable( array( $manager, 'get_active_breakpoints' ) ) ) {
			throw new Exception( 'Native breakpoint discovery unavailable.' );
		}
		$active = $manager->get_active_breakpoints();
		if ( ! is_array( $active ) || count( $active ) > 20 ) {
			throw new Exception( 'Unsupported breakpoint inventory.' );
		}
		$rows = array();
		foreach ( $active as $name => $point ) {
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z0-9_]{1,40}$/D', $name ) || ! is_object( $point ) || ! is_callable( array( $point, 'get_value' ) ) || ! is_callable( array( $point, 'get_direction' ) ) ) {
				throw new Exception( 'Unknown native breakpoint format.' );
			}
			$value = $point->get_value();
			$direction = $point->get_direction();
			if ( ! is_numeric( $value ) || ! in_array( $direction, array( 'min', 'max' ), true ) || (float) $value < 1 || (float) $value > 10000 ) {
				throw new Exception( 'Unsupported breakpoint range.' );
			}
			$rows[] = array( 'name' => $name, 'width_px' => (float) $value, 'direction' => $direction );
		}
		return array( 'kit_id' => (int) $kit->get_main_id(), 'breakpoints' => $rows, 'sha256' => hash( 'sha256', wp_json_encode( array( (int) $kit->get_main_id(), $rows ) ) ), 'write_supported' => false );
	}

	private static function elementor_token_state( $kind ) {
		if ( ! in_array( $kind, array( 'variables', 'classes' ), true ) || ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			throw new Exception( 'Native design-token inventory unavailable.' );
		}
		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
		if ( ! is_object( $kit ) || ! is_callable( array( $kit, 'get_main_id' ) ) ) {
			throw new Exception( 'Active Elementor kit unavailable.' );
		}
		$id = (int) $kit->get_main_id();
		if ( $id < 1 || ! current_user_can( 'edit_post', $id ) ) {
			throw new Exception( 'Active kit edit permission required.' );
		}
		$uri = 'elementor://global-' . $kind;
		$resource = self::elementor_resource_dispatch( 'wp_elementor_mcp_read_resource', array( 'uri' => $uri ) );
		$data = json_decode( $resource['content'], true, 24 );
		if ( ! is_array( $data ) || ! is_array( $data[ $kind ] ?? null ) || count( $data[ $kind ] ) > 1000 ) {
			throw new Exception( 'Native token resource format unsupported.' );
		}
		$items = array();
		foreach ( $data[ $kind ] as $key => $row ) {
			$token_id = 'classes' === $kind ? ( $row['id'] ?? null ) : $key;
			if ( ! is_array( $row ) || ! is_string( $token_id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $token_id ) || ! is_string( $row['label'] ?? null ) || isset( $items[ $token_id ] ) ) {
				throw new Exception( 'Unsupported or duplicate native token identity.' );
			}
			$items[ $token_id ] = $row;
		}
		return array( 'kind' => $kind, 'kit_id' => $id, 'sha256' => hash( 'sha256', $id . ':' . $resource['content'] ), 'items' => $items, 'class_inventory_includes_css' => false );
	}

	/** Validate only supported native variable types, never coerce an existing type. */
	private static function elementor_validate_design_variable( $type, $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 100 ) {
			throw new Exception( 'Bounded string variable value required.' );
		}
		if ( 'global-color-variable' === $type ) {
			$valid = preg_match( '/^#[a-fA-F0-9]{6}$/D', $value );
		} elseif ( 'global-font-variable' === $type ) {
			$valid = preg_match( '/^[\p{L}\p{N} _-]{1,80}$/uD', $value );
		} elseif ( 'global-size-variable' === $type ) {
			$valid = preg_match( '/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,2})?(?:px|rem|em|%)$/D', $value );
		} else {
			$valid = false;
		}
		if ( ! $valid ) {
			throw new Exception( 'Unsupported variable type or value.' );
		}
	}

	private static function elementor_preview_design_restore( $a ) {
		self::cap();
		$snapshot = $a['snapshot'] ?? null;
		$id = $a['id'] ?? null;
		if ( ! is_string( $snapshot ) || ! preg_match( '/^wp_mcp_design_snapshot_[a-f0-9]{32}$/D', $snapshot ) || ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $id ) ) {
			throw new Exception( 'Exact design snapshot and variable ID required.' );
		}
		$before = WP_MCP_Lock::fresh_option( $snapshot, null );
		if ( ! is_array( $before ) || 'variables' !== ( $before['kind'] ?? null ) || ! is_array( $before['items'] ?? null ) || count( $before['items'] ) > 1000 || ! is_string( $before['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $before['sha256'] ) ) {
			throw new Exception( 'Supported variable snapshot unavailable.' );
		}
		$old = $before['items'][ $id ] ?? null;
		$current = self::elementor_token_state( 'variables' );
		$now = $current['items'][ $id ] ?? null;
		if ( $before['kit_id'] !== $current['kit_id'] || ! is_array( $old ) || ! is_array( $now ) || ( $old['type'] ?? null ) !== ( $now['type'] ?? null ) || ! is_string( $old['label'] ?? null ) || '' === trim( $old['label'] ) || strlen( $old['label'] ) > 100 || sanitize_text_field( $old['label'] ) !== $old['label'] ) {
			throw new Exception( 'Restore requires the same active kit and existing matching variable type.' );
		}
		self::elementor_validate_design_variable( $old['type'], $old['value'] ?? null );
		foreach ( $current['items'] as $other_id => $row ) {
			if ( $other_id !== $id && 0 === strcasecmp( $old['label'], $row['label'] ) ) {
				throw new Exception( 'Previous variable label now belongs to another token.' );
			}
		}
		$op = array( 'action' => 'update', 'id' => $id, 'label' => $old['label'], 'value' => $old['value'] );
		return self::bounded( array( 'id' => $id, 'kit_id' => $current['kit_id'], 'snapshot' => $snapshot, 'current_sha256' => $current['sha256'], 'current' => array( 'label' => $now['label'], 'value' => $now['value'] ?? null, 'type' => $now['type'] ), 'proposed' => $op, 'request_tool' => 'wp_request_elementor_design_token', 'request_arguments' => array( 'kind' => 'variables', 'expected_sha256' => $current['sha256'], 'input_json' => wp_json_encode( $op ) ), 'sitewide_acknowledgement_required' => true, 'browser_approval_required' => true, 'saved' => false, 'full_kit_restore_supported' => false ) );
	}

	/** New classes only: native class resource does not include existing CSS. */
	public static function review_elementor_design_token( $a, $write ) {
		self::cap();
		if ( true !== ( $a['acknowledge_sitewide_effect'] ?? null ) || ! is_string( $a['expected_sha256'] ?? null ) ) {
			throw new Exception( 'Explicit sitewide effect acknowledgement and checksum required.' );
		}
		$kind = $a['kind'] ?? '';
		$name = 'variables' === $kind ? 'elementor/manage-global-variable' : ( 'classes' === $kind ? 'elementor/manage-classes' : '' );
		if ( '' === $name || ! function_exists( 'wp_get_ability' ) || ! in_array( $name, self::write_abilities(), true ) || ! ( $ability = wp_get_ability( $name ) ) ) {
			throw new Exception( 'Native design write ability not registered or owner-allowlisted.' );
		}
		$meta = $ability->get_meta();
		if ( true !== ( $meta['show_in_rest'] ?? false ) || false !== ( $meta['annotations']['readonly'] ?? null ) ) {
			throw new Exception( 'Native design write annotation required.' );
		}
		$op = self::decode( $a['input_json'], true );
		self::safe_payload( $op );
		$action = $op['action'] ?? null;
		$label = $op['label'] ?? null;
		if ( ! is_string( $label ) || '' === trim( $label ) || strlen( $label ) > 100 || sanitize_text_field( $label ) !== $label || ! in_array( $action, array( 'create', 'update' ), true ) ) {
			throw new Exception( 'Supported token action and plain label required.' );
		}
		if ( 'classes' === $kind ) {
			$css = $op['css'] ?? null;
			if ( 'create' !== $action || array_diff( array_keys( $op ), array( 'action', 'label', 'css' ) ) || ! is_string( $css ) || strlen( $css ) > 4000 || '' === trim( $css ) || preg_match( '~[<>{}\\\\]|@|url\s*\(|expression\s*\(|javascript:|/\*~i', $css ) ) {
				throw new Exception( 'Only new classes with bounded plain CSS declarations are supported.' );
			}
		} else {
			$type = $op['type'] ?? null;
			$value = $op['value'] ?? null;
			if ( ! is_string( $value ) || strlen( $value ) > 100 || array_diff( array_keys( $op ), 'create' === $action ? array( 'action', 'label', 'type', 'value' ) : array( 'action', 'label', 'id', 'value' ) ) ) {
				throw new Exception( 'Unsupported variable payload.' );
			}
			if ( 'create' === $action ) {
				self::elementor_validate_design_variable( $type, $value );
			} elseif ( ! is_string( $op['id'] ?? null ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $op['id'] ) ) {
				throw new Exception( 'Exact existing variable ID required.' );
			}
		}
		$input = array( 'operations' => array( $op ) );
		$schema = $ability->get_input_schema();
		if ( ! is_array( $schema ) || is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Native design schema rejected input.' );
		}
		$lock = 'wp_mcp_elementor_design_tokens';
		if ( $write && ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Global design token operation busy.' );
		}
		try {
			$before = self::elementor_token_state( $kind );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Native design inventory changed.' );
			}
			$target = $op['id'] ?? null;
			$expected_type = 'variables' === $kind ? ( 'update' === $action ? ( $before['items'][ $target ]['type'] ?? null ) : ( $op['type'] ?? null ) ) : null;
			if ( 'variables' === $kind ) {
				self::elementor_validate_design_variable( $expected_type, $op['value'] );
			}
			foreach ( $before['items'] as $token_id => $row ) {
				if ( $token_id !== $target && 0 === strcasecmp( $label, $row['label'] ) ) {
					throw new Exception( 'Token label already exists.' );
				}
			}
			if ( ! $write ) {
				return;
			}
			// Persist an inspection snapshot before any sitewide mutation.
			$snapshot = 'wp_mcp_design_snapshot_' . bin2hex( random_bytes( 16 ) );
			if ( ! add_option( $snapshot, $before, '', false ) || WP_MCP_Lock::fresh_option( $snapshot ) !== $before ) {
				throw new Exception( 'Cannot persist design inspection snapshot.' );
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			if ( self::elementor_token_state( $kind ) !== $before ) {
				throw new Exception( 'Active kit or token inventory changed while creating snapshot.' );
			}
			$fresh = wp_get_ability( $name );
			$fresh_meta = $fresh ? $fresh->get_meta() : array();
			if ( ! $fresh || ! in_array( $name, self::write_abilities(), true ) || true !== ( $fresh_meta['show_in_rest'] ?? false ) || false !== ( $fresh_meta['annotations']['readonly'] ?? null ) || $fresh->get_input_schema() !== $schema ) {
				throw new Exception( 'Native design write registration changed.' );
			}
			$result = $fresh->execute( $input );
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			$after = self::elementor_token_state( $kind );
			$new_id = is_array( $result ) ? ( $result['results'][0]['id'] ?? null ) : null;
			$valid = is_array( $result ) && 'ok' === ( $result['status'] ?? null ) && 'ok' === ( $result['results'][0]['status'] ?? null ) && is_string( $new_id ) && $before['kit_id'] === $after['kit_id'] && ( $after['items'][ $new_id ]['label'] ?? null ) === $label;
			if ( 'variables' === $kind ) {
				$valid = $valid && ( $after['items'][ $new_id ]['value'] ?? null ) === $op['value'] && ( $after['items'][ $new_id ]['type'] ?? null ) === $expected_type;
			}
			if ( 'update' === $action ) {
				$valid = $valid && $new_id === $target;
			} else {
				$valid = $valid && ! isset( $before['items'][ $new_id ] );
			}
			$old_other = $before['items'];
			$new_other = $after['items'];
			unset( $old_other[ $new_id ], $new_other[ $new_id ] );
			if ( ! $valid || $old_other !== $new_other || ! empty( $result['warnings'] ) || ! empty( $result['results'][0]['warnings'] ) ) {
				throw new Exception( 'Native design edit uncertain; inspect stored snapshot and native kit before retrying.' );
			}
			return array( 'kind' => $kind, 'id' => $new_id, 'kit_id' => $after['kit_id'], 'sha256' => $after['sha256'], 'inventory_verified' => true, 'class_css_verified' => false, 'snapshot_option' => $snapshot, 'automatic_restore_supported' => false );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}

	/** Allow bounded style data; reject executable CSS, external resource functions and arbitrary selectors. */
	private static function elementor_validate_atomic_style( $value, $depth = 0, &$count = 0 ) {
		if ( ++$count > 1500 || $depth > 10 ) {
			throw new Exception( 'Atomic style structure exceeds limits.' );
		}
		if ( is_array( $value ) ) {
			if ( count( $value ) > 100 ) {
				throw new Exception( 'Atomic style collection exceeds limit.' );
			}
			foreach ( $value as $key => $child ) {
				if ( is_string( $key ) && ! preg_match( '/^[a-zA-Z0-9_-]{1,120}$/D', $key ) ) {
					throw new Exception( 'Unsupported Atomic style field.' );
				}
				self::elementor_validate_atomic_style( $child, $depth + 1, $count );
			}
			return;
		}
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > 4000 || preg_match( '~[<>{}\\\\\x00-\x08\x0b\x0c\x0e-\x1f\x7f]|@|/\*|(?:url|image-set|expression|element)\s*\(|(?:javascript|vbscript|data)\s*:~i', $value ) ) {
				throw new Exception( 'Unsafe Atomic style value.' );
			}
			return;
		}
		if ( is_bool( $value ) || null === $value || ( ( is_int( $value ) || is_float( $value ) ) && is_finite( (float) $value ) && abs( $value ) <= 1000000 ) ) {
			return;
		}
		throw new Exception( 'Unsupported Atomic style value type.' );
	}

	private static function elementor_validate_atomic_style_fields( $input ) {
		foreach ( array( 'style', 'classes' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$count = 0;
				self::elementor_validate_atomic_style( $input[ $key ], 0, $count );
			}
		}
	}

	/** Conservative native motion presets, without custom effects, code or looping. */
	private static function validate_elementor_interactions( $items ) {
		if ( ! is_array( $items ) || count( $items ) > 5 || array_values( $items ) !== $items ) {
			throw new Exception( 'Interactions must be a list of at most five native presets.' );
		}
		$ids = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || array_diff( array_keys( $item ), array( 'interaction_id', 'trigger', 'animation', 'breakpoints' ) ) ) {
				throw new Exception( 'Unsupported native interaction fields.' );
			}
			$id = $item['interaction_id'] ?? null;
			if ( ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $id ) || isset( $ids[ $id ] ) || ! in_array( $item['trigger'] ?? null, array( 'load', 'scrollIn', 'scrollOut', 'hover', 'click' ), true ) ) {
				throw new Exception( 'Unique interaction ID and supported trigger required.' );
			}
			$ids[ $id ] = true;
			$animation = $item['animation'] ?? null;
			if ( ! is_array( $animation ) || array_diff( array_keys( $animation ), array( 'effect', 'type', 'direction', 'timing_config', 'config' ) ) || ! in_array( $animation['effect'] ?? null, array( 'fade', 'slide', 'scale' ), true ) || ! in_array( $animation['type'] ?? null, array( 'in', 'out' ), true ) ) {
				throw new Exception( 'Only native fade, slide and scale effects are supported.' );
			}
			if ( isset( $animation['direction'] ) && ! in_array( $animation['direction'], array( '', 'left', 'right', 'top', 'bottom', 'top-left', 'top-right', 'bottom-left', 'bottom-right' ), true ) ) {
				throw new Exception( 'Unsupported animation direction.' );
			}
			if ( isset( $animation['timing_config'] ) ) {
				$timing = $animation['timing_config'];
				if ( ! is_array( $timing ) || array_diff( array_keys( $timing ), array( 'duration', 'delay' ) ) ) {
					throw new Exception( 'Unsupported animation timing fields.' );
				}
				if ( isset( $timing['duration'], $timing['delay'] ) && is_string( $timing['duration'] ) && is_string( $timing['delay'] ) && (int) $timing['duration'] + (int) $timing['delay'] > 5000 ) {
					throw new Exception( 'Combined animation timing exceeds limit.' );
				}
				foreach ( $timing as $time ) {
					if ( ! is_string( $time ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,3})ms$/D', $time ) || (int) $time > 3000 ) {
						throw new Exception( 'Animation times must be bounded millisecond strings.' );
					}
				}
			}
			if ( isset( $animation['config'] ) ) {
				$config = $animation['config'];
				if ( ! is_array( $config ) || array_diff( array_keys( $config ), array( 'easing', 'replay' ) ) || ( isset( $config['easing'] ) && ! in_array( $config['easing'], array( 'easeIn', 'easeOut', 'easeInOut', 'linear' ), true ) ) || ( isset( $config['replay'] ) && false !== $config['replay'] ) ) {
					throw new Exception( 'Only bounded easing and non-repeating interactions are supported.' );
				}
			}
			if ( isset( $item['breakpoints'] ) ) {
				$bp = $item['breakpoints'];
				if ( ! is_array( $bp ) || array_diff( array_keys( $bp ), array( 'excluded' ) ) || ! is_array( $bp['excluded'] ?? null ) || count( $bp['excluded'] ) > 8 ) {
					throw new Exception( 'Invalid interaction breakpoint exclusions.' );
				}
				if ( array_values( $bp['excluded'] ) !== $bp['excluded'] ) {
					throw new Exception( 'Interaction breakpoint exclusions must be a list.' );
				}
				$active = array_merge( array( 'desktop' ), array_column( self::elementor_breakpoints()['breakpoints'], 'name' ) );
				$excluded = array();
				foreach ( $bp['excluded'] as $device ) {
					if ( ! is_string( $device ) || ! in_array( $device, $active, true ) || isset( $excluded[ $device ] ) ) {
						throw new Exception( 'Unknown, inactive or duplicate interaction breakpoint.' );
					}
					$excluded[ $device ] = true;
				}
				if ( ! array_diff( $active, array_keys( $excluded ) ) ) {
					throw new Exception( 'Interaction is excluded on every active device.' );
				}
			}
		}
	}

	private static function elementor_native_read( $name, $input ) {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			throw new Exception( 'Elementor unavailable.' );
		}
		$ability = self::ability( $name );
		$schema = $ability->get_input_schema();
		if ( $schema && is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Native Elementor input schema rejected the request.' );
		}
		return self::bounded( $ability->execute( $input ) );
	}

	private static function elementor_resource_uris() {
		return self::config( 'WP_MCP_ALLOWED_ELEMENTOR_RESOURCES', '~^elementor://[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D' );
	}

	private static function elementor_resource_dispatch( $n, $a ) {
		if ( 'wp_elementor_mcp_read_resource' === $n ) {
			$uri = $a['uri'] ?? '';
			if ( ! is_string( $uri ) || strlen( $uri ) > 250 || ! in_array( $uri, self::elementor_resource_uris(), true ) ) {
				throw new Exception( 'Exact Elementor resource URI not owner-allowlisted.' );
			}
			$result = self::elementor_native_read( 'elementor/read-resource', array( 'uri' => $uri ) );
			if ( ! is_array( $result ) || ( $result['uri'] ?? null ) !== $uri || ! is_string( $result['content'] ?? null ) ) {
				throw new Exception( 'Unexpected native resource response.' );
			}
			return $result;
		}
		$result = self::elementor_native_read( 'elementor/list-resources', array() );
		if ( ! is_array( $result ) || ! is_array( $result['resources'] ?? null ) ) {
			throw new Exception( 'Unexpected native resource catalog.' );
		}
		$allowed = self::elementor_resource_uris();
		$rows = array();
		foreach ( array_slice( $result['resources'], 0, 150 ) as $resource ) {
			$uri = is_array( $resource ) ? ( $resource['uri'] ?? null ) : null;
			if ( ! is_string( $uri ) || strlen( $uri ) > 250 || ! preg_match( '~^elementor://[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', $uri ) ) {
				continue;
			}
			$rows[] = array( 'uri' => $uri, 'name' => sanitize_text_field( is_string( $resource['name'] ?? null ) ? $resource['name'] : '' ), 'owner_allowlisted' => in_array( $uri, $allowed, true ) );
		}
		return array( 'resources' => $rows, 'native_count' => count( $result['resources'] ), 'reader_ability_allowlisted' => in_array( 'elementor/read-resource', self::abilities(), true ), 'auto_allowlist' => false );
	}

	private static function elementor_native_structure( $a ) {
		$id = $a['id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 ) {
			throw new Exception( 'Exact positive document ID required.' );
		}
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$p = get_post( $id );
		$is_pro = $p instanceof WP_Post && 'elementor_library' === $p->post_type;
		if ( ! $p instanceof WP_Post || ( ! $is_pro && ! in_array( $p->post_type, array( 'post', 'page' ), true ) ) || ! in_array( $p->post_status, array( 'draft', 'publish' ), true ) || '' !== $p->post_password || ! current_user_can( 'edit_post', $id ) ) {
			throw new Exception( 'Authorized Elementor document required.' );
		}
		$template = $is_pro ? self::elementor_pro_template_state( $id ) : null;
		$raw = get_post_meta( $id, '_elementor_data', true );
		if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 1000000 ) {
			throw new Exception( 'Persisted Elementor layout unavailable or exceeds limit.' );
		}
		$input = array( 'post_id' => $id );
		if ( isset( $a['element_id'] ) ) {
			if ( ! is_string( $a['element_id'] ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $a['element_id'] ) ) {
				throw new Exception( 'Invalid element ID.' );
			}
			$input['element_id'] = $a['element_id'];
		}
		if ( ! empty( $a['include_content'] ) && ! isset( $input['element_id'] ) ) {
			throw new Exception( 'Content inspection requires a selected subtree.' );
		}
		if ( isset( $a['include_content'] ) ) {
			$input['include_content'] = (bool) $a['include_content'];
		}
		$result = self::elementor_native_read( 'elementor/get-page-structure', $input );
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$current = get_post( $id );
		if ( ! is_array( $result ) || ! is_array( $result['elements'] ?? null ) || ! $current instanceof WP_Post || $current->post_type !== $p->post_type || $current->post_status !== $p->post_status || '' !== $current->post_password || ! current_user_can( 'edit_post', $id ) || $raw !== get_post_meta( $id, '_elementor_data', true ) || ( null !== $template && self::elementor_pro_template_state( $id ) !== $template ) ) {
			throw new Exception( 'Native structure response unavailable or persisted document changed; read again.' );
		}
		return self::bounded( array( 'id' => $id, 'persisted_layout_sha256' => hash( 'sha256', $raw ), 'template_sha256' => $template['template_sha256'] ?? null, 'document_type' => $template['type'] ?? $p->post_type, 'native_structure' => $result, 'checksum_covers_staged_data' => false ) );
	}

	private static function elementor_mcp_ability_info( $args ) {
		$name = $args['name'] ?? '';
		if ( ! did_action( 'elementor/loaded' ) || ! is_string( $name ) || ! preg_match( '~^elementor/[a-z0-9-]+$~D', $name ) || ! function_exists( 'wp_get_ability' ) ) {
			throw new Exception( 'Registered native Elementor ability required.' );
		}
		$ability = wp_get_ability( $name );
		$row = self::elementor_mcp_record( $name, $ability );
		if ( null === $row || ! $row['public_rest'] ) {
			throw new Exception( 'Public native Elementor ability unavailable.' );
		}
		return self::bounded( $row + array(
			'input_schema' => $ability->get_input_schema(),
			'output_schema' => $ability->get_output_schema(),
			'execution_requires_owner_allowlist' => true,
			'write_requires_browser_approval' => true,
		) );
	}

	/** Read installed Elementor widget metadata without rendering or writing documents. */
	private static function elementor_dynamic_categories( $values ) {
		if ( ! is_array( $values ) || count( $values ) > 30 ) {
			return array();
		}
		$out = array();
		foreach ( $values as $value ) {
			if ( is_string( $value ) && preg_match( '/^[a-zA-Z0-9_-]{1,80}$/D', $value ) ) {
				$out[] = $value;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function elementor_registered_dynamic_tags() {
		self::cap();
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			throw new Exception( 'Elementor unavailable.' );
		}
		$manager = \Elementor\Plugin::$instance->dynamic_tags ?? null;
		if ( ! is_object( $manager ) || ! is_callable( array( $manager, 'get_tags' ) ) ) {
			throw new Exception( 'Installed native dynamic tag registry unavailable.' );
		}
		$tags = $manager->get_tags();
		if ( ! is_array( $tags ) || count( $tags ) > 1000 ) {
			throw new Exception( 'Unsupported native dynamic tag registry.' );
		}
		$allowed = self::config( 'WP_MCP_ALLOWED_ELEMENTOR_DYNAMIC_TAGS', '~^[a-zA-Z0-9_-]{1,120}$~D' );
		$rows = array();
		foreach ( $tags as $name => $entry ) {
			// Elementor's native Manager::register() stores class and instance
			// together. Never instantiate a class supplied in registry metadata.
			$tag = is_array( $entry ) ? ( $entry['instance'] ?? null ) : $entry;
			if ( is_array( $entry ) && ( ! is_object( $tag ) || ! is_string( $entry['class'] ?? null ) || get_class( $tag ) !== $entry['class'] ) ) {
				continue;
			}
			if ( ! $tag instanceof \Elementor\Core\DynamicTags\Base_Tag ) {
				continue;
			}
			if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,120}$/D', $name ) || ! is_object( $tag ) || ! is_callable( array( $tag, 'get_name' ) ) || ! is_callable( array( $tag, 'get_categories' ) ) || ! is_callable( array( $tag, 'get_title' ) ) || $tag->get_name() !== $name ) {
				continue;
			}
			$categories = self::elementor_dynamic_categories( $tag->get_categories() );
			$rows[ $name ] = array( 'name' => $name, 'title' => sanitize_text_field( substr( (string) $tag->get_title(), 0, 200 ) ), 'categories' => $categories, 'owner_allowlisted' => in_array( $name, $allowed, true ), 'provider_provenance_verified' => false );
		}
		ksort( $rows, SORT_STRING );
		return $rows;
	}

	private static function elementor_dynamic_tag_inventory( $a ) {
		list( $page, $limit ) = self::registered_widget_page( $a );
		$rows = self::elementor_registered_dynamic_tags();
		return self::bounded( array( 'items' => array_values( array_slice( $rows, ( $page - 1 ) * $limit, $limit ) ), 'total' => count( $rows ), 'page' => $page, 'limit' => $limit, 'registry_sha256' => hash( 'sha256', wp_json_encode( $rows ) ), 'tag_values_resolved' => false, 'binding_write_supported' => false ) );
	}

	/**
	 * Inspect persisted bindings without calling any dynamic tag renderer,
	 * constructor, or value resolver. Unknown formats remain opaque.
	 */
	private static function elementor_dynamic_binding_rows( $nodes, $registry, &$rows, &$unknown, &$visited ) {
		foreach ( $nodes as $node ) {
			$settings = $node['settings'] ?? array();
			$bindings = is_array( $settings ) ? ( $settings['__dynamic__'] ?? array() ) : array();
			if ( ! is_array( $bindings ) || count( $bindings ) > 100 ) {
				throw new Exception( 'Unsupported dynamic binding map.' );
			}
			foreach ( $bindings as $key => $binding ) {
				if ( ++$visited > 2000 ) {
					throw new Exception( 'Dynamic binding inventory exceeds inspection limit.' );
				}
				if ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,149}$/D', $key ) || preg_match( '/password|passwd|secret|token|api[_-]?key|authorization|credential/i', $key ) ) {
					++$unknown;
					continue;
				}
				// Recognize only the canonical native tag shortcode envelope.
				// Do not decode its settings, which can contain private values.
				$tag = null;
				if ( is_string( $binding ) && strlen( $binding ) <= 16384 && preg_match( '~^\[elementor-tag id="[a-zA-Z0-9_-]{1,64}" name="([a-zA-Z0-9_-]{1,120})" settings="[^"\r\n]*"\]$~D', $binding, $match ) ) {
					$tag = $match[1];
				} else {
					++$unknown;
				}
				$rows[] = array(
					'element_id' => $node['id'],
					'control' => $key,
					'tag' => $tag,
					'registered' => null !== $tag && isset( $registry[ $tag ] ),
					'owner_allowlisted' => null !== $tag && ! empty( $registry[ $tag ]['owner_allowlisted'] ),
					'global_binding_present' => ! empty( $settings['__globals__'][ $key ] ),
					'settings_exposed' => false,
				);
			}
			if ( isset( $node['elements'] ) ) {
				self::elementor_dynamic_binding_rows( $node['elements'], $registry, $rows, $unknown, $visited );
			}
		}
	}

	private static function elementor_dynamic_bindings( $a ) {
		self::cap();
		$id = $a['id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 ) {
			throw new Exception( 'Exact positive draft ID required.' );
		}
		list( $page, $limit ) = self::registered_widget_page( $a );
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$p = get_post( $id );
		$raw = get_post_meta( $id, '_elementor_data', true );
		if ( ! self::elementor_native_edit_draft_allowed( $p ) || ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 1000000 ) {
			throw new Exception( 'Editable persisted Elementor draft required.' );
		}
		$template = 'elementor_library' === $p->post_type ? self::elementor_pro_template_state( $id ) : null;
		$tree = json_decode( $raw, true, 96 );
		$ids = array();
		self::elementor_tree_ids( $tree, $ids );
		$registry = self::elementor_registered_dynamic_tags();
		$rows = array();
		$unknown = 0;
		$visited = 0;
		self::elementor_dynamic_binding_rows( $tree, $registry, $rows, $unknown, $visited );
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		if ( ! self::elementor_native_edit_draft_allowed( get_post( $id ) ) || $raw !== get_post_meta( $id, '_elementor_data', true ) || ( null !== $template && self::elementor_pro_template_state( $id ) !== $template ) || self::elementor_registered_dynamic_tags() !== $registry ) {
			throw new Exception( 'Draft or registry changed during inspection.' );
		}
		return self::bounded( array(
			'id' => $id,
			'layout_sha256' => hash( 'sha256', $raw ),
			'template_sha256' => $template['template_sha256'] ?? null,
			'registry_sha256' => hash( 'sha256', wp_json_encode( $registry ) ),
			'items' => array_slice( $rows, ( $page - 1 ) * $limit, $limit ),
			'total_visible_bindings' => count( $rows ),
			'unsupported_or_redacted_bindings' => $unknown,
			'page' => $page,
			'limit' => $limit,
			'has_more' => $page * $limit < count( $rows ),
			'values_resolved' => false,
			'binding_write_supported' => false,
			'scope' => 'Persisted element-level bindings only; repeater nested bindings and runtime resolution are not inspected.',
		) );
	}

	private static function elementor_preview_dynamic_binding( $a ) {
		self::cap();
		$id = $a['id'] ?? null;
		$element_id = $a['element_id'] ?? null;
		$key = $a['control'] ?? null;
		$tag = $a['tag'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! is_string( $element_id ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $element_id ) || ! is_string( $key ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,149}$/D', $key ) || ! is_string( $tag ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,120}$/D', $tag ) || ! is_string( $a['expected_sha256'] ?? null ) ) {
			throw new Exception( 'Exact draft, element, control, tag and layout checksum required.' );
		}
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$p = get_post( $id );
		$raw = get_post_meta( $id, '_elementor_data', true );
		if ( ! self::elementor_native_edit_draft_allowed( $p ) || ! is_string( $raw ) || strlen( $raw ) > 1000000 || ! hash_equals( hash( 'sha256', $raw ), $a['expected_sha256'] ) ) {
			throw new Exception( 'Editable draft with exact persisted layout required.' );
		}
		$template = 'elementor_library' === $p->post_type ? self::elementor_pro_template_state( $id ) : null;
		$tree = json_decode( $raw, true, 96 );
		$tree_ids = array();
		self::elementor_tree_ids( $tree, $tree_ids );
		$matches = array();
		$visited = 0;
		self::elementor_target_path( $tree, $element_id, $matches, $visited );
		if ( count( $matches ) !== 1 ) {
			throw new Exception( 'Exact persisted target element required.' );
		}
		$node = $tree;
		foreach ( $matches[0] as $part ) {
			$node = $node[ $part ];
		}
		$name = $node['widgetType'] ?? null;
		$widgets = self::registered_elementor_widgets();
		$widget = is_string( $name ) ? ( $widgets[ $name ] ?? null ) : null;
		if ( 'widget' !== ( $node['elType'] ?? null ) || null === self::registered_widget_record( $name, $widget ) || ! is_callable( array( $widget, 'get_controls' ) ) ) {
			throw new Exception( 'Registered persisted widget required.' );
		}
		$controls = $widget->get_controls();
		$control = is_array( $controls ) ? ( $controls[ $key ] ?? null ) : null;
		if ( ! self::elementor_safe_widget_control_key( $key, $control ) || ! is_array( $node['settings'] ?? null ) ) {
			throw new Exception( 'Unsupported registered widget control.' );
		}
		$dynamic = $control['dynamic'] ?? array();
		$categories = is_array( $dynamic ) ? self::elementor_dynamic_categories( $dynamic['categories'] ?? array() ) : array();
		$rows = self::elementor_registered_dynamic_tags();
		if ( ! isset( $rows[ $tag ] ) ) {
			throw new Exception( 'Requested dynamic tag not present in the installed registry.' );
		}
		$common = array_values( array_intersect( $categories, $rows[ $tag ]['categories'] ) );
		$active = is_array( $dynamic ) && true === ( $dynamic['active'] ?? false );
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		if ( ! self::elementor_native_edit_draft_allowed( get_post( $id ) ) || $raw !== get_post_meta( $id, '_elementor_data', true ) ) {
			throw new Exception( 'Draft changed during binding preview.' );
		}
		if ( null !== $template && self::elementor_pro_template_state( $id ) !== $template ) {
			throw new Exception( 'Pro template context changed during binding preview.' );
		}
		if ( self::elementor_registered_dynamic_tags() !== $rows ) {
			throw new Exception( 'Dynamic tag registry changed during preview.' );
		}
		return self::bounded( array( 'id' => $id, 'element_id' => $element_id, 'widget' => $name, 'control' => $key, 'registry_sha256' => hash( 'sha256', wp_json_encode( $rows ) ), 'template_sha256' => $template['template_sha256'] ?? null, 'tag' => $rows[ $tag ], 'control_categories' => $categories, 'matching_categories' => $common, 'dynamic_active' => $active, 'category_match' => $active && (bool) $common, 'existing_dynamic_binding' => ! empty( $node['settings']['__dynamic__'][ $key ] ), 'existing_global_binding' => ! empty( $node['settings']['__globals__'][ $key ] ), 'document_context_verified' => false, 'tag_settings_validated' => false, 'value_resolved' => false, 'saved' => false, 'binding_write_supported' => false ) );
	}

	private static function registered_elementor_widgets() {
		self::cap();
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			throw new Exception( 'Elementor unavailable.' );
		}
		$manager = \Elementor\Plugin::$instance->widgets_manager ?? null;
		if ( ! is_object( $manager ) || ! is_callable( array( $manager, 'get_widget_types' ) ) ) {
			throw new Exception( 'Native widget registry unavailable.' );
		}
		$widgets = $manager->get_widget_types();
		if ( ! is_array( $widgets ) || count( $widgets ) > 5000 ) {
			throw new Exception( 'Unsupported or oversized widget registry.' );
		}
		ksort( $widgets, SORT_STRING );
		return $widgets;
	}

	private static function registered_widget_record( $name, $widget ) {
		if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,120}$/D', $name ) || ! $widget instanceof \Elementor\Widget_Base || $widget->get_name() !== $name ) {
			return null;
		}
		$categories = array();
		foreach ( array_slice( (array) $widget->get_categories(), 0, 30 ) as $category ) {
			if ( is_string( $category ) && preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $category ) ) {
				$categories[] = $category;
			}
		}
		$candidate = (bool) preg_match( '/(?:^|[^a-z0-9])(?:woodmart|xtemos|wd)(?:[^a-z0-9]|$)/i', $name . ' ' . get_class( $widget ) . ' ' . implode( ' ', $categories ) );
		return array( 'widget' => $name, 'title' => sanitize_text_field( (string) $widget->get_title() ), 'categories' => array_values( array_unique( $categories ) ), 'woodmart_candidate' => $candidate, 'provider_provenance_verified' => false, 'document_compatibility_verified' => false );
	}

	private static function registered_widget_page( $a ) {
		$page = $a['page'] ?? 1;
		$limit = $a['limit'] ?? 20;
		if ( ! is_int( $page ) || $page < 1 || $page > 1000 || ! is_int( $limit ) || $limit < 1 || $limit > 50 ) {
			throw new Exception( 'Invalid widget inventory pagination.' );
		}
		return array( $page, $limit );
	}

	private static function registered_widgets_inventory( $a ) {
		list( $page, $limit ) = self::registered_widget_page( $a );
		$provider = $a['provider'] ?? 'all';
		if ( ! in_array( $provider, array( 'all', 'woodmart' ), true ) ) {
			throw new Exception( 'Unknown widget provider filter.' );
		}
		$rows = array();
		foreach ( self::registered_elementor_widgets() as $name => $widget ) {
			$row = self::registered_widget_record( $name, $widget );
			if ( null !== $row && ( 'all' === $provider || $row['woodmart_candidate'] ) ) {
				$rows[] = $row;
			}
		}
		return self::bounded( array( 'items' => array_slice( $rows, ( $page - 1 ) * $limit, $limit ), 'total' => count( $rows ), 'page' => $page, 'limit' => $limit, 'provider' => $provider, 'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null, 'elementor_pro_version' => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : null, 'registry_only' => true, 'render_verified' => false, 'document_compatibility_verified' => false ) );
	}

	private static function registered_widget_controls( $a ) {
		list( $page, $limit ) = self::registered_widget_page( $a );
		$name = $a['widget'] ?? null;
		if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,120}$/D', $name ) ) {
			throw new Exception( 'Exact registered widget name required.' );
		}
		$widgets = self::registered_elementor_widgets();
		$widget = $widgets[ $name ] ?? null;
		$row = self::registered_widget_record( $name, $widget );
		if ( null === $row || ! is_callable( array( $widget, 'get_controls' ) ) ) {
			throw new Exception( 'Registered widget controls unavailable.' );
		}
		$controls = $widget->get_controls();
		if ( ! is_array( $controls ) || count( $controls ) > 5000 ) {
			throw new Exception( 'Unsupported or oversized widget controls.' );
		}
		$items = array();
		$woo_rules = self::elementor_woo_reference_map( $name );
		foreach ( $controls as $key => $control ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,150}$/D', $key ) || ! is_array( $control ) || preg_match( '/password|passwd|secret|token|api[_-]?key|authorization|credential/i', $key ) ) {
				continue;
			}
			$type = $control['type'] ?? null;
			if ( ! is_string( $type ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,80}$/D', $type ) ) {
				continue;
			}
			// Expose only bounded static choice metadata, never defaults, callbacks or selectors.
			$choices = array();
			$options = $control['options'] ?? null;
			if ( in_array( $type, array( 'select', 'select2', 'choose' ), true ) && is_array( $options ) && count( $options ) <= 100 && ! isset( $woo_rules[ $key ] ) ) {
				foreach ( $options as $option => $label ) {
					if ( is_array( $label ) ) {
						$label = $label['title'] ?? null;
					}
					if ( is_string( $label ) && preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', (string) $option ) ) {
						$choices[] = array( 'value' => (string) $option, 'label' => sanitize_text_field( substr( $label, 0, 200 ) ) );
					}
				}
			}
			$repeater_fields = array();
			if ( 'repeater' === $type ) {
				try {
					foreach ( self::elementor_repeater_fields( $control ) as $field_id => $field ) {
						if ( self::elementor_safe_widget_control_key( $field_id, $field ) && preg_match( '/^[a-zA-Z0-9_-]{1,80}$/D', $field['type'] ) ) {
							$repeater_fields[] = array( 'id' => $field_id, 'type' => $field['type'], 'label' => sanitize_text_field( is_string( $field['label'] ?? null ) ? substr( $field['label'], 0, 200 ) : '' ) );
						}
					}
				} catch ( Exception $e ) {
					$repeater_fields = array();
				}
			}
			$dynamic = $control['dynamic'] ?? null;
			$items[] = array( 'id' => $key, 'type' => $type, 'label' => sanitize_text_field( is_string( $control['label'] ?? null ) ? $control['label'] : '' ), 'dynamic_supported' => is_array( $dynamic ) && true === ( $dynamic['active'] ?? false ), 'dynamic_categories' => is_array( $dynamic ) ? self::elementor_dynamic_categories( $dynamic['categories'] ?? array() ) : array(), 'responsive_declared' => ! empty( $control['responsive'] ), 'responsive_device' => self::elementor_widget_responsive_device( $key, $controls ), 'static_choices' => $choices, 'repeater_fields' => $repeater_fields, 'conditional_visibility' => isset( $control['condition'] ) || isset( $control['conditions'] ), 'woo_reference_rule' => $woo_rules[ $key ] ?? null, 'woo_reference_rule_matches_type' => isset( $woo_rules[ $key ] ) && $woo_rules[ $key ]['control_type'] === $type && $woo_rules[ $key ]['multiple'] === ! empty( $control['multiple'] ) );
		}
		$encoded = wp_json_encode( $items );
		if ( ! is_string( $encoded ) ) {
			throw new Exception( 'Widget control metadata could not be encoded.' );
		}
		return self::bounded( $row + array( 'items' => array_slice( $items, ( $page - 1 ) * $limit, $limit ), 'total' => count( $items ), 'page' => $page, 'limit' => $limit, 'metadata_sha256' => hash( 'sha256', $encoded ), 'values_included' => false, 'write_authorized' => false, 'render_verified' => false ) );
	}

	private static function woodmart_name( $name ) {
		return is_string( $name ) && (bool) preg_match( '~^(?:woodmart(?:-[a-z0-9-]+)?|xtemos(?:-[a-z0-9-]+)?|wd-mcp)/[a-z0-9-]+$~D', $name );
	}

	private static function woodmart_ability_record( $name, $ability ) {
		if ( ! self::woodmart_name( $name ) || ! is_object( $ability ) || ! is_callable( array( $ability, 'get_meta' ) ) ) {
			return null;
		}
		$meta = $ability->get_meta();
		if ( true !== ( $meta['show_in_rest'] ?? false ) ) {
			return null;
		}
		$readonly = $meta['annotations']['readonly'] ?? null;
		return array(
			'name' => $name,
			'description' => wp_check_invalid_utf8( substr( wp_strip_all_tags( $ability->get_description() ), 0, 1000 ), true ),
			'read_only' => is_bool( $readonly ) ? $readonly : null,
			'owner_allowlisted_read' => true === $readonly && in_array( $name, self::abilities(), true ),
			'owner_allowlisted_write' => false === $readonly && in_array( $name, self::write_abilities(), true ),
			'generic_write_blocked' => self::woodmart_global_header_write( $name ),
			'provider_identity' => 'namespace_candidate',
		);
	}

	/** Only identify installed vendor candidates; plugin headers do not prove provenance. */
	private static function woodmart_activation_candidates() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$theme = wp_get_theme();
		$parent = $theme->parent();
		$active_theme = $parent ? $parent : $theme;
		$detected = (bool) preg_match( '/woodmart/i', get_template() . ' ' . $active_theme->get( 'Name' ) );
		$https = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) && 'https' === wp_parse_url( site_url(), PHP_URL_SCHEME );
		$rows = array();
		foreach ( get_plugins() as $file => $info ) {
			$name = trim( wp_strip_all_tags( (string) ( $info['Name'] ?? '' ) ) );
			$author = wp_strip_all_tags( (string) ( $info['Author'] ?? '' ) );
			if ( 0 !== strcasecmp( $name, 'WoodMart MCP' ) || ! preg_match( '/xtemos/i', $author ) || ! preg_match( '~^[a-zA-Z0-9_-]+/[a-zA-Z0-9_.-]+\.php$~D', $file ) ) {
				continue;
			}
			$row = array( 'plugin' => $file, 'name' => $name, 'author' => sanitize_text_field( $author ), 'version' => sanitize_text_field( $info['Version'] ?? '' ), 'active' => is_plugin_active( $file ), 'theme' => get_template(), 'theme_version' => $active_theme->get( 'Version' ), 'https_configured' => $https, 'single_site' => ! is_multisite(), 'woodmart_detected' => $detected );
			$row['sha256'] = hash( 'sha256', wp_json_encode( $row ) );
			$row['activation_supported'] = $detected && $https && ! is_multisite() && current_user_can( 'activate_plugins' ) && ! $row['active'];
			$rows[] = $row;
			if ( count( $rows ) >= 10 ) {
				break;
			}
		}
		return $rows;
	}

	private static function request_woodmart_activation( $a ) {
		self::cap();
		if ( true !== ( $a['acknowledge_external_access'] ?? null ) || ! is_string( $a['plugin'] ?? null ) || ! is_string( $a['expected_sha256'] ?? null ) || ! is_ssl() ) {
			throw new Exception( 'Explicit activation acknowledgement, HTTPS and exact candidate checksum required.' );
		}
		$candidates = self::woodmart_activation_candidates();
		if ( count( $candidates ) !== 1 || $candidates[0]['plugin'] !== $a['plugin'] || empty( $candidates[0]['activation_supported'] ) || ! hash_equals( $candidates[0]['sha256'], $a['expected_sha256'] ) ) {
			throw new Exception( 'Unique installed WoodMart MCP candidate required; inspect official WoodMart Plugins page.' );
		}
		// Reuse the existing activation approval, package lock, step-up and
		// installed-plugin readback. Never install vendor ZIPs or create passwords.
		return WP_MCP_Admin_Tools::dispatch( 'wp_request_plugin_action', array( 'plugin' => $a['plugin'], 'action' => 'activate' ) );
	}

	/** Match exact native tool suffix and require one unambiguous owner-approved provider. */
	private static function woodmart_setting_ability( $suffix, $readonly ) {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			throw new Exception( 'Native abilities unavailable.' );
		}
		$matches = array();
		foreach ( wp_get_abilities() as $name => $ability ) {
			if ( ! self::woodmart_name( $name ) || substr( $name, strpos( $name, '/' ) + 1 ) !== $suffix ) {
				continue;
			}
			$row = self::woodmart_ability_record( $name, $ability );
			if ( $row && true === $row[ $readonly ? 'owner_allowlisted_read' : 'owner_allowlisted_write' ] ) {
				$matches[ $name ] = $ability;
			}
		}
		if ( count( $matches ) !== 1 ) {
			throw new Exception( 'Unique explicitly allowlisted native WoodMart setting ability required.' );
		}
		return array( 'name' => key( $matches ), 'ability' => reset( $matches ) );
	}

	private static function woodmart_library_read( $a ) {
		self::cap();
		$map = array( 'templates' => 'gutenberg-search-templates', 'template' => 'gutenberg-get-template', 'blocks' => 'gutenberg-list-blocks', 'block_schema' => 'gutenberg-describe-block', 'attribute_groups' => 'gutenberg-describe-attribute-group' );
		$kind = $a['kind'] ?? '';
		if ( ! is_string( $kind ) || ! isset( $map[ $kind ] ) ) {
			throw new Exception( 'Unknown native library read kind.' );
		}
		$name = 'woodmart/' . $map[ $kind ];
		$ability = self::ability( $name );
		$input = isset( $a['input_json'] ) ? self::decode( $a['input_json'], true ) : array();
		self::safe_payload( $input );
		$schema = $ability->get_input_schema();
		if ( $schema && is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Native library schema rejected input.' );
		}
		$result = self::bounded( $ability->execute( $input ) );
		if ( ! is_array( $result ) ) {
			throw new Exception( 'Unexpected native library response.' );
		}
		// Never send raw template markup to the agent as an editable replacement.
		unset( $result['raw_markup'] );
		return self::bounded( array( 'kind' => $kind, 'ability' => $name, 'native_result' => $result, 'imported' => false, 'queue_finalized' => false ) );
	}

	private static function woodmart_html_requirements() {
		self::cap();
		$theme = wp_get_theme( get_template() );
		$pt = get_post_type_object( 'cms_block' );
		if ( ! preg_match( '/woodmart/i', get_template() . ' ' . $theme->get( 'Name' ) ) || ! $pt || ! current_user_can( $pt->cap->edit_posts ) ) {
			throw new Exception( 'Active WoodMart HTML Blocks and native permissions required.' );
		}
		return $pt;
	}

	private static function woodmart_html_blocks( $a ) {
		self::woodmart_html_requirements();
		$page = max( 1, min( 1000, (int) ( $a['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) );
		$query = new WP_Query( array( 'post_type' => 'cms_block', 'post_status' => array( 'draft', 'publish' ), 'posts_per_page' => $limit, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC', 'no_found_rows' => false ) );
		$rows = array();
		foreach ( $query->posts as $p ) {
			if ( ! $p instanceof WP_Post || '' !== $p->post_password || ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$rows[] = array( 'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status, 'content_sha256' => hash( 'sha256', $p->post_content ), 'modified_gmt' => $p->post_modified_gmt, 'edit_url' => admin_url( 'post.php?post=' . $p->ID . '&action=edit' ) );
		}
		return array( 'items' => $rows, 'page' => $page, 'limit' => $limit, 'total_pages' => (int) $query->max_num_pages, 'assignment_inventory_verified' => false );
	}

	// Query the database rather than a cached title search. A native dashboard
	// writer is not bound by the MCP lock, so this is not a uniqueness constraint.
	private static function woodmart_title_ids( $post_type, $title ) {
		global $wpdb;
		if ( ! in_array( $post_type, array( 'cms_block', 'woodmart_layout' ), true ) ) {
			throw new Exception( 'Unsupported native draft post type.' );
		}
		$sql = $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title = %s ORDER BY ID ASC LIMIT 2", $post_type, $title );
		$ids = $wpdb->get_col( $sql );
		if ( ! is_array( $ids ) || '' !== $wpdb->last_error ) {
			throw new Exception( 'Native draft title lookup failed.' );
		}
		return array_map( 'intval', $ids );
	}

	private static function woodmart_create_result_ok( $result ) {
		return is_array( $result ) && false !== ( $result['success'] ?? null ) && empty( $result['error'] ) && empty( $result['errors'] ) && empty( $result['warnings'] );
	}

	public static function review_woodmart_html_block( $a, $write ) {
		$pt = self::woodmart_html_requirements();
		$title = $a['title'] ?? null;
		if ( ! current_user_can( $pt->cap->create_posts ) || ! is_string( $title ) || '' === trim( $title ) || trim( $title ) !== $title || strlen( $title ) > 180 || sanitize_text_field( $title ) !== $title ) {
			throw new Exception( 'Plain HTML Block title and native create permission required.' );
		}
		$input = array( 'title' => $title, 'post_type' => 'cms_block', 'status' => 'draft' );
		$ability = self::woodmart_layout_writer( 'woodmart/create-content', $input );
		$lock = 'wp_mcp_woodmart_html_block_create';
		if ( $write && ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'HTML Block creation busy.' );
		}
		try {
			if ( self::woodmart_title_ids( 'cms_block', $title ) ) {
				throw new Exception( 'HTML Block title already exists.' );
			}
			if ( ! $write ) {
				return;
			}
			$pt = self::woodmart_html_requirements();
			if ( ! current_user_can( $pt->cap->create_posts ) ) {
				throw new Exception( 'Native HTML Block creation permission changed.' );
			}
			$ability = self::woodmart_layout_writer( 'woodmart/create-content', $input );
			if ( self::woodmart_title_ids( 'cms_block', $title ) ) {
				throw new Exception( 'HTML Block title appeared before creation.' );
			}
			$result = $ability->execute( $input );
			$id = is_array( $result ) ? ( $result['id'] ?? null ) : null;
			if ( ! self::woodmart_create_result_ok( $result ) || ! is_int( $id ) || $id < 1 || 'cms_block' !== ( $result['post_type'] ?? null ) || 'draft' !== ( $result['post_status'] ?? null ) ) {
				throw new Exception( 'Native HTML Block creation uncertain; inspect library before retrying.' );
			}
			clean_post_cache( $id );
			$p = get_post( $id );
			if ( ! $p instanceof WP_Post || 'cms_block' !== $p->post_type || 'draft' !== $p->post_status || $title !== $p->post_title || '' !== $p->post_content || '' !== $p->post_password || ! current_user_can( 'edit_post', $id ) || self::woodmart_title_ids( 'cms_block', $title ) !== array( $id ) ) {
				throw new Exception( 'Native HTML Block readback differs or title is duplicated; inspect draft.' );
			}
			return array( 'id' => $id, 'status' => 'draft', 'content_sha256' => hash( 'sha256', $p->post_content ), 'edit_url' => admin_url( 'post.php?post=' . $id . '&action=edit' ), 'draft_verified' => true, 'assigned' => false, 'visual_verified' => false );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}

	private static function woodmart_queue_status( $a ) {
		self::cap();
		$id = $a['target_id'] ?? null;
		$batch = $a['batch_id'] ?? null;
		$p = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		if ( ! $p instanceof WP_Post || ! in_array( $p->post_type, array( 'page', 'post', 'cms_block', 'woodmart_layout', 'portfolio' ), true ) || ! current_user_can( 'edit_post', $id ) || ! is_string( $batch ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $batch ) ) {
			throw new Exception( 'Authorized queue target and valid batch ID required.' );
		}
		$ability = self::ability( 'woodmart/gutenberg-get-pending-batch' );
		$input = array( 'batch_id' => $batch );
		$schema = $ability->get_input_schema();
		if ( $schema && is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Native queue schema rejected batch ID.' );
		}
		$result = self::bounded( $ability->execute( $input ) );
		if ( ! is_array( $result ) || ( $result['target_id'] ?? null ) !== $id || (string) ( $result['batch_id'] ?? $result['id'] ?? '' ) !== $batch || ! is_string( $result['status'] ?? null ) ) {
			throw new Exception( 'Native batch identity or response format not verified.' );
		}
		clean_post_cache( $id );
		$after = get_post( $id );
		if ( ! $after instanceof WP_Post || ! current_user_can( 'edit_post', $id ) ) {
			throw new Exception( 'Queue target no longer accessible.' );
		}
		return array( 'batch_id' => $batch, 'target_id' => $id, 'status' => sanitize_text_field( $result['status'] ), 'native_finalized' => 'finalized' === $result['status'], 'content_sha256' => hash( 'sha256', $after->post_content ), 'target_status' => $after->post_status, 'frontend_verified' => false, 'manual_queue_required' => 'ready' === $result['status'], 'queue_admin_path' => 'WoodMart > Tools > AI Block Queue' );
	}

	private static function woodmart_layout_inventory( $a ) {
		self::cap();
		$kind = $a['kind'] ?? '';
		if ( ! in_array( $kind, array( 'types', 'layouts' ), true ) ) {
			throw new Exception( 'Unknown layout inventory kind.' );
		}
		$name = 'types' === $kind ? 'woodmart/list-layout-types' : 'woodmart/list-layouts';
		$ability = self::ability( $name );
		$input = isset( $a['input_json'] ) ? self::decode( $a['input_json'], true ) : array();
		self::safe_payload( $input );
		$schema = $ability->get_input_schema();
		if ( $schema && is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Native layout inventory schema rejected input.' );
		}
		$result = self::bounded( $ability->execute( $input ) );
		if ( ! is_array( $result ) ) {
			throw new Exception( 'Unexpected native layout inventory response.' );
		}
		$encoded = wp_json_encode( $result );
		return self::bounded( array( 'ability' => $name, 'kind' => $kind, 'inventory_sha256' => hash( 'sha256', $encoded ), 'native_inventory' => $result, 'assignment_verified' => false, 'note' => 'Use stored conditions, not context-dependent is_assigned, to assess layout assignments.' ) );
	}

	private static function woodmart_layout_writer( $name, $input ) {
		if ( ! function_exists( 'wp_get_ability' ) || ! in_array( $name, self::write_abilities(), true ) || ! ( $ability = wp_get_ability( $name ) ) ) {
			throw new Exception( 'Exact native layout write ability unavailable or not owner-allowlisted.' );
		}
		$row = self::woodmart_ability_record( $name, $ability );
		$schema = $ability->get_input_schema();
		if ( ! $row || true !== $row['owner_allowlisted_write'] || ! is_array( $schema ) || is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Native layout write schema or annotation rejected input.' );
		}
		return $ability;
	}

	private static function woodmart_layout_requirements() {
		self::cap();
		$theme = wp_get_theme( get_template() );
		$pt = get_post_type_object( 'woodmart_layout' );
		if ( ! preg_match( '/woodmart/i', get_template() . ' ' . $theme->get( 'Name' ) ) || ! $pt || ! current_user_can( $pt->cap->edit_posts ) ) {
			throw new Exception( 'Active WoodMart layout builder and native permissions required.' );
		}
		return $pt;
	}

	private static function woodmart_layout_state( $a ) {
		self::woodmart_layout_requirements();
		$id = $a['id'] ?? null;
		$type = $a['layout_type'] ?? '';
		$page = $a['page'] ?? 1;
		$p = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		if ( ! $p instanceof WP_Post || 'woodmart_layout' !== $p->post_type || 'draft' !== $p->post_status || '' !== $p->post_password || ! current_user_can( 'edit_post', $id ) || ! is_string( $type ) || ! preg_match( '/^[a-z0-9_]{1,60}$/D', $type ) || ! is_int( $page ) || $page < 1 || $page > 1000 ) {
			throw new Exception( 'Editable native draft layout required.' );
		}
		$result = self::woodmart_layout_inventory( array( 'kind' => 'layouts', 'input_json' => wp_json_encode( array( 'type' => $type, 'page' => $page, 'per_page' => 20 ) ) ) );
		$native = $result['native_inventory'];
		$rows = $native['layouts'] ?? $native;
		if ( ! is_array( $rows ) || count( $rows ) > 100 ) {
			throw new Exception( 'Unsupported native layout inventory format.' );
		}
		$matches = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && ( $row['id'] ?? null ) === $id ) {
				$matches[] = $row;
			}
		}
		if ( count( $matches ) !== 1 || ( $matches[0]['type'] ?? null ) !== $type || ( $matches[0]['status'] ?? null ) !== 'draft' || ! is_array( $matches[0]['conditions'] ?? null ) ) {
			throw new Exception( 'Exact native draft layout not found on inventory page.' );
		}
		$state = array( 'id' => $id, 'layout_type' => $type, 'title' => $p->post_title, 'status' => $p->post_status, 'conditions' => $matches[0]['conditions'], 'content_sha256' => hash( 'sha256', $p->post_content ), 'theme' => get_template(), 'theme_version' => wp_get_theme( get_template() )->get( 'Version' ) );
		$state['sha256'] = hash( 'sha256', wp_json_encode( $state ) );
		return self::bounded( $state + array( 'page' => $page, 'edit_url' => admin_url( 'post.php?post=' . $id . '&action=edit' ), 'frontend_assignment_verified' => false ) );
	}

	public static function review_woodmart_layout( $kind, $a, $write ) {
		$pt = self::woodmart_layout_requirements();
		$type = $a['layout_type'] ?? '';
		if ( ! is_string( $type ) || ! preg_match( '/^[a-z0-9_]{1,60}$/D', $type ) || ! is_string( $a['expected_sha256'] ?? null ) ) {
			throw new Exception( 'Native layout type and exact checksum required.' );
		}
		if ( ! in_array( $kind, array( 'woodmart_layout_draft', 'woodmart_layout_conditions' ), true ) || ! preg_match( '/^[a-f0-9]{64}$/D', $a['expected_sha256'] ) ) {
			throw new Exception( 'Unsupported layout operation or checksum.' );
		}
		$create = 'woodmart_layout_draft' === $kind;
		$lock = 'wp_mcp_woodmart_layouts';
		if ( $write && ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'WoodMart layout operation busy.' );
		}
		try {
			if ( $create ) {
				$title = $a['title'] ?? null;
				if ( ! current_user_can( $pt->cap->create_posts ) || ! is_string( $title ) || '' === trim( $title ) || trim( $title ) !== $title || strlen( $title ) > 180 || sanitize_text_field( $title ) !== $title ) {
					throw new Exception( 'Native layout creation permission and plain title required.' );
				}
				$inventory = self::woodmart_layout_inventory( array( 'kind' => 'types' ) );
				if ( ! hash_equals( $inventory['inventory_sha256'], $a['expected_sha256'] ) ) {
					throw new Exception( 'Native layout type inventory changed.' );
				}
				$input = array( 'type' => $type, 'title' => $title, 'status' => 'draft', 'conditions' => array() );
				if ( isset( $a['predefined_name'] ) ) {
					if ( ! is_string( $a['predefined_name'] ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $a['predefined_name'] ) ) {
						throw new Exception( 'Native predefined template name required.' );
					}
					$input['predefined_name'] = $a['predefined_name'];
				}
				if ( self::woodmart_title_ids( 'woodmart_layout', $title ) ) {
					throw new Exception( 'Layout title already exists.' );
				}
				$ability = self::woodmart_layout_writer( 'woodmart/create-layout', $input );
				if ( ! $write ) {
					return;
				}
				if ( function_exists( 'wp_cache_flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}
				$pt = self::woodmart_layout_requirements();
				if ( ! current_user_can( $pt->cap->create_posts ) ) {
					throw new Exception( 'Native layout creation permission changed.' );
				}
				$current_inventory = self::woodmart_layout_inventory( array( 'kind' => 'types' ) );
				if ( ! hash_equals( $inventory['inventory_sha256'], $current_inventory['inventory_sha256'] ) ) {
					throw new Exception( 'Native layout type inventory changed before creation.' );
				}
				$ability = self::woodmart_layout_writer( 'woodmart/create-layout', $input );
				if ( self::woodmart_title_ids( 'woodmart_layout', $title ) ) {
					throw new Exception( 'Layout title appeared before creation.' );
				}
				$result = $ability->execute( $input );
				$id = is_array( $result ) ? ( $result['id'] ?? $result['layout_id'] ?? $result['target_id'] ?? null ) : null;
				if ( ! is_int( $id ) || $id < 1 || ! self::woodmart_create_result_ok( $result ) ) {
					throw new Exception( 'Native layout creation uncertain; inspect library before retrying.' );
				}
				foreach ( array( 'id', 'layout_id', 'target_id' ) as $key ) {
					if ( isset( $result[ $key ] ) && $result[ $key ] !== $id ) {
						throw new Exception( 'Native layout identifiers disagree.' );
					}
				}
				clean_post_cache( $id );
				$p = get_post( $id );
				if ( ! $p instanceof WP_Post || 'woodmart_layout' !== $p->post_type || 'draft' !== $p->post_status || $title !== $p->post_title || '' !== $p->post_password || ! current_user_can( 'edit_post', $id ) || self::woodmart_title_ids( 'woodmart_layout', $title ) !== array( $id ) ) {
					throw new Exception( 'Created layout draft readback differs or title is duplicated; inspect library.' );
				}
				return array( 'id' => $id, 'status' => 'draft', 'draft_verified' => true, 'assignment_verified' => false, 'layout_type_verified' => false, 'edit_url' => admin_url( 'post.php?post=' . $id . '&action=edit' ), 'visual_verified' => false );
			}
			$id = $a['id'] ?? null;
			if ( ! is_int( $id ) || $id < 1 || ! is_string( $a['conditions_json'] ?? null ) || strlen( $a['conditions_json'] ) > 10000 ) {
				throw new Exception( 'Native draft layout ID and bounded condition set required.' );
			}
			$conditions = json_decode( $a['conditions_json'], true, 8 );
			if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $conditions ) || array_values( $conditions ) !== $conditions || count( $conditions ) > 20 ) {
				throw new Exception( 'Conditions must be a list of at most twenty entries.' );
			}
			foreach ( $conditions as $condition ) {
				if ( ! is_array( $condition ) || array_diff( array_keys( $condition ), array( 'condition_comparison', 'condition_type', 'condition_query' ) ) || ! in_array( $condition['condition_comparison'] ?? null, array( 'include', 'exclude' ), true ) || ! is_string( $condition['condition_type'] ?? null ) || ! preg_match( '/^[a-z0-9_]{1,60}$/D', $condition['condition_type'] ) ) {
					throw new Exception( 'Unsupported native layout condition.' );
				}
				if ( array_key_exists( 'condition_query', $condition ) && ! ( is_int( $condition['condition_query'] ) && $condition['condition_query'] > 0 ) && ! ( is_string( $condition['condition_query'] ) && preg_match( '/^[a-zA-Z0-9_-]{1,100}$/D', $condition['condition_query'] ) ) ) {
					throw new Exception( 'Only scalar native condition targets supported.' );
				}
			}
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			$before = self::woodmart_layout_state( $a );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Layout changed; read again.' );
			}
			$input = array( 'layout_id' => $id, 'conditions' => $conditions );
			$ability = self::woodmart_layout_writer( 'woodmart/set-layout-conditions', $input );
			if ( ! $write ) {
				return;
			}
			$snapshot = 'wp_mcp_woodmart_layout_conditions_' . $id;
			update_option( $snapshot, $before, false );
			if ( WP_MCP_Lock::fresh_option( $snapshot ) !== $before ) {
				throw new Exception( 'Condition snapshot could not be verified.' );
			}
			// MCP locks do not serialize native dashboard writers. Recheck after the snapshot.
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			$current = self::woodmart_layout_state( $a );
			if ( ! hash_equals( $before['sha256'], $current['sha256'] ) ) {
				throw new Exception( 'Layout changed before write; refresh state and request new approval.' );
			}
			$ability = self::woodmart_layout_writer( 'woodmart/set-layout-conditions', $input );
			$result = $ability->execute( $input );
			if ( is_wp_error( $result ) || false === $result || ( is_array( $result ) && ( false === ( $result['success'] ?? null ) || ! empty( $result['error'] ) || ! empty( $result['warnings'] ) ) ) ) {
				throw new Exception( 'Native condition write uncertain; inspect snapshot and layout before retrying.' );
			}
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			$after = self::woodmart_layout_state( $a );
			$expected = $before;
			$expected['conditions'] = $conditions;
			$after_checksum = $after['sha256'];
			unset( $expected['sha256'], $after['sha256'] );
			if ( $after !== $expected ) {
				throw new Exception( 'Condition readback differs; inspect snapshot and layout before retrying.' );
			}
			return array( 'id' => $id, 'status' => 'draft', 'conditions_verified' => true, 'sha256' => $after_checksum, 'snapshot_option' => $snapshot, 'frontend_assignment_verified' => false );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}

	private static function woodmart_header_logo_info( $a = array() ) {
		self::cap();
		if ( ! function_exists( 'wp_get_ability' ) ) {
			throw new Exception( 'Native abilities unavailable.' );
		}
		$name = 'woodmart/replace-header-logo';
		$ability = wp_get_ability( $name );
		$row = self::woodmart_ability_record( $name, $ability );
		if ( null === $row ) {
			throw new Exception( 'Native WoodMart header logo ability unavailable.' );
		}
		$report = $row + array( 'input_schema' => $ability->get_input_schema(), 'output_schema' => $ability->get_output_schema(), 'scope' => 'all_saved_headers', 'single_header_supported' => false, 'native_readback_available' => false, 'direct_write_supported' => false, 'automatic_restore_supported' => false, 'manual_admin_path' => 'WoodMart > Header builder', 'manual_export_required' => true, 'note' => 'Export every saved header as JSON before any global replacement. Inspect desktop, mobile and sticky logo variants separately.' );
		if ( array_key_exists( 'media_id', $a ) ) {
			$id = $a['media_id'];
			if ( ! is_int( $id ) || $id < 1 ) {
				throw new Exception( 'Existing positive image attachment ID required.' );
			}
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			$p = get_post( $id );
			if ( ! $p instanceof WP_Post || 'attachment' !== $p->post_type || 'inherit' !== $p->post_status || '' !== $p->post_password || ! current_user_can( 'edit_post', $id ) ) {
				throw new Exception( 'Accessible existing media attachment required.' );
			}
			$mime = get_post_mime_type( $id );
			if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif' ), true ) || ! wp_attachment_is_image( $id ) ) {
				throw new Exception( 'Supported raster image attachment required.' );
			}
			$meta = wp_get_attachment_metadata( $id );
			$width = is_array( $meta ) ? ( $meta['width'] ?? 0 ) : 0;
			$height = is_array( $meta ) ? ( $meta['height'] ?? 0 ) : 0;
			if ( ! is_int( $width ) || ! is_int( $height ) || $width < 1 || $height < 1 ) {
				throw new Exception( 'Valid stored image dimensions required.' );
			}
			$asset = array( 'media_id' => $id, 'mime' => $mime, 'width' => $width, 'height' => $height, 'modified_gmt' => $p->post_modified_gmt );
			$asset['metadata_sha256'] = hash( 'sha256', wp_json_encode( $asset ) );
			$report['asset_preflight'] = $asset + array( 'attachment_metadata_verified' => true, 'image_bytes_verified' => false, 'frontend_verified' => false, 'header_write_authorized' => false );
		}
		return self::bounded( $report );
	}

	private static function woodmart_setting_keys() {
		return self::config( 'WP_MCP_ALLOWED_WOODMART_SETTINGS', '~^[a-zA-Z0-9][a-zA-Z0-9_-]{0,99}$~D' );
	}

	/** Adapt only unambiguous installed schemas for single-option tools. */
	private static function woodmart_setting_input( $ability, $key, $write = false, $value = null ) {
		$schema = $ability->get_input_schema();
		$props = is_array( $schema ) ? ( $schema['properties'] ?? null ) : null;
		if ( ! is_array( $props ) ) {
			throw new Exception( 'Native setting input schema unavailable.' );
		}
		$key_fields = array_intersect( array( 'key', 'id', 'option', 'option_id', 'option_key', 'setting', 'setting_id', 'setting_key' ), array_keys( $props ) );
		if ( count( $key_fields ) !== 1 ) {
			throw new Exception( 'Unrecognized native setting identifier schema; inspect installed tool.' );
		}
		$field = reset( $key_fields );
		$input = array( $field => $key );
		if ( $write ) {
			if ( ! isset( $props['value'] ) ) {
				throw new Exception( 'Native setting value schema unavailable.' );
			}
			$input['value'] = $value;
		}
		if ( array_diff( $schema['required'] ?? array(), array_keys( $input ) ) || is_wp_error( rest_validate_value_from_schema( $input, $schema, 'input' ) ) ) {
			throw new Exception( 'Installed native setting schema rejected input.' );
		}
		return $input;
	}

	private static function woodmart_setting_state( $key ) {
		self::cap();
		if ( ! is_string( $key ) || ! in_array( $key, self::woodmart_setting_keys(), true ) || preg_match( '/password|secret|token|key|license|credential|script|custom.css|custom.js|webhook|email|tracking/i', $key ) ) {
			throw new Exception( 'Explicit non-sensitive WoodMart setting allowlist required.' );
		}
		$theme = wp_get_theme( get_template() );
		if ( ! preg_match( '/woodmart/i', get_template() . ' ' . $theme->get( 'Name' ) ) ) {
			throw new Exception( 'Active WoodMart parent theme required.' );
		}
		$reader = self::woodmart_setting_ability( 'get-theme-setting', true );
		$input = self::woodmart_setting_input( $reader['ability'], $key );
		$result = self::bounded( $reader['ability']->execute( $input ) );
		// Native response must explicitly echo the requested key; do not
		// mistake a nested description, default, or status for the value.
		if ( ! is_array( $result ) || ! array_key_exists( 'current_value', $result ) ) {
			throw new Exception( 'Unsupported native setting response shape.' );
		}
		$identity = null;
		foreach ( array( 'key', 'id', 'option', 'option_id', 'option_key', 'setting', 'setting_id', 'setting_key' ) as $field ) {
			if ( array_key_exists( $field, $result ) ) {
				if ( $result[ $field ] !== $key ) {
					throw new Exception( 'Native setting identity differs.' );
				}
				$identity = $key;
			}
		}
		$value = $result['current_value'];
		if ( null === $identity || ! is_scalar( $value ) || ( is_string( $value ) && strlen( $value ) > 1000 ) ) {
			throw new Exception( 'Only identified bounded scalar settings are supported.' );
		}
		$state = array( 'key' => $key, 'value' => $value, 'theme' => get_template(), 'theme_version' => $theme->get( 'Version' ), 'read_ability' => $reader['name'], 'writable' => true === ( $result['writable'] ?? null ), 'has_preset_overrides' => $result['has_preset_overrides'] ?? null, 'value_format' => is_string( $result['value_format'] ?? null ) ? $result['value_format'] : null );
		$state['sha256'] = hash( 'sha256', wp_json_encode( $state ) );
		return $state;
	}

	public static function review_woodmart_setting( $a, $write ) {
		self::cap();
		if ( true !== ( $a['acknowledge_sitewide_effect'] ?? null ) || ! is_string( $a['expected_sha256'] ?? null ) || ! is_string( $a['value_json'] ?? null ) || strlen( $a['value_json'] ) > 1000 ) {
			throw new Exception( 'Explicit sitewide acknowledgement and checksum required.' );
		}
		$value = json_decode( $a['value_json'], true, 4 );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_scalar( $value ) || ( is_string( $value ) && ( strlen( $value ) > 200 || sanitize_text_field( $value ) !== $value || preg_match( '~[<>{}\\\\]|://|url\s*\(|javascript:|expression\s*\(~i', $value ) ) ) ) {
			throw new Exception( 'Only safe bounded scalar settings are supported.' );
		}
		$key = $a['key'] ?? '';
		$lock = 'wp_mcp_woodmart_theme_settings';
		if ( $write && ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'WoodMart settings busy.' );
		}
		try {
			$before = self::woodmart_setting_state( $key );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) || empty( $before['writable'] ) || false !== $before['has_preset_overrides'] || gettype( $value ) !== gettype( $before['value'] ) ) {
				throw new Exception( 'Setting changed or scalar type differs.' );
			}
			$writer = self::woodmart_setting_ability( 'update-theme-setting', false );
			if ( explode( '/', $writer['name'] )[0] !== explode( '/', $before['read_ability'] )[0] ) {
				throw new Exception( 'Native setting reader and writer namespaces differ.' );
			}
			$input = self::woodmart_setting_input( $writer['ability'], $key, true, $value );
			if ( ! $write ) {
				return;
			}
			if ( $before['value'] === $value ) {
				return array( 'key' => $key, 'changed' => false, 'sha256' => $before['sha256'], 'verified' => true );
			}
			// A bounded persistent snapshot is kept before any mutation.
			$snapshot = 'wp_mcp_woodmart_setting_' . hash( 'sha256', $key );
			$previous = get_option( $snapshot, null );
			if ( null === $previous ) {
				if ( ! add_option( $snapshot, $before, '', false ) ) {
					throw new Exception( 'Cannot create setting snapshot.' );
				}
			} elseif ( ! update_option( $snapshot, $before, false ) && $previous !== $before ) {
				throw new Exception( 'Cannot save setting snapshot.' );
			}
			if ( WP_MCP_Lock::fresh_option( $snapshot ) !== $before ) {
				throw new Exception( 'Setting snapshot verification failed.' );
			}
			// A browser or another provider may have written while the snapshot
			// was being saved. The MCP lock only serializes MCP writers.
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			$current = self::woodmart_setting_state( $key );
			if ( ! hash_equals( $before['sha256'], $current['sha256'] ) ) {
				throw new Exception( 'Native setting changed before write; refresh state and request new approval.' );
			}
			// Resolve the writer again so a changed registration fails closed.
			$fresh_writer = self::woodmart_setting_ability( 'update-theme-setting', false );
			if ( $fresh_writer['name'] !== $writer['name'] || self::woodmart_setting_input( $fresh_writer['ability'], $key, true, $value ) !== $input ) {
				throw new Exception( 'Native setting writer changed before write.' );
			}
			$result = $fresh_writer['ability']->execute( $input );
			if ( is_wp_error( $result ) || false === $result || ( is_array( $result ) && ( false === ( $result['success'] ?? null ) || ! empty( $result['error'] ) ) ) ) {
				throw new Exception( 'Native setting write uncertain; inspect snapshot and site.' );
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			$after = self::woodmart_setting_state( $key );
			if ( $after['value'] !== $value || $after['theme'] !== $before['theme'] || $after['theme_version'] !== $before['theme_version'] || $after['read_ability'] !== $before['read_ability'] || $after['writable'] !== $before['writable'] || $after['has_preset_overrides'] !== $before['has_preset_overrides'] || $after['value_format'] !== $before['value_format'] ) {
				throw new Exception( 'Native setting readback differs; inspect snapshot before retrying.' );
			}
			return array( 'key' => $key, 'changed' => true, 'sha256' => $after['sha256'], 'verified' => true, 'snapshot_option' => $snapshot, 'previous_value' => $before['value'], 'visual_verified' => false, 'automatic_restore_supported' => false );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}

	private static function woodmart_status( $args ) {
		$theme = wp_get_theme();
		$parent = $theme->parent();
		$detected = (bool) preg_match( '/woodmart/i', get_template() . ' ' . $theme->get( 'Name' ) . ' ' . ( $parent ? $parent->get( 'Name' ) : '' ) );
		$plugins = array();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		foreach ( get_plugins() as $file => $info ) {
			$name = (string) ( $info['Name'] ?? '' );
			if ( preg_match( '/woodmart|xtemos|mcp.adapter|abilities.api/i', $file . ' ' . $name ) ) {
				$plugins[] = array( 'file' => $file, 'name' => sanitize_text_field( $name ), 'version' => sanitize_text_field( $info['Version'] ?? '' ), 'active' => is_plugin_active( $file ) );
				if ( count( $plugins ) >= 30 ) {
					break;
				}
			}
		}
		$rows = array();
		if ( function_exists( 'wp_get_abilities' ) ) {
			foreach ( wp_get_abilities() as $name => $ability ) {
				$row = self::woodmart_ability_record( $name, $ability );
				if ( null !== $row ) {
					$rows[ $name ] = $row;
				}
			}
		}
		ksort( $rows, SORT_STRING );
		$blocks = array();
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $block ) {
			if ( preg_match( '~^(?:woodmart|xtemos|wd)/~i', $name ) ) {
				$blocks[] = $name;
			}
		}
		sort( $blocks, SORT_STRING );
		$page = max( 1, min( 1000, (int) ( $args['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $args['limit'] ?? 20 ) ) );
		return array(
			'woodmart_detected' => $detected,
			'activation_candidates' => self::woodmart_activation_candidates(),
			'activation_tool' => 'wp_request_woodmart_mcp_activation',
			'allowed_theme_settings' => self::woodmart_setting_keys(),
			'theme_setting_read_tool' => 'wp_woodmart_theme_setting_state',
			'theme_setting_write_tool' => 'wp_request_woodmart_theme_setting',
			'layout_inventory_tool' => 'wp_woodmart_layout_inventory',
			'header_logo_info_tool' => 'wp_woodmart_header_logo_info',
			'elementor_widget_inventory_tool' => 'wp_elementor_registered_widgets',
			'elementor_widget_inventory_provider' => 'woodmart',
			'elementor_widget_controls_tool' => 'wp_elementor_registered_widget_controls',
			'woo_widget_reference_config' => 'WP_MCP_WOO_WIDGET_REFERENCES',
			'woo_widget_reference_auto_mapping' => false,
			'activation_review_status_tool' => 'wp_get_approval_status',
			'vendor_setup_path' => 'WoodMart > Tools > MCP',
			'vendor_install_path' => 'WoodMart > Plugins',
			'companion_install_automatic' => false,
			'credentials_created' => false,
			'block_queue_requires_native_editor' => true,
			'theme_version' => $detected ? ( $parent ? $parent->get( 'Version' ) : $theme->get( 'Version' ) ) : null,
			'candidate_plugins' => $plugins,
			'native_abilities_available' => function_exists( 'wp_get_abilities' ),
			'registered_blocks' => array_slice( $blocks, 0, 150 ),
			'registered_blocks_total' => count( $blocks ),
			'abilities_total' => count( $rows ),
			'page' => $page,
			'limit' => $limit,
			'abilities' => array_values( array_slice( $rows, ( $page - 1 ) * $limit, $limit ) ),
			'read_tool' => 'wp_integration_run_read_ability',
			'write_review_tool' => 'wp_request_ability_write',
			'unknown_annotations_block_execution' => true,
			'automatic_allowlisting' => false,
			'remote_mcp_connection' => false,
			'scope' => 'Local registry discovery; exact host allowlists and native permissions still apply. Namespace matches are candidates, not verified vendor provenance.',
		);
	}

	private static function woodmart_ability_info( $args ) {
		$name = $args['name'] ?? '';
		if ( ! self::woodmart_name( $name ) || ! function_exists( 'wp_get_ability' ) ) {
			throw new Exception( 'Registered WoodMart candidate ability required.' );
		}
		$ability = wp_get_ability( $name );
		$row = self::woodmart_ability_record( $name, $ability );
		if ( null === $row ) {
			throw new Exception( 'Public WoodMart candidate ability not found.' );
		}
		return self::bounded( $row + array(
			'input_schema' => $ability->get_input_schema(),
			'output_schema' => $ability->get_output_schema(),
			'execution_requires_owner_allowlist' => true,
			'write_requires_browser_approval' => true,
		) );
	}

	private static function discover_abilities( $args ) {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array( 'available' => false, 'abilities' => array(), 'total' => 0 );
		}
		$registered = wp_get_abilities();
		$read = self::abilities();
		$write = self::write_abilities();
		$rows = array();
		foreach ( $registered as $name => $ability ) {
			$meta = $ability->get_meta();
			if ( true !== ( $meta['show_in_rest'] ?? false ) || ! is_string( $name ) ) {
				continue;
			}
			$readonly = $meta['annotations']['readonly'] ?? null;
			$rows[ $name ] = array(
				'name' => $name,
				'description' => wp_check_invalid_utf8( substr( wp_strip_all_tags( $ability->get_description() ), 0, 1000 ), true ),
				'read_only' => is_bool( $readonly ) ? $readonly : null,
				'owner_allowlisted_read' => true === $readonly && in_array( $name, $read, true ),
				'owner_allowlisted_write' => false === $readonly && in_array( $name, $write, true ),
			);
		}
		ksort( $rows, SORT_STRING );
		$page = max( 1, min( 1000, (int) ( $args['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $args['limit'] ?? 20 ) ) );
		return array( 'available' => true, 'total' => count( $rows ), 'page' => $page, 'limit' => $limit, 'abilities' => array_values( array_slice( $rows, ( $page - 1 ) * $limit, $limit ) ), 'scope' => 'Discovery only. Native permissions and owner allowlists still apply; writes require separate approval.' );
	}

	/**
	 * List registered native route patterns and methods, never call a handler.
	 *
	 * @param array $args Optional namespace and pagination.
	 * @return array Bounded route inventory.
	 */
	private static function discover_rest_routes( $args ) {
		$namespace = $args['namespace'] ?? '';
		if ( ! is_string( $namespace ) || strlen( $namespace ) > 100 || ( '' !== $namespace && ! preg_match( '~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D', $namespace ) ) ) {
			throw new Exception( 'Invalid REST namespace.' );
		}
		$server = rest_get_server();
		$namespaces = $server->get_namespaces();
		sort( $namespaces, SORT_STRING );
		$routes = $server->get_routes( $namespace );
		$reads = self::routes();
		$writes = self::write_routes();
		$rows = array();
		foreach ( $routes as $pattern => $handlers ) {
			if ( ! is_string( $pattern ) || strlen( $pattern ) > 500 || 0 === stripos( $pattern, '/wp-mcp/' ) ) {
				continue;
			}
			$methods = array();
			$reviewed = array();
			foreach ( $handlers as $handler ) {
				if ( ! is_array( $handler ) || ! is_callable( $handler['permission_callback'] ?? null ) ) {
					continue;
				}
				foreach ( array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ) as $method ) {
					if ( empty( $handler['methods'][ $method ] ) ) {
						continue;
					}
					$methods[ $method ] = true;
					if ( ( 'GET' === $method && in_array( $pattern, $reads, true ) ) || ( 'GET' !== $method && in_array( $method . ' ' . $pattern, $writes, true ) ) ) {
						$reviewed[ $method ] = true;
					}
				}
			}
			if ( $methods ) {
				$rows[ $pattern ] = array( 'route_pattern' => $pattern, 'methods' => array_keys( $methods ), 'exact_allowlisted_methods' => array_keys( $reviewed ) );
			}
		}
		ksort( $rows, SORT_STRING );
		$page = max( 1, min( 1000, (int) ( $args['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $args['limit'] ?? 20 ) ) );
		return array(
			'namespace' => $namespace,
			'namespaces' => array_slice( $namespaces, 0, 100 ),
			'namespaces_total' => count( $namespaces ),
			'total' => count( $rows ),
			'page' => $page,
			'limit' => $limit,
			'routes' => array_values( array_slice( $rows, ( $page - 1 ) * $limit, $limit ) ),
			'scope' => 'Registration metadata only; patterns are not executable URLs. Native permission checks and exact owner allowlists remain mandatory.',
		);
	}

	/**
	 * Discover native content types without invoking provider handlers.
	 *
	 * @return array
	 */
	private static function native_content_types() {
		$types = get_post_types( array( 'show_ui' => true ), 'objects' );
		ksort( $types, SORT_STRING );
		$rows = array();
		foreach ( array_slice( $types, 0, 100, true ) as $type => $object ) {
			$taxonomies = array();
			foreach ( get_object_taxonomies( $type, 'objects' ) as $taxonomy ) {
				if ( ! $taxonomy->show_ui ) {
					continue;
				}
				$taxonomies[] = array( 'name' => $taxonomy->name, 'label' => sanitize_text_field( $taxonomy->label ), 'hierarchical' => (bool) $taxonomy->hierarchical, 'can_assign' => current_user_can( $taxonomy->cap->assign_terms ) );
				if ( count( $taxonomies ) >= 50 ) {
					break;
				}
			}
			$rows[] = array( 'type' => $type, 'label' => sanitize_text_field( $object->label ), 'builtin' => (bool) $object->_builtin, 'public' => (bool) $object->public, 'rest_visible' => (bool) $object->show_in_rest, 'supports' => array_slice( array_keys( get_all_post_type_supports( $type ) ), 0, 50 ), 'can_edit' => current_user_can( $object->cap->edit_posts ), 'can_publish' => current_user_can( $object->cap->publish_posts ), 'taxonomies' => $taxonomies, 'custom_read_allowlisted' => self::custom_type_allowed( $type ) );
		}
		return array( 'types' => $rows, 'truncated' => count( $types ) > 100, 'scope' => 'Native UI-visible registered types; discovery never grants access.' );
	}

	/** Explicit opt-in; exclude WordPress core and commerce internal records. */
	private static function custom_type_allowed( $type ) {
		$allowed = defined( 'WP_MCP_ALLOWED_CONTENT_TYPES' ) ? WP_MCP_ALLOWED_CONTENT_TYPES : array();
		$object = is_string( $type ) ? get_post_type_object( $type ) : null;
		return is_array( $allowed ) && count( $allowed ) <= 50 && in_array( $type, $allowed, true ) && $object && ! $object->_builtin && $object->show_ui && ! in_array( $type, array( 'product', 'product_variation', 'shop_order', 'shop_order_refund', 'shop_subscription', 'shop_coupon' ), true );
	}

	/** Read scoped native custom content metadata; never run shortcodes. */
	private static function list_custom_content( $a ) {
		$type = $a['type'] ?? null;
		if ( ! self::custom_type_allowed( $type ) ) {
			throw new Exception( 'Custom content type not allowlisted.' );
		}
		$object = get_post_type_object( $type );
		if ( ! current_user_can( $object->cap->edit_posts ) ) {
			throw new Exception( 'Permission denied.' );
		}
		$page = max( 1, min( 1000, (int) ( $a['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) );
		$query = new WP_Query( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ), 'posts_per_page' => $limit + 1, 'offset' => ( $page - 1 ) * $limit, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true, 'ignore_sticky_posts' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false ) );
		$rows = array();
		foreach ( array_slice( $query->posts, 0, $limit ) as $post ) {
			if ( ! $post instanceof WP_Post || $type !== $post->post_type || ! WordPress_MCP_Bridge::can_read_content( $post ) ) {
				continue;
			}
			$rows[] = array( 'id' => (int) $post->ID, 'type' => $type, 'title' => sanitize_text_field( $post->post_title ), 'status' => $post->post_status, 'modified_utc' => $post->post_modified_gmt, 'can_edit' => current_user_can( 'edit_post', $post->ID ) );
		}
		return array( 'type' => $type, 'items' => $rows, 'page' => $page, 'limit' => $limit, 'has_more' => count( $query->posts ) > $limit, 'scope' => 'Authorized metadata only; no protected meta or raw content.' );
	}

	/** Read one allowlisted record without evaluating its content. */
	private static function custom_post( $id, $edit = false ) {
		$p = get_post( $id );
		if ( ! $p instanceof WP_Post || ! self::custom_type_allowed( $p->post_type ) || ! WordPress_MCP_Bridge::can_read_content( $p ) || '' !== $p->post_password || ! in_array( $p->post_status, array( 'draft', 'pending', 'publish', 'private', 'future', 'trash' ), true ) || ( $edit && ! current_user_can( 'edit_post', $p->ID ) ) ) {
			throw new Exception( 'Custom content unavailable.' );
		}
		return $p;
	}

	/** Hash all exposed editable fields and identity without returning private metadata. */
	private static function custom_record( $p ) {
		$fields = array( 'id' => (int) $p->ID, 'type' => $p->post_type, 'status' => $p->post_status, 'title' => $p->post_title, 'content' => $p->post_content, 'excerpt' => $p->post_excerpt, 'modified_utc' => $p->post_modified_gmt );
		$encoded = wp_json_encode( $fields );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 1048576 ) {
			throw new Exception( 'Custom content exceeds read limit.' );
		}
		$fields['sha256'] = hash( 'sha256', $encoded );
		$fields['can_edit'] = current_user_can( 'edit_post', $p->ID );
		return $fields;
	}

	/** Restrict generic writes to explicitly enabled, ordinary text content types. */
	private static function custom_write_allowed( $type ) {
		$allowed = defined( 'WP_MCP_WRITABLE_CONTENT_TYPES' ) ? WP_MCP_WRITABLE_CONTENT_TYPES : array();
		return self::custom_type_allowed( $type ) && is_array( $allowed ) && count( $allowed ) <= 50 && in_array( $type, $allowed, true ) && post_type_supports( $type, 'title' );
	}

	/** Sanitize supported fields; reject active markup, blocks and shortcodes. */
	private static function custom_fields( $type, $a ) {
		$fields = array();
		foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt' ) as $key => $field ) {
			if ( ! array_key_exists( $key, $a ) ) {
				continue;
			}
			$support = 'content' === $key ? 'editor' : $key;
			$value = $a[ $key ];
			$max = 'content' === $key ? 50000 : ( 'title' === $key ? 500 : 2000 );
			if ( ! post_type_supports( $type, $support ) || ! is_string( $value ) || strlen( $value ) > $max || preg_match( '/[<>\[\]]/', $value ) ) {
				throw new Exception( 'Unsupported custom content field or markup.' );
			}
			$fields[ $field ] = 'title' === $key ? sanitize_text_field( $value ) : sanitize_textarea_field( $value );
			if ( 'title' === $key && '' === $fields[ $field ] ) {
				throw new Exception( 'Custom content title required.' );
			}
		}
		if ( ! $fields ) {
			throw new Exception( 'No custom content fields supplied.' );
		}
		return $fields;
	}

	/** Create native drafts only, with capability and stored-state checks. */
	private static function create_custom( $a ) {
		$type = $a['type'] ?? null;
		if ( ! self::custom_write_allowed( $type ) ) {
			throw new Exception( 'Custom content type not writable.' );
		}
		$object = get_post_type_object( $type );
		if ( ! current_user_can( $object->cap->create_posts ) || ! current_user_can( $object->cap->edit_posts ) ) {
			throw new Exception( 'Permission denied.' );
		}
		$fields = self::custom_fields( $type, $a );
		$id = wp_insert_post( wp_slash( $fields + array( 'post_type' => $type, 'post_status' => 'draft', 'post_author' => get_current_user_id() ) ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			throw new Exception( 'Native custom content creation failed; inspect before retrying.' );
		}
		$p = self::custom_post( $id, true );
		$verified = 'draft' === $p->post_status && $type === $p->post_type;
		foreach ( $fields as $key => $value ) {
			$verified = $verified && $p->$key === $value;
		}
		return array( 'record' => self::custom_record( $p ), 'verified' => $verified, 'needs_review' => ! $verified );
	}

	/** Update only ordinary draft fields with a native revision and stale-state protection. */
	private static function update_custom( $a ) {
		$id = $a['id'];
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Content edit busy.' );
		}
		try {
			clean_post_cache( $id );
			$p = self::custom_post( $id, true );
			$old = self::custom_record( $p );
			if ( ! self::custom_write_allowed( $p->post_type ) || 'draft' !== $p->post_status || ! hash_equals( $old['sha256'], $a['expected_sha256'] ) || ! wp_revisions_enabled( $p ) || preg_match( '/[<>\[\]]/', $p->post_content ) || get_post_meta( $id, '_elementor_data', true ) || get_post_meta( $id, '_bricks_page_content_2', true ) || 'on' === get_post_meta( $id, '_et_pb_use_builder', true ) ) {
				throw new Exception( 'Custom content changed or requires native editor and recovery.' );
			}
			$fields = self::custom_fields( $p->post_type, $a );
			$revision = wp_save_post_revision( $id );
			if ( ! $revision || is_wp_error( $revision ) ) {
				// Core may skip a duplicate revision. Reuse an existing exact
				// pre-edit snapshot only when all native revision fields match.
				$revision = 0;
				foreach ( wp_get_post_revisions( $id, array( 'numberposts' => 5 ) ) as $candidate ) {
					if ( ! wp_is_post_autosave( $candidate ) && (int) $candidate->post_parent === $id && $candidate->post_title === $p->post_title && $candidate->post_content === $p->post_content && $candidate->post_excerpt === $p->post_excerpt ) {
						$revision = (int) $candidate->ID;
						break;
					}
				}
				if ( ! $revision ) {
					throw new Exception( 'Native revision unavailable; update not started.' );
				}
			}
			clean_post_cache( $id );
			if ( ! hash_equals( $old['sha256'], self::custom_record( self::custom_post( $id, true ) )['sha256'] ) ) {
				throw new Exception( 'Custom content changed; read again.' );
			}
			$result = wp_update_post( wp_slash( $fields + array( 'ID' => $id ) ), true );
			if ( is_wp_error( $result ) || ! $result ) {
				throw new Exception( 'Native custom content update failed; inspect before retrying.' );
			}
			clean_post_cache( $id );
			$after = self::custom_post( $id, true );
			$verified = $old['type'] === $after->post_type && 'draft' === $after->post_status;
			foreach ( $fields as $key => $value ) {
				$verified = $verified && $after->$key === $value;
			}
			return array( 'record' => self::custom_record( $after ), 'revision_id' => (int) $revision, 'verified' => $verified, 'needs_review' => ! $verified );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	/** Reviewed lifecycle operations; never permanently delete custom records. */
	public static function review_custom_status( $a, $write ) {
		self::cap();
		$id = $a['id'] ?? null;
		$action = $a['action'] ?? null;
		$expected = $a['expected_sha256'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! in_array( $action, array( 'publish', 'trash', 'restore' ), true ) || ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) {
			throw new Exception( 'Invalid custom content lifecycle request.' );
		}
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Content edit busy.' );
		}
		try {
			clean_post_cache( $id );
			$p = self::custom_post( $id, true );
			$before = self::custom_record( $p );
			if ( ! self::custom_write_allowed( $p->post_type ) || ! hash_equals( $before['sha256'], $expected ) ) {
				throw new Exception( 'Custom content changed or is not writable.' );
			}
			$object = get_post_type_object( $p->post_type );
			if ( ! $object ) {
				throw new Exception( 'Custom content type unavailable.' );
			}
			if ( 'publish' === $action ) {
				if ( ! in_array( $p->post_status, array( 'draft', 'pending' ), true ) || ! current_user_can( $object->cap->publish_posts ) || ! is_post_type_viewable( $object ) || '' === trim( $p->post_title ) ) {
					throw new Exception( 'Custom content publication unavailable.' );
				}
				$target = 'publish';
			} elseif ( 'trash' === $action ) {
				if ( 'trash' === $p->post_status || ! current_user_can( 'delete_post', $id ) || ! defined( 'EMPTY_TRASH_DAYS' ) || EMPTY_TRASH_DAYS < 1 ) {
					throw new Exception( 'Recoverable trash operation unavailable.' );
				}
				$target = 'trash';
			} else {
				if ( 'trash' !== $p->post_status || ! current_user_can( 'delete_post', $id ) ) {
					throw new Exception( 'Custom content restore unavailable.' );
				}
				$target = 'draft';
			}
			if ( ! $write ) {
				return null;
			}
			if ( 'publish' === $action ) {
				$result = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
			} elseif ( 'trash' === $action ) {
				$result = wp_trash_post( $id );
			} else {
				// Explicitly restore as draft even if a provider normally restores
				// the previous public status. Remove our scoped filter afterwards.
				$force_draft = static function ( $status, $post_id ) use ( $id ) {
					return (int) $post_id === $id ? 'draft' : $status;
				};
				add_filter( 'wp_untrash_post_status', $force_draft, PHP_INT_MAX, 2 );
				try {
					$result = wp_untrash_post( $id );
				} finally {
					remove_filter( 'wp_untrash_post_status', $force_draft, PHP_INT_MAX );
				}
			}
			if ( is_wp_error( $result ) || ! $result ) {
				throw new Exception( 'Native lifecycle operation failed; inspect before retrying.' );
			}
			clean_post_cache( $id );
			$after = self::custom_post( $id, true );
			if ( $target !== $after->post_status || $before['type'] !== $after->post_type || $before['title'] !== $after->post_title || $before['content'] !== $after->post_content || $before['excerpt'] !== $after->post_excerpt ) {
				throw new Exception( 'Custom content lifecycle readback differed; inspect before retrying.' );
			}
			return array( 'id' => $id, 'previous_status' => $before['status'], 'record' => self::custom_record( $after ), 'verified' => true, 'permanent_deletion' => false );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	/** Allowlist taxonomies explicitly, keeping WooCommerce in its native adapter. */
	private static function native_taxonomy( $name, $write = false ) {
		$allowed = defined( 'WP_MCP_ALLOWED_TAXONOMIES' ) ? WP_MCP_ALLOWED_TAXONOMIES : array();
		$writable = defined( 'WP_MCP_WRITABLE_TAXONOMIES' ) ? WP_MCP_WRITABLE_TAXONOMIES : array();
		$t = is_string( $name ) ? get_taxonomy( $name ) : false;
		if ( ! $t || ! $t->show_ui || ! is_array( $allowed ) || count( $allowed ) > 50 || ! in_array( $name, $allowed, true ) || preg_match( '/^(?:pa_|product_|shop_|wc_)/', $name ) || ( $write && ( ! is_array( $writable ) || count( $writable ) > 50 || ! in_array( $name, $writable, true ) ) ) ) {
			throw new Exception( 'Taxonomy is not explicitly enabled.' );
		}
		foreach ( $t->object_type as $type ) {
			if ( ! in_array( $type, array( 'post', 'page' ), true ) && ! ( $write ? self::custom_write_allowed( $type ) : self::custom_type_allowed( $type ) ) ) {
				throw new Exception( 'Taxonomy is shared with an unsupported content type.' );
			}
		}
		return $t;
	}

	private static function native_term_record( $term ) {
		$row = array( 'id' => (int) $term->term_id, 'taxonomy' => $term->taxonomy, 'name' => $term->name, 'slug' => $term->slug, 'description' => $term->description, 'parent' => (int) $term->parent );
		$row['sha256'] = hash( 'sha256', (string) wp_json_encode( $row ) );
		$row['count'] = (int) $term->count;
		return $row;
	}

	private static function native_term( $id, $tax ) {
		if ( ! is_int( $id ) || $id < 1 ) {
			throw new Exception( 'Invalid term ID.' );
		}
		$term = get_term( $id, $tax );
		if ( ! $term instanceof WP_Term || $term->taxonomy !== $tax ) {
			throw new Exception( 'Term unavailable.' );
		}
		return $term;
	}

	private static function native_term_ids( $id, $tax ) {
		$ids = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $ids ) || ! is_array( $ids ) || count( $ids ) > 100 ) {
			throw new Exception( 'Term assignment read unavailable or exceeds limit.' );
		}
		$ids = array_map( 'intval', $ids );
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}

	private static function native_taxonomy_dispatch( $n, $a, $taxonomy_locked = false ) {
		$write = in_array( $n, array( 'wp_create_native_term', 'wp_update_native_term', 'wp_set_native_term_assignments' ), true );
		$t = self::native_taxonomy( $a['taxonomy'] ?? null, $write );
		$tax = $t->name;
		if ( 'wp_get_native_term_assignments' === $n || 'wp_set_native_term_assignments' === $n ) {
			$id = $a['post_id'];
			$p = get_post( $id );
			if ( ! $p instanceof WP_Post || ! is_object_in_taxonomy( $p->post_type, $tax ) || ! WordPress_MCP_Bridge::can_read_content( $p ) || ! current_user_can( $t->cap->assign_terms ) || ( $write && ! current_user_can( 'edit_post', $id ) ) ) {
				throw new Exception( 'Content or assignment permission unavailable.' );
			}
			if ( ! $write ) {
				return array( 'post_id' => $id, 'taxonomy' => $tax, 'term_ids' => self::native_term_ids( $id, $tax ) );
			}
			$tax_lock = 'wp_mcp_taxonomy_' . $tax;
			if ( ! $taxonomy_locked && ! WP_MCP_Lock::acquire( $tax_lock ) ) {
				throw new Exception( 'Taxonomy edit busy.' );
			}
			$lock = 'wp_mcp_builder_lock_' . $id;
			if ( ! WP_MCP_Lock::acquire( $lock ) ) {
				if ( ! $taxonomy_locked ) {
					WP_MCP_Lock::release( $tax_lock );
				}
				throw new Exception( 'Content edit busy.' );
			}
			try {
				clean_post_cache( $id );
				$p = get_post( $id );
				if ( ! $p instanceof WP_Post || ! is_object_in_taxonomy( $p->post_type, $tax ) || ! current_user_can( 'edit_post', $id ) || ! in_array( $p->post_status, array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ) {
					throw new Exception( 'Content changed.' );
				}
				$expected = $a['expected_term_ids'];
				$target = $a['term_ids'];
				foreach ( array( $expected, $target ) as $ids ) {
					if ( ! is_array( $ids ) || count( $ids ) > 100 || count( array_unique( $ids ) ) !== count( $ids ) ) {
						throw new Exception( 'Invalid term selection.' );
					}
					foreach ( $ids as $term_id ) {
						self::native_term( $term_id, $tax );
					}
				}
				sort( $expected, SORT_NUMERIC );
				sort( $target, SORT_NUMERIC );
				$before = self::native_term_ids( $id, $tax );
				if ( $expected !== $before || ( 'category' === $tax && 'post' === $p->post_type && ! $target ) ) {
					throw new Exception( 'Assignments changed or default category would be removed.' );
				}
				$result = wp_set_object_terms( $id, $target, $tax, false );
				if ( is_wp_error( $result ) ) {
					throw new Exception( 'Assignment failed; inspect before retrying.' );
				}
				$after = self::native_term_ids( $id, $tax );
				return array( 'post_id' => $id, 'taxonomy' => $tax, 'previous_term_ids' => $before, 'term_ids' => $after, 'verified' => $target === $after, 'needs_review' => $target !== $after );
			} finally {
				WP_MCP_Lock::release( $lock );
				if ( ! $taxonomy_locked ) {
					WP_MCP_Lock::release( $tax_lock );
				}
			}
		}
		if ( ! current_user_can( $write ? $t->cap->edit_terms : $t->cap->manage_terms ) ) {
			throw new Exception( 'Taxonomy permission denied.' );
		}
		if ( 'wp_list_native_terms' === $n ) {
			$page = max( 1, min( 1000, (int) ( $a['page'] ?? 1 ) ) );
			$limit = max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) );
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'number' => $limit + 1, 'offset' => ( $page - 1 ) * $limit, 'orderby' => 'term_id', 'order' => 'ASC' ) );
			if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
				throw new Exception( 'Term inventory unavailable.' );
			}
			return array( 'taxonomy' => $tax, 'items' => array_map( array( __CLASS__, 'native_term_record' ), array_slice( $terms, 0, $limit ) ), 'page' => $page, 'has_more' => count( $terms ) > $limit );
		}
		if ( 'wp_get_native_term' === $n ) {
			return self::native_term_record( self::native_term( $a['id'], $tax ) );
		}
		$lock = 'wp_mcp_taxonomy_' . $tax;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Taxonomy edit busy.' );
		}
		try {
			$fields = array();
			foreach ( array( 'name', 'description' ) as $key ) {
				if ( isset( $a[ $key ] ) ) {
					$max = 'name' === $key ? 200 : 5000;
					if ( ! is_string( $a[ $key ] ) || strlen( $a[ $key ] ) > $max ) {
						throw new Exception( 'Invalid term field.' );
					}
					$fields[ $key ] = 'name' === $key ? sanitize_text_field( $a[ $key ] ) : sanitize_textarea_field( $a[ $key ] );
				}
			}
			if ( isset( $fields['name'] ) && '' === $fields['name'] ) {
				throw new Exception( 'Term name required.' );
			}
			if ( 'wp_create_native_term' === $n ) {
				if ( ! isset( $fields['name'] ) || ! current_user_can( $t->cap->manage_terms ) ) {
					throw new Exception( 'Term creation denied.' );
				}
				if ( isset( $a['parent'] ) ) {
					if ( ! is_int( $a['parent'] ) || $a['parent'] < 0 || ( $a['parent'] && ! $t->hierarchical ) ) {
						throw new Exception( 'Invalid parent term.' );
					}
					if ( $a['parent'] ) {
						self::native_term( $a['parent'], $tax );
					}
					$fields['parent'] = $a['parent'];
				}
				if ( isset( $a['slug'] ) ) {
					$fields['slug'] = sanitize_title( $a['slug'] );
					if ( '' === $fields['slug'] || strlen( $fields['slug'] ) > 200 ) {
						throw new Exception( 'Invalid term slug.' );
					}
				}
				$r = wp_insert_term( $fields['name'], $tax, wp_slash( $fields ) );
			} elseif ( 'wp_update_native_term' === $n ) {
				$before = self::native_term_record( self::native_term( $a['id'], $tax ) );
				if ( ! $fields || ! is_string( $a['expected_sha256'] ?? null ) || ! hash_equals( $before['sha256'], $a['expected_sha256'] ) || ! current_user_can( 'edit_term', $a['id'] ) ) {
					throw new Exception( 'Term changed or update denied.' );
				}
				$r = wp_update_term( $a['id'], $tax, wp_slash( $fields ) );
			} else {
				throw new Exception( 'Unknown taxonomy operation.' );
			}
			if ( is_wp_error( $r ) || ! is_array( $r ) || empty( $r['term_id'] ) ) {
				throw new Exception( 'Native term write failed; inspect before retrying.' );
			}
			$after = self::native_term_record( self::native_term( (int) $r['term_id'], $tax ) );
			$verified = true;
			foreach ( $fields as $key => $value ) {
				$verified = $verified && $after[ $key ] === $value;
			}
			if ( isset( $before ) ) {
				$verified = $verified && $before['slug'] === $after['slug'] && $before['parent'] === $after['parent'];
			}
			return array( 'term' => $after, 'verified' => $verified, 'needs_review' => ! $verified );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	/** Validate a proposed structural edit again at approval time. */
	public static function review_native_term_structure( $a, $write ) {
		self::cap();
		$t = self::native_taxonomy( $a['taxonomy'] ?? null, true );
		$tax = $t->name;
		$id = $a['id'] ?? null;
		$action = $a['action'] ?? null;
		$expected = $a['expected_sha256'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) || ! in_array( $action, array( 'move', 'rename_slug', 'delete_empty' ), true ) || ! current_user_can( $t->cap->manage_terms ) ) {
			throw new Exception( 'Invalid structural term request.' );
		}
		$lock = 'wp_mcp_taxonomy_' . $tax;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Taxonomy edit busy.' );
		}
		try {
			clean_term_cache( $id, $tax );
			$term = self::native_term( $id, $tax );
			$before = self::native_term_record( $term );
			if ( ! hash_equals( $before['sha256'], $expected ) || ! current_user_can( 'edit_term', $id ) ) {
				throw new Exception( 'Term changed or permission denied.' );
			}
			$fields = array();
			if ( 'move' === $action ) {
				$parent = $a['parent'] ?? null;
				if ( ! $t->hierarchical || ! is_int( $parent ) || $parent < 0 || isset( $a['slug'] ) || $parent === $id ) {
					throw new Exception( 'Invalid term parent.' );
				}
				// Walk the proposed ancestor chain, rejecting existing cycles too.
				$seen = array( $id => true );
				$cursor = $parent;
				while ( $cursor ) {
					if ( isset( $seen[ $cursor ] ) || count( $seen ) >= 100 ) {
						throw new Exception( 'Circular or excessively deep taxonomy hierarchy.' );
					}
					$seen[ $cursor ] = true;
					clean_term_cache( $cursor, $tax );
					$cursor = (int) self::native_term( $cursor, $tax )->parent;
				}
				$fields['parent'] = $parent;
			} elseif ( 'rename_slug' === $action ) {
				$slug = $a['slug'] ?? null;
				if ( ! is_string( $slug ) || strlen( $slug ) > 200 || '' === $slug || sanitize_title( $slug ) !== $slug || isset( $a['parent'] ) ) {
					throw new Exception( 'Provide a canonical term slug.' );
				}
				$existing = get_term_by( 'slug', $slug, $tax );
				if ( $existing && (int) $existing->term_id !== $id ) {
					throw new Exception( 'Term slug already exists.' );
				}
				$fields['slug'] = $slug;
			} else {
				// Native writers do not participate in the MCP mutex. Deletion is
				// permitted only on an explicitly quiesced host after backup.
				if ( ! defined( 'WP_MCP_ALLOW_EMPTY_TERM_DELETE' ) || true !== WP_MCP_ALLOW_EMPTY_TERM_DELETE || ! current_user_can( 'delete_term', $id ) || isset( $a['slug'] ) || isset( $a['parent'] ) || ( 'category' === $tax && (int) get_option( 'default_category' ) === $id ) || (int) get_option( 'default_term_' . $tax ) === $id ) {
					throw new Exception( 'Empty term deletion requires owner maintenance opt-in and permission.' );
				}
				global $wpdb;
				$related = $wpdb->get_var( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id=%d LIMIT 1", $term->term_taxonomy_id ) );
				if ( '' !== $wpdb->last_error || null !== $related ) {
					throw new Exception( 'Term has relationships or inventory is unavailable.' );
				}
				$child = $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy=%s AND parent=%d LIMIT 1", $tax, $id ) );
				if ( '' !== $wpdb->last_error || null !== $child ) {
					throw new Exception( 'Term has children or inventory is unavailable.' );
				}
				$meta = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->termmeta} WHERE term_id=%d LIMIT 1", $id ) );
				if ( '' !== $wpdb->last_error || null !== $meta ) {
					throw new Exception( 'Term has metadata or inventory is unavailable.' );
				}
			}
			if ( ! $write ) {
				return null;
			}
			$old_url = get_term_link( $term );
			if ( 'delete_empty' === $action ) {
				$result = wp_delete_term( $id, $tax );
				clean_term_cache( $id, $tax );
				if ( true !== $result || get_term( $id, $tax ) instanceof WP_Term ) {
					throw new Exception( 'Term deletion not verified; inspect before retrying.' );
				}
				return array( 'deleted_id' => $id, 'verified' => true, 'previous_term' => $before, 'old_url' => is_wp_error( $old_url ) ? null : $old_url, 'redirect_created' => false, 'restore_requires_backup' => true );
			}
			$result = wp_update_term( $id, $tax, $fields );
			if ( is_wp_error( $result ) || ! is_array( $result ) || (int) ( $result['term_id'] ?? 0 ) !== $id ) {
				throw new Exception( 'Native structural edit failed; inspect before retrying.' );
			}
			clean_term_cache( $id, $tax );
			$after_term = self::native_term( $id, $tax );
			$after = self::native_term_record( $after_term );
			foreach ( $fields as $key => $value ) {
				if ( $after[ $key ] !== $value ) {
					throw new Exception( 'Structural edit readback differed; inspect before retrying.' );
				}
			}
			$new_url = get_term_link( $after_term );
			return array( 'previous_term' => $before, 'term' => $after, 'verified' => true, 'old_url' => is_wp_error( $old_url ) ? null : $old_url, 'new_url' => is_wp_error( $new_url ) ? null : $new_url, 'redirect_created' => false, 'descendant_urls_may_change' => $t->hierarchical );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	/** Preflight one explicit assignment, without changing WordPress. */
	private static function term_batch_item( $t, $item ) {
		$id = $item['post_id'] ?? null;
		$p = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		if ( ! $p instanceof WP_Post || ! is_object_in_taxonomy( $p->post_type, $t->name ) || ! WordPress_MCP_Bridge::can_read_content( $p ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( $t->cap->assign_terms ) || ! in_array( $p->post_status, array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ) {
			throw new Exception( 'Content assignment unavailable.' );
		}
		foreach ( array( 'expected_term_ids', 'term_ids' ) as $key ) {
			$ids = $item[ $key ] ?? null;
			if ( ! is_array( $ids ) || count( $ids ) > 100 ) {
				throw new Exception( 'Invalid term IDs.' );
			}
			foreach ( $ids as $term_id ) {
				self::native_term( $term_id, $t->name );
			}
			if ( count( array_unique( $ids ) ) !== count( $ids ) ) {
				throw new Exception( 'Duplicate term IDs.' );
			}
			sort( $ids, SORT_NUMERIC );
			$item[ $key ] = $ids;
		}
		if ( self::native_term_ids( $id, $t->name ) !== $item['expected_term_ids'] || ( 'category' === $t->name && 'post' === $p->post_type && ! $item['term_ids'] ) ) {
			throw new Exception( 'Term assignments changed or required category would be removed.' );
		}
		return array( 'post_id' => $id, 'expected_term_ids' => $item['expected_term_ids'], 'term_ids' => $item['term_ids'] );
	}

	/** Authoritative bounded relationship inventory, including unpublished records. */
	private static function term_merge_plan( $t, $a ) {
		global $wpdb;
		$source = self::native_term( $a['source_id'] ?? null, $t->name );
		$target = self::native_term( $a['target_id'] ?? null, $t->name );
		$sid = (int) $source->term_id;
		$tid = (int) $target->term_id;
		if ( $sid === $tid || ! current_user_can( $t->cap->manage_terms ) || ! current_user_can( 'edit_term', $sid ) || ! current_user_can( 'edit_term', $tid ) ) {
			throw new Exception( 'Invalid merge selection or permissions.' );
		}
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id=%d ORDER BY object_id ASC LIMIT 21", $source->term_taxonomy_id ) );
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 20 ) {
			throw new Exception( 'Merge exceeds 20 relationships or inventory unavailable.' );
		}
		$items = array();
		foreach ( $rows as $object_id ) {
			$id = (int) $object_id;
			clean_post_cache( $id );
			$before = self::native_term_ids( $id, $t->name );
			if ( ! in_array( $sid, $before, true ) ) {
				throw new Exception( 'Relationship inventory changed; preview again.' );
			}
			$after = array_values( array_unique( array_merge( array_diff( $before, array( $sid ) ), array( $tid ) ) ) );
			$items[] = self::term_batch_item( $t, array( 'post_id' => $id, 'expected_term_ids' => $before, 'term_ids' => $after ) );
		}
		$plan = array( 'taxonomy' => $t->name, 'source' => self::native_term_record( $source ), 'target' => self::native_term_record( $target ), 'items' => $items, 'source_retained' => true, 'redirect_created' => false );
		$encoded = wp_json_encode( $plan );
		if ( ! is_string( $encoded ) ) {
			throw new Exception( 'Merge plan unavailable.' );
		}
		$plan['sha256'] = hash( 'sha256', $encoded );
		return $plan;
	}

	/** Preflight every item, then run independent verified writes under a taxonomy mutex. */
	public static function review_native_term_batch( $kind, $a, $write ) {
		self::cap();
		$t = self::native_taxonomy( $a['taxonomy'] ?? null, true );
		$lock = 'wp_mcp_taxonomy_' . $t->name;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Taxonomy edit busy.' );
		}
		try {
			$merge = 'native_term_merge' === $kind;
			if ( $merge ) {
				$plan = self::term_merge_plan( $t, $a );
				if ( ! is_string( $a['expected_sha256'] ?? null ) || ! hash_equals( $plan['sha256'], $a['expected_sha256'] ) ) {
					throw new Exception( 'Merge preview changed; preview again.' );
				}
				$items = $plan['items'];
			} else {
				$items = $a['items'] ?? null;
				if ( ! is_array( $items ) || ! $items || count( $items ) > 20 ) {
					throw new Exception( 'Invalid bounded assignment batch.' );
				}
			}
			$checked = array();
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					throw new Exception( 'Invalid assignment item.' );
				}
				$entry = self::term_batch_item( $t, $item );
				if ( isset( $checked[ $entry['post_id'] ] ) ) {
					throw new Exception( 'Duplicate content ID.' );
				}
				$checked[ $entry['post_id'] ] = $entry;
			}
			if ( ! $write ) {
				return null;
			}
			$results = array();
			$uncertain = false;
			foreach ( $checked as $item ) {
				try {
					if ( WP_MCP_Security_Policy::stopped() ) {
						throw new Exception( 'Emergency stop active.' );
					}
					$result = self::native_taxonomy_dispatch( 'wp_set_native_term_assignments', array( 'taxonomy' => $t->name ) + $item, true );
					$results[] = $result;
					if ( empty( $result['verified'] ) ) {
						$uncertain = true;
						break;
					}
				} catch ( Throwable $e ) {
					$results[] = array( 'post_id' => $item['post_id'], 'needs_review' => true, 'error' => 'Assignment stopped; inspect native state before retrying.' );
					$uncertain = true;
					break;
				}
			}
			$remaining = null;
			if ( $merge ) {
				global $wpdb;
				$source = self::native_term( $a['source_id'], $t->name );
				$remaining = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id=%d", $source->term_taxonomy_id ) );
				if ( '' !== $wpdb->last_error || null === $remaining || 0 !== (int) $remaining ) {
					$uncertain = true;
				}
			}
			return array( 'results' => $results, 'total' => count( $checked ), 'attempted' => count( $results ), 'needs_review' => $uncertain, 'atomic' => false, 'source_retained' => $merge ? true : null, 'remaining_source_relationships' => $merge && null !== $remaining ? (int) $remaining : null );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	/** Limit generic field editing to explicitly enabled draft content. */
	private static function field_post( $id ) {
		$p = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		if ( ! $p instanceof WP_Post || 'draft' !== $p->post_status || '' !== $p->post_password || ! current_user_can( 'edit_post', $id ) || ( ! in_array( $p->post_type, array( 'post', 'page' ), true ) && ! self::custom_write_allowed( $p->post_type ) ) ) {
			throw new Exception( 'Editable draft unavailable.' );
		}
		return $p;
	}

	/** Native metadata must be registered, single-value, public and allowlisted. */
	private static function field_native_definition( $p, $key ) {
		$allowed = self::config( 'WP_MCP_ALLOWED_POST_FIELDS', '/^[a-zA-Z][a-zA-Z0-9_-]{0,99}$/D' );
		if ( ! in_array( $key, $allowed, true ) || is_protected_meta( $key, 'post' ) || ! current_user_can( 'edit_post_meta', $p->ID, $key ) ) {
			throw new Exception( 'Field not allowed.' );
		}
		$registered = array_merge( get_registered_meta_keys( 'post' ), get_registered_meta_keys( 'post', $p->post_type ) );
		$def = $registered[ $key ] ?? null;
		if ( ! is_array( $def ) || empty( $def['single'] ) || empty( $def['show_in_rest'] ) || ! in_array( $def['type'] ?? null, array( 'string', 'integer', 'number', 'boolean' ), true ) ) {
			throw new Exception( 'Unsupported registered field.' );
		}
		// Native writes must not bypass ACF's own field storage and validation.
		if ( metadata_exists( 'post', $p->ID, '_' . $key ) ) {
			throw new Exception( 'Field has a provider reference; use its native adapter.' );
		}
		return array( 'provider' => 'native', 'field' => $key, 'storage_key' => $key, 'type' => $def['type'] );
	}

	/** Resolve only existing ACF scalar fields explicitly enabled by field key. */
	private static function field_acf_definition( $p, $key ) {
		if ( ! function_exists( 'get_field_object' ) || ! function_exists( 'get_field' ) || ! function_exists( 'update_field' ) || ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			throw new Exception( 'ACF unavailable.' );
		}
		$allowed = self::config( 'WP_MCP_ALLOWED_ACF_FIELDS', '/^field_[a-zA-Z0-9_]{1,90}$/D' );
		if ( ! in_array( $key, $allowed, true ) ) {
			throw new Exception( 'ACF field not allowed.' );
		}
		// Resolve a top-level field from groups that ACF identifies for this post.
		$groups = acf_get_field_groups( array( 'post_id' => $p->ID ) );
		if ( ! is_array( $groups ) || count( $groups ) > 100 ) {
			throw new Exception( 'ACF group inventory unavailable.' );
		}
		$matches = array();
		foreach ( $groups as $group ) {
			$fields = acf_get_fields( $group );
			if ( ! is_array( $fields ) || count( $fields ) > 200 ) {
				continue;
			}
			foreach ( $fields as $field ) {
				if ( is_array( $field ) && $key === ( $field['key'] ?? null ) ) {
					$matches[] = $field;
				}
			}
		}
		if ( 1 !== count( $matches ) ) {
			throw new Exception( 'ACF field not uniquely applicable.' );
		}
		$field = $matches[0];
		$name = $field['name'] ?? '';
		if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,99}$/D', $name ) || ! current_user_can( 'edit_post_meta', $p->ID, $name ) || ! empty( $field['conditional_logic'] ) || ! empty( $field['readonly'] ) || ! empty( $field['disabled'] ) || ! in_array( $field['type'] ?? null, array( 'text', 'textarea', 'number', 'true_false' ), true ) ) {
			throw new Exception( 'Unsupported or conditional ACF field.' );
		}
		if ( metadata_exists( 'post', $p->ID, '_' . $name ) && get_post_meta( $p->ID, '_' . $name, true ) !== $key ) {
			throw new Exception( 'Conflicting ACF reference.' );
		}
		return array( 'provider' => 'acf', 'field' => $key, 'storage_key' => $name, 'type' => $field['type'], 'rules' => array_intersect_key( $field, array_flip( array( 'required', 'maxlength', 'min', 'max', 'step' ) ) ) );
	}

	private static function field_definition( $p, $provider, $key ) {
		if ( 'native' === $provider ) {
			return self::field_native_definition( $p, $key );
		}
		if ( 'acf' === $provider ) {
			return self::field_acf_definition( $p, $key );
		}
		throw new Exception( 'Unknown field provider.' );
	}

	private static function field_snapshot( $p, $def ) {
		$key = $def['storage_key'];
		$rows = get_post_meta( $p->ID, $key, false );
		if ( ! is_array( $rows ) || count( $rows ) > 1 || ( $rows && ! is_scalar( $rows[0] ) ) ) {
			throw new Exception( 'Unsupported stored metadata.' );
		}
		$value = $rows ? $rows[0] : null;
		if ( is_string( $value ) && strlen( $value ) > 10000 ) {
			throw new Exception( 'Field exceeds read limit.' );
		}
		$record = array( 'id' => (int) $p->ID, 'provider' => $def['provider'], 'field' => $def['field'], 'type' => $def['type'], 'exists' => (bool) $rows, 'raw_value' => $value );
		$record['sha256'] = hash( 'sha256', (string) wp_json_encode( array( $record, $def ) ) );
		return $record;
	}

	private static function field_value( $def, $json ) {
		if ( ! is_string( $json ) || strlen( $json ) > 10000 ) {
			throw new Exception( 'Invalid field value.' );
		}
		$value = json_decode( $json, true );
		$type = $def['type'];
		$rules = $def['rules'] ?? array();
		if ( JSON_ERROR_NONE !== json_last_error() || null === $value ) {
			throw new Exception( 'Invalid scalar JSON value.' );
		}
		if ( in_array( $type, array( 'string', 'text', 'textarea' ), true ) ) {
			if ( ! is_string( $value ) || strlen( $value ) > 5000 || ( ! empty( $rules['required'] ) && '' === trim( $value ) ) || ( ! empty( $rules['maxlength'] ) && ( function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value ) ) > (int) $rules['maxlength'] ) ) {
				throw new Exception( 'Invalid text field value.' );
			}
			return 'textarea' === $type ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		}
		if ( in_array( $type, array( 'boolean', 'true_false' ), true ) ) {
			if ( ! is_bool( $value ) ) {
				throw new Exception( 'Boolean value required.' );
			}
			return $value;
		}
		if ( ( 'integer' === $type && ! is_int( $value ) ) || ( ! is_int( $value ) && ! is_float( $value ) ) || ! is_finite( (float) $value ) || abs( (float) $value ) > 1000000000 ) {
			throw new Exception( 'Invalid numeric field value.' );
		}
		if ( ( isset( $rules['min'] ) && is_numeric( $rules['min'] ) && $value < (float) $rules['min'] ) || ( isset( $rules['max'] ) && is_numeric( $rules['max'] ) && $value > (float) $rules['max'] ) ) {
			throw new Exception( 'Numeric field outside permitted range.' );
		}
		if ( ! empty( $rules['step'] ) && is_numeric( $rules['step'] ) && (float) $rules['step'] > 0 ) {
			$base = isset( $rules['min'] ) && is_numeric( $rules['min'] ) ? (float) $rules['min'] : 0.0;
			$units = ( $value - $base ) / (float) $rules['step'];
			if ( abs( $units - round( $units ) ) > 0.000001 ) {
				throw new Exception( 'Numeric field step mismatch.' );
			}
		}
		return $value;
	}

	private static function editable_fields( $n, $a ) {
		$p = self::field_post( $a['id'] );
		if ( 'wp_list_editable_custom_fields' === $n ) {
			$out = array();
			foreach ( array( 'native' => 'WP_MCP_ALLOWED_POST_FIELDS', 'acf' => 'WP_MCP_ALLOWED_ACF_FIELDS' ) as $provider => $constant ) {
				foreach ( self::config( $constant, '/^[a-zA-Z][a-zA-Z0-9_-]{0,99}$/D' ) as $key ) {
					try {
						$def = self::field_definition( $p, $provider, $key );
						$out[] = array( 'provider' => $provider, 'field' => $key, 'type' => $def['type'] );
					} catch ( Throwable $e ) {
						continue;
					}
				}
			}
			return array( 'id' => (int) $p->ID, 'fields' => $out, 'acf_available' => function_exists( 'get_field_object' ), 'scope' => 'Allowed scalar fields only' );
		}
		$def = self::field_definition( $p, $a['provider'], $a['field'] );
		if ( 'wp_get_editable_custom_field' === $n ) {
			return self::field_snapshot( $p, $def );
		}
		$lock = 'wp_mcp_builder_lock_' . $p->ID;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Content edit busy.' );
		}
		try {
			clean_post_cache( $p->ID );
			wp_cache_delete( $p->ID, 'post_meta' );
			$p = self::field_post( $a['id'] );
			$def = self::field_definition( $p, $a['provider'], $a['field'] );
			$before = self::field_snapshot( $p, $def );
			if ( ! $before['exists'] || ! is_string( $a['expected_sha256'] ?? null ) || ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Existing field changed or is absent.' );
			}
			$value = self::field_value( $def, $a['value_json'] ?? null );
			if ( 'acf' === $def['provider'] ) {
				if ( ! function_exists( 'acf_validate_value' ) || ! function_exists( 'acf_get_field' ) || ! function_exists( 'update_field' ) ) {
					throw new Exception( 'Native ACF validation unavailable.' );
				}
				$field = acf_get_field( $def['field'] );
				if ( ! is_array( $field ) || true !== acf_validate_value( $value, $field, 'acf[' . $def['field'] . ']' ) ) {
					throw new Exception( 'ACF validation refused the value.' );
				}
				update_field( $def['field'], is_string( $value ) ? wp_slash( $value ) : $value, $p->ID );
			} else {
				update_post_meta( $p->ID, $def['storage_key'], is_string( $value ) ? wp_slash( $value ) : $value, $before['raw_value'] );
			}
			wp_cache_delete( $p->ID, 'post_meta' );
			$after = self::field_snapshot( $p, $def );
			$expected = is_bool( $value ) ? ( $value ? '1' : ( 'acf' === $def['provider'] ? '0' : '' ) ) : (string) $value;
			$verified = $after['exists'] && (string) $after['raw_value'] === $expected;
			return array( 'previous' => $before, 'field' => $after, 'verified' => $verified, 'needs_review' => ! $verified, 'native_editor_concurrency_excluded' => false );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	/** Read a bounded comment record without disclosing email or IP address. */
	private static function comment_record( $comment ) {
		if ( ! $comment instanceof WP_Comment || ! current_user_can( 'moderate_comments' ) || ! current_user_can( 'edit_comment', $comment->comment_ID ) ) {
			throw new Exception( 'Comment unavailable.' );
		}
		$p = get_post( (int) $comment->comment_post_ID );
		if ( ! $p instanceof WP_Post || ! WordPress_MCP_Bridge::can_read_content( $p ) ) {
			throw new Exception( 'Comment content unavailable.' );
		}
		$raw = (string) $comment->comment_content;
		if ( strlen( $raw ) > 50000 ) {
			throw new Exception( 'Comment exceeds read limit.' );
		}
		$record = array( 'id' => (int) $comment->comment_ID, 'post_id' => (int) $comment->comment_post_ID, 'parent_id' => (int) $comment->comment_parent, 'author_name' => sanitize_text_field( $comment->comment_author ), 'content' => wp_strip_all_tags( $raw ), 'status' => (string) $comment->comment_approved, 'type' => (string) $comment->comment_type, 'date_utc' => $comment->comment_date_gmt );
		$record['sha256'] = hash( 'sha256', (string) wp_json_encode( array( $record, $raw ) ) );
		return $record;
	}

	private static function comment_inventory( $a ) {
		if ( ! current_user_can( 'moderate_comments' ) || ! in_array( $a['status'] ?? null, array( 'approve', 'hold', 'spam', 'trash' ), true ) ) {
			throw new Exception( 'Comment moderation unavailable.' );
		}
		$page = max( 1, min( 1000, (int) ( $a['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) );
		$args = array( 'status' => $a['status'], 'number' => $limit + 1, 'offset' => ( $page - 1 ) * $limit, 'orderby' => 'comment_ID', 'order' => 'ASC', 'no_found_rows' => true, 'update_comment_meta_cache' => false );
		if ( isset( $a['post_id'] ) ) {
			$args['post_id'] = $a['post_id'];
		}
		$comments = get_comments( $args );
		$out = array();
		foreach ( array_slice( $comments, 0, $limit ) as $comment ) {
			try {
				$out[] = self::comment_record( $comment );
			} catch ( Throwable $e ) {
				continue;
			}
		}
		return array( 'items' => $out, 'page' => $page, 'has_more' => count( $comments ) > $limit, 'scope' => 'Authorized comments; contact and IP fields excluded.' );
	}

	/** Browser-reviewed moderation, with status checks before and after native effects. */
	public static function review_comment_moderation( $a, $write ) {
		self::cap();
		$id = $a['id'] ?? null;
		$action = $a['action'] ?? null;
		$hash = $a['expected_sha256'] ?? null;
		$targets = array( 'approve' => '1', 'hold' => '0', 'spam' => 'spam', 'trash' => 'trash', 'restore' => '0' );
		if ( ! is_int( $id ) || $id < 1 || ! is_string( $action ) || ! isset( $targets[ $action ] ) || ! is_string( $hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $hash ) ) {
			throw new Exception( 'Invalid moderation request.' );
		}
		$lock = 'wp_mcp_comment_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Comment edit busy.' );
		}
		try {
			clean_comment_cache( $id );
			$before = self::comment_record( get_comment( $id ) );
			if ( ! hash_equals( $before['sha256'], $hash ) || ! in_array( $before['status'], array( '0', '1', 'spam', 'trash' ), true ) ) {
				throw new Exception( 'Comment changed; read again.' );
			}
			if ( 'restore' === $action && ! in_array( $before['status'], array( 'spam', 'trash' ), true ) ) {
				throw new Exception( 'Only spam or trashed comments can be restored.' );
			}
			if ( 'trash' === $action && ( ! defined( 'EMPTY_TRASH_DAYS' ) || EMPTY_TRASH_DAYS < 1 ) ) {
				throw new Exception( 'Recoverable comment trash is unavailable.' );
			}
			if ( 'restore' !== $action && in_array( $before['status'], array( 'trash', 'spam' ), true ) && $before['status'] !== $targets[ $action ] ) {
				throw new Exception( 'Restore the comment to moderation first.' );
			}
			if ( ! $write ) {
				return null;
			}
			if ( $before['status'] !== $targets[ $action ] ) {
				// Explicit hold never republishes a previously spammed or trashed comment.
				$status = 'restore' === $action ? 'hold' : $action;
				$result = wp_set_comment_status( $id, $status, true );
				if ( is_wp_error( $result ) || ! $result ) {
					throw new Exception( 'Native moderation failed; inspect before retrying.' );
				}
			}
			clean_comment_cache( $id );
			$after = self::comment_record( get_comment( $id ) );
			if ( $after['status'] !== $targets[ $action ] || $after['post_id'] !== $before['post_id'] || $after['content'] !== $before['content'] ) {
				throw new Exception( 'Comment moderation readback differed; inspect before retrying.' );
			}
			return array( 'id' => $id, 'previous_status' => $before['status'], 'comment' => $after, 'verified' => true, 'permanent_deletion' => false );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	/** Read a bounded user summary without contact details or credentials. */
	private static function native_user_record( $id ) {
		if ( ! is_int( $id ) || $id < 1 || ! current_user_can( 'list_users' ) ) {
			throw new Exception( 'User unavailable.' );
		}
		$user = get_userdata( $id );
		if ( ! $user instanceof WP_User || ! is_user_member_of_blog( $id ) ) {
			throw new Exception( 'User unavailable.' );
		}
		$roles = array_values( $user->roles );
		sort( $roles, SORT_STRING );
		$caps = $user->caps;
		ksort( $caps, SORT_STRING );
		$allcaps = $user->allcaps;
		ksort( $allcaps, SORT_STRING );
		$record = array( 'id' => $id, 'name' => $user->display_name, 'roles' => $roles, 'registered_utc' => $user->user_registered, 'can_edit' => current_user_can( 'edit_user', $id ) );
		$record['sha256'] = hash( 'sha256', (string) wp_json_encode( array( $record, $caps, $allcaps ) ) );
		return $record;
	}

	/** Roles with only standard bounded capabilities; modified roles fail closed. */
	private static function safe_native_role( $role ) {
		if ( ! in_array( $role, array( 'subscriber', 'contributor', 'author', 'customer' ), true ) || ! in_array( $role, self::config( 'WP_MCP_ASSIGNABLE_ROLES', '/^[a-z_]{1,40}$/D' ), true ) ) {
			return false;
		}
		$object = get_role( $role );
		if ( ! $object ) {
			return false;
		}
		$allowed = array( 'read', 'level_0' );
		if ( in_array( $role, array( 'contributor', 'author' ), true ) ) {
			$allowed = array_merge( $allowed, array( 'edit_posts', 'delete_posts', 'level_1' ) );
		}
		if ( 'author' === $role ) {
			$allowed = array_merge( $allowed, array( 'upload_files', 'publish_posts', 'edit_published_posts', 'delete_published_posts', 'level_2' ) );
		}
		foreach ( $object->capabilities as $cap => $enabled ) {
			if ( $enabled && ! in_array( $cap, $allowed, true ) ) {
				return false;
			}
		}
		return true;
	}

	/** Reviewed, explicitly allowlisted, non-administrator role changes. */
	public static function review_native_user_role( $a, $write ) {
		self::cap();
		$id = $a['id'] ?? null;
		$role = $a['role'] ?? null;
		$expected = $a['expected_sha256'] ?? null;
		if ( is_multisite() || ! is_int( $id ) || $id < 1 || $id === get_current_user_id() || ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) || ! is_string( $role ) || ! self::safe_native_role( $role ) || ! current_user_can( 'promote_users' ) || ! current_user_can( 'promote_user', $id ) || ! current_user_can( 'edit_user', $id ) ) {
			throw new Exception( 'User role change unavailable.' );
		}
		$lock = 'wp_mcp_user_role_' . $id;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'User role edit busy.' );
		}
		try {
			clean_user_cache( $id );
			$before = self::native_user_record( $id );
			$user = get_userdata( $id );
			if ( ! $user instanceof WP_User || ! hash_equals( $before['sha256'], $expected ) || 1 !== count( $before['roles'] ) || ! self::safe_native_role( $before['roles'][0] ) || array( $before['roles'][0] => true ) !== $user->caps ) {
				throw new Exception( 'User changed, has custom capabilities or is not eligible.' );
			}
			if ( ! $write ) {
				return null;
			}
			$user->set_role( $role );
			clean_user_cache( $id );
			$after = self::native_user_record( $id );
			$updated = get_userdata( $id );
			if ( ! $updated instanceof WP_User || array( $role ) !== $after['roles'] || array( $role => true ) !== $updated->caps || ! self::safe_native_role( $role ) ) {
				throw new Exception( 'Role change readback differed; inspect before retrying.' );
			}
			return array( 'user' => $after, 'previous_roles' => $before['roles'], 'verified' => true );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	public static function dispatch( $n, $a ) {
		self::cap();
		if ( 'wp_get_native_user' === $n ) {
			return self::native_user_record( $a['id'] );
		}
		if ( 'wp_list_native_roles' === $n ) {
			if ( ! current_user_can( 'list_users' ) ) {
				throw new Exception( 'User inventory unavailable.' );
			}
			$items = array();
			foreach ( array_slice( wp_roles()->get_names(), 0, 100, true ) as $role => $label ) {
				$items[] = array( 'role' => $role, 'label' => sanitize_text_field( translate_user_role( $label ) ), 'assignable' => ! is_multisite() && self::safe_native_role( $role ) );
			}
			return array( 'roles' => $items, 'scope' => 'Single-site role inventory; no privilege escalation.' );
		}
		if ( 'wp_request_user_role_change' === $n ) {
			return WP_MCP_Operation_Review::stage( 'native_user_role', $a );
		}
		if ( 'wp_list_native_comments' === $n ) {
			return self::comment_inventory( $a );
		}
		if ( 'wp_get_native_comment' === $n ) {
			return self::comment_record( get_comment( $a['id'] ) );
		}
		if ( 'wp_request_comment_moderation' === $n ) {
			return WP_MCP_Operation_Review::stage( 'comment_moderation', $a );
		}
		if ( in_array( $n, array( 'wp_list_editable_custom_fields', 'wp_get_editable_custom_field', 'wp_update_editable_custom_field' ), true ) ) {
			return self::editable_fields( $n, $a );
		}
		if ( 'wp_preview_native_term_merge' === $n ) {
			$t = self::native_taxonomy( $a['taxonomy'] ?? null, true );
			return self::term_merge_plan( $t, $a );
		}
		if ( 'wp_request_native_term_merge' === $n || 'wp_request_native_term_batch' === $n ) {
			return WP_MCP_Operation_Review::stage( 'wp_request_native_term_merge' === $n ? 'native_term_merge' : 'native_term_batch', $a );
		}
		if ( 'wp_request_native_term_structure' === $n ) {
			return WP_MCP_Operation_Review::stage( 'native_term_structure', $a );
		}
		if ( in_array( $n, array( 'wp_list_native_terms', 'wp_get_native_term', 'wp_create_native_term', 'wp_update_native_term', 'wp_get_native_term_assignments', 'wp_set_native_term_assignments' ), true ) ) {
			return self::native_taxonomy_dispatch( $n, $a );
		}
		if ( 'wp_request_custom_content_status' === $n ) {
			return WP_MCP_Operation_Review::stage( 'custom_content_status', $a );
		}
		if ( 'wp_get_custom_content' === $n ) {
			return self::custom_record( self::custom_post( $a['id'] ) );
		}
		if ( 'wp_create_custom_content' === $n ) {
			return self::create_custom( $a );
		}
		if ( 'wp_update_custom_content' === $n ) {
			return self::update_custom( $a );
		}
		if ( 'wp_list_native_content_types' === $n ) {
			return self::native_content_types();
		}
		if ( 'wp_list_custom_content' === $n ) {
			return self::list_custom_content( $a );
		}
		if ( 'wp_request_mcp_connection_revocation' === $n ) {
			return WP_MCP_Operation_Review::stage( 'oauth_connection_revoke', $a );
		}
		if ( 'wp_get_mcp_client_activity' === $n ) {
			$report = WP_MCP_Audit_Log::client_activity( $a['client_id'], $a['before'] ?? 0, $a['limit'] ?? 20 );
			if ( empty( $a['before'] ) ) {
				$report['latest_recorded_activity_utc'] = $report['events'][0]['time_utc'] ?? null;
			}
			return $report;
		}
		if ( 'wp_list_mcp_connections' === $n ) {
			return WP_MCP_OAuth::connection_inventory( $a['page'] ?? 1, $a['limit'] ?? 20 );
		}
		if ( 'wp_discover_rest_routes' === $n ) {
			return self::discover_rest_routes( $a );
		}
		if ( 'wp_request_elementor_mcp_activation' === $n ) {
			return WP_MCP_Operation_Review::stage( 'elementor_mcp_activation', $a );
		}
		if ( 'wp_elementor_registered_widgets' === $n ) {
			return self::registered_widgets_inventory( $a );
		}
		if ( 'wp_elementor_registered_widget_controls' === $n ) {
			return self::registered_widget_controls( $a );
		}
		if ( 'wp_elementor_mcp_status' === $n ) {
			return self::elementor_mcp_status( $a );
		}
		if ( 'wp_elementor_mcp_components' === $n ) {
			return self::elementor_components( $a );
		}
		if ( 'wp_request_elementor_component_draft' === $n ) {
			return WP_MCP_Operation_Review::stage( 'elementor_component_draft', $a );
		}
		if ( 'wp_elementor_mcp_interactions_schema' === $n ) {
			return self::elementor_resource_dispatch( 'wp_elementor_mcp_read_resource', array( 'uri' => 'elementor://interactions/schema' ) );
		}
		if ( 'wp_elementor_registered_dynamic_tags' === $n ) {
			return self::elementor_dynamic_tag_inventory( $a );
		}
		if ( 'wp_elementor_dynamic_bindings' === $n ) {
			return self::elementor_dynamic_bindings( $a );
		}
		if ( 'wp_elementor_preview_dynamic_binding' === $n ) {
			return self::elementor_preview_dynamic_binding( $a );
		}
		if ( 'wp_elementor_mcp_dynamic_tags' === $n ) {
			return self::elementor_resource_dispatch( 'wp_elementor_mcp_read_resource', array( 'uri' => 'elementor://dynamic-tags' ) );
		}
		if ( 'wp_elementor_mcp_default_styles' === $n ) {
			return self::elementor_default_styles( $a );
		}
		if ( 'wp_elementor_mcp_breakpoints' === $n ) {
			return self::elementor_breakpoints();
		}
		if ( 'wp_elementor_preview_design_restore' === $n ) {
			return self::elementor_preview_design_restore( $a );
		}
		if ( 'wp_elementor_mcp_design_tokens' === $n ) {
			return self::elementor_token_state( $a['kind'] );
		}
		if ( 'wp_request_elementor_design_token' === $n ) {
			return WP_MCP_Operation_Review::stage( 'elementor_design_token', $a );
		}
		if ( 'wp_elementor_pro_templates' === $n ) {
			return self::elementor_pro_templates( $a );
		}
		if ( 'wp_elementor_pro_display_rules' === $n ) {
			return self::elementor_pro_display_rules( $a['id'] );
		}
		if ( 'wp_elementor_pro_native_capabilities' === $n ) {
			return self::elementor_pro_native_capabilities( $a );
		}
		if ( 'wp_elementor_pro_preview_popup_rules' === $n ) {
			return self::elementor_pro_preview_popup_rules( $a );
		}
		if ( 'wp_elementor_pro_preview_display_rules' === $n ) {
			return self::elementor_pro_preview_display_rules( $a );
		}
		if ( 'wp_elementor_pro_template_state' === $n ) {
			return self::elementor_pro_template_state( $a['id'] );
		}
		if ( 'wp_elementor_mcp_document_state' === $n ) {
			return self::elementor_document_state( $a['id'] );
		}
		if ( 'wp_request_elementor_native_publish' === $n ) {
			return WP_MCP_Operation_Review::stage( 'elementor_native_publish', $a );
		}
		if ( 'wp_request_elementor_native_undo' === $n ) {
			return WP_MCP_Operation_Review::stage( 'elementor_native_undo', $a );
		}
		if ( 'wp_request_elementor_native_edit' === $n ) {
			return WP_MCP_Operation_Review::stage( 'elementor_native_edit', $a );
		}
		if ( 'wp_elementor_mcp_get_structure' === $n ) {
			return self::elementor_native_structure( $a );
		}
		if ( in_array( $n, array( 'wp_elementor_mcp_list_resources', 'wp_elementor_mcp_read_resource' ), true ) ) {
			return self::elementor_resource_dispatch( $n, $a );
		}
		if ( 'wp_elementor_mcp_ability_info' === $n ) {
			return self::elementor_mcp_ability_info( $a );
		}
		if ( 'wp_woodmart_library_read' === $n ) {
			return self::woodmart_library_read( $a );
		}
		if ( 'wp_woodmart_html_blocks' === $n ) {
			return self::woodmart_html_blocks( $a );
		}
		if ( 'wp_request_woodmart_html_block_draft' === $n ) {
			return WP_MCP_Operation_Review::stage( 'woodmart_html_block_draft', $a );
		}
		if ( 'wp_woodmart_queue_status' === $n ) {
			return self::woodmart_queue_status( $a );
		}
		if ( 'wp_request_woodmart_layout_draft' === $n ) {
			return WP_MCP_Operation_Review::stage( 'woodmart_layout_draft', $a );
		}
		if ( 'wp_woodmart_layout_state' === $n ) {
			return self::woodmart_layout_state( $a );
		}
		if ( 'wp_request_woodmart_layout_conditions' === $n ) {
			return WP_MCP_Operation_Review::stage( 'woodmart_layout_conditions', $a );
		}
		if ( 'wp_woodmart_layout_inventory' === $n ) {
			return self::woodmart_layout_inventory( $a );
		}
		if ( 'wp_woodmart_header_logo_info' === $n ) {
			return self::woodmart_header_logo_info( $a );
		}
		if ( 'wp_woodmart_theme_setting_state' === $n ) {
			return self::woodmart_setting_state( $a['key'] );
		}
		if ( 'wp_request_woodmart_theme_setting' === $n ) {
			return WP_MCP_Operation_Review::stage( 'woodmart_theme_setting', $a );
		}
		if ( 'wp_request_woodmart_mcp_activation' === $n ) {
			return self::request_woodmart_activation( $a );
		}
		if ( 'wp_woodmart_mcp_status' === $n ) {
			return self::woodmart_status( $a );
		}
		if ( 'wp_woodmart_mcp_ability_info' === $n ) {
			return self::woodmart_ability_info( $a );
		}
		if ( 'wp_discover_native_abilities' === $n ) {
			return self::discover_abilities( $a );
		}
		if ( $n === 'wp_request_rest_write' ) {
			return WP_MCP_Operation_Review::stage( 'rest_write', $a );
		}
		if ( $n === 'wp_request_ability_write' ) {
			return WP_MCP_Operation_Review::stage( 'ability_write', $a );
		}
		if ( $n === 'wp_list_allowed_integrations' ) {
			return array(
				'rest_write_routes'   => self::write_routes(),
				'write_abilities'     => self::write_abilities(),
				'rest_get_routes'     => self::routes(),
				'read_abilities'      => self::abilities(),
				'abilities_available' => function_exists( 'wp_get_ability' ),
				'policy'              => 'Owner-reviewed exact allowlists; writes require separate browser approval.',
			);
		}
		if ( $n === 'wp_integration_rest_read' ) {
			$route = $a['route'];
			if ( ! in_array( $route, self::routes(), true ) ) {
				throw new Exception( 'REST route not allowlisted.' );
			}
			$q = self::decode( $a['query_json'] ?? '{}', true );
			// Block transport/control parameters which can change routing or
			// impersonate another request. Limit pagination and response scope.
			foreach ( $q as $k => $v ) {
				if ( ! is_string( $k ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $k ) || in_array( strtolower( $k ), array( 'rest_route', 'context', '_method', '_wpnonce', '_jsonp', 'password', 'token', 'authorization' ), true ) || ( ! is_scalar( $v ) && $v !== null ) ) {
					throw new Exception( 'Unsupported query parameter.' );
				}
			}
			if ( isset( $q['per_page'] ) && ( ! is_numeric( $q['per_page'] ) || (int) $q['per_page'] < 1 || (int) $q['per_page'] > 50 ) ) {
				throw new Exception( 'per_page must be 1..50.' );
			}
			$q['context'] = 'view';
			$req          = new WP_REST_Request( 'GET', $route );
			$req->set_query_params( $q );
			$res = rest_do_request( $req );
			if ( $res->is_error() ) {
				throw new Exception( 'Native REST operation rejected: ' . $res->get_status() );
			}
			return self::bounded( $res->get_data() );
		}
		$ab = self::ability( $a['name'] );
		if ( $n === 'wp_integration_ability_info' ) {
			return self::bounded(
				array(
					'name'          => $a['name'],
					'description'   => $ab->get_description(),
					'input_schema'  => $ab->get_input_schema(),
					'output_schema' => $ab->get_output_schema(),
					'read_only'     => true,
				)
			);
		}
		if ( $n === 'wp_integration_run_read_ability' ) {
			// execute() checks native permissions, input and output schemas.
			$input = isset( $a['input_json'] ) ? self::decode( $a['input_json'] ) : null;
			return self::bounded( $ab->execute( $input ) );
		}
		throw new Exception( 'Unknown integration operation.' );
	}
}
