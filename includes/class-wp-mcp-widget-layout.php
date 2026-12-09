<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Classic widget assignment only; never edits arbitrary widget options. */
final class WP_MCP_Widget_Layout {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$key = array(
			'type'    => 'string',
			'pattern' => '^[a-zA-Z0-9_-]{1,120}$',
		);
		return array(
			array( 'wp_get_widget_layout', 'Read existing classic sidebar/widget assignments and a state hash. Does not expose widget settings or code.', self::schema( array() ), true ),
			array(
				'wp_request_widget_move',
				'Stage moving an existing registered widget within or between registered classic sidebars, including inactive widgets. No deletion, creation or arbitrary settings changes.',
				self::schema(
					array(
						'expected_sha256' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'widget_id'       => $key,
						'from_sidebar'    => $key,
						'to_sidebar'      => $key,
						'position'        => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 500,
						),
					),
					array( 'expected_sha256', 'widget_id', 'from_sidebar', 'to_sidebar', 'position' )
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
		if ( is_multisite() || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_theme_options' ) ) {
			throw new Exception( 'Single-site theme administrator required.' );
		}
	}
	private static function state() {
		self::cap();
		global $wp_registered_sidebars, $wp_registered_widgets;
		$registered = is_array( $wp_registered_sidebars ) ? $wp_registered_sidebars : array();
		$widgets    = is_array( $wp_registered_widgets ) ? $wp_registered_widgets : array();
		$raw        = get_option( 'sidebars_widgets', array() );
		if ( ! is_array( $raw ) || strlen( serialize( $raw ) ) > 500000 ) {
			throw new Exception( 'Unsupported widget layout.' );
		}
		$areas = array( 'wp_inactive_widgets' => array( 'name' => 'Inactive widgets' ) );
		foreach ( $registered as $k => $v ) {
			$areas[ $k ] = array( 'name' => sanitize_text_field( $v['name'] ?? $k ) );
		}
		$out = array();
		foreach ( $areas as $k => $area ) {
			$ids = $raw[ $k ] ?? array();
			if ( ! is_array( $ids ) || count( $ids ) > 500 ) {
				throw new Exception( 'Unsupported sidebar assignment.' );
			}
			$items = array();foreach ( $ids as $id ) {
				if ( ! is_string( $id ) ) {
					throw new Exception( 'Invalid widget ID.' );
				}
				$items[] = array(
					'id'         => $id,
					'name'       => sanitize_text_field( $widgets[ $id ]['name'] ?? $id ),
					'registered' => isset( $widgets[ $id ] ),
				);
			}
			$out[] = array(
				'id'      => $k,
				'name'    => $area['name'],
				'widgets' => $items,
			);
		}
		$hash = hash( 'sha256', serialize( array( get_stylesheet(), array_keys( $areas ), $raw ) ) );
		return array(
			'raw'     => $raw,
			'areas'   => $areas,
			'widgets' => $widgets,
			'public'  => array(
				'theme'    => get_stylesheet(),
				'sidebars' => $out,
				'sha256'   => $hash,
				'scope'    => 'classic_widget_assignments_only',
			),
		);
	}
	public static function dispatch( $n, $a ) {
		self::cap();
		if ( $n === 'wp_get_widget_layout' ) {
			return self::state()['public'];
		}
		if ( $n === 'wp_request_widget_move' ) {
			return WP_MCP_Operation_Review::stage( 'widget_move', $a );
		}
		throw new Exception( 'Unknown widget operation.' );
	}
	public static function review_operation( $kind, $a, $write ) {
		self::cap();
		$fn = function () use ( $a, $write ) {
			$s = self::state();
			if ( ! hash_equals( $s['public']['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Widget layout changed; read again.' );
			}
			$from = $a['from_sidebar'];
			$to   = $a['to_sidebar'];
			$id   = $a['widget_id'];
			if ( ! isset( $s['areas'][ $from ], $s['areas'][ $to ], $s['widgets'][ $id ] ) ) {
				throw new Exception( 'Registered classic widget and sidebars required.' );
			}
			$raw   = $s['raw'];
			$count = 0;
			foreach ( $raw as $ids ) {
				if ( is_array( $ids ) ) {
					foreach ( $ids as $v ) {
						if ( $v === $id ) {
									$count++;
						}
					}
				}
			}
			if ( $count !== 1 || ! isset( $raw[ $from ] ) || ! in_array( $id, $raw[ $from ], true ) ) {
				throw new Exception( 'Widget assignment missing or ambiguous.' );
			}
			$oldpos       = array_search( $id, $raw[ $from ], true );
			$raw[ $from ] = array_values(
				array_filter(
					$raw[ $from ],
					function ( $v ) use ( $id ) {
						return $v !== $id;
					}
				)
			);
			$dest         = $raw[ $to ] ?? array();
			$pos          = $a['position'];
			if ( ! is_int( $pos ) || $pos < 0 || $pos > count( $dest ) || count( $dest ) >= 500 ) {
				throw new Exception( 'Destination index out of bounds after removal.' );
			}
			array_splice( $dest, $pos, 0, array( $id ) );
			$raw[ $to ] = $dest;
			if ( ! $write ) {
				return;
			}
			wp_set_sidebars_widgets( $raw );
			$after = self::state();
			$check = $after['raw'];
			unset( $check['array_version'], $raw['array_version'] );
			if ( $check != $raw ) {
				throw new Exception( 'Native widget assignment readback differs.' );
			}
			return array(
				'stored'                        => $after['public'],
				'undo_expected_sha256'          => $after['public']['sha256'],
				'undo'                          => array(
					'widget_id'    => $id,
					'from_sidebar' => $to,
					'to_sidebar'   => $from,
					'position'     => $oldpos,
				),
				'widget_settings_changed'       => false,
				'browser_visual_check_required' => true,
			);
		};
		if ( ! $write ) {
			return $fn();
		}
		$key = 'wp_mcp_widget_layout_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Widget operation busy.' );
		}
		try {
			return $fn();} finally {
			WP_MCP_Lock::release( $key );}
	}
}
