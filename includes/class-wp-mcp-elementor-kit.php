<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Narrow native active-kit editing. Site-wide mutations require browser approval. */
final class WP_MCP_Elementor_Kit {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	private static function available() {
		return WP_MCP_Elementor_Editor::available() && isset( \Elementor\Plugin::$instance->kits_manager );}
	public static function definitions() {
		if ( ! self::available() ) {
			return array();
		}
		$row = self::schema(
			array(
				'group'       => array(
					'type' => 'string',
					'enum' => array( 'system_colors', 'custom_colors', 'system_typography', 'custom_typography' ),
				),
				'row_id'      => array(
					'type'    => 'string',
					'pattern' => '^[a-zA-Z0-9_-]{1,64}$',
				),
				'color'       => array(
					'type'    => 'string',
					'pattern' => '^#[0-9a-fA-F]{6}$',
				),
				'font_family' => array(
					'type'      => 'string',
					'maxLength' => 120,
				),
				'font_weight' => array(
					'type' => 'string',
					'enum' => array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold' ),
				),
			),
			array( 'group', 'row_id' )
		);
		return array(
			array( 'wp_elementor_get_global_styles', 'Read existing active Elementor Kit palette and global typography tokens, their IDs and current hash. Does not edit the site.', self::schema( array() ), true ),
			array(
				'wp_elementor_list_registered_fonts',
				'Search installed Elementor font registry (does not download or install fonts).',
				self::schema(
					array(
						'query' => array(
							'type'      => 'string',
							'maxLength' => 80,
						),
					)
				),
				true,
			),
			array(
				'wp_elementor_request_global_styles',
				'Stage selected existing global color/font token changes for separate administrator approval. Site-wide effect; preserves unrelated kit settings and returns previous token values.',
				self::schema(
					array(
						'expected_sha256' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'changes'         => array(
							'type'     => 'array',
							'items'    => $row,
							'minItems' => 1,
							'maxItems' => 20,
						),
					),
					array( 'expected_sha256', 'changes' )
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
		if ( ! self::available() || is_multisite() || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_theme_options' ) ) {
			throw new Exception( 'Elementor site administrator required.' );
		}
	}
	private static function groups() {
		return array( 'system_colors', 'custom_colors', 'system_typography', 'custom_typography' );}
	private static function kit() {
		self::cap();
		$m  = \Elementor\Plugin::$instance->kits_manager;
		$id = (int) $m->get_active_id();
		if ( $id > 0 ) {
			clean_post_cache( $id );
		}
		$p   = get_post( $id );
		$doc = $id ? $m->get_active_kit() : null;
		if ( ! $p || $p->post_type !== 'elementor_library' || ! $doc || $doc->get_main_id() !== $id || ! current_user_can( 'edit_post', $id ) || ! $doc->is_editable_by_current_user() ) {
			throw new Exception( 'Active editable Elementor kit required.' );
		}
		return array( $id, $p, $doc );
	}
	private static function fonts() {
		return is_callable( array( '\Elementor\Fonts', 'get_fonts' ) ) ? \Elementor\Fonts::get_fonts() : array();
	}
	private static function state() {
		list($id, $post, $doc) = self::kit();
		$raw                   = get_post_meta( $id, '_elementor_page_settings', true );
		if ( $raw === '' ) {
			$raw = array();
		}
		if ( ! is_array( $raw ) || strlen( serialize( $raw ) ) > 500000 ) {
			throw new Exception( 'Unsupported kit settings size.' );
		}
		$groups = array();
		$public = array();
		foreach ( self::groups() as $group ) {
			$control = $doc->get_controls( $group );
			if ( ! is_array( $control ) || ! isset( $control['fields'] ) ) {
				throw new Exception( 'Native global style control unavailable.' );
			}
			$rows = $raw[ $group ] ?? ( $control['default'] ?? array() );
			if ( ! is_array( $rows ) || count( $rows ) > 200 ) {
				throw new Exception( 'Unsupported global token list.' );
			}
			$seen             = array();
			$groups[ $group ] = $rows;
			$public[ $group ] = array();
			foreach ( $rows as $row ) {
				$rid = $row['_id'] ?? null;
				if ( ! is_string( $rid ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $rid ) || isset( $seen[ $rid ] ) ) {
					throw new Exception( 'Invalid or duplicate global token ID.' );
				}
				$seen[ $rid ] = true;
				$p            = array(
					'row_id' => $rid,
					'title'  => sanitize_text_field( (string) ( $row['title'] ?? '' ) ),
				);
				if ( strpos( $group, 'colors' ) !== false ) {
					$p['color'] = (string) ( $row['color'] ?? '' );
				} else {
					$p['font_family'] = (string) ( $row['typography_font_family'] ?? '' );
					$p['font_weight'] = (string) ( $row['typography_font_weight'] ?? '' );}
				$public[ $group ][] = $p;
			}
		}
		$hash = hash( 'sha256', serialize( array( $id, $post->post_status, $post->post_modified_gmt, $raw, $groups ) ) );
		return array(
			'id'     => $id,
			'doc'    => $doc,
			'raw'    => $raw,
			'groups' => $groups,
			'public' => array(
				'kit_id'            => $id,
				'sha256'            => $hash,
				'groups'            => $public,
				'scope'             => 'active_kit_site_wide',
				'elementor_version' => ELEMENTOR_VERSION,
			),
		);
	}
	private static function plan( $a, $s ) {
		if ( ! hash_equals( $s['public']['sha256'], $a['expected_sha256'] ) ) {
			throw new Exception( 'Global styles changed; read again.' );
		}
		if ( empty( $a['changes'] ) || count( $a['changes'] ) > 20 ) {
			throw new Exception( 'Select one to twenty changes.' );
		}
		$seen     = array();
		$fonts    = self::fonts();
		$patch    = $s['raw'];
		$undo     = array();
		$expected = array();
		foreach ( $a['changes'] as $c ) {
			$g  = $c['group'];
			$id = $c['row_id'];
			if ( ! in_array( $g, self::groups(), true ) || isset( $seen[ $g . '/' . $id ] ) ) {
				throw new Exception( 'Duplicate or invalid token.' );
			}
			$seen[ $g . '/' . $id ] = true;
			if ( ! isset( $patch[ $g ] ) ) {
				$patch[ $g ] = $s['groups'][ $g ];
			}
			$idx = null;foreach ( $patch[ $g ] as $i => $row ) {
				if ( $row['_id'] === $id ) {
					$idx = $i;
					break;}
			}
			if ( $idx === null ) {
				throw new Exception( 'Existing token not found.' );
			}
			$row = $patch[ $g ][ $idx ];$u = array(
				'group'  => $g,
				'row_id' => $id,
			);
			if ( strpos( $g, 'colors' ) !== false ) {
				if ( ! isset( $c['color'] ) || isset( $c['font_family'] ) || isset( $c['font_weight'] ) || ! preg_match( '/^#[0-9a-fA-F]{6}$/D', $c['color'] ) || ! preg_match( '/^#[0-9a-fA-F]{6}$/D', $row['color'] ?? '' ) ) {
					throw new Exception( 'Existing opaque hex color token required.' );
				}
				$u['color']   = $row['color'];
				$row['color'] = $c['color'];
			} else {
				if ( isset( $c['color'] ) || ( ! isset( $c['font_family'] ) && ! isset( $c['font_weight'] ) ) || ( $row['typography_typography'] ?? '' ) !== 'custom' ) {
					throw new Exception( 'Existing custom typography token required.' );
				}
				if ( isset( $c['font_family'] ) ) {
					if ( ! isset( $fonts[ $c['font_family'] ] ) || ! isset( $fonts[ $row['typography_font_family'] ?? '' ] ) ) {
						throw new Exception( 'New and previous font must be in the actual Elementor registry.' );
					}
					$u['font_family']              = $row['typography_font_family'];
					$row['typography_font_family'] = $c['font_family'];
				}
				if ( isset( $c['font_weight'] ) ) {
					$weights = array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold' );
					if ( ! in_array( $c['font_weight'], $weights, true ) || ! in_array( (string) ( $row['typography_font_weight'] ?? '' ), $weights, true ) ) {
						throw new Exception( 'Unsupported font weight.' );
					}
					$u['font_weight']              = (string) $row['typography_font_weight'];
					$row['typography_font_weight'] = $c['font_weight'];
				}
			}
			$patch[ $g ][ $idx ]        = $row;
			$undo[]                     = $u;
			$expected[ $g . '/' . $id ] = $row;
		}
		return array( $patch, $undo, $expected );
	}
	public static function dispatch( $n, $a ) {
		self::cap();
		if ( $n === 'wp_elementor_get_global_styles' ) {
			return self::state()['public'];
		}
		if ( $n === 'wp_elementor_list_registered_fonts' ) {
			$rows = array();
			$q    = $a['query'] ?? '';
			foreach ( self::fonts() as $font => $type ) {
				if ( $q !== '' && stripos( $font, $q ) === false ) {
					continue;
				}$rows[] = array(
					'name'     => $font,
					'provider' => is_scalar( $type ) ? (string) $type : 'registered',
				);
				if ( count( $rows ) >= 100 ) {
					break;
				}
			}
			return array(
				'fonts' => $rows,
				'limit' => 100,
				'note'  => 'Registry entries are not proof of local font files or successful browser loading.',
			);
		}
		if ( $n === 'wp_elementor_request_global_styles' ) {
			return WP_MCP_Operation_Review::stage( 'elementor_global_styles', $a );
		}
		throw new Exception( 'Unknown global style operation.' );
	}
	public static function review_operation( $kind, $a, $write ) {
		self::cap();
		$fn = function () use ( $a, $write ) {
			$s                             = self::state();
			list($patch, $undo, $expected) = self::plan( $a, $s );
			if ( ! $write ) {
				return;
			}
			require_once ABSPATH . 'wp-admin/includes/post.php';
			if ( wp_check_post_lock( $s['id'] ) ) {
				throw new Exception( 'Kit open in another editor.' );
			}
			// Keep a bounded private copy of the exact prior settings for
			// manual recovery if a native save is interrupted.
			$backup = 'wp_mcp_kit_previous_' . $s['id'];
			$record = array(
				'created'  => gmdate( 'c' ),
				'sha256'   => $s['public']['sha256'],
				'settings' => $s['raw'],
			);
			update_option( $backup, $record, false );
			if ( WP_MCP_Lock::fresh_option( $backup ) !== $record ) {
				throw new Exception( 'Cannot persist prior kit settings.' );
			}
			if ( ! $s['doc']->save( array( 'settings' => $patch ) ) ) {
				throw new Exception( 'Elementor kit save failed.' );
			}
			$after = self::state();
			if ( $after['id'] !== $s['id'] ) {
				throw new Exception( 'Active kit changed during save.' );
			}
			foreach ( $expected as $key => $row ) {
				list($g, $id) = explode( '/', $key, 2 );
				$actual       = null;
				foreach ( $after['groups'][ $g ] as $r ) {
					if ( $r['_id'] === $id ) {
						$actual = $r;
						break;}
				}
				if ( $actual === null || $actual != $row ) {
					throw new Exception( 'Kit token readback differs.' );
				}
			}
			// Native normalization is reported rather than silently ignored.
			$other      = array_diff_key( $s['raw'], array_fill_keys( self::groups(), true ) );
			$new_other  = array_diff_key( $after['raw'], array_fill_keys( self::groups(), true ) );
			$unexpected = $other != $new_other;
			foreach ( self::groups() as $g ) {
				if ( ( $patch[ $g ] ?? $s['groups'][ $g ] ) != $after['groups'][ $g ] ) {
					$unexpected = true;
				}
			}
			return array(
				'stored'                          => $after['public'],
				'undo_changes'                    => $undo,
				'undo_expected_sha256'            => $after['public']['sha256'],
				'unexpected_native_normalization' => $unexpected,
				'prior_settings_saved'            => true,
				'browser_visual_check_required'   => true,
			);
		};
		if ( ! $write ) {
			return $fn();
		}
		$key = 'wp_mcp_elementor_kit_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Global styles operation busy.' );
		}
		try {
			return $fn();} finally {
			WP_MCP_Lock::release( $key );}
	}
}
