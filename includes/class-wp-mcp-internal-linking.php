<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Linking rules: Mohsen Tavoosi, https://mohsentavoosi.com/en/p-en/automate-internal-links-en/ */
require_once __DIR__ . '/class-wp-mcp-orphan-content.php';
final class WP_MCP_Internal_Linking {
	const OPTION            = 'wp_mcp_internal_linking_v1';
	private static $request = null;
	private static $mark    = 0;
	private static $aborted = false;
	private static $areas   = array();
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_internal_linking_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_wp_mcp_internal_linking_export', array( __CLASS__, 'export' ) );
		add_action( 'wp', array( __CLASS__, 'cache_policy' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'begin' ), 1 );
		add_filter( 'the_content', array( __CLASS__, 'editor' ), PHP_INT_MAX );
		add_filter( 'elementor/frontend/the_content', array( __CLASS__, 'elementor_content' ), PHP_INT_MAX );
		// Trusted server-side provider integration only; main-content scope
		// is still enforced. Never accept arbitrary hook names via MCP.
		add_filter( 'wp_mcp_internal_linking_main_content', array( __CLASS__, 'editor' ), PHP_INT_MAX );
		add_filter( 'woocommerce_short_description', array( __CLASS__, 'short_description' ), PHP_INT_MAX );
		add_filter( 'get_the_archive_description', array( __CLASS__, 'archive' ), PHP_INT_MAX );
		add_filter( 'term_description', array( __CLASS__, 'term_description' ), PHP_INT_MAX, 3 );
	}
	private static function cap() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new WP_MCP_Public_Error( 'Administrator permission required.' );
		}}
	public static function config() {
		$raw = WP_MCP_Lock::fresh_option( self::OPTION, WP_MCP_Internal_Link_Engine::defaults() );
		return WP_MCP_Internal_Link_Engine::validate( $raw );
	}
	public static function stamp( $c ) {
		return hash( 'sha256', wp_json_encode( $c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );}
	private static function decode( $json ) {
		if ( ! is_string( $json ) || strlen( $json ) > 60000 ) {
			throw new WP_MCP_Public_Error( 'Invalid or oversized linking JSON.' );
		}
		$data = json_decode( $json, true, 20 );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $data ) || array_values( $data ) === $data ) {
			throw new WP_MCP_Public_Error( 'Invalid linking JSON.' );
		}
		return WP_MCP_Internal_Link_Engine::validate( $data );
	}
	public static function definitions() {
		$hash = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		$json = array(
			'type'      => 'string',
			'maxLength' => 60000,
		);
		return array(
			array(
				'wp_audit_orphan_content',
				'Find possible orphaned published content in a bounded local editor-link graph; includes configured render-only links, not navigation or unknown builder output. Read-only.',
				array(
					'type'                 => 'object',
					'properties'           => array(
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
						),
						'offset' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 200,
						),
					),
					'additionalProperties' => false,
				),
				true,
			),
			array(
				'wp_suggest_internal_links',
				'Suggest same-site published destinations whose titles or title phrases occur in the specified source text; read-only, administrator only.',
				array(
					'type'                 => 'object',
					'properties'           => array(
						'id'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'limit' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 20,
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				true,
			),
			array(
				'wp_get_internal_linking',
				'Read site-wide render-only linking rules and configuration hash. Administrator only.',
				array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				true,
			),
			array(
				'wp_preview_internal_links',
				'Preview deterministic links for an accessible post or provided HTML fragments, without saving. Administrator only.',
				array(
					'type'                 => 'object',
					'properties'           => array(
						'id'          => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'areas'       => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 20,
							'items'    => array(
								'type'      => 'string',
								'maxLength' => 200000,
							),
						),
						'config_json' => $json,
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				true,
			),
			array(
				'wp_request_internal_linking',
				'Stage complete validated linking configuration replacement; requires administrator browser approval and cache purge.',
				array(
					'type'                 => 'object',
					'properties'           => array(
						'expected_sha256' => $hash,
						'config_json'     => $json,
					),
					'required'             => array( 'expected_sha256', 'config_json' ),
					'additionalProperties' => false,
				),
				false,
			),
		);
	}
	public static function find( $name ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $name ) {
				return $d;
			}
		}
		return null;}
	public static function dispatch( $name, $a ) {
		self::cap();
		if ( $name === 'wp_get_internal_linking' ) {
			$c = self::config();return array(
				'config'                         => $c,
				'sha256'                         => self::stamp( $c ),
				'stored_content_writes'          => defined( 'WP_MCP_ALLOW_STORED_LINKS' ) && WP_MCP_ALLOW_STORED_LINKS === true,
				'stored_content_mode'            => 'explicit_per_post_review_only',
				'cache_purge_required_on_change' => true,
				'page_cache_policy'              => self::page_cache_allowed() ? 'host_opt_in' : 'request_bypass_default',
				'frontend_scope'                 => 'supported singular, main-loop listing, Elementor content and archive/commerce hooks',
			);
		}
		if ( $name === 'wp_audit_orphan_content' ) {
			return WP_MCP_Orphan_Content::scan( $a['offset'] ?? 0, $a['limit'] ?? 20 );
		}
		if ( $name === 'wp_suggest_internal_links' ) {
			return self::suggest( $a['id'], max( 1, min( 20, (int) ( $a['limit'] ?? 10 ) ) ) );
		}
		if ( $name === 'wp_request_internal_linking' ) {
			return WP_MCP_Operation_Review::stage( 'internal_linking_replace', $a );
		}
		if ( $name === 'wp_preview_internal_links' ) {
			$p = get_post( $a['id'] );
			if ( ! $p || ! current_user_can( 'edit_post', $p->ID ) ) {
				throw new WP_MCP_Public_Error( 'Post unavailable.' );
			}
			$c     = isset( $a['config_json'] ) ? self::decode( $a['config_json'] ) : self::config();
			$areas = $a['areas'] ?? array( $p->post_content );
			if ( ! isset( $a['areas'] ) && $p->post_type === 'product' && $p->post_excerpt !== '' ) {
				$areas[] = $p->post_excerpt;
			}
			$out                 = WP_MCP_Internal_Link_Engine::render( $areas, $c, get_permalink( $p ), (int) $p->ID, (int) get_option( 'page_on_front' ) === (int) $p->ID, true );
			$out['preview_only'] = true;
			$out['source']       = isset( $a['areas'] ) ? 'provided_fragments' : 'stored_editor_html_not_builder_render';
			return $out;
		}
		throw new WP_MCP_Public_Error( 'Unknown linking operation.' );
	}
	private static function plain( $html ) {
		return trim( preg_replace( '/[\p{Z}\s\x{200c}]+/u', ' ', mb_strtolower( wp_strip_all_tags( strip_shortcodes( $html ) ), 'UTF-8' ) ) );
	}
	private static function suggest( $id, $limit ) {
		$p = get_post( $id );
		if ( ! $p || ! current_user_can( 'edit_post', $id ) || $p->post_password !== '' ) {
			throw new WP_MCP_Public_Error( 'Post unavailable.' );
		}
		if ( ! function_exists( 'mb_strtolower' ) || strlen( $p->post_content ) > WP_MCP_Internal_Link_Engine::MAX_BYTES ) {
			return array(
				'suggestions' => array(),
				'scope'       => 'source_unavailable',
			);
		}
		$c    = self::config();
		$text = self::plain( $p->post_title . ' ' . $p->post_content . ' ' . $p->post_excerpt );
		$q    = new WP_Query(
			array(
				'post_type'      => $c['post_types'],
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 200,
				'post__not_in'   => array( $id ),
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$out  = array();
		$stop = array( 'the', 'and', 'for', 'with', 'from', 'this', 'that', 'برای', 'های', 'است', 'این', 'یک', 'های', 'شده', 'های', 'های', 'را', 'از', 'به', 'با', 'در', 'و' );
		foreach ( $q->posts as $target ) {
			if ( ! is_post_publicly_viewable( $target ) || ! current_user_can( 'read_post', $target->ID ) || in_array( (int) $target->ID, $c['excluded_pages'], true ) ) {
				continue;
			}
			$title = self::plain( get_the_title( $target ) );
			if ( $title === '' || strlen( $title ) > 500 ) {
				continue;
			}
			$tokens = preg_split( '/[^\p{L}\p{N}\p{M}]+/u', $title, -1, PREG_SPLIT_NO_EMPTY );
			if ( ! $tokens ) {
				continue;
			}
			$phrases = array();
			for ( $len = min( 5, count( $tokens ) );$len >= 2;$len-- ) {
				for ( $i = 0;$i + $len <= count( $tokens );$i++ ) {
					$part = array_slice( $tokens, $i, $len );
					if ( in_array( $part[0], $stop, true ) || in_array( end( $part ), $stop, true ) ) {
						continue;
					}
					$phrase = implode( ' ', $part );
					if ( strlen( $phrase ) > 240 || mb_strlen( $phrase, 'UTF-8' ) < 4 ) {
						continue;
					}
					if ( preg_match( '~(?<![\p{L}\p{N}\p{M}])' . preg_quote( $phrase, '~' ) . '(?![\p{L}\p{N}\p{M}])~u', $text ) ) {
						$phrases[ $phrase ] = $len;
					}
				}
			}
			if ( count( $tokens ) === 1 && ! in_array( $title, $stop, true ) && mb_strlen( $title, 'UTF-8' ) >= 4 && preg_match( '~(?<![\p{L}\p{N}\p{M}])' . preg_quote( $title, '~' ) . '(?![\p{L}\p{N}\p{M}])~u', $text ) ) {
				$phrases[ $title ] = 1;
			}
			if ( ! $phrases ) {
				continue;
			}
			arsort( $phrases, SORT_NUMERIC );
			$url = get_permalink( $target );
			if ( ! is_string( $url ) || WP_MCP_Internal_Link_Engine::url_key( $url, home_url( '/' ) ) === WP_MCP_Internal_Link_Engine::url_key( get_permalink( $p ), home_url( '/' ) ) ) {
				continue;
			}
			$out[] = array(
				'target_id'    => (int) $target->ID,
				'title'        => get_the_title( $target ),
				'url'          => $url,
				'keywords'     => array_slice( array_keys( $phrases ), 0, 5 ),
				'score'        => max( $phrases ),
				'max_per_page' => 1,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return ( $b['score'] <=> $a['score'] ) ?: ( $a['target_id'] <=> $b['target_id'] );
			}
		);
		return array(
			'suggestions'            => array_slice( $out, 0, $limit ),
			'scope'                  => 'up_to_200_recent_published_targets_title_matching',
			'requires_human_review'  => true,
			'stored_content_changed' => false,
		);
	}
	public static function purge_known_caches() {
		$result = array();
		foreach ( array( 'wp_rocket', 'litespeed', 'wp_super_cache' ) as $provider ) {
			try {
				if ( $provider === 'wp_rocket' && ! function_exists( 'rocket_clean_domain' ) ) {
					continue;
				}
				if ( $provider === 'litespeed' && has_action( 'litespeed_purge_all' ) === false ) {
					continue;
				}
				if ( $provider === 'wp_super_cache' && ( is_multisite() || ! function_exists( 'wp_cache_clear_cache' ) ) ) {
					continue;
				}
				$result[ $provider ] = WP_MCP_Site_Settings::review_operation( 'cache_purge', array( 'provider' => $provider ), true );
			} catch ( Throwable $e ) {
				$result[ $provider ] = array(
					'native_purge_invoked' => false,
					'error'                => 'Cache purge failed; clear manually.',
				);}
		}
		return $result;
	}
	public static function review_operation( $a, $write ) {
		self::cap();
		$c        = self::decode( $a['config_json'] ?? null );
		$expected = $a['expected_sha256'] ?? '';
		if ( ! is_string( $expected ) || ! hash_equals( self::stamp( self::config() ), $expected ) ) {
			throw new WP_MCP_Public_Error( 'Linking configuration changed; reload first.' );
		}
		if ( ! $write ) {
			return array(
				'valid'  => true,
				'groups' => count( $c['groups'] ),
			);
		}
		return self::replace( $c, $expected );
	}
	private static function replace( $c, $expected ) {
		self::cap();
		$key = 'wp_mcp_internal_linking_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new WP_MCP_Public_Error( 'Linking settings are busy.' );
		}
		try {
			if ( ! hash_equals( self::stamp( self::config() ), $expected ) ) {
				throw new WP_MCP_Public_Error( 'Linking configuration changed; reload first.' );
			}
			update_option( self::OPTION, $c, false );
			if ( self::config() !== $c ) {
				throw new WP_MCP_Public_Error( 'Could not verify linking settings.' );
			}
			// Cache plugins need their own owner-approved integration. Never execute arbitrary purge commands.
			$purges = self::purge_known_caches();
			try {
				do_action( 'wp_mcp_internal_linking_changed', self::stamp( $c ) );} catch ( Throwable $e ) {
				$purges['custom_hook'] = array(
					'native_purge_invoked' => false,
					'error'                => 'Cache integration failed; clear manually.',
				);}
				return array(
					'sha256'                 => self::stamp( $c ),
					'enabled'                => $c['enabled'],
					'groups'                 => count( $c['groups'] ),
					'cache_adapters'         => $purges,
					'cache_purge_required'   => true,
					'stored_content_changed' => false,
				);
		} finally {
			WP_MCP_Lock::release( $key );}
	}
	public static function menu() {
		add_options_page( 'MCP Internal Linking', 'MCP لینک‌سازی داخلی', 'manage_options', 'wp-mcp-internal-linking', array( __CLASS__, 'page' ) );}
	public static function page() {
		self::cap();
		try {
			$c = self::config();} catch ( Throwable $e ) {
			echo '<div class="notice notice-error"><p>تنظیمات ذخیره‌شده معتبر نیست.</p></div>';
			return;}
			$url = admin_url( 'options-general.php?page=wp-mcp-internal-linking' );
			echo '<div class="wrap" dir="rtl"><h1>لینک‌سازی داخلی هوشمند MCP</h1><p>قواعد لینک‌سازی: <a href="https://mohsentavoosi.com/en/p-en/automate-internal-links-en/" target="_blank" rel="noopener noreferrer">محسن طاووسی</a></p><p>وضعیت: ' . esc_html( $c['enabled'] ? 'فعال' : 'غیرفعال' ) . ' — تعداد گروه‌ها: ' . esc_html( (string) count( $c['groups'] ) ) . '</p><p>حالت پیش‌فرض فقط هنگام نمایش لینک می‌سازد. ذخیره دائمی برای نوشته کلاسیک صرفاً با مجوز هاست، بکاپ کامل تأییدشده و تأیید جداگانه مدیر امکان‌پذیر است. پس از تغییر، کش صفحه و CDN را بررسی کنید.</p>';
			echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '"><input type="hidden" name="page" value="wp-mcp-internal-linking"><label>جستجوی عنوان صفحه برای استثنا: <input name="link_search" value="' . esc_attr( is_string( $_GET['link_search'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['link_search'] ) ) : '' ) . '"></label><button class="button">جستجو</button></form>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_internal_linking_save"><input type="hidden" name="expected_sha256" value="' . esc_attr( self::stamp( $c ) ) . '">';
			wp_nonce_field( 'wp_mcp_internal_linking_save' );
			WP_MCP_Step_Up::field();
			$search = is_string( $_GET['link_search'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['link_search'] ) ) : '';
			if ( $search !== '' ) {
				$q = new WP_Query(
					array(
						's'              => mb_substr( $search, 0, 100 ),
						'post_type'      => array( 'post', 'page', 'product' ),
						'post_status'    => 'publish',
						'posts_per_page' => 20,
						'no_found_rows'  => true,
					)
				);
				echo '<fieldset><legend>افزودن به صفحات مستثنی</legend>';
				foreach ( $q->posts as $p ) {
					if ( current_user_can( 'edit_post', $p->ID ) ) {
						echo '<p><label><input type="checkbox" name="exclude_add[]" value="' . esc_attr( (string) $p->ID ) . '"> ' . esc_html( get_the_title( $p ) ) . '</label></p>';
					}
				}
				echo '</fieldset>';
			}
			echo '<p><label for="mcp-link-json">قوانین و تنظیمات JSON (برای ورود یا ویرایش، کل JSON را جایگزین کنید)</label></p><textarea id="mcp-link-json" name="config_json" rows="22" style="width:100%;direction:ltr;font-family:monospace">' . esc_textarea( wp_json_encode( $c, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</textarea><p><button class="button button-primary" name="mode" value="save">اعتبارسنجی و ذخیره</button> <button class="button" name="mode" value="disable">خاموش کردن لینک‌سازی</button></p></form>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_internal_linking_export">';
			wp_nonce_field( 'wp_mcp_internal_linking_export' );
			echo '<button class="button">دریافت JSON قوانین</button></form></div>';
	}
	public static function save() {
		self::cap();
		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
			wp_die( 'POST required.', '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'wp_mcp_internal_linking_save' );
		try {
			$mode = $_POST['mode'] ?? '';
			if ( ! in_array( $mode, array( 'save', 'disable' ), true ) ) {
				throw new WP_MCP_Public_Error( 'Invalid linking action.' );
			}
			$expected = is_string( $_POST['expected_sha256'] ?? null ) ? wp_unslash( $_POST['expected_sha256'] ) : '';
			if ( $mode === 'disable' ) {
				$c            = self::config();
				$c['enabled'] = false;} else {
				WP_MCP_Step_Up::require_code();
				$c   = self::decode( is_string( $_POST['config_json'] ?? null ) ? wp_unslash( $_POST['config_json'] ) : '' );
				$ids = $_POST['exclude_add'] ?? array();
				if ( ! is_array( $ids ) || count( $ids ) > 20 ) {
					throw new WP_MCP_Public_Error( 'Invalid exclusions.' );
				}
				foreach ( $ids as $v ) {
					if ( ! is_string( $v ) || ! ctype_digit( $v ) || ! current_user_can( 'edit_post', (int) $v ) ) {
						throw new WP_MCP_Public_Error( 'Invalid exclusion.' );
					}
					$c['excluded_pages'][] = (int) $v;}
				$c['excluded_pages'] = array_values( array_unique( $c['excluded_pages'] ) );
				$c                   = WP_MCP_Internal_Link_Engine::validate( $c );
				}
				self::replace( $c, $expected );
				WP_MCP_Admin_Tools::log( 'internal_linking_settings', true );
				wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-internal-linking' ) );
				exit;
		} catch ( Throwable $e ) {
			wp_die( esc_html( WP_MCP_Public_Error::message( $e ) ), '', array( 'response' => 400 ) );}
	}
	public static function export() {
		self::cap();
		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
			wp_die( 'POST required.', '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'wp_mcp_internal_linking_export' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="mcp-internal-linking.json"' );
		echo wp_json_encode( self::config(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}
	private static function page_cache_allowed() {
		return defined( 'WP_MCP_LINKING_ALLOW_PAGE_CACHE' ) && WP_MCP_LINKING_ALLOW_PAGE_CACHE === true;}
	public static function cache_policy() {
		if ( self::page_cache_allowed() || is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_404() || is_search() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		try {
			$c = self::config();} catch ( Throwable $e ) {
			return;}
			if ( ! $c['enabled'] || ! $c['groups'] ) {
				return;
			}
			if ( ( is_front_page() || is_home() ) && ! $c['link_on_home'] ) {
				return;
			}
			if ( is_singular() ) {
				$p = get_post( get_queried_object_id() );
				if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! in_array( $p->post_type, $c['post_types'], true ) || in_array( (int) $p->ID, $c['excluded_pages'], true ) ) {
					return;
				}
			} elseif ( ! ( is_home() || is_archive() ) ) {
				return;
			}
			// Hint cooperative cache plugins early; pre-PHP cache hits require
			// explicit exclusions or invalidation at the host/CDN.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
	}
	// Render adapter: only explicit main-content hooks; collect final output in page order.
	public static function begin() {
		if ( is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_embed() || is_404() || is_search() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || WP_MCP_Security_Policy::stopped() ) {
			return;
		}
		try {
			$c = self::config();} catch ( Throwable $e ) {
			return;}
			if ( ! $c['enabled'] || ! $c['groups'] || ! class_exists( 'DOMDocument' ) || ! function_exists( 'mb_strtolower' ) ) {
				return;
			}
			$id   = (int) get_queried_object_id();
			$home = is_front_page() || is_home();
			if ( $home && ! $c['link_on_home'] ) {
				return;
			}
			if ( is_singular() && in_array( $id, $c['excluded_pages'], true ) ) {
				return;
			}
			if ( is_singular() ) {
				$p = get_post( $id );
				if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! in_array( $p->post_type, $c['post_types'], true ) ) {
					return;
				}
				$url  = get_permalink( $p );
				$kind = 'singular';
			} elseif ( is_category() || is_tax( 'product_cat' ) ) {
				if ( ! in_array( 'category', $c['content_areas'], true ) ) {
					return;
				}
				$url = get_term_link( get_queried_object() );
				if ( is_wp_error( $url ) ) {
					return;
				}
				$kind = 'archive';
			} elseif ( is_home() || is_archive() ) {
				$url  = home_url( '/' );
				$kind = 'listing';
			} else {
				return;
			}
			self::$request = array(
				'config' => $c,
				'id'     => $id,
				'url'    => $url,
				'kind'   => $kind,
				'home'   => $home,
				'nonce'  => bin2hex( random_bytes( 12 ) ),
			);
			self::$mark    = 0;
			self::$aborted = false;
			self::$areas   = array();
			if ( ! self::page_cache_allowed() ) {
				nocache_headers();
			}
			ob_start( array( __CLASS__, 'finish' ) );
	}
	private static function marked( $html, $kind, $post_id = 0 ) {
		if ( ! self::$request || self::$aborted || ! is_string( $html ) || $html === '' || strlen( $html ) > WP_MCP_Internal_Link_Engine::MAX_BYTES || ! in_array( $kind, self::$request['config']['content_areas'], true ) || self::$mark >= 30 ) {
			return $html;
		}
		if ( ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) || doing_action( 'wp_footer' ) ) {
			return $html;
		}
		$prefix = 'mcpil-' . self::$request['nonce'] . '-';
		// Inner the_content invocations are folded into the enclosing content area.
		$html               = preg_replace( '~<!--' . preg_quote( $prefix, '~' ) . '[0-9]+-[se]-->~', '', $html );
		$id                 = ++self::$mark;
		self::$areas[ $id ] = (int) $post_id;
		return '<!--' . $prefix . $id . '-s-->' . $html . '<!--' . $prefix . $id . '-e-->';
	}
	public static function editor( $html ) {
		if ( ! self::$request ) {
			return $html;
		}
		$id = (int) get_the_ID();
		$p  = get_post( $id );
		if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! in_array( $p->post_type, self::$request['config']['post_types'], true ) || in_array( $id, self::$request['config']['excluded_pages'], true ) ) {
			return $html;
		}
		if ( self::$request['kind'] === 'singular' ) {
			if ( $id !== self::$request['id'] || ( ! ( in_the_loop() && is_main_query() ) && ! doing_action( 'woocommerce_after_single_product_summary' ) ) ) {
				return $html;
			}
		} elseif ( ! in_the_loop() || ! is_main_query() ) {
			return $html;
		}
		return self::marked( $html, 'editor', $id );
	}
	public static function elementor_content( $html ) {
		// Native Elementor document output is accepted only through the same
		// main-content eligibility checks. Theme-builder header/footer and
		// unrelated template documents must not expand the public scope.
		return self::editor( $html );
	}
	public static function short_description( $html ) {
		if ( ! self::$request || self::$request['kind'] !== 'singular' || ! is_singular( 'product' ) || (int) get_the_ID() !== self::$request['id'] || ! doing_action( 'woocommerce_single_product_summary' ) ) {
			return $html;
		}
		return self::marked( $html, 'product_short', self::$request['id'] );
	}
	public static function archive( $html ) {
		return self::$request && self::$request['kind'] === 'archive' ? self::marked( $html, 'category' ) : $html;}
	public static function term_description( $html, $id, $taxonomy ) {
		if ( ! self::$request || self::$request['kind'] !== 'archive' || (int) $id !== self::$request['id'] || $taxonomy !== 'product_cat' || ! doing_action( 'woocommerce_archive_description' ) ) {
			return $html;
		}
		return self::marked( $html, 'category' );
	}
	private static function render_groups( $areas, $groups, $request ) {
		// Separate listing entries; one shared budget across all fragments
		// belonging to the same singular document or archive description.
		foreach ( $groups as $id => $positions ) {
			$url     = $request['url'];
			$page_id = $request['id'];
			if ( $id ) {
				$p = get_post( $id );
				if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' ) {
					continue;
				}
				$url     = get_permalink( $p );
				$page_id = (int) $id;
			}
			$fragments = array();
			foreach ( $positions as $i ) {
				$fragments[] = $areas[ $i ];
			}
			try {
				$result = WP_MCP_Internal_Link_Engine::render( $fragments, $request['config'], $url, $page_id, $request['home'] );} catch ( Throwable $e ) {
				continue;}
				if ( $result['status'] !== 'ok' ) {
					continue;
				}
				foreach ( $positions as $i => $index ) {
					$areas[ $index ] = $result['areas'][ $i ];
				}
		}
		return $areas;
	}
	public static function finish( $html, $phase ) {
		if ( ! self::$request ) {
			return $html;
		}
		$prefix = 'mcpil-' . self::$request['nonce'] . '-';
		$quoted = preg_quote( $prefix, '~' );
		$strip  = function ( $s ) use ( $quoted ) {
			return preg_replace( '~<!--' . $quoted . '[0-9]+-[se]-->~', '', $s );
		};
		if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
			self::$aborted = true;
			return $strip( $html );}
		if ( self::$aborted || strlen( $html ) > 4194304 || headers_sent() || stripos( $html, '<html' ) === false ) {
			return $strip( $html );
		}
		foreach ( headers_list() as $h ) {
			if ( stripos( $h, 'Content-Length:' ) === 0 || ( stripos( $h, 'Content-Type:' ) === 0 && stripos( $h, 'text/html' ) === false ) ) {
				return $strip( $html );
			}
		}
		$pattern = '~<!--' . $quoted . '([0-9]+)-s-->(.*?)<!--' . $quoted . '\\1-e-->~s';
		if ( ! preg_match_all( $pattern, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return $strip( $html );
		}
		if ( count( $matches ) > 30 || substr_count( $html, '<!--' . $prefix ) !== 2 * count( $matches ) ) {
			return $strip( $html );
		}
		// Verify marker pairs are actual sibling DOM comments, not strings in JSON,
		// attributes, scripts or excluded layout regions. Serialize fragments only.
		$doc = new DOMDocument( '1.0', 'UTF-8' );
		$old = libxml_use_internal_errors( true );
		try {
			$ok = $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $old );}
			if ( ! $ok ) {
				return $strip( $html );
			}
			$xp       = new DOMXPath( $doc );
			$found    = array();
			$comments = $xp->query( '//comment()' );
			if ( $comments === false ) {
				return $strip( $html );
			}
			foreach ( $comments as $comment ) {
				if ( ! ( $comment instanceof DOMComment ) || strpos( $comment->data, $prefix ) !== 0 ) {
					continue;
				}
				$found[ $comment->data ][] = $comment;
			}
			$areas  = array();
			$ids    = array();
			$groups = array();
			foreach ( $matches as $m ) {
				$id = $m[1][0];
				if ( isset( $ids[ $id ] ) ) {
					return $strip( $html );
				}
				$ids[ $id ] = true;
				$start      = $found[ $prefix . $id . '-s' ] ?? array();
				$end        = $found[ $prefix . $id . '-e' ] ?? array();
				if ( count( $start ) !== 1 || count( $end ) !== 1 || $start[0]->parentNode !== $end[0]->parentNode ) {
					return $strip( $html );
				}
				for ( $p = $start[0]->parentNode;$p instanceof DOMElement;$p = $p->parentNode ) {
					if ( in_array( strtolower( $p->tagName ), array( 'head', 'script', 'style', 'textarea', 'header', 'footer', 'nav', 'aside', 'template', 'svg', 'pre', 'code', 'a', 'button' ), true ) || $p->hasAttribute( 'hidden' ) || $p->getAttribute( 'aria-hidden' ) === 'true' || preg_match( '/\b(?:sidebar|widget-area|elementor-location-header|elementor-location-footer)\b/i', $p->getAttribute( 'class' ) ) ) {
						return $strip( $html );
					}
				}
				if ( ! array_key_exists( (int) $id, self::$areas ) ) {
					return $strip( $html );
				}
				$group              = self::$areas[ (int) $id ];
				$groups[ $group ][] = count( $areas );
				$areas[]            = $m[2][0];
			}
			$areas = self::render_groups( $areas, $groups, self::$request );
			for ( $i = count( $matches ) - 1;$i >= 0;$i-- ) {
				$html = substr_replace( $html, $areas[ $i ], $matches[ $i ][0][1], strlen( $matches[ $i ][0][0] ) );
			}
			return $strip( $html );
	}
}
