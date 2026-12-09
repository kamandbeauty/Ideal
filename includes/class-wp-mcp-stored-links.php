<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Linking rules: Mohsen Tavoosi, https://mohsentavoosi.com/en/p-en/automate-internal-links-en/ */
final class WP_MCP_Stored_Links {
	public static function definitions() {
		$hash = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		$id   = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		return array(
			array(
				'wp_preview_stored_internal_links',
				'Preview insertion-only persistent links for a classic HTML post/page; never changes content.',
				array(
					'type'                 => 'object',
					'properties'           => array( 'id' => $id ),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				true,
			),
			array(
				'wp_request_store_internal_links',
				'Request persistent insertion-only links for a classic HTML post/page. Requires exact preview hashes, recent verified full backup, host opt-in and browser approval.',
				array(
					'type'                 => 'object',
					'properties'           => array(
						'id'              => $id,
						'expected_sha256' => $hash,
						'config_sha256'   => $hash,
						'preview_sha256'  => $hash,
						'backup_sha256'   => $hash,
					),
					'required'             => array( 'id', 'expected_sha256', 'config_sha256', 'preview_sha256', 'backup_sha256' ),
					'additionalProperties' => false,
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
			throw new WP_MCP_Public_Error( 'Administrator permission required.' );
		}}
	private static function preview( $id ) {
		self::cap();
		$p = get_post( $id );
		if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) || ! in_array( $p->post_status, array( 'draft', 'publish', 'private', 'pending' ), true ) || ! current_user_can( 'edit_post', $id ) || $p->post_password !== '' ) {
			throw new WP_MCP_Public_Error( 'Editable classic content required.' );
		}
		// Refuse builder data, serialized Gutenberg blocks, shortcodes and
		// dynamic markup; never flatten a provider document into HTML.
		$html = $p->post_content;
		if ( strlen( $html ) > 200000 || has_blocks( $html ) || preg_match( '/\[[A-Za-z_][^\]]*\]/', $html ) || strpos( $html, '<!--' ) !== false || preg_match( '~<(?:script|style|iframe|form|object|embed|svg|math|template)\b~i', $html ) || get_post_meta( $id, '_elementor_data', true ) || get_post_meta( $id, '_elementor_edit_mode', true ) || get_post_meta( $id, '_bricks_page_content_2', true ) || get_post_meta( $id, '_et_pb_use_builder', true ) === 'on' ) {
			throw new WP_MCP_Public_Error( 'Stored links require plain classic HTML; use render-only for builders.' );
		}
		$state = WP_MCP_Content_Recovery::dispatch( 'wp_get_content_checkpoint_state', array( 'id' => $id ) );
		if ( $state['builder'] !== 'native' ) {
			throw new WP_MCP_Public_Error( 'Stored links require plain classic HTML; use render-only for builders.' );
		}
		$config = WP_MCP_Internal_Linking::config();
		if ( ! $config['enabled'] || ! in_array( $p->post_type, $config['post_types'], true ) || ! in_array( 'editor', $config['content_areas'], true ) ) {
			throw new WP_MCP_Public_Error( 'Linking rules do not cover this content.' );
		}
		$r = WP_MCP_Internal_Link_Engine::render( array( $html ), $config, get_permalink( $p ), $id, (int) get_option( 'page_on_front' ) === $id );
		// Existing manual links must never be rewritten in stored mode.
		if ( $r['status'] !== 'ok' || $r['rewritten'] !== 0 || $r['inserted'] < 1 ) {
			throw new WP_MCP_Public_Error( 'No eligible insertion-only linking preview.' );
		}
		$after = $r['areas'][0];
		// No sanitizer-induced loss of existing markup is accepted.
		if ( wp_kses_post( $html ) !== $html || wp_kses_post( $after ) !== $after ) {
			throw new WP_MCP_Public_Error( 'Stored linking requires safely serializable HTML.' );
		}
		return array(
			'id'              => $id,
			'expected_sha256' => $state['sha256'],
			'config_sha256'   => WP_MCP_Internal_Linking::stamp( $config ),
			'preview_sha256'  => hash( 'sha256', $after ),
			'inserted'        => $r['inserted'],
			'before_sha256'   => hash( 'sha256', $html ),
			'preview_html'    => $after,
		);
	}
	public static function dispatch( $n, $a ) {
		self::cap();
		if ( $n === 'wp_preview_stored_internal_links' ) {
			return self::preview( $a['id'] );
		}
		return WP_MCP_Operation_Review::stage( 'internal_linking_store', $a );
	}
	private static function check( $a ) {
		if ( ! defined( 'WP_MCP_ALLOW_STORED_LINKS' ) || WP_MCP_ALLOW_STORED_LINKS !== true ) {
			throw new WP_MCP_Public_Error( 'Persistent linking requires host opt-in.' );
		}
		WP_MCP_Backup_Dashboard::require_verified_backup( $a['backup_sha256'] ?? null );
		$p = self::preview( $a['id'] );
		foreach ( array( 'expected_sha256', 'config_sha256', 'preview_sha256' ) as $k ) {
			if ( ! is_string( $a[ $k ] ?? null ) || ! hash_equals( $p[ $k ], $a[ $k ] ) ) {
				throw new WP_MCP_Public_Error( 'Linking preview changed; preview again.' );
			}
		}
		return $p;
	}
	public static function journal( $id ) {
		self::cap();
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			return null;
		}
		$r = WP_MCP_Lock::fresh_option( 'wp_mcp_stored_links_' . $id, null );
		return is_array( $r ) && ( $r['uid'] ?? null ) === get_current_user_id() ? $r : null;
	}
	public static function review( $a, $write, $proposal = null ) {
		self::cap();
		if ( ! $write ) {
			self::check( $a );
			return;}
		if ( ! is_string( $proposal ) || ! preg_match( '/^[a-f0-9]{32}$/D', $proposal ) ) {
			throw new Exception( 'Invalid proposal.' );
		}
		WP_MCP_Storage::check_journal_capacity( 'stored_links' );
		$id          = $a['id'];
		$config_lock = 'wp_mcp_internal_linking_lock';
		$post_lock   = 'wp_mcp_builder_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $config_lock ) ) {
			throw new Exception( 'Linking settings busy.' );
		}
		try {
			if ( ! WP_MCP_Lock::acquire( $post_lock ) ) {
				throw new Exception( 'Content edit busy.' );
			}
			try {
				require_once ABSPATH . 'wp-admin/includes/post.php';
				if ( wp_check_post_lock( $id ) || WP_MCP_Security_Policy::stopped() ) {
					throw new Exception( 'Content edit busy or stopped.' );
				}
				clean_post_cache( $id );
				$p    = self::check( $a );
				$undo = WP_MCP_Content_Recovery::capture( $id, 'before_stored_links', null, true );
				if ( ! hash_equals( $undo['sha256'], $p['expected_sha256'] ) ) {
					throw new Exception( 'Content changed before checkpoint.' );
				}
				$key = 'wp_mcp_stored_links_' . $proposal;
				$j   = array(
					'uid'             => get_current_user_id(),
					'id'              => $id,
					'state'           => 'executing',
					'undo_checkpoint' => $undo['checkpoint_id'],
					'before_sha256'   => $p['before_sha256'],
					'after_sha256'    => $p['preview_sha256'],
					'backup_sha256'   => $a['backup_sha256'],
					'created'         => time(),
				);
				if ( ! add_option( $key, $j, '', false ) || WP_MCP_Lock::fresh_option( $key ) !== $j ) {
					throw new Exception( 'Stored links journal unavailable.' );
				}
				$result = wp_update_post(
					wp_slash(
						array(
							'ID'           => $id,
							'post_content' => $p['preview_html'],
							'edit_date'    => true,
						)
					),
					true
				);
				clean_post_cache( $id );
				$after = get_post( $id );
				if ( is_wp_error( $result ) || ! $result || ! $after || ! hash_equals( $p['preview_sha256'], hash( 'sha256', $after->post_content ) ) ) {
					throw new Exception( 'Stored links readback differs; inspect checkpoint.' );
				}
				$next             = $j;
				$next['state']    = 'applied';
				$next['finished'] = time();
				WP_MCP_Lock::transition( $key, $j, $next );
				return array(
					'id'                     => $id,
					'inserted'               => $p['inserted'],
					'undo_checkpoint'        => $undo['checkpoint_id'],
					'cache_adapters'         => WP_MCP_Internal_Linking::purge_known_caches(),
					'stored_content_changed' => true,
				);
			} finally {
				WP_MCP_Lock::release( $post_lock );}
		} finally {
			WP_MCP_Lock::release( $config_lock );}
	}
}
