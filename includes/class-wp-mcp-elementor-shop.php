<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Native Elementor widgets with bounded WooCommerce rendering, independent of paid themes. */
final class WP_MCP_Elementor_Shop {
	public static function boot() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ), 5 );
		add_action( 'elementor/editor/before_enqueue_styles', array( __CLASS__, 'styles' ) );
	}
	public static function styles() {
		wp_register_style( 'wp-mcp-elementor-shop', plugins_url( 'assets/elementor-shop.css', dirname( __DIR__ ) . '/wordpress-mcp.php' ), array(), WordPress_MCP_Bridge::VERSION );
	}
	public static function register( $manager ) {
		require_once __DIR__ . '/elementor/class-wp-mcp-shop-widgets.php';
		$manager->register( new WP_MCP_Banner_Widget() );
		if ( function_exists( 'wc_get_product' ) ) {
			$manager->register( new WP_MCP_Products_Widget() );
			$manager->register( new WP_MCP_Categories_Widget() );
		}
	}
	public static function ids( $input, $max = 24 ) {
		if ( ! is_string( $input ) && ! is_array( $input ) ) {
			return array();
		}
		if ( is_string( $input ) ) {
			if ( strlen( $input ) > 500 || ! preg_match( '/^\s*\d+(?:\s*,\s*\d+)*\s*$/D', $input ) ) {
				return array();
			}
			$input = explode( ',', $input );}
		return array_slice( array_values( array_unique( array_filter( array_map( 'absint', $input ) ) ) ), 0, $max );
	}
	public static function product_ids( $ids ) {
		$out = array();
		if ( ! function_exists( 'wc_get_product' ) ) {
			return $out;
		}
		foreach ( self::ids( $ids ) as $id ) {
			$p = wc_get_product( $id );
			if ( $p && $p->get_status() === 'publish' && ! $p->is_type( 'variation' ) && in_array( $p->get_catalog_visibility(), array( 'visible', 'catalog' ), true ) && $p->is_visible() && get_post_field( 'post_password', $id ) === '' ) {
				$out[] = $id;
			}
		}
		return $out;
	}
	public static function category_ids( $ids ) {
		$out = array();
		foreach ( self::ids( $ids ) as $id ) {
			$t = get_term( $id, 'product_cat' );
			if ( $t && ! is_wp_error( $t ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}
	public static function media( $id ) {
		$id = absint( $id );
		if ( ! wp_attachment_is_image( $id ) ) {
			return '';
		}
		$parent = (int) wp_get_post_parent_id( $id );
		if ( $parent && ( ! is_post_publicly_viewable( get_post( $parent ) ) || get_post_status( $parent ) !== 'publish' || get_post_field( 'post_password', $parent ) !== '' ) ) {
			return '';
		}
		if ( trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) === '' ) {
			return '';
		}
		return wp_get_attachment_image(
			$id,
			'large',
			false,
			array(
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
	}
	public static function target( $id ) {
		$p = get_post( absint( $id ) );
		if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! is_post_publicly_viewable( $p ) ) {
			return '';
		}
		return get_permalink( $p );
	}
	public static function theme_status() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			throw new Exception( 'Permission denied.' );
		}
		$theme    = wp_get_theme();
		$parent   = $theme->parent();
		$woodmart = stripos( $theme->get( 'Name' ) . ' ' . ( $parent ? $parent->get( 'Name' ) : '' ) . ' ' . get_template(), 'woodmart' ) !== false;
		$found    = array();
		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $key => $w ) {
			if ( preg_match( '/woodmart|^wd[_-]/i', $key ) ) {
				$found[] = array(
					'name'  => $key,
					'title' => wp_strip_all_tags( $w->get_title() ),
				);
			}
			if ( count( $found ) >= 100 ) {
				break;
			}
		}
		$widgets = array();
		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $key => $w ) {
			if ( count( $widgets ) >= 300 ) {
				break;
			}
			$widgets[] = array(
				'name'     => $key,
				'title'    => wp_strip_all_tags( $w->get_title() ),
				'provider' => strpos( $key, 'mcp-' ) === 0 ? 'mcp' : 'registered_elementor',
			);
		}
		return array(
			'active_theme'              => $theme->get( 'Name' ),
			'stylesheet'                => get_stylesheet(),
			'template'                  => get_template(),
			'theme_version'             => $theme->get( 'Version' ),
			'parent_theme'              => $parent ? $parent->get( 'Name' ) : null,
			'block_theme'               => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			'woocommerce_theme_support' => current_theme_supports( 'woocommerce' ),
			'elementor_version'         => ELEMENTOR_VERSION,
			'elementor_pro_version'     => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : null,
			'rtl'                       => is_rtl(),
			'registered_widgets'        => $widgets,
			'woodmart_detected'         => $woodmart,
			'woodmart_widgets'          => $found,
			'write_mode'                => 'Theme-independent native MCP and supported Elementor widgets; third-party controls require validated adapters. Discovery is not proof of visual compatibility.',
		);
	}
}
