<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded, exact-record checkpoints independent of WordPress revision settings. */
final class WP_MCP_Content_Recovery {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$id     = array(
			'type'    => 'integer',
			'minimum' => 1,
		);$key  = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{32}$',
		);$hash = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		$item   = self::schema(
			array(
				'id'              => $id,
				'checkpoint_id'   => $key,
				'expected_sha256' => $hash,
			),
			array( 'id', 'checkpoint_id', 'expected_sha256' )
		);
		return array(
			array(
				'wp_request_group_content_restore',
				'Stage restoration of up to five original post/page checkpoints; all preflight checks and undo checkpoints precede writes, with per-item durable outcome journal and browser approval.',
				self::schema(
					array(
						'items' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 5,
							'items'    => $item,
						),
					),
					array( 'items' )
				),
				false,
			),
			array( 'wp_get_content_checkpoint_state', 'Read a post/page fingerprint and checkpoint support, including trash.', self::schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array( 'wp_create_content_checkpoint', 'Save an independent checkpoint of a supported post/page and its selected metadata.', self::schema( array( 'id' => $id ), array( 'id' ) ), false ),
			array( 'wp_preview_content_checkpoint_restore', 'Validate one indexed checkpoint and current-state fingerprint and preview restoration without modifying content. Does not create an approval or restore data.', $item, true ),
			array( 'wp_list_content_checkpoints', 'List available checkpoints for a specific post/page without exposing stored raw content.', self::schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array(
				'wp_request_content_checkpoint_restore',
				'Stage restoration of a checkpoint to the same original post/page with current-state hash and browser approval.',
				self::schema(
					array(
						'id'              => $id,
						'checkpoint_id'   => $key,
						'expected_sha256' => $hash,
					),
					array( 'id', 'checkpoint_id', 'expected_sha256' )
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
	private static function post( $id ) {
		$p = get_post( $id );
		$is_pro_draft = $p && 'elementor_library' === $p->post_type && class_exists( 'WP_MCP_Elementor_Editor' ) && WP_MCP_Elementor_Editor::is_editable_pro_draft( $p );
		if ( ! $p || ( ! in_array( $p->post_type, array( 'post', 'page' ), true ) && ! $is_pro_draft ) || ! current_user_can( 'edit_post', $id ) || $p->post_password !== '' || ! in_array( $p->post_status, array( 'draft', 'pending', 'private', 'publish', 'future', 'trash' ), true ) ) {
			throw new Exception( 'Editable supported post/page required; password-protected content is excluded.' );
		}
		return $p;
	}
	private static function state( $id ) {
		$p      = self::post( $id );
		$fields = array();
		foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'post_date', 'post_date_gmt', 'menu_order', 'comment_status', 'ping_status' ) as $k ) {
			$fields[ $k ] = $p->$k;
		}
		$meta = array();
		foreach ( array( '_thumbnail_id', '_wp_page_template', '_elementor_data', '_elementor_page_settings', '_elementor_edit_mode', '_elementor_template_type' ) as $key ) {
			if ( metadata_exists( 'post', $id, $key ) ) {
				$meta[ $key ] = get_post_meta( $id, $key, true );
			}
		}
		if ( 'elementor_library' === $p->post_type ) {
			// Snapshot native activation metadata for comparison only, not for writing.
			foreach ( array( '_elementor_conditions', '_elementor_popup_display_settings', '_elementor_popup_settings' ) as $key ) {
				$meta[ $key ] = get_post_meta( $id, $key, false );
			}
			if ( empty( $meta['_elementor_data'] ) ) {
				throw new Exception( 'Native Pro template layout required.' );
			}
		}
		$unsupported = get_post_meta( $id, '_bricks_page_content_2', true ) || get_post_meta( $id, '_et_pb_use_builder', true ) === 'on' || has_shortcode( $p->post_content, 'vc_row' ) || has_shortcode( $p->post_content, 'et_pb_section' ) || strpos( $p->post_content, '<!-- wp:divi/' ) !== false;
		$terms       = array();foreach ( array( 'category', 'post_tag' ) as $tax ) {
			if ( is_object_in_taxonomy( $p->post_type, $tax ) ) {
				$ids = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
				if ( is_wp_error( $ids ) ) {
					throw new Exception( 'Cannot read terms.' );
				}
				$ids = array_map( 'intval', $ids );
				sort( $ids );
				$terms[ $tax ] = $ids;
			}
		}
		$r    = array(
			'id'      => (int) $id,
			'type'    => $p->post_type,
			'fields'  => $fields,
			'meta'    => $meta,
			'terms'   => $terms,
			'builder' => $unsupported ? 'unsupported' : ( isset( $meta['_elementor_data'] ) ? 'elementor' : 'native' ),
		);
		$json = wp_json_encode( $r );
		if ( ! is_string( $json ) || strlen( $json ) > 2 * 1024 * 1024 ) {
			throw new Exception( 'Checkpoint exceeds 2 MiB.' );
		}
		$r['sha256'] = hash( 'sha256', $json );
		return $r;
	}
	private static function index( $id ) {
		$v = WP_MCP_Lock::fresh_option( 'wp_mcp_checkpoint_index_' . $id, null );
		if ( $v === null ) {
			return array();
		}
		if ( ! is_array( $v ) || array_values( $v ) !== $v || count( $v ) > 10 ) {
			throw new Exception( 'Checkpoint index invalid; inspect on host.' );
		}
		$seen = array();
		foreach ( $v as $r ) {
			if ( ! is_array( $r ) || ( $r['post_id'] ?? null ) !== (int) $id || ! is_string( $r['checkpoint_id'] ?? null ) || ! preg_match( '/^[a-f0-9]{32}$/D', $r['checkpoint_id'] ) || isset( $seen[ $r['checkpoint_id'] ] ) || ! is_string( $r['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $r['sha256'] ) || ( isset( $r['protected'] ) && $r['protected'] !== true ) ) {
				throw new Exception( 'Checkpoint index invalid; inspect on host.' );
			}
			$seen[ $r['checkpoint_id'] ] = true;
		}
		return $v;
	}
	private static function save_index( $id, $before, $after ) {
		$key    = 'wp_mcp_checkpoint_index_' . $id;
		$actual = WP_MCP_Lock::fresh_option( $key, null );
		if ( $actual === null ) {
			if ( $before !== array() || ! add_option( $key, $after, '', false ) || self::index( $id ) !== $after ) {
				throw new Exception( 'Cannot verify checkpoint index.' );
			}
		} else {
			if ( $actual !== $before ) {
				throw new Exception( 'Checkpoint index changed; inspect on host.' );
			}
			WP_MCP_Lock::transition( $key, $before, $after );
		}
	}
	private static function protect_record( $r ) {
		$r['protected']    = true;
		$r['protected_at'] = $r['protected_at'] ?? time();
		return $r;
	}
	public static function capture( $id, $reason = 'manual', $preserve = null, $protect = false ) {
		$key = 'wp_mcp_checkpoint_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Checkpoint busy.' );
		}
		try {
			clean_post_cache( $id );
			$state = self::state( $id );
			if ( $state['builder'] === 'unsupported' ) {
				throw new Exception( 'Unsupported builder cannot be fully checkpointed.' );
			}
			$list   = self::index( $id );
			$before = $list;
			$first  = reset( $list );
			if ( is_array( $first ) && $first['sha256'] === $state['sha256'] ) {
				$saved = WP_MCP_Lock::fresh_option( 'wp_mcp_checkpoint_' . $first['checkpoint_id'] );
				if ( ! is_array( $saved ) || ( $saved['state'] ?? null ) !== $state ) {
					throw new Exception( 'Checkpoint data missing or invalid; inspect on host.' );
				}
				if ( $protect && empty( $first['protected'] ) ) {
					$list[0] = self::protect_record( $first );
					self::save_index( $id, $before, $list );
					return $list[0];
				}
				return $first;
			}
			$expired = array();
			// The new snapshot must fit without evicting any protected
			// recovery point or the checkpoint currently being restored.
			while ( count( $list ) >= 10 ) {
				$remove = null;
				for ( $i = count( $list ) - 1;$i >= 0;$i-- ) {
					if ( empty( $list[ $i ]['protected'] ) && $list[ $i ]['checkpoint_id'] !== $preserve ) {
						$remove = $i;
						break;}
				}
				if ( $remove === null ) {
					throw new Exception( 'Protected checkpoint capacity reached; host review required.' );
				}
				$expired[] = array_splice( $list, $remove, 1 )[0];
			}
			$cid    = bin2hex( random_bytes( 16 ) );
			$record = array(
				'checkpoint_id' => $cid,
				'post_id'       => (int) $id,
				'created'       => gmdate( 'c' ),
				'reason'        => $reason,
				'sha256'        => $state['sha256'],
				'builder'       => $state['builder'],
				'status'        => $state['fields']['post_status'],
			);
			if ( $protect ) {
				$record = self::protect_record( $record );
			}
			$option = 'wp_mcp_checkpoint_' . $cid;$payload = array(
				'record' => $record,
				'state'  => $state,
			);
			if ( ! add_option( $option, $payload, '', false ) || WP_MCP_Lock::fresh_option( $option ) !== $payload ) {
				throw new Exception( 'Cannot persist checkpoint.' );
			}
			array_unshift( $list, $record );
			// Do not delete the new payload on an uncertain index write:
			// a database failure may have happened after the commit.
			self::save_index( $id, $before, $list );
			foreach ( $expired as $r ) {
				delete_option( 'wp_mcp_checkpoint_' . $r['checkpoint_id'] );
			}
			return $record;
		} finally {
			WP_MCP_Lock::release( $key );}
	}
	public static function host_holds( $id ) {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! is_int( $id ) || $id < 1 ) {
			throw new Exception( 'Trusted host CLI required.' );
		}
		$out = array();
		foreach ( self::index( $id ) as $r ) {
			if ( ! empty( $r['protected'] ) ) {
				$out[] = array(
					'checkpoint_id' => $r['checkpoint_id'],
					'sha256'        => $r['sha256'],
					'reason'        => $r['reason'],
					'protected_at'  => $r['protected_at'] ?? null,
					'fingerprint'   => hash( 'sha256', maybe_serialize( $r ) ),
				);
			}
		}
		return $out;
	}
	public static function host_release_hold( $id, $cid, $fingerprint ) {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'WP_MCP_EMERGENCY_STOP' ) || WP_MCP_EMERGENCY_STOP !== true || ! is_int( $id ) || $id < 1 || ! is_string( $cid ) || ! preg_match( '/^[a-f0-9]{32}$/D', $cid ) || ! is_string( $fingerprint ) || ! preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ) ) {
			throw new Exception( 'Trusted stopped host and valid checkpoint required.' );
		}
		$key = 'wp_mcp_checkpoint_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Checkpoint busy.' );
		}
		try {
			$before = self::index( $id );
			$next   = $before;
			foreach ( $before as $i => $r ) {
				if ( $r['checkpoint_id'] !== $cid ) {
					continue;
				}
				if ( empty( $r['protected'] ) || ! hash_equals( hash( 'sha256', maybe_serialize( $r ) ), $fingerprint ) ) {
					throw new Exception( 'Checkpoint hold changed; inspect again.' );
				}
				unset( $next[ $i ]['protected'], $next[ $i ]['protected_at'] );
				self::save_index( $id, $before, $next );
				// Only the retention hold is released; the snapshot stays
				// intact until a normal later rotation.
				WP_MCP_Admin_Tools::log( 'host_checkpoint_hold_released', true );
				return true;
			}
			throw new Exception( 'Checkpoint hold unavailable.' );
		} finally {
			WP_MCP_Lock::release( $key );}
	}
	public static function capture_supported( $id, $reason ) {
		// Unsupported proprietary builder data must not be silently represented
		// as a complete checkpoint. Generic edits can be made only after manual backup.
		return self::capture( $id, $reason );
	}
	public static function dispatch( $n, $a ) {
		if ( $n === 'wp_request_group_content_restore' ) {
			return WP_MCP_Operation_Review::stage( 'content_group_restore', $a );
		}
		$id = $a['id'];
		self::post( $id );
		if ( 'wp_preview_content_checkpoint_restore' === $n ) {
			return self::preview_restore( $a );
		}
		if ( $n === 'wp_get_content_checkpoint_state' ) {
			$s = self::state( $id );return array(
				'id'      => $id,
				'sha256'  => $s['sha256'],
				'builder' => $s['builder'],
				'status'  => $s['fields']['post_status'],
			);}
		if ( $n === 'wp_create_content_checkpoint' ) {
			return self::capture( $id );
		}
		if ( $n === 'wp_list_content_checkpoints' ) {
			return self::index( $id );
		}
		if ( $n === 'wp_request_content_checkpoint_restore' ) {
			return WP_MCP_Operation_Review::stage( 'content_checkpoint_restore', $a );
		}
		throw new Exception( 'Unknown checkpoint operation.' );
	}
	/** Validate the index, immutable payload identity and exact content fingerprint. */
	private static function target( $a ) {
		$id = $a['id'] ?? null;
		$cid = $a['checkpoint_id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! is_string( $cid ) || ! preg_match( '/^[a-f0-9]{32}$/D', $cid ) ) {
			throw new Exception( 'Invalid checkpoint identity.' );
		}
		$matches = array_values( array_filter( self::index( $id ), function ( $row ) use ( $cid ) { return $row['checkpoint_id'] === $cid; } ) );
		$r = WP_MCP_Lock::fresh_option( 'wp_mcp_checkpoint_' . $cid, null );
		$record = is_array( $r ) ? ( $r['record'] ?? null ) : null;
		$state = is_array( $r ) ? ( $r['state'] ?? null ) : null;
		if ( count( $matches ) !== 1 || ! is_array( $record ) || ! is_array( $state ) || ( $record['post_id'] ?? null ) !== $id || ( $record['checkpoint_id'] ?? null ) !== $cid || ( $state['id'] ?? null ) !== $id || ! is_string( $state['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $state['sha256'] ) || ! hash_equals( $matches[0]['sha256'], $state['sha256'] ) || ( $record['sha256'] ?? null ) !== $state['sha256'] ) {
			throw new Exception( 'Checkpoint unavailable, unindexed or inconsistent; inspect on host.' );
		}
		$hash = $state['sha256'];
		$payload = $state;
		unset( $payload['sha256'] );
		$json = wp_json_encode( $payload );
		if ( ! is_string( $json ) || strlen( $json ) > 2 * 1024 * 1024 || ! hash_equals( $hash, hash( 'sha256', $json ) ) || ! is_array( $state['fields'] ?? null ) || ! is_array( $state['meta'] ?? null ) || ! is_array( $state['terms'] ?? null ) || ! is_string( $state['type'] ?? null ) || ! is_string( $state['builder'] ?? null ) || ( $record['builder'] ?? null ) !== $state['builder'] || ( $record['status'] ?? null ) !== ( $state['fields']['post_status'] ?? null ) ) {
			throw new Exception( 'Checkpoint content fingerprint or structure invalid.' );
		}
		return $state;
	}

	private static function preview_restore( $a ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		$id = $a['id'];
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		self::restore_one( $a, false );
		$current = self::state( $id );
		$target = self::target( $a );
		if ( ! hash_equals( $current['sha256'], $a['expected_sha256'] ) ) {
			throw new Exception( 'Content changed during restore preview.' );
		}
		$changed = array();
		foreach ( array( 'fields', 'meta', 'terms' ) as $group ) {
			$changed[ $group ] = array();
			foreach ( array_unique( array_merge( array_keys( $current[ $group ] ), array_keys( $target[ $group ] ) ) ) as $key ) {
				if ( array_key_exists( $key, $current[ $group ] ) !== array_key_exists( $key, $target[ $group ] ) || ( $current[ $group ][ $key ] ?? null ) !== ( $target[ $group ][ $key ] ?? null ) ) {
					$changed[ $group ][] = $key;
				}
			}
		}
		return array( 'id' => $id, 'checkpoint_id' => $a['checkpoint_id'], 'current_sha256' => $current['sha256'], 'target_sha256' => $target['sha256'], 'current_status' => $current['fields']['post_status'], 'target_status' => $target['fields']['post_status'], 'builder' => $current['builder'], 'changed_keys' => $changed, 'checkpoint_integrity_verified' => true, 'browser_approval_required' => true, 'automatic_rollback' => false, 'saved' => false );
	}
	public static function review_operation( $kind, $a, $write ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator approval required.' );
		}
		$id = $a['id'];
		if ( ! $write ) {
			return self::restore_one( $a, false );
		}
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Content edit busy.' );
		}
		try {
			clean_post_cache( $id );
			return self::restore_one( $a, true );} finally {
			WP_MCP_Lock::release( $lock );}
	}
	private static function restore_one( $a, $write, $prepared = null ) {
		$id = $a['id'];
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$current = self::state( $id );
		$target  = self::target( $a );
		if ( ! hash_equals( $current['sha256'], $a['expected_sha256'] ) ) {
			throw new Exception( 'Content changed; read again.' );
		}
		if ( $target['type'] !== $current['type'] || $current['builder'] !== $target['builder'] || $target['builder'] === 'unsupported' ) {
			throw new Exception( 'Builder/type migration requires manual recovery.' );
		}
			$status = $target['fields']['post_status'];
		if ( 'elementor_library' === $target['type'] ) {
			if ( 'draft' !== $status || 'elementor' !== $target['builder'] ) {
				throw new Exception( 'Only Pro draft layout checkpoints can be restored.' );
			}
			foreach ( array( '_elementor_conditions', '_elementor_popup_display_settings', '_elementor_popup_settings' ) as $key ) {
				if ( ( $target['meta'][ $key ] ?? null ) !== ( $current['meta'][ $key ] ?? null ) ) {
					throw new Exception( 'Changed activation settings require native editor review.' );
				}
			}
		}
		if ( $status === 'future' || $status === 'trash' ) {
			throw new Exception( 'Restoring future or trashed checkpoints requires native scheduling/trash review.' );
		}
		if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( $target['type'] === 'page' ? 'publish_pages' : 'publish_posts' ) ) {
			throw new Exception( 'Publishing permission required.' );
		}
			$parent = (int) $target['fields']['post_parent'];
		if ( $parent && ( ! get_post( $parent ) || wp_is_post_revision( $parent ) || ! current_user_can( 'read_post', $parent ) ) ) {
			throw new Exception( 'Original parent unavailable.' );
		}
		if ( ! empty( $target['meta']['_thumbnail_id'] ) && ( ! wp_attachment_is_image( (int) $target['meta']['_thumbnail_id'] ) || ! current_user_can( 'read_post', (int) $target['meta']['_thumbnail_id'] ) ) ) {
			throw new Exception( 'Original featured image unavailable.' );
		}
		foreach ( $target['terms'] as $tax => $ids ) {
			$obj = get_taxonomy( $tax );
			if ( ! $obj || ! current_user_can( $obj->cap->assign_terms ) ) {
				throw new Exception( 'Term assignment denied.' );
			}
			foreach ( $ids as $tid ) {
				if ( ! term_exists( $tid, $tax ) ) {
					throw new Exception( 'Original term missing.' );
				}
			}
		}
		if ( $target['builder'] === 'elementor' ) {
			if ( ! did_action( 'elementor/loaded' ) || ! class_exists( 'WP_MCP_Elementor_Editor' ) ) {
				throw new Exception( 'Elementor unavailable.' );
			}
			WP_MCP_Elementor_Editor::validate_checkpoint( $id, $target['meta']['_elementor_data'] );
			// Page settings are restored only if unchanged; native adapter
			// handles elements, not arbitrary plugin metadata migration.
			foreach ( array( '_elementor_page_settings', '_elementor_edit_mode', '_elementor_template_type' ) as $k ) {
				if ( ( $target['meta'][ $k ] ?? null ) !== ( $current['meta'][ $k ] ?? null ) ) {
					throw new Exception( 'Changed Elementor document settings require native editor review.' );
				}
			}
		}
		if ( ! $write ) {
			return;
		}
			require_once ABSPATH . 'wp-admin/includes/post.php';
		if ( wp_check_post_lock( $id ) ) {
			throw new Exception( 'Content currently open in another editor.' );
		}
		$backup = $prepared ?? self::capture( $id, 'before_restore', $a['checkpoint_id'], true );
		if ( ! is_array( $backup ) || empty( $backup['protected'] ) || ! is_string( $backup['sha256'] ?? null ) || ! hash_equals( $current['sha256'], $backup['sha256'] ) ) {
			throw new Exception( 'Protected undo checkpoint unavailable or content changed.' );
		}
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
		$undo = self::target( array( 'id' => $id, 'checkpoint_id' => $backup['checkpoint_id'] ) );
		if ( $undo !== $current || self::state( $id ) !== $current || self::target( $a ) !== $target || wp_check_post_lock( $id ) || WP_MCP_Security_Policy::stopped() ) {
			throw new Exception( 'Restore preconditions changed; no restore attempted.' );
		}
		if ( 'elementor' === $current['builder'] && wp_get_post_autosave( $id ) ) {
			throw new Exception( 'Elementor autosave exists; resolve it before restoring.' );
		}
		try {
		if ( $current['fields']['post_status'] === 'trash' ) {
			if ( ! wp_untrash_post( $id ) ) {
				throw new Exception( 'Untrash failed.' );
			}
		}
			$patch   = $target['fields'];
		$patch['ID'] = $id;
			// Drafts with zero GMT date otherwise get today's local date
			// from wp_update_post(), defeating exact checkpoint readback.
			$patch['edit_date'] = true;
			$r                  = wp_update_post( wp_slash( $patch ), true );
		if ( is_wp_error( $r ) || ! $r ) {
			throw new Exception( 'Native content restore failed.' );
		}
		foreach ( array( '_thumbnail_id', '_wp_page_template' ) as $k ) {
			if ( array_key_exists( $k, $target['meta'] ) ) {
				update_post_meta( $id, $k, wp_slash( $target['meta'][ $k ] ) );
			} else {
				delete_post_meta( $id, $k );
			}
		}
		foreach ( $target['terms'] as $tax => $ids ) {
			$r = wp_set_object_terms( $id, $ids, $tax, false );
			if ( is_wp_error( $r ) ) {
				throw new Exception( 'Term restore failed.' );
			}
		}
		if ( $target['builder'] === 'elementor' ) {
			WP_MCP_Elementor_Editor::restore_checkpoint( $id, $target['meta']['_elementor_data'] );
		}
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
		$actual = self::state( $id );
		if ( $actual['builder'] === 'elementor' ) {
			// Elementor may regenerate the textual fallback. Verify native
			// element tree separately; all other checkpoint fields must match.
			foreach ( array( 'post_content' ) as $k ) {
				unset( $actual['fields'][ $k ], $target['fields'][ $k ] );}
			unset( $actual['meta']['_elementor_data'], $target['meta']['_elementor_data'] );
		}
		if ( $actual['fields'] !== $target['fields'] || $actual['meta'] !== $target['meta'] || $actual['terms'] !== $target['terms'] ) {
			throw new Exception( 'Restore readback differs; inspect original and recovery checkpoint.' );
		}
			return array(
				'id'                    => $id,
				'restored_checkpoint'   => $a['checkpoint_id'],
				'undo_checkpoint'       => $backup['checkpoint_id'],
				'status'                => get_post_status( $id ),
				'database_wide_restore' => false,
				'undo_checkpoint_protected' => true,
			);
		} catch ( Throwable $e ) {
			// A native write may have partially succeeded; keep the protected undo
			// point and do not overwrite possible concurrent edits automatically.
			throw new Exception( 'Restore may be partially applied; inspect protected undo checkpoint ' . $backup['checkpoint_id'] . ' before retrying.', 0, $e );
		}
	}
	private static function group_items( $a ) {
		if ( ! is_array( $a['items'] ?? null ) || count( $a['items'] ) < 1 || count( $a['items'] ) > 5 ) {
			throw new Exception( 'Group must contain one to five checkpoints.' );
		}
		$items = array();
		foreach ( $a['items'] as $item ) {
			if ( ! is_array( $item ) || ! is_int( $item['id'] ?? null ) || $item['id'] < 1 || isset( $items[ $item['id'] ] ) || ! is_string( $item['checkpoint_id'] ?? null ) || ! preg_match( '/^[a-f0-9]{32}$/D', $item['checkpoint_id'] ) || ! is_string( $item['expected_sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $item['expected_sha256'] ) ) {
				throw new Exception( 'Invalid or duplicate group item.' );
			}
			$items[ $item['id'] ] = $item;
		}
		ksort( $items, SORT_NUMERIC );
		return $items;
	}
	public static function group_journal( $proposal ) {
		if ( ! current_user_can( 'manage_options' ) || ! is_string( $proposal ) || ! preg_match( '/^[a-f0-9]{32}$/D', $proposal ) ) {
			return null;
		}
		$r = WP_MCP_Lock::fresh_option( 'wp_mcp_group_restore_' . $proposal, null );
		if ( ! is_array( $r ) || ( $r['uid'] ?? null ) !== get_current_user_id() || ( $r['proposal'] ?? null ) !== $proposal ) {
			return null;
		}
		return $r;
	}
	public static function review_group( $a, $write, $proposal = null ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator approval required.' );
		}
		$items = self::group_items( $a );
		if ( ! $write ) {
			foreach ( $items as $item ) {
				self::restore_one( $item, false );
			}
			return null;}
		if ( ! is_string( $proposal ) || ! preg_match( '/^[a-f0-9]{32}$/D', $proposal ) ) {
			throw new Exception( 'Invalid group proposal.' );
		}
		WP_MCP_Storage::check_journal_capacity( 'group_restore' );
		$locks = array();
		$key   = 'wp_mcp_group_restore_' . $proposal;
		try {
			// Global numeric order and zero-wait acquisition. No effects until
			// all locks, preflight checks and undo checkpoints are ready.
			foreach ( $items as $id => $item ) {
				$lock = 'wp_mcp_builder_lock_' . $id;
				if ( ! WP_MCP_Lock::acquire( $lock ) ) {
					throw new Exception( 'Content edit busy.' );
				}
				$locks[] = $lock;
				clean_post_cache( $id );
			}
			require_once ABSPATH . 'wp-admin/includes/post.php';
			foreach ( $items as $id => $item ) {
				self::restore_one( $item, false );
				if ( wp_check_post_lock( $id ) ) {
					throw new Exception( 'Content currently open in another editor.' );
				}
			}
			$backups = array();
			$records = array();
			foreach ( $items as $id => $item ) {
				$backups[ $id ] = self::capture( $id, 'before_group_restore', $item['checkpoint_id'], true );
				if ( ! hash_equals( $item['expected_sha256'], $backups[ $id ]['sha256'] ) ) {
					throw new Exception( 'Content changed before group undo checkpoint.' );
				}
				$records[ $id ] = array(
					'id'     => $id,
					'target' => $item['checkpoint_id'],
					'undo'   => $backups[ $id ]['checkpoint_id'],
					'state'  => 'pending',
				);
			}
			foreach ( $items as $id => $item ) {
				clean_post_cache( $id );
				self::restore_one( $item, false );}
			$journal = array(
				'proposal' => $proposal,
				'uid'      => get_current_user_id(),
				'created'  => time(),
				'state'    => 'prepared',
				'items'    => $records,
			);
			if ( ! add_option( $key, $journal, '', false ) || WP_MCP_Lock::fresh_option( $key ) !== $journal ) {
				throw new Exception( 'Cannot persist group restore journal.' );
			}
			foreach ( $items as $id => $item ) {
				$next                          = $journal;
				$next['state']                 = 'running';
				$next['items'][ $id ]['state'] = 'executing';
				WP_MCP_Lock::transition( $key, $journal, $next );
				$journal = $next;
				try {
					if ( WP_MCP_Security_Policy::stopped() ) {
						throw new Exception( 'MCP stopped.' );
					}
					clean_post_cache( $id );
					self::restore_one( $item, true, $backups[ $id ] );
					$next                          = $journal;
					$next['items'][ $id ]['state'] = 'restored';
				} catch ( Throwable $e ) {
					$next                          = $journal;
					$next['state']                 = 'needs_review';
					$next['items'][ $id ]['state'] = 'needs_review';
					WP_MCP_Lock::transition( $key, $journal, $next );
					return array(
						'needs_review'       => true,
						'items'              => array_values( $next['items'] ),
						'automatic_rollback' => false,
					);
				}
				WP_MCP_Lock::transition( $key, $journal, $next );
				$journal = $next;
			}
			$next          = $journal;
			$next['state'] = 'completed';
			WP_MCP_Lock::transition( $key, $journal, $next );
			return array(
				'needs_review'          => false,
				'items'                 => array_values( $next['items'] ),
				'database_wide_restore' => false,
			);
		} finally {
			foreach ( array_reverse( $locks ) as $lock ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}
}
