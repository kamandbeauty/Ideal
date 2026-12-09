<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Generate a native block-theme package from strictly typed design tokens.
 * No generated PHP, JavaScript, file paths or arbitrary template markup.
 * Installation and activation remain explicit native WordPress admin actions.
 */
final class WP_MCP_Block_Theme {
	public static function definitions() {
		$color = array(
			'type'    => 'string',
			'pattern' => '^#[a-fA-F0-9]{6}$',
		);
		return array(
			array(
				'wp_generate_block_theme',
				'Generate a native editable block theme proposal; download its ZIP from the private WordPress admin page. Does not install or activate.',
				array(
					'type'                 => 'object',
					'properties'           => array(
						'name'          => array(
							'type'      => 'string',
							'minLength' => 2,
							'maxLength' => 80,
						),
						'slug'          => array(
							'type'    => 'string',
							'pattern' => '^[a-z][a-z0-9-]{2,40}$',
						),
						'primary'       => $color,
						'background'    => $color,
						'text'          => $color,
						'surface'       => $color,
						'content_width' => array(
							'type'    => 'integer',
							'minimum' => 640,
							'maximum' => 1000,
						),
						'wide_width'    => array(
							'type'    => 'integer',
							'minimum' => 1000,
							'maximum' => 1600,
						),
						'direction'     => array(
							'type' => 'string',
							'enum' => array( 'rtl', 'ltr' ),
						),
					),
					'required'             => array( 'name', 'slug' ),
					'additionalProperties' => false,
				),
				false,
			),
		);
	}
	public static function find( $n ) {
		return $n === 'wp_generate_block_theme' ? self::definitions()[0] : null;}
	private static function cap() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'install_themes' ) ) {
			throw new Exception( 'Theme installation permission required.' );
		}}
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_mcp_download_theme', array( __CLASS__, 'download' ) );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );
	}
	private static function key( $id ) {
		return 'wp_mcp_theme_proposal_' . $id;}
	public static function package( $a ) {
		$name = sanitize_text_field( $a['name'] );
		$slug = $a['slug'];
		if ( ! $name || preg_match( '/[\r\n<>*\/]/', $name ) || ! preg_match( '/^[a-z][a-z0-9-]{2,40}$/D', $slug ) ) {
			throw new Exception( 'Invalid theme name or slug.' );
		}
		$p = array(
			'primary'    => '#167d9a',
			'background' => '#ffffff',
			'text'       => '#153b4a',
			'surface'    => '#eef9fc',
		);
		foreach ( $p as $k => $v ) {
			if ( isset( $a[ $k ] ) ) {
				if ( ! preg_match( '/^#[a-fA-F0-9]{6}$/D', $a[ $k ] ) ) {
					throw new Exception( 'Invalid palette.' );
				}
				$p[ $k ] = $a[ $k ];}
		}
		$content = (int) ( $a['content_width'] ?? 760 );
		$wide    = (int) ( $a['wide_width'] ?? 1240 );
		if ( $content < 640 || $content > 1000 || $wide < 1000 || $wide > 1600 || $wide < $content ) {
			throw new Exception( 'Invalid widths.' );
		}
		$rtl     = ( $a['direction'] ?? 'rtl' ) === 'rtl';
		$palette = array();foreach ( $p as $k => $v ) {
			$palette[] = array(
				'slug'  => $k,
				'name'  => ucfirst( $k ),
				'color' => $v,
			);
		}
		$json   = array(
			'version'       => 2,
			'settings'      => array(
				'appearanceTools' => true,
				'layout'          => array(
					'contentSize' => $content . 'px',
					'wideSize'    => $wide . 'px',
				),
				'color'           => array( 'palette' => $palette ),
				'typography'      => array(
					'fluid'        => true,
					'fontFamilies' => array(
						array(
							'name'       => 'System',
							'slug'       => 'system',
							'fontFamily' => 'system-ui, -apple-system, BlinkMacSystemFont, sans-serif',
						),
					),
				),
			),
			'styles'        => array(
				'color'      => array(
					'background' => $p['background'],
					'text'       => $p['text'],
				),
				'typography' => array(
					'fontFamily' => 'var:preset|font-family|system',
					'lineHeight' => '1.85',
				),
				'spacing'    => array(
					'padding'  => array(
						'left'  => '24px',
						'right' => '24px',
					),
					'blockGap' => '24px',
				),
				'elements'   => array(
					'link'   => array( 'color' => array( 'text' => $p['primary'] ) ),
					'button' => array(
						'color'  => array(
							'background' => $p['primary'],
							'text'       => '#ffffff',
						),
						'border' => array( 'radius' => '10px' ),
					),
				),
			),
			'templateParts' => array(
				array(
					'name'  => 'header',
					'title' => 'Header',
					'area'  => 'header',
				),
				array(
					'name'  => 'footer',
					'title' => 'Footer',
					'area'  => 'footer',
				),
			),
		);
		$header = '<!-- wp:group {"align":"wide","layout":{"type":"flex","justifyContent":"space-between","flexWrap":"wrap"}} --><div class="wp-block-group alignwide"><!-- wp:site-title /--><!-- wp:navigation {"overlayMenu":"mobile"} /--></div><!-- /wp:group -->';
		$footer = '<!-- wp:group {"align":"wide","backgroundColor":"surface","layout":{"type":"constrained"}} --><div class="wp-block-group alignwide has-surface-background-color has-background"><!-- wp:site-title {"level":0} /--><!-- wp:site-tagline /--></div><!-- /wp:group -->';
		$open   = '<!-- wp:template-part {"slug":"header","tagName":"header"} /--><!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group">';
		$close  = '</main><!-- /wp:group --><!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
		$single = $open . '<!-- wp:post-title {"level":1} /--><!-- wp:post-featured-image /--><!-- wp:post-content {"layout":{"type":"constrained"}} /-->' . $close;
		$index  = $open . '<!-- wp:query {"queryId":0,"query":{"inherit":true}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-excerpt /--><!-- /wp:post-template --><!-- wp:query-pagination --><!-- wp:query-pagination-previous /--><!-- wp:query-pagination-numbers /--><!-- wp:query-pagination-next /--><!-- /wp:query-pagination --></div><!-- /wp:query -->' . $close;
		$style  = "/*\nTheme Name: " . $name . "\nVersion: 1.0.0\nRequires at least: 6.2\nText Domain: " . $slug . "\n*/\n";
		$style .= "img{max-width:100%;height:auto}.wp-site-blocks{overflow-wrap:anywhere} .wp-block-navigation a:focus-visible{outline:2px solid currentColor;outline-offset:4px}\n";
		if ( $rtl ) {
			$style .= ".rtl .wp-site-blocks{direction:rtl}\n";
		}
		return array(
			'style.css'             => $style,
			'theme.json'            => wp_json_encode( $json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'templates/index.html'  => $index,
			'templates/single.html' => $single,
			'templates/page.html'   => $single,
			'parts/header.html'     => $header,
			'parts/footer.html'     => $footer,
		);
	}
	public static function dispatch( $n, $a ) {
		self::cap();
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new Exception( 'PHP ZipArchive required.' );
		}
		$files = self::package( $a );
		if ( wp_get_theme( $a['slug'] )->exists() ) {
			throw new Exception( 'An installed theme already uses this slug.' );
		}
		$id = bin2hex( random_bytes( 16 ) );$r = array(
			'uid'     => get_current_user_id(),
			'slug'    => $a['slug'],
			'name'    => sanitize_text_field( $a['name'] ),
			'files'   => $files,
			'expires' => time() + 1800,
		);
		if ( ! add_option( self::key( $id ), $r, '', false ) ) {
			throw new Exception( 'Cannot save theme proposal.' );
		}
		return array(
			'proposal_id' => $id,
			'status'      => 'package_proposed',
			'review_url'  => admin_url( 'themes.php?page=mcp-block-theme&proposal_id=' . $id ),
			'files'       => array_keys( $files ),
			'installed'   => false,
			'activated'   => false,
		);
	}
	private static function load( $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new Exception( 'Invalid proposal.' );
		}
		$r = get_option( self::key( $id ) );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() || $r['expires'] < time() ) {
			throw new Exception( 'Proposal unavailable.' );
		}
		return $r;
	}
	public static function menu() {
		add_theme_page( 'MCP Block Theme', 'MCP ساخت قالب', 'install_themes', 'mcp-block-theme', array( __CLASS__, 'page' ) );}
	public static function page() {
		try {
			self::cap();
			$id = isset( $_GET['proposal_id'] ) && is_string( $_GET['proposal_id'] ) ? wp_unslash( $_GET['proposal_id'] ) : '';
			$r  = self::load( $id );} catch ( Throwable $e ) {
			echo '<div class="wrap"><h1>MCP Block Theme</h1><p>Open the review URL returned by MCP.</p></div>';
			return;}
			echo '<div class="wrap" dir="rtl"><h1>' . esc_html( $r['name'] ) . '</h1><p>قالب بلوکی پیشنهادی، بدون PHP اختصاصی. نصب و فعال‌سازی انجام نشده است. ابتدا در سایت آزمایشی نصب و در ویرایشگر سایت بررسی کنید.</p><ul>';
			foreach ( array_keys( $r['files'] ) as $path ) {
				echo '<li>' . esc_html( $path ) . '</li>';
			}
			echo '</ul><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mcp_download_theme"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'mcp_download_theme_' . $id );
			WP_MCP_Step_Up::field();
			submit_button( 'دانلود ZIP قالب' );
			echo '</form></div>';
	}
	public static function download() {
		try {
			self::cap();
			$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? wp_unslash( $_POST['id'] ) : '';
			check_admin_referer( 'mcp_download_theme_' . $id );
			WP_MCP_Step_Up::require_code();
			$r = self::load( $id );
			if ( ! class_exists( 'ZipArchive' ) ) {
				throw new Exception( 'ZipArchive required.' );
			}
			$tmp = WP_MCP_Temp::create();
			if ( ! $tmp ) {
				throw new Exception( 'Temporary file failed.' );
			}
			try {
				$zip = new ZipArchive();
				if ( $zip->open( $tmp, ZipArchive::OVERWRITE ) !== true ) {
					throw new Exception( 'ZIP creation failed.' );
				}
				foreach ( $r['files'] as $path => $body ) {
					if ( ! $zip->addFromString( $r['slug'] . '/' . $path, $body ) ) {
						throw new Exception( 'ZIP entry failed.' );
					}
				}
				if ( ! $zip->close() ) {
					throw new Exception( 'ZIP close failed.' );
				}
				nocache_headers();
				header( 'Content-Type: application/zip' );
				header( 'Content-Disposition: attachment; filename="' . $r['slug'] . '.zip"' );
				header( 'Content-Length: ' . filesize( $tmp ) );
				readfile( $tmp );
			} finally {
				WP_MCP_Temp::release( $tmp );}
			exit;
		} catch ( Throwable $e ) {
			wp_die( esc_html( WP_MCP_Public_Error::message( $e ) ), '', array( 'response' => 400 ) );}
	}
	public static function cleanup() {
		global $wpdb;
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500", $wpdb->esc_like( 'wp_mcp_theme_proposal_' ) . '%' ) );
		foreach ( $keys as $k ) {
			$r = get_option( $k );
			if ( is_array( $r ) && ( $r['expires'] ?? 0 ) < time() ) {
				delete_option( $k );
			}
		}
	}
}
