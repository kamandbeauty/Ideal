<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Targeted native Elementor editing, with immutable preview proposals for published pages. */
final class WP_MCP_Elementor_Editor {
	const MAX_BYTES = 1000000;
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function available() {
		return did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' );}
	public static function definitions() {
		if ( ! self::available() ) {
			return array();
		}
		$id      = array(
			'type'    => 'integer',
			'minimum' => 1,
		);$hash  = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);$eid   = array(
			'type'    => 'string',
			'pattern' => '^[a-zA-Z0-9_-]{1,64}$',
		);
		$txt     = array(
			'type'      => 'string',
			'maxLength' => 12000,
		);$color = array(
			'type'    => 'string',
			'pattern' => '^#[0-9a-fA-F]{6}$',
		);
		$size    = array(
			'type'    => 'integer',
			'minimum' => 0,
			'maximum' => 120,
		);
		$style   = self::schema(
			array(
				'color'            => $color,
				'background'       => $color,
				'align'            => array(
					'type' => 'string',
					'enum' => array( 'left', 'center', 'right', 'justify' ),
				),
				'font_size'        => array(
					'type'    => 'integer',
					'minimum' => 10,
					'maximum' => 96,
				),
				'font_size_tablet' => array(
					'type'    => 'integer',
					'minimum' => 10,
					'maximum' => 96,
				),
				'font_size_mobile' => array(
					'type'    => 'integer',
					'minimum' => 10,
					'maximum' => 96,
				),
				'padding'          => $size,
				'margin'           => $size,
				'radius'           => $size,
				'padding_mobile'   => $size,
				'padding_tablet'   => $size,
				'margin_mobile'    => $size,
				'margin_tablet'    => $size,
				'hover_color'      => $color,
				'hover_background' => $color,
				'animation'        => array(
					'type' => 'string',
					'enum' => array( 'fadeIn', 'fadeInUp', 'fadeInDown', 'fadeInLeft', 'fadeInRight', 'zoomIn', 'none' ),
				),
				'animation_delay'  => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 2000,
				),
				'shadow'           => array(
					'type' => 'string',
					'enum' => array( 'none', 'soft', 'medium', 'strong' ),
				),
				'font_weight'      => array(
					'type' => 'string',
					'enum' => array( '400', '500', '600', '700', '800' ),
				),
				'align_mobile'     => array(
					'type' => 'string',
					'enum' => array( 'left', 'center', 'right', 'justify' ),
				),
				'align_tablet'     => array(
					'type' => 'string',
					'enum' => array( 'left', 'center', 'right', 'justify' ),
				),
			)
		);
		$item    = self::schema(
			array(
				'kind'         => array(
					'type' => 'string',
					'enum' => array( 'heading', 'paragraph', 'image', 'button', 'spacer', 'divider', 'image_box', 'icon_list', 'gallery', 'image_carousel', 'icon_box', 'progress', 'shop_banner', 'shop_products', 'shop_categories' ),
				),
				'text'         => $txt,
				'title'        => $txt,
				'level'        => array(
					'type' => 'integer',
					'enum' => array( 2, 3, 4 ),
				),
				'image_id'     => $id,
				'target_id'    => $id,
				'height'       => array(
					'type'    => 'integer',
					'minimum' => 8,
					'maximum' => 120,
				),
				'items'        => array(
					'type'     => 'array',
					'items'    => array(
						'type'      => 'string',
						'maxLength' => 500,
					),
					'minItems' => 1,
					'maxItems' => 20,
				),

				'image_ids'    => array(
					'type'        => 'array',
					'items'       => $id,
					'minItems'    => 1,
					'maxItems'    => 20,
					'uniqueItems' => true,
				),

				'columns'      => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 6,
				),

				'percent'      => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 100,
				),

				'icon'         => array(
					'type' => 'string',
					'enum' => array(
						'check',
						'star',
						'heart',
						'shield',
						'truck',
						'phone',
						'clock',
						'info',
					),
				),

				'product_ids'  => array(
					'type'        => 'array',
					'items'       => $id,
					'minItems'    => 1,
					'maxItems'    => 24,
					'uniqueItems' => true,
				),

				'category_ids' => array(
					'type'        => 'array',
					'items'       => $id,
					'minItems'    => 1,
					'maxItems'    => 24,
					'uniqueItems' => true,
				),

				'layout'       => array(
					'type' => 'string',
					'enum' => array(
						'grid',
						'carousel',
					),
				),

				'button_text'  => array(
					'type'      => 'string',
					'maxLength' => 120,
				),

				'accent'       => $color,

				'style'        => $style,
			),
			array( 'kind' )
		);
		$insert      = array(
			'id'              => $id,
			'expected_sha256' => $hash,
			'position'        => array(
				'type' => 'string',
				'enum' => array( 'inside_start', 'inside_end', 'before', 'after', 'root_start', 'root_end' ),
			),
			'anchor_id'       => $eid,
			'widgets'         => array(
				'type'     => 'array',
				'items'    => $item,
				'minItems' => 1,
				'maxItems' => 20,
			),
			'root_layout'     => array(
				'type' => 'string',
				'enum' => array( 'auto', 'container', 'section' ),
			),
		);
		$patch       = self::schema(
			array(
				'text'         => $txt,
				'title'        => $txt,
				'level'        => array(
					'type' => 'integer',
					'enum' => array( 2, 3, 4 ),
				),
				'image_id'     => $id,
				'target_id'    => $id,
				'height'       => array(
					'type'    => 'integer',
					'minimum' => 8,
					'maximum' => 120,
				),
				'product_ids'  => array(
					'type'        => 'array',
					'items'       => $id,
					'minItems'    => 1,
					'maxItems'    => 24,
					'uniqueItems' => true,
				),
				'category_ids' => array(
					'type'        => 'array',
					'items'       => $id,
					'minItems'    => 1,
					'maxItems'    => 24,
					'uniqueItems' => true,
				),
				'columns'      => array(
					'type'    => 'integer',
					'minimum' => 2,
					'maximum' => 6,
				),
				'layout'       => array(
					'type' => 'string',
					'enum' => array( 'grid', 'carousel' ),
				),
				'button_text'  => array(
					'type'      => 'string',
					'maxLength' => 120,
				),
				'accent'       => $color,
				'style'        => $style,
			)
		);
		$edit        = array(
			'id'              => $id,
			'expected_sha256' => $hash,
			'widget_id'       => $eid,
			'operation'       => array(
				'type' => 'string',
				'enum' => array( 'update', 'move', 'duplicate', 'delete' ),
			),
			'patch'           => $patch,
			'position'        => array(
				'type' => 'string',
				'enum' => array( 'inside_start', 'inside_end', 'before', 'after' ),
			),
			'anchor_id'       => $eid,
		);
		$column      = self::schema(
			array(
				'widgets' => array(
					'type'     => 'array',
					'items'    => $item,
					'minItems' => 1,
					'maxItems' => 10,
				),
				'width'   => array(
					'type'    => 'integer',
					'minimum' => 10,
					'maximum' => 100,
				),
			),
			array( 'widgets' )
		);
		$section     = array(
			'id'              => $id,
			'expected_sha256' => $hash,
			'position'        => array(
				'type' => 'string',
				'enum' => array( 'root_start', 'root_end', 'inside_start', 'inside_end', 'before', 'after' ),
			),
			'anchor_id'       => $eid,
			'columns'         => array(
				'type'     => 'array',
				'items'    => $column,
				'minItems' => 1,
				'maxItems' => 4,
			),
			'gap'             => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 80,
			),
			'background'      => $color,
			'padding'         => $size,
		);
		$copy        = self::schema(
			array(
				'id'              => $id,
				'expected_sha256' => $hash,
				'source_id'       => $id,
				'source_sha256'   => $hash,
				'section_id'      => $eid,
				'position'        => array(
					'type' => 'string',
					'enum' => array( 'root_start', 'root_end' ),
				),
			),
			array( 'id', 'expected_sha256', 'source_id', 'source_sha256', 'section_id', 'position' )
		);
		$template_id = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{32}$',
		);
		$container_patch = array(
			'animation' => array( 'type' => 'string', 'enum' => array( 'none', 'fadeIn', 'fadeInUp', 'fadeInDown', 'fadeInLeft', 'fadeInRight', 'zoomIn' ) ),
			'animation_delay' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 2000 ),
			'animation_duration' => array( 'type' => 'string', 'enum' => array( 'slow', 'normal', 'fast' ) ),
			'gradient' => self::schema( array(
				'start' => $color, 'end' => $color,
				'angle' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 360 ),
			), array( 'start', 'end', 'angle' ) ),
			'background_image' => self::schema( array(
				'image_id' => $id,
				'position' => array( 'type' => 'string', 'enum' => array( 'center center', 'center top', 'center bottom', 'left center', 'right center' ) ),
				'size' => array( 'type' => 'string', 'enum' => array( 'cover', 'contain', 'auto' ) ),
			), array( 'image_id', 'position', 'size' ) ),
			'hide_desktop' => array( 'type' => 'boolean' ),
			'hide_tablet' => array( 'type' => 'boolean' ),
			'hide_mobile' => array( 'type' => 'boolean' ),
			'background' => $color,
			'border_color' => $color,
			'border_width' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 20 ),
			'border_radius' => $size,
		);
		foreach ( array( '', '_tablet', '_mobile' ) as $suffix ) {
			$container_patch['direction' . $suffix] = array( 'type' => 'string', 'enum' => array( 'row', 'column', 'row-reverse', 'column-reverse' ) );
			$container_patch['justify' . $suffix] = array( 'type' => 'string', 'enum' => array( 'flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly' ) );
			$container_patch['align' . $suffix] = array( 'type' => 'string', 'enum' => array( 'flex-start', 'center', 'flex-end', 'stretch' ) );
			$container_patch['gap' . $suffix] = $size;
			$container_patch['padding' . $suffix] = $size;
			$container_patch['margin' . $suffix] = $size;
			$container_patch['min_height' . $suffix] = array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 1600 );
			$container_patch['width' . $suffix] = array( 'type' => 'integer', 'minimum' => 10, 'maximum' => 100 );
		}
		return array(
			array( 'wp_elementor_restructure_container', 'Move, duplicate or delete a native flex container subtree using exact layout checksum. Only native root or flex-container parents. Published pages require separate preview approval.', self::schema( array(
				'id' => $id,
				'container_id' => $eid,
				'expected_sha256' => $hash,
				'operation' => array( 'type' => 'string', 'enum' => array( 'move', 'duplicate', 'delete' ) ),
				'position' => array( 'type' => 'string', 'enum' => array( 'root_start', 'root_end', 'inside_start', 'inside_end', 'before', 'after' ) ),
				'anchor_id' => $eid,
			), array( 'id', 'container_id', 'expected_sha256', 'operation' ) ), false ),
			array( 'wp_elementor_get_container', 'Inspect one native flex container, its supported layout controls and exact document checksum.', self::schema( array( 'id' => $id, 'container_id' => $eid ), array( 'id', 'container_id' ) ), true ),
			array( 'wp_elementor_edit_container', 'Patch responsive flex layout controls of one existing native Elementor container. Preserve child elements and unrelated settings. Published pages require native preview and browser approval.', self::schema( array( 'id' => $id, 'container_id' => $eid, 'expected_sha256' => $hash, 'patch' => self::schema( $container_patch ) ), array( 'id', 'container_id', 'expected_sha256', 'patch' ) ), false ),
			array(
				'wp_elementor_save_section_template',
				'Save an eligible root section/container of an editable page into the private same-site reusable section library. No page changes.',
				self::schema(
					array(
						'source_id'     => $id,
						'source_sha256' => $hash,
						'section_id'    => $eid,
						'name'          => array(
							'type'      => 'string',
							'maxLength' => 120,
						),
						'category'      => array(
							'type' => 'string',
							'enum' => array( 'hero', 'services', 'products', 'categories', 'cta', 'faq', 'contact', 'other' ),
						),
					),
					array( 'source_id', 'source_sha256', 'section_id', 'name' )
				),
				false,
			),
			array( 'wp_elementor_list_section_templates', 'List private reusable section snapshots with names, categories and hashes. Administrator only.', self::schema( array() ), true ),
			array(
				'wp_elementor_insert_section_template',
				'Insert a previously saved same-site section snapshot using fresh IDs. Published pages require native preview and administrator approval.',
				self::schema(
					array(
						'id'              => $id,
						'expected_sha256' => $hash,
						'template_id'     => $template_id,
						'template_sha256' => $hash,
						'position'        => array(
							'type' => 'string',
							'enum' => array( 'root_start', 'root_end' ),
						),
					),
					array( 'id', 'expected_sha256', 'template_id', 'template_sha256', 'position' )
				),
				false,
			),
			array(
				'wp_elementor_delete_section_template',
				'Remove one explicitly selected library snapshot. Existing pages using the snapshot are not modified.',
				self::schema(
					array(
						'template_id'     => $template_id,
						'template_sha256' => $hash,
					),
					array( 'template_id', 'template_sha256' )
				),
				false,
			),
			array( 'wp_elementor_copy_section', 'Copy an eligible native root section/container between pages of this site, regenerate element IDs and preserve destination content. Published targets require preview approval.', $copy, false ),
			array( 'wp_elementor_insert_columns', 'Insert a native responsive flexbox row with one to four child containers and native widgets. Mobile columns stack; published pages require review.', self::schema( $section, array( 'id', 'expected_sha256', 'position', 'columns' ) ), false ),
			array( 'wp_elementor_edit_widget', 'Update selected native widget settings, move, duplicate or delete a leaf widget. Published pages require separate browser approval.', self::schema( $edit, array( 'id', 'expected_sha256', 'widget_id', 'operation' ) ), false ),
			array(
				'wp_elementor_get_widget',
				'Read a single native widget and its editable settings.',
				self::schema(
					array(
						'id'        => $id,
						'widget_id' => $eid,
					),
					array( 'id', 'widget_id' )
				),
				true,
			),
			array( 'wp_elementor_shop_status', 'Discover any active theme, parent theme, WooCommerce support and installed Elementor widgets. Third-party settings remain protected.', self::schema( array() ), true ),
			array( 'wp_elementor_widget_options', 'Inspect available supported widgets and their style control names for this Elementor version.', self::schema( array() ), true ),
			array(
				'wp_elementor_outline',
				'Read the actual Elementor tree, nested container/column IDs, widget types, document hash and edit status. Paginated outline.',
				self::schema(
					array(
						'id'     => $id,
						'offset' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 200,
						),
					),
					array( 'id' )
				),
				true,
			),
			array( 'wp_elementor_insert_widgets', 'Insert native widgets at an exact anchor. Drafts are edited directly; published pages get a private preview draft and separate browser approval. Existing elements and page settings must be preserved.', self::schema( $insert, array( 'id', 'expected_sha256', 'position', 'widgets' ) ), false ),
			array(
				'wp_elementor_get_proposal',
				'Read your Elementor live-page proposal status and review links.',
				self::schema(
					array(
						'proposal_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{32}$',
						),
					),
					array( 'proposal_id' )
				),
				true,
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
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_elementor_review', array( __CLASS__, 'review' ) );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );}
	/** Allow editing registered Pro templates only while they are private drafts. */
	public static function is_editable_pro_draft( $p ) {
		if ( ! self::available() || ! defined( 'ELEMENTOR_PRO_VERSION' ) || ! $p instanceof WP_Post || 'elementor_library' !== $p->post_type || 'draft' !== $p->post_status || '' !== $p->post_password || ! current_user_can( 'edit_theme_options' ) || ! current_user_can( 'edit_post', $p->ID ) ) {
			return false;
		}
		$manager = \Elementor\Plugin::$instance->documents;
		if ( ! is_callable( array( $manager, 'get_document_types' ) ) ) {
			return false;
		}
		$doc = $manager->get( $p->ID );
		if ( ! $doc || ! is_callable( array( $doc, 'get_name' ) ) || ! is_callable( array( $doc, 'is_editable_by_current_user' ) ) || ! $doc->is_editable_by_current_user() ) {
			return false;
		}
		$type = $doc->get_name();
		$registered = $manager->get_document_types();
		return is_string( $type ) && in_array( $type, array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'product', 'product-archive', 'popup', 'error-404', 'search-results' ), true ) && is_array( $registered ) && isset( $registered[ $type ] );
	}

	/** Observe native activation settings without changing them. */
	private static function pro_assignment_fingerprint( $id ) {
		$p = get_post( $id );
		if ( ! self::is_editable_pro_draft( $p ) ) {
			throw new Exception( 'Only editable native Pro template drafts are supported.' );
		}
		$values = array();
		foreach ( array( '_elementor_conditions', '_elementor_template_type', '_elementor_page_settings', '_elementor_popup_display_settings', '_elementor_popup_settings', '_elementor_edit_mode' ) as $key ) {
			$values[ $key ] = get_post_meta( $id, $key, false );
		}
		$encoded = wp_json_encode( $values );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 500000 ) {
			throw new Exception( 'Template settings exceed supported inspection limit.' );
		}
		return hash( 'sha256', $encoded );
	}

	private static function page( $id ) {
		$p = get_post( $id );
		if ( self::is_editable_pro_draft( $p ) ) {
			return $p;
		}
		if ( ! self::available() || ! $p || $p->post_type !== 'page' || ! in_array( $p->post_status, array( 'draft', 'publish' ), true ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'edit_pages' ) ) {
			throw new Exception( 'Editable Elementor draft or published page required.' );
		}
		return $p;
	}
	private static function raw( $id ) {
		$raw = get_post_meta( $id, '_elementor_data', true );
		if ( ! is_string( $raw ) || $raw === '' || strlen( $raw ) > self::MAX_BYTES ) {
			throw new Exception( 'Elementor layout missing or too large.' );
		}
		return $raw;
	}
	private static function tree( $raw ) {
		$tree = json_decode( $raw, true, 128 );
		if ( ! is_array( $tree ) || array_values( $tree ) !== $tree ) {
			throw new Exception( 'Invalid Elementor layout.' );
		}
		$seen = array();
		self::walk( $tree, $seen, 0 );
		return $tree;
	}
	private static function walk( $nodes, &$seen, $depth ) {
		if ( $depth > 30 ) {
			throw new Exception( 'Elementor nesting exceeds supported depth.' );
		}
		foreach ( $nodes as $n ) {
			if ( ! is_array( $n ) || ! is_string( $n['id'] ?? null ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,64}$/D', $n['id'] ) || isset( $seen[ $n['id'] ] ) || count( $seen ) >= 3000 || ! is_string( $n['elType'] ?? null ) ) {
				throw new Exception( 'Invalid or duplicate element ID.' );
			}
			$seen[ $n['id'] ] = true;
			if ( isset( $n['elements'] ) ) {
				if ( ! is_array( $n['elements'] ) || array_values( $n['elements'] ) !== $n['elements'] ) {
					throw new Exception( 'Unsupported child layout.' );
				}
				self::walk( $n['elements'], $seen, $depth + 1 );}
		}
	}
	private static function outline( $nodes, &$rows, $parent = null, $depth = 0 ) {
		foreach ( $nodes as $i => $n ) {
			$rows[] = array(
				'id'              => $n['id'],
				'parent_id'       => $parent,
				'position'        => $i,
				'depth'           => $depth,
				'type'            => $n['elType'],
				'widget'          => $n['widgetType'] ?? null,
				'label'           => sanitize_text_field( substr( (string) ( $n['settings']['_title'] ?? $n['settings']['title'] ?? '' ), 0, 300 ) ),
				'children'        => count( $n['elements'] ?? array() ),
				'accepts_widgets' => in_array( $n['elType'], array( 'container', 'column' ), true ),
			);
			self::outline( $n['elements'] ?? array(), $rows, $n['id'], $depth + 1 );
		}
	}
	private static function uid( &$seen ) {
		do {
			$id = bin2hex( random_bytes( 4 ) );
		} while ( isset( $seen[ $id ] ) );
		$seen[ $id ] = true;
		return $id;}
	private static function literal( $s ) {
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $s ) );}
	private static function text( $v ) {
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), sanitize_text_field( $v ) );}
	private static function image( $i ) {
		$id = (int) ( $i['image_id'] ?? 0 );
		$p  = get_post( $id );
		if ( ! $p || $p->post_type !== 'attachment' || ! wp_attachment_is_image( $id ) || ! current_user_can( 'read_post', $id ) || ( $p->post_parent && ! current_user_can( 'read_post', $p->post_parent ) ) ) {
			throw new Exception( 'Image unavailable.' );
		}
		if ( trim( get_post_meta( $id, '_wp_attachment_image_alt', true ) ) === '' ) {
			throw new Exception( 'Set meaningful ALT via wp_update_image first.' );
		}
		$url = wp_get_attachment_url( $id );
		if ( ! $url ) {
			throw new Exception( 'Image URL unavailable.' );
		}
		return array(
			'id'  => $id,
			'url' => $url,
		);
	}
	private static function link( $i ) {
		$p = get_post( (int) ( $i['target_id'] ?? 0 ) );
		if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! is_post_publicly_viewable( $p ) ) {
			throw new Exception( 'Published public link target required.' );
		}
		return array(
			'url'         => get_permalink( $p ),
			'is_external' => '',
			'nofollow'    => '',
		);
	}
	private static function dimensions( $v ) {
		return array(
			'unit'     => 'px',
			'top'      => (string) $v,
			'right'    => (string) $v,
			'bottom'   => (string) $v,
			'left'     => (string) $v,
			'isLinked' => true,
		);}
	private static function slider( $v ) {
		return array(
			'unit'  => 'px',
			'size'  => $v,
			'sizes' => array(),
		);}
	private static function images( $i ) {
		$images = array();
		foreach ( $i['image_ids'] ?? array() as $id ) {
			$images[] = self::image( array( 'image_id' => $id ) );
		}
		if ( ! $images ) {
			throw new Exception( 'Select at least one real media image with ALT.' );
		}
		return $images;
	}
	private static function widget_options() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			throw new Exception( 'Permission denied.' );
		}
		$map  = array(
			'heading'         => 'heading',
			'paragraph'       => 'text-editor',
			'image'           => 'image',
			'button'          => 'button',
			'spacer'          => 'spacer',
			'divider'         => 'divider',
			'image_box'       => 'image-box',
			'icon_list'       => 'icon-list',
			'gallery'         => 'image-gallery',
			'image_carousel'  => 'image-carousel',
			'icon_box'        => 'icon-box',
			'progress'        => 'progress',
			'shop_banner'     => 'mcp-shop-banner',
			'shop_products'   => 'mcp-shop-products',
			'shop_categories' => 'mcp-shop-categories',
		);
		$rows = array();
		foreach ( $map as $kind => $type ) {
			$w = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type );
			if ( ! $w ) {
				continue;
			}
			$controls = array();
			foreach ( $w->get_controls() as $key => $c ) {
				if ( ! is_array( $c ) || ! isset( $c['type'] ) || ! in_array( $c['type'], array( 'color', 'slider', 'dimensions', 'select', 'choose', 'font', 'number', 'switcher' ), true ) ) {
					continue;
				}
				if ( count( $controls ) >= 120 ) {
					break;
				}
				$controls[] = array(
					'name'       => $key,
					'type'       => $c['type'],
					'responsive' => isset( $c['responsive'] ),
				);
			}
			$rows[] = array(
				'kind'     => $kind,
				'widget'   => $type,
				'controls' => $controls,
			);
		}
		return array(
			'version' => ELEMENTOR_VERSION,
			'widgets' => $rows,
			'note'    => 'Only the insertion tool schema allowlists writable settings; discovery does not grant arbitrary control writes.',
		);
	}
	private static function widget( $i, &$seen ) {
		$kind = $i['kind'];
		$t    = self::text( $i['text'] ?? '' );
		$s    = array();
		$type = '';
		switch ( $kind ) {
			case 'heading':
				$type = 'heading';$s = array(
					'title'       => $t,
					'header_size' => 'h' . (int) ( $i['level'] ?? 2 ),
				);
				break;
			case 'paragraph':
				$type = 'text-editor';
				$s    = array( 'editor' => '<p>' . nl2br( self::literal( $i['text'] ?? '' ), false ) . '</p>' );
				break;
			case 'image':
				$type = 'image';$s = array(
					'image'      => self::image( $i ),
					'image_size' => 'large',
				);
				break;
			case 'button':
				$type = 'button';$s = array(
					'text' => $t,
					'link' => self::link( $i ),
				);
				break;
			case 'spacer':
				$type = 'spacer';
				$s    = array( 'space' => self::slider( (int) ( $i['height'] ?? 24 ) ) );
				break;
			case 'divider':
				$type = 'divider';
				break;
			case 'image_box':
				$type = 'image-box';$s = array(
					'image'            => self::image( $i ),
					'title_text'       => self::text( $i['title'] ?? '' ),
					'description_text' => $t,
					'image_size'       => 'large',
				);
				if ( isset( $i['target_id'] ) ) {
					$s['link'] = self::link( $i );
				}
				break;
			case 'icon_list':
				$type           = 'icon-list';
				$s['icon_list'] = array();
				foreach ( $i['items'] ?? array() as $v ) {
					$s['icon_list'][] = array(
						'_id'           => self::uid( $seen ),
						'text'          => self::text( $v ),
						'selected_icon' => array(
							'value'   => 'fas fa-check',
							'library' => 'fa-solid',
						),
					);
				}
				if ( ! $s['icon_list'] ) {
					throw new Exception( 'Icon list needs items.' );
				}
				break;
			case 'gallery':
				$type = 'image-gallery';$s = array(
					'wp_gallery'      => self::images( $i ),
					'gallery_columns' => (string) ( $i['columns'] ?? 3 ),
					'thumbnail_size'  => 'large',
				);
				break;
			case 'image_carousel':
				$type = 'image-carousel';$s = array(
					'carousel'       => self::images( $i ),
					'slides_to_show' => (string) ( $i['columns'] ?? 3 ),
					'thumbnail_size' => 'large',
					'autoplay'       => 'no',
				);
				break;
			case 'icon_box':
				$type = 'icon-box';$icons = array(
					'check'  => 'check',
					'star'   => 'star',
					'heart'  => 'heart',
					'shield' => 'shield-alt',
					'truck'  => 'truck',
					'phone'  => 'phone',
					'clock'  => 'clock',
					'info'   => 'info-circle',
				);
				$icon = $icons[ $i['icon'] ?? 'check' ] ?? 'check';
				$s    = array(
					'selected_icon'    => array(
						'value'   => 'fas fa-' . $icon,
						'library' => 'fa-solid',
					),
					'title_text'       => self::text( $i['title'] ?? '' ),
					'description_text' => $t,
				);
				if ( isset( $i['target_id'] ) ) {
					$s['link'] = self::link( $i );
				}
				break;
			case 'progress':
				if ( ! isset( $i['percent'] ) ) {
					throw new Exception( 'Specify the real progress percentage.' );
				}
				$type = 'progress';$s = array(
					'title'      => self::text( $i['title'] ?? '' ),
					'percent'    => array(
						'unit'  => '%',
						'size'  => (int) $i['percent'],
						'sizes' => array(),
					),
					'inner_text' => $t,
				);
				break;
			case 'shop_banner':
				$type = 'mcp-shop-banner';$s = array(
					'title'       => self::text( $i['title'] ?? '' ),
					'description' => $t,
				);
				if ( isset( $i['image_id'] ) ) {
					$m = self::image( $i );
					if ( ! WP_MCP_Elementor_Shop::media( $m['id'] ) ) {
						throw new Exception( 'Banner image must be public with descriptive ALT.' );
					}
					$s['image'] = $m;
				}
				if ( isset( $i['target_id'] ) ) {
					self::link( $i );
					$s['target_id']   = $i['target_id'];
					$s['button_text'] = self::text( $i['button_text'] ?? '' );}
				if ( isset( $i['accent'] ) ) {
					$s['accent'] = $i['accent'];
				}
				break;
			case 'shop_products':
				$type = 'mcp-shop-products';
				$ids  = WP_MCP_Elementor_Shop::product_ids( $i['product_ids'] ?? array() );
				if ( ! $ids || count( $ids ) !== count( $i['product_ids'] ?? array() ) ) {
					throw new Exception( 'Select visible published products only.' );
				}
				$s = array(
					'product_ids' => implode( ',', $ids ),
					'columns'     => (string) max( 2, (int) ( $i['columns'] ?? 4 ) ),
					'layout'      => $i['layout'] ?? 'grid',
				);
				break;
			case 'shop_categories':
				$type = 'mcp-shop-categories';
				$ids  = WP_MCP_Elementor_Shop::category_ids( $i['category_ids'] ?? array() );
				if ( ! $ids || count( $ids ) !== count( $i['category_ids'] ?? array() ) ) {
					throw new Exception( 'Select real product categories.' );
				}
				$s = array(
					'category_ids' => implode( ',', $ids ),
					'columns'      => (string) max( 2, (int) ( $i['columns'] ?? 4 ) ),
				);
				break;
			default:
				throw new Exception( 'Unsupported widget type.' );
		}
		$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type );
		if ( ! $widget ) {
			throw new Exception( 'Widget not installed.' );
		}
		foreach ( $s as $key => $value ) {
			if ( ! $widget->get_controls( $key ) ) {
				throw new Exception( 'Native widget control unavailable.' );
			}
		}
		$s = self::style_settings( $type, $widget, $s, $i['style'] ?? array() );
		return array(
			'id'         => self::uid( $seen ),
			'elType'     => 'widget',
			'widgetType' => $type,
			'settings'   => $s ?: (object) array(),
			'elements'   => array(),
			'isInner'    => false,
		);
	}
	private static function native_control( $widget, $key ) {
		$c = $widget->get_controls( $key );
		if ( is_array( $c ) && ! empty( $c ) ) {
			return $c;
		}
		// Elementor's advanced controls are registered in a separate common
		// widget stack. Optimized markup selects a different common wrapper.
		if ( strpos( $key, '_' ) !== 0 ) {
			return null;
		}
		$plugin      = \Elementor\Plugin::$instance;
		$common_name = 'common';
		if ( $plugin->experiments->is_feature_active( 'e_optimized_markup' ) && is_callable( array( $widget, 'has_widget_inner_wrapper' ) ) && ! $widget->has_widget_inner_wrapper() ) {
			$common_name = 'common-optimized';
		}
		$common = $plugin->widgets_manager->get_widget_types( $common_name );
		if ( ! $common ) {
			return null;
		}
		$c = $common->get_controls( $key );
		return is_array( $c ) && ! empty( $c ) ? $c : null;
	}
	private static function style_settings( $type, $widget, $s, $style ) {
		// Elementor 4 separates style controls from the general control collection.
		// Request each exact registered key rather than assuming it is in get_controls().
		$map = array(
			'mcp-shop-banner' => array(
				'color'      => 'text_color',
				'background' => 'background',
			),
			'heading'         => array(
				'color'      => 'title_color',
				'align'      => 'align',
				'typography' => 'typography',
			),
			'text-editor'     => array(
				'color'      => 'text_color',
				'align'      => 'align',
				'typography' => 'typography',
			),
			'button'          => array(
				'color'            => 'button_text_color',
				'background'       => 'background_color',
				'align'            => 'align',
				'typography'       => 'typography',
				'radius'           => 'border_radius',
				'hover_color'      => 'hover_color',
				'hover_background' => 'button_background_hover_color',
			),
			'image'           => array(
				'align'  => 'align',
				'radius' => 'image_border_radius',
			),
			'image-box'       => array(
				'color'      => 'title_color',
				'align'      => 'text_align',
				'typography' => 'title_typography',
			),
		);
		$m   = $map[ $type ] ?? array();
		foreach ( $style as $k => $v ) {
			if ( in_array( $k, array( 'padding', 'margin', 'padding_mobile', 'padding_tablet', 'margin_mobile', 'margin_tablet' ), true ) ) {
				$key = '_' . $k;
				$val = self::dimensions( $v );} elseif ( $k === 'animation' ) {
				$key = '_animation';
				$val = $v === 'none' ? 'none' : $v;} elseif ( $k === 'animation_delay' ) {
								$key = '_animation_delay';
					$val             = $v;} elseif ( $k === 'shadow' ) {
					$key   = '_box_shadow_box_shadow';
					$group = '_box_shadow_box_shadow_type';
					if ( ! self::native_control( $widget, $group ) ) {
						throw new Exception( 'Native shadow control unavailable.' );
					}
					$s[ $group ] = $v === 'none' ? '' : 'yes';
					$levels      = array(
						'none'   => array( 0, 0 ),
						'soft'   => array( 4, 16 ),
						'medium' => array( 8, 24 ),
						'strong' => array( 12, 40 ),
					);
					$val         = array(
						'horizontal' => 0,
						'vertical'   => $levels[ $v ][0],
						'blur'       => $levels[ $v ][1],
						'spread'     => 0,
						'color'      => 'rgba(15,23,42,0.18)',
					);
					} elseif ( in_array( $k, array( 'align_mobile', 'align_tablet' ), true ) ) {
						if ( empty( $m['align'] ) ) {
							throw new Exception( 'Responsive alignment unavailable.' );
						}
						$key = $m['align'] . substr( $k, 5 );
						$val = $v;
					} elseif ( in_array( $k, array( 'font_size', 'font_size_tablet', 'font_size_mobile', 'font_weight' ), true ) ) {
						if ( empty( $m['typography'] ) ) {
							throw new Exception( 'Widget typography is not supported.' );
						}
						$prefix = $m['typography'];
						$group  = $prefix . '_typography';
						$key    = $prefix . '_' . $k;
						$val    = $k === 'font_weight' ? $v : self::slider( $v );
						if ( ! self::native_control( $widget, $group ) ) {
							throw new Exception( 'Typography control unavailable.' );
						}
						$s[ $group ] = 'custom';
					} else {
						$key = $m[ $k ] ?? null;
						if ( ! $key ) {
							throw new Exception( 'Widget style is not supported.' );
						}
						$val = $k === 'radius' ? self::dimensions( $v ) : $v;
					}
					$registered = self::native_control( $widget, $key );
					// New responsive control mode registers the base control once.
					// Device suffixes remain the documented serialized settings format.
					if ( ! $registered && preg_match( '/_(mobile|tablet)$/D', $key, $device ) ) {
						$base    = substr( $key, 0, -strlen( $device[0] ) );
						$control = self::native_control( $widget, $base );
						$devices = \Elementor\Plugin::$instance->breakpoints->get_active_devices_list();
						if ( is_array( $control ) && array_key_exists( 'responsive', $control ) && in_array( $device[1], $devices, true ) ) {
							$allowed = $control['responsive']['devices'] ?? null;
							if ( ! $allowed || in_array( $device[1], $allowed, true ) ) {
								$registered = $control;
							}
						}
					}
					if ( ! $registered ) {
						throw new Exception( 'Control unavailable in installed Elementor version.' );
					}
					$s[ $key ] = $val;
		}
		return $s;
	}
	private static function wrap( $widgets, $layout, &$seen ) {
		if ( $layout === 'container' ) {
			$manager = \Elementor\Plugin::$instance->elements_manager;
			if ( ! $manager->get_element_types( 'container' ) ) {
				throw new Exception( 'Containers are unavailable.' );
			}
			return array(
				'id'       => self::uid( $seen ),
				'elType'   => 'container',
				'settings' => array(
					'content_width'  => 'boxed',
					'flex_direction' => 'column',
				),
				'elements' => $widgets,
				'isInner'  => false,
			);
		}
		return array(
			'id'       => self::uid( $seen ),
			'elType'   => 'section',
			'settings' => array( 'layout' => 'boxed' ),
			'isInner'  => false,
			'elements' => array(
				array(
					'id'       => self::uid( $seen ),
					'elType'   => 'column',
					'settings' => array( '_column_size' => 100 ),
					'isInner'  => false,
					'elements' => $widgets,
				),
			),
		);
	}
	private static function insert( &$nodes, $anchor, $pos, $widgets, $parent_type, &$seen ) {
		foreach ( $nodes as $index => &$n ) {
			if ( $n['id'] === $anchor ) {
				if ( in_array( $pos, array( 'inside_start', 'inside_end' ), true ) ) {
					if ( ! in_array( $n['elType'], array( 'container', 'column' ), true ) ) {
						throw new Exception( 'Target a container or column for inside insertion.' );
					}
					$children      = $n['elements'] ?? array();
					$n['elements'] = $pos === 'inside_start' ? array_merge( $widgets, $children ) : array_merge( $children, $widgets );
				} else {
					if ( ! in_array( $parent_type, array( 'container', 'column' ), true ) ) {
						throw new Exception( 'Sibling widget insertion requires a container or column parent.' );
					}
					array_splice( $nodes, $index + ( $pos === 'after' ? 1 : 0 ), 0, $widgets );
				}
				unset( $n );
				return true;
			}
			if ( ! empty( $n['elements'] ) && self::insert( $n['elements'], $anchor, $pos, $widgets, $n['elType'], $seen ) ) {
				unset( $n );
				return true;}
		}
		unset( $n );
		return false;
	}
	private static function plan( $tree, $a ) {
		$seen = array();
		self::walk( $tree, $seen, 0 );
		$old_ids = $seen;
		$widgets = array();
		foreach ( $a['widgets'] as $i ) {
			$widgets[] = self::widget( $i, $seen );
		}
		$pos = $a['position'];
		if ( in_array( $pos, array( 'root_start', 'root_end' ), true ) ) {
			$layout = $a['root_layout'] ?? 'auto';
			if ( $layout === 'auto' ) {
				$layout = ( $tree[0]['elType'] ?? 'container' ) === 'section' ? 'section' : 'container';
			}
			$wrapper = self::wrap( $widgets, $layout, $seen );
			if ( $pos === 'root_start' ) {
				array_unshift( $tree, $wrapper );
			} else {
				$tree[] = $wrapper;
			}
		} else {
			if ( empty( $a['anchor_id'] ) || ! self::insert( $tree, $a['anchor_id'], $pos, $widgets, null, $seen ) ) {
				throw new Exception( 'Anchor not found.' );
			}
		}
		$encoded = wp_json_encode( $tree );
		if ( ! $encoded || strlen( $encoded ) > self::MAX_BYTES ) {
			throw new Exception( 'New layout exceeds supported size.' );
		}
		return array(
			'tree'       => $tree,
			'new_ids'    => array_keys( array_diff_key( $seen, $old_ids ) ),
			'widget_ids' => array_column( $widgets, 'id' ),
		);
	}
	/** Resolve only the installed native container element, not arbitrary widgets. */
	private static function container_context( $tree, $id ) {
		$node = self::find_node( $tree, $id );
		$element = \Elementor\Plugin::$instance->elements_manager->get_element_types( 'container' );
		if ( ! is_array( $node ) || 'container' !== ( $node['elType'] ?? null ) || ! $element || ! is_callable( array( $element, 'get_controls' ) ) ) {
			throw new Exception( 'Native flex container unavailable.' );
		}
		return array( $node, $element );
	}

	private static function container_control( $element, $key ) {
		$control = $element->get_controls( $key );
		if ( is_array( $control ) && $control ) {
			return $control;
		}
		if ( preg_match( '/_(mobile|tablet)$/D', $key, $device ) ) {
			$base = substr( $key, 0, -strlen( $device[0] ) );
			$control = $element->get_controls( $base );
			$devices = \Elementor\Plugin::$instance->breakpoints->get_active_devices_list();
			if ( is_array( $control ) && isset( $control['responsive'] ) && in_array( $device[1], $devices, true ) ) {
				$allowed = $control['responsive']['devices'] ?? null;
				if ( ! $allowed || in_array( $device[1], $allowed, true ) ) {
					return $control;
				}
			}
		}
		return null;
	}

	private static function container_keys() {
		return array( 'direction' => 'flex_direction', 'justify' => 'flex_justify_content', 'align' => 'flex_align_items', 'gap' => 'flex_gap', 'padding' => 'padding', 'margin' => 'margin', 'width' => 'width', 'min_height' => 'min_height' );
	}

	private static function container_info( $tree, $id ) {
		list( $node, $element ) = self::container_context( $tree, $id );
		$fields = array();
		foreach ( self::container_keys() as $public => $native ) {
			foreach ( array( '', '_tablet', '_mobile' ) as $suffix ) {
				$key = $native . $suffix;
				if ( self::container_control( $element, $key ) ) {
					$fields[ $public . $suffix ] = array( 'native_control' => $key, 'value' => $node['settings'][ $key ] ?? null );
				}
			}
		}
		foreach ( array( 'background' => 'background_color', 'border_color' => 'border_color', 'border_width' => 'border_width', 'border_radius' => 'border_radius' ) as $public => $native ) {
			if ( self::container_control( $element, $native ) ) {
				$fields[ $public ] = array( 'native_control' => $native, 'value' => $node['settings'][ $native ] ?? null );
			}
		}
		foreach ( array( 'background_background', 'background_image', 'background_position', 'background_size', 'background_color_b', 'background_gradient_angle', 'hide_desktop', 'hide_tablet', 'hide_mobile', '_animation', '_animation_delay', '_animation_duration' ) as $native ) {
			if ( self::container_control( $element, $native ) ) {
				$fields[ $native ] = array( 'native_control' => $native, 'value' => $node['settings'][ $native ] ?? null );
			}
		}
		return array( 'container_id' => $id, 'controls' => $fields, 'children' => count( $node['elements'] ?? array() ) );
	}

	/** Structural edits use exact native subtree identities, never arbitrary JSON. */
	private static function restructure_container_plan( $tree, $a ) {
		$seen = array();
		self::walk( $tree, $seen, 0 );
		$id = $a['container_id'];
		list( $node ) = self::container_context( $tree, $id );
		$outline = array();
		self::outline( $tree, $outline );
		$byid = array_column( $outline, null, 'id' );
		$source = $byid[ $id ];
		if ( ! empty( $source['parent_id'] ) && 'container' !== ( $byid[ $source['parent_id'] ]['type'] ?? null ) ) {
			throw new Exception( 'Only native root or nested flex containers can be restructured.' );
		}
		$subtree = array();
		self::walk( array( $node ), $subtree, 0 );
		if ( count( $subtree ) > 150 ) {
			throw new Exception( 'Container subtree exceeds operation limit.' );
		}
		$op = $a['operation'] ?? null;
		$pos = $a['position'] ?? null;
		$anchor = $a['anchor_id'] ?? null;
		$new = array();
		$widgets = array();
		if ( 'delete' === $op ) {
			if ( null !== $pos || null !== $anchor || ! self::replace_node( $tree, $id, null ) || ! $tree ) {
				throw new Exception( 'Cannot remove final root or use a destination for deletion.' );
			}
		} elseif ( in_array( $op, array( 'move', 'duplicate' ), true ) ) {
			$root = in_array( $pos, array( 'root_start', 'root_end' ), true );
			$inside = in_array( $pos, array( 'inside_start', 'inside_end' ), true );
			if ( $root ) {
				if ( null !== $anchor ) {
					throw new Exception( 'Root positions do not take an anchor.' );
				}
			} else {
				if ( ! is_string( $anchor ) || ! isset( $byid[ $anchor ] ) || isset( $subtree[ $anchor ] ) || ! in_array( $pos, array( 'inside_start', 'inside_end', 'before', 'after' ), true ) ) {
					throw new Exception( 'Invalid destination or recursive container move.' );
				}
				$target = $byid[ $anchor ];
				$parent = $inside ? $target : ( $byid[ $target['parent_id'] ?? '' ] ?? null );
				if ( 'container' !== ( $parent['type'] ?? null ) ) {
					throw new Exception( 'Nested destination must be a native flex container.' );
				}
			}
			if ( 'duplicate' === $op ) {
				$node = self::clone_section_node( $node, $seen, $new, $widgets );
			} elseif ( ! self::replace_node( $tree, $id, null ) ) {
				throw new Exception( 'Source no longer available.' );
			}
			$node['isInner'] = ! $root;
			if ( 'root_start' === $pos ) {
				array_unshift( $tree, $node );
			} elseif ( 'root_end' === $pos ) {
				$tree[] = $node;
			} elseif ( ! self::insert( $tree, $anchor, $pos, array( $node ), null, $seen ) ) {
				throw new Exception( 'Destination no longer available.' );
			}
		} else {
			throw new Exception( 'Invalid container operation.' );
		}
		$check = array();
		self::walk( $tree, $check, 0 );
		$encoded = wp_json_encode( $tree );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > self::MAX_BYTES ) {
			throw new Exception( 'Container operation exceeds layout size limit.' );
		}
		return array( 'tree' => $tree, 'new_ids' => $new, 'widget_ids' => $widgets, 'operation' => 'container_' . $op );
	}

	/** Construct a bounded native background patch without arbitrary CSS or URLs. */
	private static function container_background_patch( $node, $element, $field, $value ) {
		if ( ! is_array( $value ) ) {
			throw new Exception( 'Invalid background settings.' );
		}
		$current = $node['settings']['background_background'] ?? '';
		if ( ! in_array( $current, array( '', 'classic', 'gradient' ), true ) || ! empty( $node['settings']['background_video_link'] ) || ! empty( $node['settings']['background_slideshow_gallery'] ) ) {
			throw new Exception( 'Complex existing background requires native editor.' );
		}
		if ( 'gradient' === $field ) {
			foreach ( array( 'start', 'end' ) as $color ) {
				if ( ! is_string( $value[ $color ] ?? null ) || ! preg_match( '/^#[a-fA-F0-9]{6}$/D', $value[ $color ] ) ) {
					throw new Exception( 'Invalid gradient color.' );
				}
			}
			$angle = $value['angle'] ?? null;
			if ( ! is_int( $angle ) || $angle < 0 || $angle > 360 ) {
				throw new Exception( 'Invalid gradient angle.' );
			}
			if ( ! empty( $node['settings']['background_image'] ) ) {
				throw new Exception( 'Existing image background must be cleared in native editor first.' );
			}
			$changes = array(
				'background_background' => 'gradient',
				'background_color' => $value['start'],
				'background_color_b' => $value['end'],
				'background_gradient_type' => 'linear',
				'background_gradient_angle' => array( 'unit' => 'deg', 'size' => $angle, 'sizes' => array() ),
			);
		} else {
			$id = $value['image_id'] ?? null;
			$position = $value['position'] ?? null;
			$size = $value['size'] ?? null;
			if ( ! is_int( $id ) || $id < 1 || ! in_array( $position, array( 'center center', 'center top', 'center bottom', 'left center', 'right center' ), true ) || ! in_array( $size, array( 'cover', 'contain', 'auto' ), true ) ) {
				throw new Exception( 'Invalid background image settings.' );
			}
			$p = get_post( $id );
			if ( ! $p instanceof WP_Post || 'trash' === $p->post_status ) {
				throw new Exception( 'Background image unavailable.' );
			}
			if ( $p->post_parent ) {
				$parent = get_post( $p->post_parent );
				if ( ! $parent instanceof WP_Post || 'publish' !== $parent->post_status || '' !== $parent->post_password || ! current_user_can( 'read_post', $parent->ID ) ) {
					throw new Exception( 'Protected parent media excluded.' );
				}
			}
			$changes = array(
				'background_background' => 'classic',
				'background_image' => self::image( array( 'image_id' => $id ) ),
				'background_position' => $position,
				'background_size' => $size,
				'background_repeat' => 'no-repeat',
			);
		}
		foreach ( $changes as $key => $val ) {
			$control = self::container_control( $element, $key );
			if ( ! $control || ( is_string( $val ) && ! empty( $control['options'] ) && is_array( $control['options'] ) && ! array_key_exists( $val, $control['options'] ) ) ) {
				throw new Exception( 'Required native background control or option unavailable.' );
			}
			$node['settings'][ $key ] = $val;
		}
		return $node;
	}

	private static function container_plan( $tree, $a ) {
		list( $node, $element ) = self::container_context( $tree, $a['container_id'] );
		$patch = $a['patch'] ?? null;
		if ( ! is_array( $patch ) || ! $patch || count( $patch ) > 36 || ! is_array( $node['settings'] ?? null ) || ! empty( $node['settings']['__dynamic__'] ) || ! empty( $node['settings']['__globals__'] ) ) {
			throw new Exception( 'Container settings unavailable or use dynamic/global bindings.' );
		}
		if ( count( array_intersect( array_keys( $patch ), array( 'background', 'gradient', 'background_image' ) ) ) > 1 ) {
			throw new Exception( 'Choose exactly one background mode per patch.' );
		}
		$mapping = self::container_keys();
		foreach ( $patch as $field => $value ) {
			if ( in_array( $field, array( 'animation', 'animation_delay', 'animation_duration' ), true ) ) {
				$key = '_' . $field;
				$control = self::container_control( $element, $key );
				if ( ! $control ) {
					throw new Exception( 'Native entrance animation control unavailable.' );
				}
				if ( 'animation_delay' === $field ) {
					if ( ! is_int( $value ) || $value < 0 || $value > 2000 ) {
						throw new Exception( 'Invalid animation delay.' );
					}
				} else {
					$allowed = 'animation' === $field ? array( 'none', 'fadeIn', 'fadeInUp', 'fadeInDown', 'fadeInLeft', 'fadeInRight', 'zoomIn' ) : array( 'slow', 'normal', 'fast' );
					if ( ! in_array( $value, $allowed, true ) ) {
						throw new Exception( 'Unsupported animation setting.' );
					}
					if ( ! empty( $control['options'] ) && is_array( $control['options'] ) ) {
						$known = array_key_exists( $value, $control['options'] );
						foreach ( $control['options'] as $group ) {
							if ( is_array( $group ) && ( array_key_exists( $value, $group ) || ( isset( $group['options'] ) && is_array( $group['options'] ) && array_key_exists( $value, $group['options'] ) ) ) ) {
								$known = true;
							}
						}
						if ( ! $known ) {
							throw new Exception( 'Animation option unavailable in installed version.' );
						}
					}
				}
				$node['settings'][ $key ] = $value;
				continue;
			}
			if ( in_array( $field, array( 'gradient', 'background_image' ), true ) ) {
				$node = self::container_background_patch( $node, $element, $field, $value );
				continue;
			}
			if ( in_array( $field, array( 'hide_desktop', 'hide_tablet', 'hide_mobile' ), true ) ) {
				$control = self::container_control( $element, $field );
				if ( ! is_bool( $value ) || ! $control || 'switcher' !== ( $control['type'] ?? null ) ) {
					throw new Exception( 'Native responsive visibility switch unavailable.' );
				}
				$on = $control['return_value'] ?? 'yes';
				if ( ! is_string( $on ) || '' === $on || strlen( $on ) > 80 ) {
					throw new Exception( 'Unsupported visibility switch value.' );
				}
				$node['settings'][ $field ] = $value ? $on : '';
				continue;
			}
			if ( in_array( $field, array( 'background', 'border_color', 'border_width', 'border_radius' ), true ) ) {
				$key = 'background' === $field ? 'background_color' : $field;
				if ( ! self::container_control( $element, $key ) ) {
					throw new Exception( 'Native visual control unavailable.' );
				}
				if ( in_array( $field, array( 'background', 'border_color' ), true ) ) {
					if ( ! is_string( $value ) || ! preg_match( '/^#[a-fA-F0-9]{6}$/D', $value ) ) {
						throw new Exception( 'Invalid color.' );
					}
					if ( 'background' === $field ) {
						$mode = $node['settings']['background_background'] ?? '';
						if ( ! in_array( $mode, array( '', 'classic' ), true ) || ! empty( $node['settings']['background_image'] ) || ! self::container_control( $element, 'background_background' ) ) {
							throw new Exception( 'Existing complex background requires native editor.' );
						}
						$node['settings']['background_background'] = 'classic';
					}
					$node['settings'][ $key ] = $value;
				} else {
					if ( ! is_int( $value ) || $value < 0 || $value > ( 'border_width' === $field ? 20 : 120 ) ) {
						throw new Exception( 'Invalid border dimension.' );
					}
					if ( 'border_width' === $field && $value > 0 ) {
						$mode = $node['settings']['border_border'] ?? '';
						if ( ! in_array( $mode, array( '', 'none', 'solid' ), true ) || ! self::container_control( $element, 'border_border' ) ) {
							throw new Exception( 'Existing border style requires native editor.' );
						}
						$node['settings']['border_border'] = 'solid';
					}
					$node['settings'][ $key ] = self::dimensions( $value );
				}
				continue;
			}
			if ( ! preg_match( '/^(direction|justify|align|gap|padding|margin|width|min_height)(_tablet|_mobile)?$/D', $field, $match ) ) {
				throw new Exception( 'Unsupported container setting.' );
			}
			$base = $match[1];
			$key = $mapping[ $base ] . ( $match[2] ?? '' );
			$control = self::container_control( $element, $key );
			if ( ! $control ) {
				throw new Exception( 'Native container control unavailable.' );
			}
			if ( in_array( $base, array( 'direction', 'justify', 'align' ), true ) ) {
				$allowed = array( 'direction' => array( 'row', 'column', 'row-reverse', 'column-reverse' ), 'justify' => array( 'flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly' ), 'align' => array( 'flex-start', 'center', 'flex-end', 'stretch' ) );
				if ( ! in_array( $value, $allowed[ $base ], true ) || ( ! empty( $control['options'] ) && ! array_key_exists( $value, $control['options'] ) ) ) {
					throw new Exception( 'Native layout option unavailable.' );
				}
				$stored = $value;
			} else {
				if ( ! is_int( $value ) || $value < ( 'width' === $base ? 10 : 0 ) || $value > ( 'width' === $base ? 100 : ( 'min_height' === $base ? 1600 : 120 ) ) ) {
					throw new Exception( 'Container dimension outside supported range.' );
				}
				if ( 'width' === $base ) {
					if ( ! empty( $control['size_units'] ) && ! in_array( '%', $control['size_units'], true ) ) {
						throw new Exception( 'Percentage width unavailable.' );
					}
					$stored = array( 'unit' => '%', 'size' => $value, 'sizes' => array() );
				} elseif ( 'min_height' === $base ) {
					if ( ! empty( $control['size_units'] ) && ! in_array( 'px', $control['size_units'], true ) ) {
						throw new Exception( 'Pixel height unavailable.' );
					}
					$stored = self::slider( $value );
				} elseif ( 'gap' === $base ) {
					$stored = array( 'unit' => 'px', 'size' => $value, 'column' => (string) $value, 'row' => (string) $value, 'isLinked' => true );
				} else {
					$stored = self::dimensions( $value );
				}
			}
			$node['settings'][ $key ] = $stored;
		}
		if ( ! self::replace_node( $tree, $a['container_id'], $node ) ) {
			throw new Exception( 'Container no longer available.' );
		}
		$encoded = wp_json_encode( $tree );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > self::MAX_BYTES ) {
			throw new Exception( 'Container layout exceeds supported size.' );
		}
		return array( 'tree' => $tree, 'new_ids' => array(), 'widget_ids' => array(), 'operation' => 'update_container' );
	}

	private static function columns_plan( $tree, $a ) {
		$manager   = \Elementor\Plugin::$instance->elements_manager;
		$container = $manager->get_element_types( 'container' );
		if ( ! $container ) {
			throw new Exception( 'Native flex containers are unavailable.' );
		}
		$seen = array();
		self::walk( $tree, $seen, 0 );
		$old_ids    = $seen;
		$children   = array();
		$widget_ids = array();
		$count      = count( $a['columns'] );
		$custom     = 0;
		$sum        = 0;foreach ( $a['columns'] as $c ) {
			if ( isset( $c['width'] ) ) {
				$custom++;
				$sum += $c['width'];}
		}
		if ( $custom && ( $custom !== $count || $sum !== 100 ) ) {
			throw new Exception( 'Specify all column widths totaling 100, or omit all widths.' );
		}
		foreach ( $a['columns'] as $c ) {
			$widgets = array();foreach ( $c['widgets'] as $i ) {
				$w            = self::widget( $i, $seen );
				$widgets[]    = $w;
				$widget_ids[] = $w['id'];}
			$width = $c['width'] ?? round( 100 / $count, 3 );
			// Use native Elementor flexbox controls. Width 100% on mobile.
			$settings   = array(
				'content_width'  => 'full',
				'flex_direction' => 'column',
				'width'          => array(
					'unit'  => '%',
					'size'  => $width,
					'sizes' => array(),
				),
				'width_mobile'   => array(
					'unit'  => '%',
					'size'  => 100,
					'sizes' => array(),
				),
				'flex_shrink'    => 1,
			);
			$children[] = array(
				'id'       => self::uid( $seen ),
				'elType'   => 'container',
				'settings' => $settings,
				'elements' => $widgets,
				'isInner'  => true,
			);
		}
		$gap      = (int) ( $a['gap'] ?? 16 );
		$settings = array(
			'content_width'         => 'full',
			'flex_direction'        => 'row',
			'flex_direction_mobile' => 'column',
			'flex_gap'              => array(
				'unit'     => 'px',
				'size'     => $gap,
				'column'   => (string) $gap,
				'row'      => (string) $gap,
				'isLinked' => true,
			),
		);
		if ( isset( $a['background'] ) ) {
			$settings['background_background'] = 'classic';
			$settings['background_color']      = $a['background'];}
		if ( isset( $a['padding'] ) ) {
			$settings['padding'] = self::dimensions( $a['padding'] );
		}
		$row = array(
			'id'       => self::uid( $seen ),
			'elType'   => 'container',
			'settings' => $settings,
			'elements' => $children,
			'isInner'  => ! in_array( $a['position'], array( 'root_start', 'root_end' ), true ),
		);
		if ( $a['position'] === 'root_start' ) {
			array_unshift( $tree, $row );
		} elseif ( $a['position'] === 'root_end' ) {
			$tree[] = $row;
		} else {
			// A container can be nested in a flex container, not in a legacy column.
			$outline = array();
			self::outline( $tree, $outline );
			$byid   = array_column( $outline, null, 'id' );
			$target = $byid[ $a['anchor_id'] ?? '' ] ?? null;
			$parent = $target && $target['parent_id'] ? ( $byid[ $target['parent_id'] ] ?? null ) : null;
			if ( ! $target || ( ( in_array( $a['position'], array( 'inside_start', 'inside_end' ), true ) ? $target['type'] : ( $parent['type'] ?? '' ) ) !== 'container' ) ) {
				throw new Exception( 'For nested rows, choose a native flex container.' );
			}
			if ( ! self::insert( $tree, $a['anchor_id'], $a['position'], array( $row ), null, $seen ) ) {
				throw new Exception( 'Destination not found.' );
			}
		}
		$encoded = wp_json_encode( $tree );
		if ( ! $encoded || strlen( $encoded ) > self::MAX_BYTES ) {
			throw new Exception( 'New layout exceeds supported size.' );
		}
		return array(
			'tree'       => $tree,
			'new_ids'    => array_keys( array_diff_key( $seen, $old_ids ) ),
			'widget_ids' => $widget_ids,
			'operation'  => 'insert',
		);
	}
	private static function find_node( $nodes, $id ) {
		foreach ( $nodes as $n ) {
			if ( $n['id'] === $id ) {
				return $n;
			}
			$found = self::find_node( $n['elements'] ?? array(), $id );
			if ( $found ) {
				return $found;
			}
		}return null;
	}
	private static function replace_node( &$nodes, $id, $node ) {
		foreach ( $nodes as $i => &$n ) {
			if ( $n['id'] === $id ) {
				if ( $node === null ) {
					array_splice( $nodes, $i, 1 );
				} else {
					$nodes[ $i ] = $node;
				}
				unset( $n );
				return true;}
			if ( ! empty( $n['elements'] ) && self::replace_node( $n['elements'], $id, $node ) ) {
				unset( $n );
				return true;}
		}
		unset( $n );
		return false;
	}
	private static function editable_widget( $tree, $id ) {
		$n = self::find_node( $tree, $id );
		if ( ! $n || $n['elType'] !== 'widget' || ! empty( $n['elements'] ) ) {
			throw new Exception( 'A leaf widget is required.' );
		}
		return $n;
	}
	private static function patch_widget( $n, $patch ) {
		$type   = $n['widgetType'] ?? '';
		$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type );
		if ( ! $widget ) {
			throw new Exception( 'Widget unavailable.' );
		}
		$s = $n['settings'] ?? array();
		if ( ! is_array( $s ) ) {
			throw new Exception( 'Unsupported settings.' );
		}
		$map     = array(
			'heading'             => array(
				'text'  => 'title',
				'level' => 'header_size',
			),
			'text-editor'         => array( 'text' => 'editor' ),
			'button'              => array(
				'text'      => 'text',
				'target_id' => 'link',
			),
			'image'               => array( 'image_id' => 'image' ),
			'image-box'           => array(
				'title'     => 'title_text',
				'text'      => 'description_text',
				'image_id'  => 'image',
				'target_id' => 'link',
			),
			'icon-box'            => array(
				'title'     => 'title_text',
				'text'      => 'description_text',
				'target_id' => 'link',
			),
			'progress'            => array(
				'title' => 'title',
				'text'  => 'inner_text',
			),
			'spacer'              => array( 'height' => 'space' ),
			'mcp-shop-banner'     => array(
				'title'       => 'title',
				'text'        => 'description',
				'image_id'    => 'image',
				'target_id'   => 'target_id',
				'button_text' => 'button_text',
				'accent'      => 'accent',
			),
			'mcp-shop-products'   => array(
				'product_ids' => 'product_ids',
				'columns'     => 'columns',
				'layout'      => 'layout',
			),
			'mcp-shop-categories' => array(
				'category_ids' => 'category_ids',
				'columns'      => 'columns',
			),
		);
		$changes = array();
		foreach ( $patch as $k => $v ) {
			if ( $k === 'style' ) {
				continue;
			}
			$key = $map[ $type ][ $k ] ?? null;
			if ( ! $key || ! $widget->get_controls( $key ) ) {
				throw new Exception( 'Unsupported widget setting.' );
			}
			if ( $k === 'product_ids' || $k === 'category_ids' ) {
				$ids = $k === 'product_ids' ? WP_MCP_Elementor_Shop::product_ids( $v ) : WP_MCP_Elementor_Shop::category_ids( $v );
				if ( ! $ids || count( $ids ) !== count( $v ) ) {
					throw new Exception( 'Invalid catalog selection.' );
				}
				$value = implode( ',', $ids );
			} elseif ( $k === 'columns' ) {
				$value = (string) $v;
			} elseif ( $k === 'image_id' ) {
				$value = self::image( array( 'image_id' => $v ) );
				if ( $type === 'mcp-shop-banner' && ! WP_MCP_Elementor_Shop::media( $v ) ) {
					throw new Exception( 'Banner image must be public with descriptive ALT.' );
				}
			} elseif ( $k === 'target_id' ) {
				$value = self::link( array( 'target_id' => $v ) );
				if ( $type === 'mcp-shop-banner' ) {
					$value = $v;
				}
			} elseif ( $k === 'level' ) {
				$value = 'h' . (int) $v;
			} elseif ( $k === 'height' ) {
				$value = self::slider( (int) $v );
			} elseif ( $key === 'editor' ) {
				$value = '<p>' . nl2br( self::literal( $v ), false ) . '</p>';
			} else {
				$value = self::text( $v );
			}
			$changes[ $key ] = $value;
		}
		$changes = self::style_settings( $type, $widget, $changes, $patch['style'] ?? array() );
		if ( ! $changes ) {
			throw new Exception( 'Provide at least one supported change.' );
		}
		foreach ( $changes as $k => $v ) {
			$s[ $k ] = $v;
			// Literal updates supersede dynamic/global bindings only for the selected control.
			foreach ( array( '__dynamic__', '__globals__' ) as $group ) {
				if ( isset( $s[ $group ] ) && is_array( $s[ $group ] ) ) {
					unset( $s[ $group ][ $k ] );
					if ( ! $s[ $group ] ) {
						unset( $s[ $group ] );
					}
				}
			}
		}
		$n['settings'] = $s;
		return $n;
	}
	private static function edit_plan( $tree, $a ) {
		$seen = array();
		self::walk( $tree, $seen, 0 );
		$id      = $a['widget_id'];
		$node    = self::editable_widget( $tree, $id );
		$op      = $a['operation'];
		$new_ids = array();
		$changed = array( $id );
		if ( $op === 'update' ) {
			if ( empty( $a['patch'] ) ) {
				throw new Exception( 'Patch required.' );
			}
			$node = self::patch_widget( $node, $a['patch'] );
			self::replace_node( $tree, $id, $node );
		} elseif ( $op === 'delete' ) {
			self::replace_node( $tree, $id, null );
		} elseif ( in_array( $op, array( 'move', 'duplicate' ), true ) ) {
			$anchor = $a['anchor_id'] ?? '';
			$pos    = $a['position'] ?? '';
			if ( ! $anchor || ! in_array( $pos, array( 'inside_start', 'inside_end', 'before', 'after' ), true ) ) {
				throw new Exception( 'Destination and position required.' );
			}
			if ( $op === 'move' ) {
				if ( $anchor === $id ) {
					throw new Exception( 'Cannot move relative to itself.' );
				}
				self::replace_node( $tree, $id, null );
			} else {
				// Copy only allowlisted leaf widgets. Reject arbitrary custom code,
				// external plugins and nested/dynamic content on duplication.
				$allowed = array( 'heading', 'text-editor', 'image', 'button', 'spacer', 'divider', 'image-box', 'icon-list', 'image-gallery', 'image-carousel', 'icon-box', 'progress', 'mcp-shop-banner', 'mcp-shop-products', 'mcp-shop-categories' );
				if ( ! in_array( $node['widgetType'] ?? '', $allowed, true ) || ! empty( $node['settings']['__dynamic__'] ) || ! empty( $node['settings']['custom_css'] ) || ! empty( $node['settings']['_element_id'] ) ) {
					throw new Exception( 'Widget not eligible for safe duplication.' );
				}
				$node['id'] = self::uid( $seen );
				$new_ids[]  = $node['id'];
				$changed    = array();
				// Repeater row IDs are local to the widget, but regenerate them for clean duplication.
				foreach ( $node['settings'] as &$value ) {
					if ( is_array( $value ) && array_values( $value ) === $value ) {
						foreach ( $value as &$row ) {
							if ( is_array( $row ) && isset( $row['_id'] ) ) {
											$row['_id'] = self::uid( $seen );
							}
						}
					}
				}
				unset( $value, $row );
			}
			if ( ! self::insert( $tree, $anchor, $pos, array( $node ), null, $seen ) ) {
				throw new Exception( 'Destination not found.' );
			}
		} else {
			throw new Exception( 'Unknown operation.' );
		}
		$check = array();
		self::walk( $tree, $check, 0 );
		$encoded = wp_json_encode( $tree );
		if ( ! $encoded || strlen( $encoded ) > self::MAX_BYTES ) {
			throw new Exception( 'New layout exceeds supported size.' );
		}
		return array(
			'tree'        => $tree,
			'new_ids'     => $new_ids,
			'widget_ids'  => $op === 'delete' ? array() : array( $node['id'] ),
			'changed_ids' => $changed,
			'operation'   => $op,
		);
	}
	private static function copy_settings( $v, &$seen, $depth = 0 ) {
		if ( $depth > 24 ) {
			throw new Exception( 'Settings nesting exceeds copy limit.' );
		}
		if ( ! is_array( $v ) ) {
			return $v;
		}
		foreach ( $v as $k => &$x ) {
			if ( is_string( $k ) && in_array( $k, array( '__dynamic__', 'custom_css', '_element_id', 'custom_attributes', '_attributes' ), true ) && ! empty( $x ) ) {
				throw new Exception( 'Dynamic content, custom CSS, IDs or attributes require manual copying.' );
			}
			if ( $k === '_id' && is_string( $x ) ) {
				$x = self::uid( $seen );
				continue;}
			if ( is_array( $x ) ) {
				$x = self::copy_settings( $x, $seen, $depth + 1 );
			}
			// Reject executable shortcode/script-like values in a copy. Existing
			// page controls remain untouched; only cloned settings are checked.
			elseif ( is_string( $x ) && ( preg_match( '/<\s*(script|iframe|object|embed)\b|javascript\s*:/i', $x ) || preg_match( '/\[[a-zA-Z][a-zA-Z0-9_-]*(?:\s|\/?\])/', $x ) ) ) {
				throw new Exception( 'Executable or embedded content requires manual copying.' );
			}
		}unset( $x );
		return $v;
	}
	private static function clone_section_node( $node, &$seen, &$new, &$widgets, $depth = 0 ) {
		if ( $depth > 20 || count( $new ) >= 150 ) {
			throw new Exception( 'Section copy exceeds supported size.' );
		}
		$type    = $node['elType'] ?? '';
		$allowed = array( 'heading', 'text-editor', 'image', 'button', 'spacer', 'divider', 'image-box', 'icon-list', 'image-gallery', 'image-carousel', 'icon-box', 'progress', 'mcp-shop-banner', 'mcp-shop-products', 'mcp-shop-categories' );
		if ( ! in_array( $type, array( 'section', 'column', 'container', 'widget' ), true ) || ( $type === 'widget' && ( ! in_array( $node['widgetType'] ?? '', $allowed, true ) || ! empty( $node['elements'] ) ) ) ) {
			throw new Exception( 'Unsupported third-party, nested or atomic widget in section.' );
		}
		$node['id'] = self::uid( $seen );
		$new[]      = $node['id'];
		if ( $type === 'widget' ) {
			$widgets[] = $node['id'];
		}
		$node['settings'] = self::copy_settings( $node['settings'] ?? array(), $seen );
		$children         = array();
		foreach ( $node['elements'] ?? array() as $c ) {
			$children[] = self::clone_section_node( $c, $seen, $new, $widgets, $depth + 1 );
		}
		$node['elements'] = $children;
		return $node;
	}
	private static function library_cap() {
		if ( ! self::available() || is_multisite() || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_pages' ) ) {
			throw new Exception( 'Single-site Elementor administrator required.' );
		}
	}
	private static function library_index() {
		$r = WP_MCP_Lock::fresh_option( 'wp_mcp_section_library', array() );
		if ( ! is_array( $r ) || count( $r ) > 40 ) {
			throw new Exception( 'Invalid section library index.' );
		}
		return $r;
	}
	private static function library_load( $id, $hash ) {
		self::library_cap();
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new Exception( 'Invalid template ID.' );
		}
		$index = self::library_index();
		$r     = $index[ $id ] ?? null;
		$node  = get_option( 'wp_mcp_section_template_' . $id );
		if ( ! is_array( $r ) || ! is_array( $node ) || ! hash_equals( $r['sha256'], $hash ) || ! hash_equals( $r['sha256'], hash( 'sha256', serialize( $node ) ) ) ) {
			throw new Exception( 'Template missing or changed.' );
		}
		return array( $r, $node );
	}
	private static function library_dispatch( $n, $a ) {
		self::library_cap();
		if ( $n === 'wp_elementor_list_section_templates' ) {
			return array(
				'templates' => array_values( self::library_index() ),
				'limit'     => 40,
				'scope'     => 'private_same_site_section_snapshots',
			);
		}
		$lock = 'wp_mcp_section_library_lock';
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Library operation busy.' );
		}
		try {
			$index = self::library_index();
			if ( $n === 'wp_elementor_delete_section_template' ) {
				list($r, $node) = self::library_load( $a['template_id'], $a['template_sha256'] );
				$id             = $r['template_id'];
				unset( $index[ $id ] );
				if ( ! update_option( 'wp_mcp_section_library', $index, false ) ) {
					throw new Exception( 'Library index update failed.' );
				}
				delete_option( 'wp_mcp_section_template_' . $id );
				return array(
					'template_id'   => $id,
					'deleted'       => true,
					'pages_changed' => false,
				);
			}
			if ( $n !== 'wp_elementor_save_section_template' ) {
				throw new Exception( 'Unknown library operation.' );
			}
			if ( count( $index ) >= 40 ) {
				throw new Exception( 'Library limit reached.' );
			}
			$name = trim( sanitize_text_field( $a['name'] ) );
			if ( $name === '' || strlen( $name ) > 480 ) {
				throw new Exception( 'Template name required.' );
			}
			$category = $a['category'] ?? 'other';
			if ( ! in_array( $category, array( 'hero', 'services', 'products', 'categories', 'cta', 'faq', 'contact', 'other' ), true ) ) {
				throw new Exception( 'Unsupported template category.' );
			}
			$source = self::page( $a['source_id'] );
			if ( $source->post_password !== '' ) {
				throw new Exception( 'Protected source not eligible.' );
			}
			$raw = self::raw( $source->ID );
			if ( ! hash_equals( hash( 'sha256', $raw ), $a['source_sha256'] ) ) {
				throw new Exception( 'Source layout changed.' );
			}
			$node = null;foreach ( self::tree( $raw ) as $v ) {
				if ( $v['id'] === $a['section_id'] ) {
					$node = $v;
					break;}
			}
			if ( ! $node || ! in_array( $node['elType'], array( 'section', 'container' ), true ) ) {
				throw new Exception( 'Select an existing root section/container.' );
			}
			// Run the same supported-widget and settings validation as native
			// section copying. Store a detached, validated tree snapshot.
			$seen    = array();
			$new     = array();
			$widgets = array();
			$node    = self::clone_section_node( $node, $seen, $new, $widgets );
			if ( strlen( serialize( $node ) ) > 200000 ) {
				throw new Exception( 'Template exceeds 200 KiB.' );
			}
			$id = bin2hex( random_bytes( 16 ) );
			$r  = array(
				'template_id'       => $id,
				'name'              => $name,
				'category'          => $category,
				'source_id'         => (int) $source->ID,
				'source_section_id' => $a['section_id'],
				'sha256'            => hash( 'sha256', serialize( $node ) ),
				'elements'          => count( $new ),
				'widgets'           => count( $widgets ),
				'created'           => gmdate( 'c' ),
			);
			if ( ! add_option( 'wp_mcp_section_template_' . $id, $node, '', false ) ) {
				throw new Exception( 'Cannot save template.' );
			}
			$index[ $id ] = $r;
			if ( ! update_option( 'wp_mcp_section_library', $index, false ) ) {
				delete_option( 'wp_mcp_section_template_' . $id );
				throw new Exception( 'Cannot update library index.' );}
			return $r;
		} finally {
			WP_MCP_Lock::release( $lock );}
	}
	private static function template_plan( $tree, $a ) {
		list($r, $node)    = self::library_load( $a['template_id'], $a['template_sha256'] );
		$plan              = self::insert_cloned_section( $tree, $a, $node );
		$plan['operation'] = 'insert_section_template';
		return $plan;
	}
	private static function copy_plan( $tree, $a ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required to copy sections.' );
		}
		$source = self::page( $a['source_id'] );
		if ( $source->post_password !== '' ) {
			throw new Exception( 'Protected source not eligible.' );
		}
		$raw = self::raw( $source->ID );
		if ( ! hash_equals( hash( 'sha256', $raw ), $a['source_sha256'] ) ) {
			throw new Exception( 'Source layout changed.' );
		}
		$node = null;foreach ( self::tree( $raw ) as $n ) {
			if ( $n['id'] === $a['section_id'] ) {
				$node = $n;
				break;}
		}
		if ( ! $node || ! in_array( $node['elType'], array( 'section', 'container' ), true ) ) {
			throw new Exception( 'Select an existing root section/container.' );
		}
		return self::insert_cloned_section( $tree, $a, $node );
	}
	private static function insert_cloned_section( $tree, $a, $node ) {
		$seen = array();
		self::walk( $tree, $seen, 0 );
		$new     = array();
		$widgets = array();
		$copy    = self::clone_section_node( $node, $seen, $new, $widgets );
		if ( $a['position'] === 'root_start' ) {
			array_unshift( $tree, $copy );
		} elseif ( $a['position'] === 'root_end' ) {
			$tree[] = $copy;
		} else {
			throw new Exception( 'Unsupported position.' );
		}
		$check = array();
		self::walk( $tree, $check, 0 );
		$encoded = wp_json_encode( $tree );
		if ( ! $encoded || strlen( $encoded ) > self::MAX_BYTES ) {
			throw new Exception( 'Destination layout too large.' );
		}
		return array(
			'tree'       => $tree,
			'new_ids'    => $new,
			'widget_ids' => $widgets,
			'operation'  => 'copy_section',
		);
	}
	private static function document( $id ) {
		$doc = \Elementor\Plugin::$instance->documents->get( $id );
		if ( ! is_object( $doc ) || ! is_callable( array( $doc, 'save' ) ) || ! is_callable( array( $doc, 'is_editable_by_current_user' ) ) || ! $doc->is_editable_by_current_user() ) {
			throw new Exception( 'Elementor document is not editable.' );
		}
		return $doc;
	}
	private static function normalize( $v ) {
		if ( is_object( $v ) ) {
			$v = (array) $v;
		}
		if ( ! is_array( $v ) ) {
			return $v;
		}
		if ( array_values( $v ) !== $v ) {
			ksort( $v );
		}
		foreach ( $v as &$x ) {
			$x = self::normalize( $x );
		}
		unset( $x );
		return $v;
	}
	private static function without( $nodes, $ids ) {
		$out = array();foreach ( $nodes as $n ) {
			if ( isset( $ids[ $n['id'] ] ) ) {
				continue;
			}
			if ( isset( $n['elements'] ) ) {
				$n['elements'] = self::without( $n['elements'], $ids );
			}
			$out[] = $n;
		}return $out;
	}
	private static function topology( $nodes ) {
		$out = array();foreach ( $nodes as $n ) {
			$out[] = array(
				'id'       => $n['id'],
				'type'     => $n['elType'],
				'widget'   => $n['widgetType'] ?? null,
				'elements' => self::topology( $n['elements'] ?? array() ),
			);
		}
		return $out;
	}
	private static function save( $id, $tree ) {
		$p = self::page( $id );
		$is_template = 'elementor_library' === $p->post_type;
		$before = $is_template ? self::pro_assignment_fingerprint( $id ) : null;
		$doc = self::document( $id );
		if ( ! $doc->save( array( 'elements' => $tree ) ) ) {
			throw new Exception( 'Elementor refused the save.' );
		}
		if ( $is_template ) {
			clean_post_cache( $id );
			wp_cache_delete( $id, 'post_meta' );
			if ( ! hash_equals( $before, self::pro_assignment_fingerprint( $id ) ) ) {
				throw new Exception( 'Pro template activation settings changed; inspect before retrying.' );
			}
		}
		return self::raw( $id );
	}
	public static function validate_checkpoint( $id, $raw ) {
		self::page( $id );
		self::document( $id );
		self::tree( $raw );}
	public static function restore_checkpoint( $id, $raw ) {
		self::validate_checkpoint( $id, $raw );
		$saved = self::save( $id, self::tree( $raw ) );
		if ( self::normalize( self::tree( $saved ) ) !== self::normalize( self::tree( $raw ) ) ) {
			throw new Exception( 'Elementor checkpoint readback differs.' );
		}
	}
	private static function verified_save( $id, $before, $plan, $status ) {
		if ( get_post_meta( $id, '_elementor_data', true ) ) {
			WP_MCP_Content_Recovery::capture( $id, 'before_elementor_save' );
		}
		$old     = self::tree( $before );
		$actual  = self::save( $id, $plan['tree'] );
		$saved   = self::tree( $actual );
		$reduced = self::without( $saved, array_fill_keys( $plan['new_ids'], true ) );
		$valid   = self::topology( $saved ) === self::topology( $plan['tree'] );
		if ( isset( $plan['operation'] ) && $plan['operation'] !== 'insert' ) {
			// Compare the entire expected tree, including changed settings and order.
			// Normalize object-vs-array serialization, but do not ignore other edits.
			$valid = $valid && self::normalize( $saved ) === self::normalize( $plan['tree'] );
		} else {
			$valid = $valid && self::normalize( $reduced ) === self::normalize( $old );
		}
		if ( get_post_status( $id ) !== $status || ! $valid ) {
			throw new Exception( 'Elementor normalized or changed layout; verification failed.' );
		}
		return $actual;
	}
	private static function locked( $id, $callback ) {
		$key = 'wp_mcp_builder_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Another MCP edit is active.' );
		}
		try {
			require_once ABSPATH . 'wp-admin/includes/post.php';
			if ( wp_check_post_lock( $id ) ) {
				throw new Exception( 'Page is currently open for editing by another user.' );
			}
			return $callback();
		} finally {
			WP_MCP_Lock::release( $key );}
	}
	private static function key( $id ) {
		return 'wp_mcp_elementor_proposal_' . $id;}
	private static function load( $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new Exception( 'Invalid proposal.' );
		}
		$r = WP_MCP_Lock::fresh_option( self::key( $id ) );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() ) {
			throw new Exception( 'Proposal unavailable.' );
		}
		self::page( $r['page'] );
		return $r;
	}
	private static function summary( $r ) {
		return array(
			'proposal_id'  => $r['id'],
			'page_id'      => $r['page'],
			'draft_id'     => $r['draft'],
			'state'        => $r['state'] === 'pending' && $r['expires'] < time() ? 'expired' : $r['state'],
			'widget_ids'   => $r['widget_ids'],
			'operation'    => $r['operation'] ?? 'insert',
			'review_url'   => admin_url( 'options-general.php?page=wp-mcp-elementor-review&proposal_id=' . $r['id'] ),
			'edit_url'     => admin_url( 'post.php?post=' . $r['draft'] . '&action=elementor' ),
			'preview_url'  => get_preview_post_link( $r['draft'] ),
			'live_changed' => $r['state'] === 'applied',
		);
	}
	private static function fingerprint( $id ) {
		$p = get_post( $id );
		if ( ! $p ) {
			throw new Exception( 'Page unavailable.' );
		}
		return hash(
			'sha256',
			serialize(
				array(
					$p->post_title,
					$p->post_content,
					$p->post_excerpt,
					$p->post_status,
					$p->post_name,
					$p->post_parent,
					$p->post_password,
					get_post_meta( $id, '_elementor_page_settings', true ),

					get_post_meta( $id, '_wp_page_template', true ),

					get_post_meta( $id, '_thumbnail_id', true ),

					self::raw( $id ),
				)
			)
		);
	}
	private static function make_preview( $p, $plan, $raw ) {
		if ( ! current_user_can( 'publish_pages' ) || ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator publishing permission required for live proposals.' );
		}
		$draft = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $p->post_title . ' — MCP preview',
					'post_author'  => get_current_user_id(),
					'post_content' => $p->post_content,
					'post_excerpt' => $p->post_excerpt,
				)
			),
			true
		);
		if ( is_wp_error( $draft ) ) {
			throw new Exception( 'Draft creation failed.' );
		}
		try {
			foreach ( array( '_elementor_page_settings', '_wp_page_template', '_thumbnail_id' ) as $key ) {
				if ( metadata_exists( 'post', $p->ID, $key ) ) {
					update_post_meta( $draft, $key, wp_slash( get_post_meta( $p->ID, $key, true ) ) );
				}
			}
			$doc = self::document( $draft );
			$doc->set_is_built_with_elementor( true );
			$preview = self::verified_save( $draft, $raw, $plan, 'draft' );
			$id      = bin2hex( random_bytes( 16 ) );$r = array(
				'id'                  => $id,
				'uid'                 => get_current_user_id(),
				'page'                => (int) $p->ID,
				'draft'               => $draft,
				'before'              => $raw,
				'source_fingerprint'  => self::fingerprint( $p->ID ),
				'preview_fingerprint' => self::fingerprint( $draft ),
				'preview_hash'        => hash( 'sha256', $preview ),
				'after'               => $plan['tree'],
				'new_ids'             => $plan['new_ids'],
				'widget_ids'          => $plan['widget_ids'],
				'operation'           => $plan['operation'] ?? 'insert',
				'state'               => 'pending',
				'expires'             => time() + 3600,
			);
			if ( ! add_option( self::key( $id ), $r, '', false ) ) {
				throw new Exception( 'Could not persist proposal.' );
			}
			return self::summary( $r );
		} catch ( Throwable $e ) {
			wp_trash_post( $draft );
			throw $e;}
	}
	public static function dispatch( $n, $a ) {
		if ( in_array( $n, array( 'wp_elementor_list_section_templates', 'wp_elementor_save_section_template', 'wp_elementor_delete_section_template' ), true ) ) {
			return self::library_dispatch( $n, $a );
		}
		if ( $n === 'wp_elementor_shop_status' ) {
			return WP_MCP_Elementor_Shop::theme_status();
		}
		if ( $n === 'wp_elementor_widget_options' ) {
			return self::widget_options();
		}
		if ( $n === 'wp_elementor_get_proposal' ) {
			return self::summary( self::load( $a['proposal_id'] ) );
		}
		$p    = self::page( $a['id'] );
		$id   = (int) $p->ID;
		$raw  = self::raw( $id );
		$tree = self::tree( $raw );
		if ( $n === 'wp_elementor_outline' ) {
			$rows = array();
			self::outline( $tree, $rows );
			return array(
				'id'                => $id,
				'status'            => $p->post_status,
				'layout_sha256'     => hash( 'sha256', $raw ),
				'total'             => count( $rows ),
				'elements'          => array_slice( $rows, $a['offset'] ?? 0, $a['limit'] ?? 100 ),
				'elementor_version' => ELEMENTOR_VERSION,
				'document_post_type' => $p->post_type,
				'template_assignment_editable' => false,
			);
		}
		if ( 'wp_elementor_get_container' === $n ) {
			return array( 'id' => $id, 'layout_sha256' => hash( 'sha256', $raw ) ) + self::container_info( $tree, $a['container_id'] );
		}
		if ( $n === 'wp_elementor_get_widget' ) {
			$node = self::editable_widget( $tree, $a['widget_id'] );
			if ( strlen( wp_json_encode( $node ) ) > 100000 ) {
				throw new Exception( 'Widget settings too large.' );
			}
			return array(
				'id'            => $id,
				'layout_sha256' => hash( 'sha256', $raw ),
				'widget'        => $node,
			);
		}
		if ( ! in_array( $n, array( 'wp_elementor_insert_widgets', 'wp_elementor_edit_widget', 'wp_elementor_insert_columns', 'wp_elementor_copy_section', 'wp_elementor_insert_section_template', 'wp_elementor_edit_container', 'wp_elementor_restructure_container' ), true ) ) {
			throw new Exception( 'Unknown Elementor tool.' );
		}
		return self::locked(
			$id,
			function () use ( $id, $a, $n ) {
				$p   = self::page( $id );
				$raw = self::raw( $id );
				if ( ! hash_equals( hash( 'sha256', $raw ), $a['expected_sha256'] ) ) {
					throw new Exception( 'Page layout changed. Read the outline again.' );
				}
				$plan = $n === 'wp_elementor_restructure_container' ? self::restructure_container_plan( self::tree( $raw ), $a ) : ( $n === 'wp_elementor_edit_container' ? self::container_plan( self::tree( $raw ), $a ) : ( $n === 'wp_elementor_insert_section_template' ? self::template_plan( self::tree( $raw ), $a ) : ( $n === 'wp_elementor_copy_section' ? self::copy_plan( self::tree( $raw ), $a ) : ( $n === 'wp_elementor_edit_widget' ? self::edit_plan( self::tree( $raw ), $a ) : ( $n === 'wp_elementor_insert_columns' ? self::columns_plan( self::tree( $raw ), $a ) : self::plan( self::tree( $raw ), $a ) ) ) ) ) );
				if ( $p->post_status === 'publish' ) {
					return self::make_preview( $p, $plan, $raw );
				}
				try {
					$saved = self::verified_save( $id, $raw, $plan, 'draft' );} catch ( Throwable $e ) {
					// Native save may already have written data; attempt restoration.
					try {
						self::save( $id, self::tree( $raw ) );} catch ( Throwable $restore ) {
							throw new Exception( 'Draft save and restoration failed; inspect Elementor revisions.' );}
						throw new Exception( 'Draft save rejected; restoration attempted.' );
					}
					return array(
						'id'            => $id,
						'state'         => 'draft_updated',
						'operation'     => $plan['operation'] ?? 'insert',
						'widget_ids'    => $plan['widget_ids'],
						'layout_sha256' => hash( 'sha256', $saved ),
						'edit_url'      => admin_url( 'post.php?post=' . $id . '&action=elementor' ),
						'preview_url'   => get_preview_post_link( $id ),
					);
			}
		);
	}
	public static function menu() {
		add_options_page( 'MCP Elementor Review', 'MCP بررسی المنتور', 'manage_options', 'wp-mcp-elementor-review', array( __CLASS__, 'review_page' ) );}
	public static function review_page() {
		try {
			$r = self::load( isset( $_GET['proposal_id'] ) && is_string( $_GET['proposal_id'] ) ? wp_unslash( $_GET['proposal_id'] ) : '' );
			if ( ! current_user_can( 'manage_options' ) ) {
				throw new Exception( 'Permission denied.' );
			}
		} catch ( Throwable $e ) {
			echo '<div class="wrap"><h1>MCP Elementor Review</h1><p>Open the review URL returned by MCP.</p></div>';
			return;}
			$s = self::summary( $r );
			echo '<div class="wrap" dir="rtl"><h1>بررسی تغییرات المنتور</h1><p>صفحه اصلی: ' . esc_html( get_the_title( $r['page'] ) ) . ' — ' . esc_html( $s['state'] ) . '</p><p><a href="' . esc_url( $s['preview_url'] ) . '" target="_blank" rel="noopener">مشاهده نسخه پیش‌نویس</a> | <a href="' . esc_url( $s['edit_url'] ) . '">باز کردن در المنتور</a></p>';
		if ( in_array( $s['state'], array( 'pending', 'applied' ), true ) ) {
			echo '<p>انتشار تنها در صورت یکسان بودن هش صفحه اصلی و پیش‌نویس انجام می‌شود. در صورت تغییر دستی پیش‌نویس، پیشنهاد جدید بسازید.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_elementor_review"><input type="hidden" name="id" value="' . esc_attr( $r['id'] ) . '">';
			wp_nonce_field( 'mcp_elementor_' . $r['id'] );
			WP_MCP_Step_Up::field();
			if ( $s['state'] === 'pending' ) {
				echo '<button class="button button-primary" name="decision" value="apply">تأیید اعمال روی صفحه اصلی</button> <button class="button" name="decision" value="deny">رد</button>';
			} else {
				echo '<button class="button" name="decision" value="rollback">بازگردانی چیدمان پیشین</button>';
			}
			echo '</form>';
		}echo '</div>';
	}
	public static function review() {
		try {
			if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
				throw new Exception( 'Permission denied.' );
			}
			$r = self::load( isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? wp_unslash( $_POST['id'] ) : '' );
			check_admin_referer( 'mcp_elementor_' . $r['id'] );
			$decision = isset( $_POST['decision'] ) && is_string( $_POST['decision'] ) ? wp_unslash( $_POST['decision'] ) : '';
			if ( ! in_array( $decision, array( 'apply', 'deny', 'rollback' ), true ) ) {
				throw new Exception( 'Invalid decision.' );
			}
			if ( 'deny' !== $decision ) {
				WP_MCP_Step_Up::require_code();
			}
			self::decide( $r['id'], $decision );
			WP_MCP_Admin_Tools::log( 'elementor_browser_review', true );
			wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-elementor-review&proposal_id=' . $r['id'] ) );
			exit;
		} catch ( Throwable $e ) {
			wp_die( esc_html( WP_MCP_Public_Error::message( $e ) ), '', array( 'response' => 409 ) );}
	}
	private static function decide( $proposal_id, $decision ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
			throw new Exception( 'Permission denied.' );
		}
		$r = self::load( $proposal_id );
		return self::locked(
			$r['page'],
			function () use ( $r, $decision ) {
				$r  = self::load( $r['id'] );
				$id = $r['page'];
				$p  = self::page( $id );
				if ( $p->post_status !== 'publish' ) {
					throw new Exception( 'Source status changed.' );
				}
				$current   = self::raw( $id );
				$before    = $r;
				$executing = null;
				if ( $r['state'] === 'pending' && $r['expires'] >= time() ) {
					if ( $decision === 'deny' ) {
						$r['state'] = 'denied';
					} elseif ( $decision === 'apply' ) {
						if ( empty( $r['source_fingerprint'] ) || empty( $r['preview_fingerprint'] ) || ! hash_equals( $r['source_fingerprint'], self::fingerprint( $id ) ) || ! hash_equals( $r['preview_fingerprint'], self::fingerprint( $r['draft'] ) ) || ! hash_equals( hash( 'sha256', $r['before'] ), hash( 'sha256', $current ) ) || get_post_status( $r['draft'] ) !== 'draft' || ! hash_equals( $r['preview_hash'], hash( 'sha256', self::raw( $r['draft'] ) ) ) ) {
							throw new Exception( 'Source or preview changed; create a new proposal.' );
						}
						$r['state'] = 'executing';
						WP_MCP_Lock::transition( self::key( $r['id'] ), $before, $r );
						$executing = $r;
						try {
							$saved = self::verified_save(
								$id,
								$current,
								array(
									'tree'      => $r['after'],
									'new_ids'   => $r['new_ids'],
									'operation' => $r['operation'] ?? 'insert',
								),
								'publish'
							);} catch ( Throwable $e ) {
							try {
								self::save( $id, self::tree( $current ) );} catch ( Throwable $restore ) {
								throw new Exception( 'Save and recovery failed; inspect Elementor revisions.' );
								}throw new Exception( 'Save rejected; restoration attempted.' );}
							$r['applied_hash']        = hash( 'sha256', $saved );
							$r['applied_fingerprint'] = self::fingerprint( $id );
							$r['state']               = 'applied';
							$r['expires']             = time() + 30 * DAY_IN_SECONDS;
					} else {
						throw new Exception( 'Invalid decision.' );
					}
				} elseif ( $r['state'] === 'applied' && $decision === 'rollback' && $r['expires'] >= time() ) {
					if ( empty( $r['applied_fingerprint'] ) || ! hash_equals( $r['applied_fingerprint'], self::fingerprint( $id ) ) || ! hash_equals( $r['applied_hash'], hash( 'sha256', $current ) ) ) {
						throw new Exception( 'Page changed since publication; manual merge required.' );
					}
					$r['state'] = 'executing';
					WP_MCP_Lock::transition( self::key( $r['id'] ), $before, $r );
					$executing = $r;
					$saved     = self::save( $id, self::tree( $r['before'] ) );
					if ( self::normalize( self::tree( $saved ) ) !== self::normalize( self::tree( $r['before'] ) ) || get_post_status( $id ) !== 'publish' ) {
						throw new Exception( 'Restore verification failed; inspect page.' );
					}
					$r['state'] = 'rolled_back';
				} else {
					throw new Exception( 'Proposal expired or already handled.' );
				}
				WP_MCP_Lock::transition( self::key( $r['id'] ), $executing ?? $before, $r );
				return self::summary( $r );
			}
		);
	}
	public static function cleanup() {
		global $wpdb;
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500", $wpdb->esc_like( 'wp_mcp_elementor_proposal_' ) . '%' ) );
		foreach ( $keys as $k ) {
			$r = WP_MCP_Lock::fresh_option( $k );
			if ( ! is_array( $r ) || empty( $r['page'] ) ) {
				continue;
			}
			$lock = 'wp_mcp_builder_lock_' . (int) $r['page'];
			if ( ! WP_MCP_Lock::acquire( $lock ) ) {
				continue;
			}try {
						$r = WP_MCP_Lock::fresh_option( $k );
				if ( is_array( $r ) && in_array( $r['state'] ?? '', array( 'pending', 'denied', 'applied', 'rolled_back' ), true ) && ( $r['expires'] ?? 0 ) < time() - DAY_IN_SECONDS ) {
					delete_option( $k );
				}
			} finally {
				WP_MCP_Lock::release( $lock );}
		}
	}
}
