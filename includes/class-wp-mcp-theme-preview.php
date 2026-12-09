<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** CSS-only draft preview and revision-safe publishing. Never modifies executable theme files. */
final class WP_MCP_Theme_Preview {
	private static function schema( $p = array(), $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$key = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{32}$',
		);
		return array(
			array( 'wp_get_theme_css', 'Read current additional CSS and its SHA-256.', self::schema(), true ),
			array(
				'wp_create_css_preview',
				'Stage additional CSS replacement or append; return private logged-in preview and review URLs.',
				self::schema(
					array(
						'css'  => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 50000,
						),
						'mode' => array(
							'type' => 'string',
							'enum' => array( 'append', 'replace' ),
						),
					),
					array( 'css', 'mode' )
				),
				false,
			),
			array( 'wp_get_css_preview', 'Check status of a CSS proposal belonging to your account.', self::schema( array( 'proposal_id' => $key ), array( 'proposal_id' ) ), true ),
			array( 'wp_request_css_rollback', 'Stage restoration of the previous additional CSS from a published proposal; browser approval required.', self::schema( array( 'proposal_id' => $key ), array( 'proposal_id' ) ), false ),
		);
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}
		return null;}
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_css_decide', array( __CLASS__, 'decide' ) );
		add_action( 'template_redirect', array( __CLASS__, 'preview' ), 0 );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );
	}
	private static function cap() {
		if ( ! current_user_can( 'edit_theme_options' ) || ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator theme permission required.' );
		}}
	private static function key( $id ) {
		return 'wp_mcp_css_' . $id;}
	private static function load( $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new Exception( 'Invalid proposal ID.' );
		}
		$r = WP_MCP_Lock::fresh_option( self::key( $id ) );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() ) {
			throw new Exception( 'Proposal unavailable.' );
		}
		return $r;
	}
	private static function validate( $css ) {
		// No external resource loading, escaped CSS identifiers, markup, or legacy executable syntax.
		if ( ! is_string( $css ) || strlen( $css ) > 100000 || preg_match( '~[<>\\\\]|/\*|@import|url\s*\(|expression\s*\(|behavior\s*:|-moz-binding~i', $css ) ) {
			throw new Exception( 'CSS contains a restricted construct or exceeds size limit.' );
		}
	}
	private static function raw_css( $theme ) {
		$p = wp_get_custom_css_post( $theme );
		return $p ? (string) $p->post_content : '';
	}
	private static function create( $css, $theme, $old, $source = 'new' ) {
		self::validate( $css );
		$id = bin2hex( random_bytes( 16 ) );$r = array(
			'id'        => $id,
			'uid'       => get_current_user_id(),
			'theme'     => $theme,
			'before'    => $old,
			'after'     => $css,
			'base_hash' => hash( 'sha256', $old ),
			'state'     => 'pending',
			'expires'   => time() + 1800,
			'created'   => time(),
			'source'    => $source,
		);
		if ( ! add_option( self::key( $id ), $r, '', false ) ) {
			throw new Exception( 'Cannot save proposal.' );
		}
		return self::summary( $r );
	}
	private static function summary( $r ) {
		return array(
			'proposal_id'     => $r['id'],
			'theme'           => $r['theme'],
			'state'           => $r['state'] === 'pending' && $r['expires'] < time() ? 'expired' : $r['state'],
			'preview_url'     => add_query_arg( 'mcp_css_preview', $r['id'], home_url( '/' ) ),
			'review_url'      => admin_url( 'options-general.php?page=wp-mcp-css&proposal_id=' . $r['id'] ),
			'base_sha256'     => $r['base_hash'],
			'proposed_sha256' => hash( 'sha256', $r['after'] ),
			'scope'           => 'additional_css_only',
		);
	}
	public static function dispatch( $n, $a ) {
		self::cap();
		$theme = get_stylesheet();
		$old   = self::raw_css( $theme );
		if ( $n === 'wp_get_theme_css' ) {
			return array(
				'theme'  => $theme,
				'css'    => $old,
				'sha256' => hash( 'sha256', $old ),
			);
		}
		if ( $n === 'wp_create_css_preview' ) {
			$css = $a['mode'] === 'append' ? $old . "\n" . $a['css'] : $a['css'];
			return self::create( $css, $theme, $old );
		}
		$r = self::load( $a['proposal_id'] );
		if ( $n === 'wp_get_css_preview' ) {
			return self::summary( $r );
		}
		if ( $n === 'wp_request_css_rollback' ) {
			if ( $r['state'] !== 'published' || $r['theme'] !== $theme || ! hash_equals( hash( 'sha256', $r['after'] ), hash( 'sha256', $old ) ) ) {
				throw new Exception( 'Current theme or CSS has changed. Manual merge required.' );
			}
			return self::create( $r['before'], $theme, $old, 'rollback' );
		}
		throw new Exception( 'Unknown CSS tool.' );
	}
	public static function preview() {
		if ( ! isset( $_GET['mcp_css_preview'] ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		try {
			self::cap();
			$r = self::load( is_string( $_GET['mcp_css_preview'] ) ? wp_unslash( $_GET['mcp_css_preview'] ) : '' );
			if ( $r['expires'] < time() || $r['state'] !== 'pending' || $r['theme'] !== get_stylesheet() ) {
				throw new Exception( 'Expired or unavailable preview.' );
			}
			self::validate( $r['after'] );
		} catch ( Throwable $e ) {
			wp_die( 'CSS preview unavailable.', '', array( 'response' => 403 ) );}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		add_filter(
			'wp_get_custom_css',
			function ( $css, $stylesheet ) use ( $r ) {
				return $stylesheet === $r['theme'] ? $r['after'] : $css;
			},
			999,
			2
		);
	}
	public static function menu() {
		add_options_page( 'MCP CSS Preview', 'MCP پیش‌نمایش قالب', 'manage_options', 'wp-mcp-css', array( __CLASS__, 'page' ) );}
	public static function page() {
		try {
			self::cap();
			$r = self::load( isset( $_GET['proposal_id'] ) && is_string( $_GET['proposal_id'] ) ? wp_unslash( $_GET['proposal_id'] ) : '' );} catch ( Throwable $e ) {
			echo '<div class="wrap"><h1>CSS Preview</h1><p>Open the review URL returned by MCP.</p></div>';
			return;}
			$s = self::summary( $r );
			echo '<div class="wrap" dir="rtl"><h1>پیش‌نمایش و تأیید CSS قالب</h1><p>' . esc_html( $s['theme'] . ' — ' . $s['state'] ) . '</p><h2>CSS قبلی</h2><pre style="white-space:pre-wrap" dir="ltr">' . esc_html( $r['before'] ) . '</pre><h2>CSS پیشنهادی</h2><pre style="white-space:pre-wrap" dir="ltr">' . esc_html( $r['after'] ) . '</pre>';
			if ( $s['state'] === 'pending' ) {
				echo '<p><a target="_blank" rel="noopener noreferrer" href="' . esc_url( $s['preview_url'] ) . '">نمایش پیش‌نمایش خصوصی</a></p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_css_decide"><input type="hidden" name="id" value="' . esc_attr( $r['id'] ) . '">';
				wp_nonce_field( 'mcp_css_' . $r['id'] );
				WP_MCP_Step_Up::field();
				echo '<button class="button button-primary" name="decision" value="publish">تأیید انتشار CSS</button> <button class="button" name="decision" value="deny">رد</button></form>';
			}echo '</div>';
	}
	public static function decide() {
		try {
			self::cap();
			$r = self::load( isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? wp_unslash( $_POST['id'] ) : '' );
			check_admin_referer( 'mcp_css_' . $r['id'] );
			$decision = isset( $_POST['decision'] ) && is_string( $_POST['decision'] ) ? wp_unslash( $_POST['decision'] ) : '';
			if ( ! in_array( $decision, array( 'publish', 'deny' ), true ) ) {
				throw new Exception( 'Invalid decision.' );
			}
			if ( 'publish' === $decision ) {
				WP_MCP_Step_Up::require_code();
			}
			$lock = 'wp_mcp_css_publish_lock';
			if ( ! WP_MCP_Lock::acquire( $lock ) ) {
				throw new Exception( 'Another publication is running.' );
			}
			try {
				$r = self::load( $r['id'] );
				if ( $r['expires'] < time() || $r['state'] !== 'pending' ) {
					throw new Exception( 'Proposal expired.' );
				}
				$before    = $r;
				$executing = null;
				if ( 'publish' === $decision ) {
					if ( $r['theme'] !== get_stylesheet() || ! hash_equals( $r['base_hash'], hash( 'sha256', self::raw_css( $r['theme'] ) ) ) ) {
						throw new Exception( 'CSS changed since preview; create a new proposal.' );
					}
					self::validate( $r['after'] );
					$r['state'] = 'executing';
					WP_MCP_Lock::transition( self::key( $r['id'] ), $before, $r );
					$executing = $r;
					$updated   = wp_update_custom_css_post( $r['after'], array( 'stylesheet' => $r['theme'] ) );
					if ( is_wp_error( $updated ) || ! hash_equals( hash( 'sha256', $r['after'] ), hash( 'sha256', self::raw_css( $r['theme'] ) ) ) ) {
						throw new Exception( 'CSS write failed verification.' );
					}
					$r['state'] = 'published';
				} else {
					$r['state'] = 'denied';
				}
				WP_MCP_Lock::transition( self::key( $r['id'] ), $executing ?? $before, $r );
			} finally {
				WP_MCP_Lock::release( $lock );}
			WP_MCP_Admin_Tools::log( 'css_browser_decision', true );
			wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-css&proposal_id=' . $r['id'] ) );
			exit;
		} catch ( Throwable $e ) {
			wp_die( esc_html( WP_MCP_Public_Error::message( $e ) ), '', array( 'response' => 409 ) );}
	}
	public static function cleanup() {
		global $wpdb;
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500", $wpdb->esc_like( 'wp_mcp_css_' ) . '%' ) );
		foreach ( $keys as $k ) {
			if ( ! preg_match( '/^wp_mcp_css_[a-f0-9]{32}$/D', $k ) ) {
				continue;
			}
			$lock = 'wp_mcp_css_publish_lock';
			if ( ! WP_MCP_Lock::acquire( $lock ) ) {
				continue;
			}try {
				$r = WP_MCP_Lock::fresh_option( $k );
				if ( is_array( $r ) && in_array( $r['state'] ?? '', array( 'pending', 'denied' ), true ) && ( $r['expires'] ?? 0 ) < time() - DAY_IN_SECONDS ) {
					delete_option( $k );
				}
			} finally {
				WP_MCP_Lock::release( $lock );}
		}
	}
}
