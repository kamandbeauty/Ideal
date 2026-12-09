<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
abstract class WP_MCP_Shop_Widget_Base extends \Elementor\Widget_Base {
	public function get_categories() {
		return array( 'general' );}
	public function get_style_depends() {
		return array( 'wp-mcp-elementor-shop' );}
	protected function id_control( $key, $label ) {
		$this->add_control(
			$key,
			array(
				'label'       => $label,
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => '12, 34, 56',
				'description' => 'Comma-separated IDs; use existing published catalog records.',
				'default'     => '',
			)
		);
	}
	protected function columns_control() {
		$this->add_control(
			'columns',
			array(
				'label'   => 'Columns',
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'default' => '4',
			)
		);
	}
	protected function cols( $s ) {
		return max( 2, min( 6, absint( $s['columns'] ?? 4 ) ) );}
	protected function color( $s, $key, $fallback ) {
		$v = sanitize_hex_color( $s[ $key ] ?? '' );
		return $v ?: $fallback;}
}
final class WP_MCP_Banner_Widget extends WP_MCP_Shop_Widget_Base {
	public function get_name() {
		return 'mcp-shop-banner';}
	public function get_title() {
		return 'MCP – Shop Banner';}
	public function get_icon() {
		return 'eicon-banner';}
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => 'Banner' ) );
		$this->add_control(
			'title',
			array(
				'label'   => 'Title',
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);
		$this->add_control(
			'description',
			array(
				'label'   => 'Description',
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => '',
			)
		);
		$this->add_control(
			'image',
			array(
				'label' => 'Image',
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);
		$this->add_control(
			'button_text',
			array(
				'label'   => 'Button label',
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);
		$this->add_control(
			'target_id',
			array(
				'label' => 'Published page or product ID',
				'type'  => \Elementor\Controls_Manager::NUMBER,
				'min'   => 1,
			)
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'style_section',
			array(
				'label' => 'Design',
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		foreach ( array(
			'background' => '#eef9fc',
			'text_color' => '#153b4a',
			'accent'     => '#167d9a',
		) as $key => $default ) {
			$this->add_control(
				$key,
				array(
					'label'   => ucwords( str_replace( '_', ' ', $key ) ),
					'type'    => \Elementor\Controls_Manager::COLOR,
					'default' => $default,
				)
			);
		}
		$this->end_controls_section();
	}
	protected function render() {
		$s   = $this->get_settings_for_display();
		$img = WP_MCP_Elementor_Shop::media( $s['image']['id'] ?? 0 );
		$url = WP_MCP_Elementor_Shop::target( $s['target_id'] ?? 0 );
		$css = '--mcp-bg:' . $this->color( $s, 'background', '#eef9fc' ) . ';--mcp-text:' . $this->color( $s, 'text_color', '#153b4a' ) . ';--mcp-accent:' . $this->color( $s, 'accent', '#167d9a' );
		echo '<section class="mcp-shop-banner" style="' . esc_attr( $css ) . '"><div class="mcp-shop-banner-copy">';
		if ( ! empty( $s['title'] ) ) {
			echo '<h2>' . esc_html( $s['title'] ) . '</h2>';
		}
		if ( ! empty( $s['description'] ) ) {
			echo '<p>' . nl2br( esc_html( $s['description'] ), false ) . '</p>';
		}
		if ( $url && ! empty( $s['button_text'] ) ) {
			echo '<a class="mcp-shop-cta" href="' . esc_url( $url ) . '">' . esc_html( $s['button_text'] ) . '</a>';
		}
		echo '</div>';
		if ( $img ) {
			echo '<div class="mcp-shop-banner-image">' . wp_kses_post( $img ) . '</div>';
		}
		echo '</section>';
	}
}
final class WP_MCP_Products_Widget extends WP_MCP_Shop_Widget_Base {
	public function get_name() {
		return 'mcp-shop-products';}
	public function get_title() {
		return 'MCP – Products / Carousel';}
	public function get_icon() {
		return 'eicon-products';}
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => 'Products' ) );
		$this->id_control( 'product_ids', 'Product IDs' );
		$this->columns_control();
		$this->add_control(
			'layout',
			array(
				'label'   => 'Layout',
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'grid'     => 'Grid',
					'carousel' => 'Scrollable carousel',
				),
				'default' => 'grid',
			)
		);
		$this->end_controls_section();
	}
	protected function render() {
		$s   = $this->get_settings_for_display();
		$ids = WP_MCP_Elementor_Shop::product_ids( $s['product_ids'] ?? '' );
		if ( ! $ids || ! shortcode_exists( 'products' ) ) {
			return;
		}
		$cols = $this->cols( $s );
		$mode = ( $s['layout'] ?? 'grid' ) === 'carousel' ? 'carousel' : 'grid';
		echo '<div class="mcp-shop-products mcp-shop-' . esc_attr( $mode ) . '" style="--mcp-cols:' . (int) $cols . '"' . ( $mode === 'carousel' ? ' tabindex="0" role="region" aria-label="' . esc_attr__( 'Products', 'wordpress-mcp' ) . '"' : '' ) . '>';
		// Fixed shortcode name and validated integer attributes only. WooCommerce
		// renders its own product templates, prices and purchase controls.
		echo do_shortcode( '[products ids="' . implode( ',', $ids ) . '" limit="' . count( $ids ) . '" columns="' . $cols . '" orderby="post__in" visibility="catalog"]' );
		echo '</div>';
	}
}
final class WP_MCP_Categories_Widget extends WP_MCP_Shop_Widget_Base {
	public function get_name() {
		return 'mcp-shop-categories';}
	public function get_title() {
		return 'MCP – Product Categories';}
	public function get_icon() {
		return 'eicon-product-categories';}
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => 'Categories' ) );
		$this->id_control( 'category_ids', 'Category IDs' );
		$this->columns_control();
		$this->end_controls_section();
	}
	protected function render() {
		$s   = $this->get_settings_for_display();
		$ids = WP_MCP_Elementor_Shop::category_ids( $s['category_ids'] ?? '' );
		if ( ! $ids || ! shortcode_exists( 'product_categories' ) ) {
			return;
		}
		echo '<div class="mcp-shop-categories">';
		echo do_shortcode( '[product_categories ids="' . implode( ',', $ids ) . '" columns="' . $this->cols( $s ) . '" hide_empty="0" orderby="include"]' );
		echo '</div>';
	}
}
