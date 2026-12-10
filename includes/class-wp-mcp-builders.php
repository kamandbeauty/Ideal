<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Narrow native builder support: safe editable widgets/blocks, draft first. */
final class WP_MCP_Builders {
	public static function definitions() {
		$id    = array(
			'type'    => 'integer',
			'minimum' => 1,
		);$txt = array(
			'type'      => 'string',
			'maxLength' => 12000,
		);
		$item  = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'kind'      => array(
					'type' => 'string',
					'enum' => array( 'heading', 'paragraph', 'image', 'button', 'spacer', 'divider' ),
				),
				'text'      => $txt,
				'level'     => array(
					'type' => 'integer',
					'enum' => array( 2, 3, 4 ),
				),
				'image_id'  => $id,
				'alt'       => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
				'target_id' => $id,
				'height'    => array(
					'type'    => 'integer',
					'minimum' => 8,
					'maximum' => 120,
				),
			),
			'required'             => array( 'kind' ),
		);
		$props = array(
			'title' => array(
				'type'      => 'string',
				'maxLength' => 200,
			),
			'items' => array(
				'type'     => 'array',
				'minItems' => 1,
				'maxItems' => 60,
				'items'    => $item,
			),
		);
		$out   = array(
			array( 'wp_get_gutenberg_tree', 'Inspect native Gutenberg block paths and exact draft checksum, including nested blocks up to eight levels.', array(
				'type' => 'object', 'additionalProperties' => false,
				'properties' => array( 'id' => $id ), 'required' => array( 'id' ),
			), true ),
			array( 'wp_replace_gutenberg_nested_block', 'Replace one supported nested leaf in a native group, column, cover or gallery draft without altering surrounding wrapper markup or sibling blocks.', array(
				'type' => 'object', 'additionalProperties' => false,
				'properties' => array(
					'id' => $id,
					'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
					'path' => array( 'type' => 'array', 'minItems' => 2, 'maxItems' => 8, 'items' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 299 ) ),
					'item' => $item,
				), 'required' => array( 'id', 'expected_sha256', 'path', 'item' ),
			), false ),
			array( 'wp_get_gutenberg_outline', 'Read bounded top-level native Gutenberg block positions and exact document checksum for an editable draft.', array(
				'type' => 'object', 'additionalProperties' => false,
				'properties' => array( 'id' => $id ), 'required' => array( 'id' ),
			), true ),
			array( 'wp_edit_gutenberg_block', 'Replace, remove or move one supported top-level native Gutenberg block in a draft. Exact document checksum required; preserve other blocks and capture recovery point.', array(
				'type' => 'object', 'additionalProperties' => false,
				'properties' => array(
					'id' => $id,
					'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
					'index' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 299 ),
					'action' => array( 'type' => 'string', 'enum' => array( 'replace', 'remove', 'move' ) ),
					'item' => $item,
					'destination' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 299 ),
				), 'required' => array( 'id', 'expected_sha256', 'index', 'action' ),
			), false ),
			array(
				'wp_append_gutenberg_gallery',
				'Append an editable core gallery block with 2–20 selected media IDs to a native Gutenberg draft. Uses exact content checksum, checkpoint and native save verification.',
				array(
					'type' => 'object',
					'additionalProperties' => false,
					'properties' => array(
						'id' => $id,
						'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
						'image_ids' => array( 'type' => 'array', 'minItems' => 2, 'maxItems' => 20, 'uniqueItems' => true, 'items' => $id ),
						'columns' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 6 ),
						'crop' => array( 'type' => 'boolean' ),
					),
					'required' => array( 'id', 'expected_sha256', 'image_ids' ),
				),
				false,
			),
			array( 'wp_builder_status', 'Identify supported native page builders and theme types.', array( 'type' => 'object' ), true ),
			array(
				'wp_create_gutenberg_page',
				'Create draft editable Gutenberg page with native core blocks.',
				array(
					'type'       => 'object',
					'properties' => $props,
					'required'   => array( 'title', 'items' ),
				),
				false,
			),
			array(
				'wp_get_page_builder',
				'Inspect a page builder type and bounded native layout information.',
				array(
					'type'       => 'object',
					'properties' => array( 'id' => $id ),
					'required'   => array( 'id' ),
				),
				true,
			),
		);
		$edit  = array(
			'id'              => $id,
			'expected_sha256' => array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			),
			'items'           => $props['items'],
		);
		$out[] = array(
			'wp_append_gutenberg_blocks',
			'Append native blocks to an existing Gutenberg draft after matching its content hash. Never replace existing blocks.',
			array(
				'type'                 => 'object',
				'properties'           => $edit,
				'required'             => array( 'id', 'expected_sha256', 'items' ),
				'additionalProperties' => false,
			),
			false,
		);
		if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) ) {
			$out[] = array(
				'wp_create_elementor_page',
				'Create draft Elementor page using native editable widgets, not HTML widget.',
				array(
					'type'       => 'object',
					'properties' => $props,
					'required'   => array( 'title', 'items' ),
				),
				false,
			);
			$out[] = array(
				'wp_append_elementor_widgets',
				'Append native classic Elementor sections to an existing Elementor draft after matching its layout hash. Existing elements remain intact.',
				array(
					'type'                 => 'object',
					'properties'           => $edit,
					'required'             => array( 'id', 'expected_sha256', 'items' ),
					'additionalProperties' => false,
				),
				false,
			);
			$out[] = array( 'wp_list_elementor_widgets', 'List registered Elementor widget names and titles.', array( 'type' => 'object' ), true );
		}
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) && class_exists( '\Elementor\Plugin' ) && did_action( 'elementor/loaded' ) ) {
			$out[] = array(
				'wp_elementor_pro_document_types',
				'Discover supported Theme Builder and popup document types registered by the installed Elementor Pro version. No writes.',
				array( 'type' => 'object', 'properties' => array(), 'additionalProperties' => false ),
				true,
			);
			$out[] = array(
				'wp_get_elementor_pro_display_settings',
				'Inspect stored native display condition paths and popup trigger/timing flags for one authorized template. Read only; does not determine actual frontend assignment.',
				array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array( 'id' => $id ), 'required' => array( 'id' ) ),
				true,
			);
			$out[] = array(
				'wp_list_elementor_pro_templates',
				'List authorized Elementor library templates and registered native types, bounded by page. No template assignment changes.',
				array(
					'type' => 'object',
					'additionalProperties' => false,
					'properties' => array(
						'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
						'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
						'status' => array( 'type' => 'string', 'enum' => array( 'draft', 'publish' ) ),
					),
				),
				true,
			);
			$out[] = array(
				'wp_create_elementor_theme_part',
				'Create a draft Elementor Pro header, footer, single, archive, product, product archive or popup document when the exact native document type is registered. No display conditions, triggers or live assignment.',
				array(
					'type'       => 'object',
					'properties' => array_merge(
						$props,
						array(
							'part' => array(
								'type' => 'string',
								'enum' => array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'product', 'product-archive', 'popup', 'error-404', 'search-results' ),
							),
						)
					),
					'required'   => array( 'title', 'items', 'part' ),
				),
				false,
			);
		}
		if ( defined( 'WPB_VC_VERSION' ) && shortcode_exists( 'vc_row' ) && shortcode_exists( 'vc_column' ) && shortcode_exists( 'vc_column_text' ) ) {
			$out[] = array(
				'wp_create_wpbakery_page',
				'Create a draft using native WPBakery rows, columns, text and optional images.',
				array(
					'type'       => 'object',
					'properties' => $props,
					'required'   => array( 'title', 'items' ),
				),
				false,
			);
		}
		if ( self::divi4_available() ) {
			$out[] = array(
				'wp_create_divi4_page',
				'Create a native editable Divi 4 shortcode draft. Only verified Divi 4 installations; does not migrate Divi 5.',
				array(
					'type'                 => 'object',
					'properties'           => $props,
					'required'             => array( 'title', 'items' ),
					'additionalProperties' => false,
				),
				false,
			);
		}
		return $out;
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}return null;}
	private static function cap( $c, $id = null ) {
		if ( ! ( $id === null ? current_user_can( $c ) : current_user_can( $c, $id ) ) ) {
			throw new Exception( 'Permission denied.' );
		}}
	private static function page( $id ) {
		$p = get_post( $id );
		if ( ! $p || $p->post_type !== 'page' ) {
			throw new Exception( 'Page required.' );
		}self::cap( 'edit_post', $id );
		return $p;}
	private static function img( $i ) {
		$id = (int) ( $i['image_id'] ?? 0 );
		$p  = get_post( $id );
		if ( ! $p || $p->post_type !== 'attachment' || ! wp_attachment_is_image( $id ) ) {
			throw new Exception( 'Invalid image ID.' );
		}
		self::cap( 'read_post', $id );
		if ( $p->post_parent ) {
			self::cap( 'read_post', $p->post_parent );
		}
		$alt = sanitize_text_field( $i['alt'] ?? get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		if ( $alt === '' ) {
			throw new Exception( 'Image ALT required.' );
		}
		return array(
			'id'  => $id,
			'url' => wp_get_attachment_url( $id ),
			'alt' => $alt,
		);
	}
	private static function url( $i ) {
		$p = get_post( (int) ( $i['target_id'] ?? 0 ) );
		if ( ! $p || ! is_post_publicly_viewable( $p ) || $p->post_status !== 'publish' || $p->post_password !== '' ) {
			throw new Exception( 'Public target required.' );
		}
		return get_permalink( $p );
	}
	private static function block( $name, $attrs, $html, $children = array(), $parts = null ) {
		return array(
			'blockName'    => 'core/' . $name,
			'attrs'        => $attrs,
			'innerBlocks'  => $children,
			'innerHTML'    => $html,
			'innerContent' => $parts ?? array( $html ),
		);
	}
	private static function gutenberg( $items ) {
		$blocks = array();
		foreach ( $items as $i ) {
			$t     = esc_html( $i['text'] ?? '' );
			$level = (int) ( $i['level'] ?? 2 );
			switch ( $i['kind'] ) {
				case 'heading':
					$blocks[] = self::block( 'heading', array( 'level' => $level ), '<h' . $level . ' class="wp-block-heading">' . $t . '</h' . $level . '>' );
					break;
				case 'paragraph':
					$blocks[] = self::block( 'paragraph', array(), '<p>' . $t . '</p>' );
					break;
				case 'image':
					$m = self::img( $i );$blocks[] = self::block(
						'image',
						array(
							'id'              => $m['id'],
							'sizeSlug'        => 'full',
							'linkDestination' => 'none',
						),
						'<figure class="wp-block-image size-full"><img src="' . esc_url( $m['url'] ) . '" alt="' . esc_attr( $m['alt'] ) . '" class="wp-image-' . $m['id'] . '"/></figure>'
					);
					break;
				case 'button':
					$b        = self::block( 'button', array(), '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( self::url( $i ) ) . '">' . $t . '</a></div>' );
					$blocks[] = self::block( 'buttons', array(), '<div class="wp-block-buttons"></div>', array( $b ), array( '<div class="wp-block-buttons">', null, '</div>' ) );
					break;
				case 'spacer':
					$h        = (int) ( $i['height'] ?? 24 ) . 'px';
					$blocks[] = self::block( 'spacer', array( 'height' => $h ), '<div style="height:' . $h . '" aria-hidden="true" class="wp-block-spacer"></div>' );
					break;
				case 'divider':
					$blocks[] = self::block( 'separator', array(), '<hr class="wp-block-separator has-alpha-channel-opacity"/>' );
					break;
			}
		}
		return serialize_blocks( $blocks );
	}
	private static function uid() {
		return substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 8 );}
	private static function elementor( $items ) {
		$widgets = array();
		foreach ( $items as $i ) {
			$t        = sanitize_text_field( $i['text'] ?? '' );
			$settings = array();
			$type     = '';
			switch ( $i['kind'] ) {
				case 'heading':
					$type = 'heading';$settings = array(
						'title'       => $t,
						'header_size' => 'h' . (int) ( $i['level'] ?? 2 ),
					);
					break;
				case 'paragraph':
					$type     = 'text-editor';
					$settings = array( 'editor' => '<p>' . esc_html( $i['text'] ?? '' ) . '</p>' );
					break;
				case 'image':
					$type = 'image';
					$m    = self::img( $i );
					if ( get_post_meta( $m['id'], '_wp_attachment_image_alt', true ) !== $m['alt'] ) {
						throw new Exception( 'Set media ALT via wp_update_image first.' );
					}$settings = array(
						'image'      => array(
							'id'  => $m['id'],
							'url' => $m['url'],
						),
						'image_size' => 'large',
					);
					break;
				case 'button':
					$type = 'button';$settings = array(
						'text' => $t,
						'link' => array(
							'url'         => self::url( $i ),
							'is_external' => '',
							'nofollow'    => '',
						),
					);
					break;
				case 'spacer':
					$type = 'spacer';$settings = array(
						'space' => array(
							'unit'  => 'px',
							'size'  => (int) ( $i['height'] ?? 24 ),
							'sizes' => array(),
						),
					);
					break;
				case 'divider':
					$type = 'divider';
					break;
			}
			if ( ! \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type ) ) {
				throw new Exception( 'Widget not installed.' );
			}
			$widgets[] = array(
				'id'         => self::uid(),
				'elType'     => 'widget',
				'widgetType' => $type,
				'settings'   => $settings ?: (object) array(),
				'elements'   => array(),
				'isInner'    => false,
			);
		}
		return array(
			array(
				'id'       => self::uid(),
				'elType'   => 'section',
				'settings' => array( 'layout' => 'boxed' ),
				'isInner'  => false,
				'elements' => array(
					array(
						'id'       => self::uid(),
						'elType'   => 'column',
						'settings' => array( '_column_size' => 100 ),
						'isInner'  => false,
						'elements' => $widgets,
					),
				),
			),
		);
	}
	private static function wpbakery( $items ) {
		$body = '';
		foreach ( $items as $i ) {
			$t = esc_html( $i['text'] ?? '' );
			// Literal brackets must never turn user text into arbitrary nested shortcodes.
			$t = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $t );
			switch ( $i['kind'] ) {
				case 'heading':
					$n     = (int) ( $i['level'] ?? 2 );
					$body .= '[vc_column_text]<h' . $n . '>' . $t . '</h' . $n . '>[/vc_column_text]';
					break;
				case 'paragraph':
					$body .= '[vc_column_text]<p>' . $t . '</p>[/vc_column_text]';
					break;
				case 'image':
					if ( ! shortcode_exists( 'vc_single_image' ) ) {
						throw new Exception( 'Native image element unavailable.' );
					}
					$m = self::img( $i );
					if ( get_post_meta( $m['id'], '_wp_attachment_image_alt', true ) !== $m['alt'] ) {
						throw new Exception( 'Set media ALT first.' );
					}
					$body .= '[vc_single_image image="' . (int) $m['id'] . '" img_size="large"]';
					break;
				case 'button':
					$body .= '[vc_column_text]<p><a href="' . esc_url( self::url( $i ) ) . '">' . $t . '</a></p>[/vc_column_text]';
					break;
				case 'spacer':
					if ( ! shortcode_exists( 'vc_empty_space' ) ) {
						throw new Exception( 'Native spacer unavailable.' );
					}
					$body .= '[vc_empty_space height="' . (int) ( $i['height'] ?? 24 ) . 'px"]';
					break;
				case 'divider':
					if ( ! shortcode_exists( 'vc_separator' ) ) {
						throw new Exception( 'Native separator unavailable.' );
					}
					$body .= '[vc_separator]';
					break;
			}
		}
		return '[vc_row][vc_column]' . $body . '[/vc_column][/vc_row]';
	}
	private static function divi4_available() {
		// Divi 5 stores different data and may register legacy shortcodes.
		return defined( 'ET_BUILDER_VERSION' ) && preg_match( '/^4\./', (string) ET_BUILDER_VERSION ) && ! class_exists( '\ET\Builder\VisualBuilder\REST\ContentConversion\ContentConversionController' ) && shortcode_exists( 'et_pb_section' ) && shortcode_exists( 'et_pb_row' ) && shortcode_exists( 'et_pb_column' ) && shortcode_exists( 'et_pb_text' );
	}
	private static function divi4( $items ) {
		if ( ! self::divi4_available() ) {
			throw new Exception( 'Confirmed Divi 4 installation required.' );
		}
		$body = '';
		foreach ( $items as $i ) {
			$t = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( $i['text'] ?? '' ) );
			switch ( $i['kind'] ) {
				case 'heading':
					$n = (int) ( $i['level'] ?? 2 );
					if ( ! in_array( $n, array( 2, 3, 4 ), true ) ) {
						throw new Exception( 'Invalid heading level.' );
					}
					$body .= '[et_pb_text]<h' . $n . '>' . $t . '</h' . $n . '>[/et_pb_text]';
					break;
				case 'paragraph':
					$body .= '[et_pb_text]<p>' . $t . '</p>[/et_pb_text]';
					break;
				case 'image':
					if ( ! shortcode_exists( 'et_pb_image' ) ) {
						throw new Exception( 'Divi image module unavailable.' );
					}
					$m     = self::img( $i );
					$body .= '[et_pb_image src="' . esc_url( $m['url'] ) . '" alt="' . str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_attr( $m['alt'] ) ) . '"][/et_pb_image]';
					break;
				case 'button':
					$body .= '[et_pb_text]<p><a href="' . esc_url( self::url( $i ) ) . '">' . $t . '</a></p>[/et_pb_text]';
					break;
				case 'spacer':
				case 'divider':
					if ( ! shortcode_exists( 'et_pb_divider' ) ) {
						throw new Exception( 'Divi divider module unavailable.' );
					}
					$body .= $i['kind'] === 'spacer' ? '[et_pb_divider show_divider="off" height="' . (int) ( $i['height'] ?? 24 ) . 'px"][/et_pb_divider]' : '[et_pb_divider show_divider="on"][/et_pb_divider]';
					break;
				default:
					throw new Exception( 'Unsupported module.' );
			}
		}
		return '[et_pb_section][et_pb_row][et_pb_column type="4_4"]' . $body . '[/et_pb_column][/et_pb_row][/et_pb_section]';
	}
	/** Conservative allowlist; never instantiate unregistered arbitrary document classes. */
	private static function pro_types() {
		self::cap( 'edit_theme_options' );
		if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) || ! class_exists( '\Elementor\Plugin' ) || ! did_action( 'elementor/loaded' ) ) {
			throw new Exception( 'Elementor Pro unavailable.' );
		}
		$manager = \Elementor\Plugin::$instance->documents;
		if ( ! is_callable( array( $manager, 'get_document_types' ) ) ) {
			throw new Exception( 'Native document type discovery unavailable.' );
		}
		$registered = $manager->get_document_types();
		if ( ! is_array( $registered ) ) {
			throw new Exception( 'Native document type discovery returned unsupported data.' );
		}
		$types = array();
		foreach ( array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'product', 'product-archive', 'popup', 'error-404', 'search-results' ) as $type ) {
			$types[] = array( 'type' => $type, 'registered' => isset( $registered[ $type ] ), 'draft_creation_supported' => isset( $registered[ $type ] ) && is_callable( array( $manager, 'create' ) ) );
		}
		return $types;
	}

	/** Read exact native condition paths; unknown formats are not interpreted. */
	private static function pro_display_settings( $a ) {
		$types = array_column( self::pro_types(), null, 'type' );
		$id = (int) $a['id'];
		$p = get_post( $id );
		if ( ! $p instanceof WP_Post || 'elementor_library' !== $p->post_type || ! in_array( $p->post_status, array( 'draft', 'publish' ), true ) || '' !== $p->post_password || ! current_user_can( 'edit_post', $id ) ) {
			throw new Exception( 'Authorized Elementor Pro template required.' );
		}
		$doc = \Elementor\Plugin::$instance->documents->get( $id );
		if ( ! $doc || ! is_callable( array( $doc, 'get_name' ) ) ) {
			throw new Exception( 'Native template document unavailable.' );
		}
		$type = $doc->get_name();
		if ( ! is_string( $type ) || empty( $types[ $type ]['registered'] ) ) {
			throw new Exception( 'Unsupported native template type.' );
		}
		$meta = array();
		foreach ( array( '_elementor_conditions', '_elementor_popup_display_settings', '_elementor_popup_settings' ) as $key ) {
			$meta[ $key ] = get_post_meta( $id, $key, false );
		}
		$encoded = wp_json_encode( $meta );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 100000 ) {
			throw new Exception( 'Native display settings exceed inspection limit.' );
		}
		$conditions = array();
		$unknown = false;
		$stored = $meta['_elementor_conditions'];
		if ( count( $stored ) > 1 || ( $stored && ! is_array( $stored[0] ) ) ) {
			$unknown = true;
		} elseif ( $stored ) {
			if ( count( $stored[0] ) > 100 ) {
				throw new Exception( 'Condition count exceeds inspection limit.' );
			}
			foreach ( $stored[0] as $path ) {
				if ( ! is_string( $path ) || strlen( $path ) > 250 || ! preg_match( '~^(include|exclude)/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+){0,7}$~D', $path ) ) {
					$unknown = true;
					continue;
				}
				$parts = explode( '/', $path );
				$conditions[] = array( 'path' => $path, 'effect' => $parts[0], 'scope' => $parts[1] );
			}
		}
		$popup = array();
		if ( 'popup' === $type ) {
			// Return only explicitly recognized scalar trigger flags and numeric limits.
			// Do not expose selectors, custom strings, or arbitrary plugin metadata.
			foreach ( array( '_elementor_popup_display_settings', '_elementor_popup_settings' ) as $key ) {
				$rows = $meta[ $key ];
				if ( count( $rows ) !== 1 || ! is_array( $rows[0] ) ) {
					continue;
				}
				foreach ( array( 'triggers', 'timing' ) as $group ) {
					$values = $rows[0][ $group ] ?? null;
					if ( ! is_array( $values ) ) {
						continue;
					}
					foreach ( array( 'page_load', 'scrolling', 'scrolling_on_element', 'click', 'inactivity', 'exit_intent', 'page_views', 'sessions', 'times', 'devices', 'logged_in', 'show_on_devices' ) as $flag ) {
						$val = $values[ $flag ] ?? null;
						if ( is_bool( $val ) || is_int( $val ) || in_array( $val, array( '', 'yes', 'no', 'true', 'false' ), true ) ) {
							$popup[ $key ][ $group ][ $flag ] = $val;
						}
					}
				}
			}
		}
		return array( 'id' => $id, 'type' => $type, 'status' => $p->post_status, 'display_sha256' => hash( 'sha256', $encoded ), 'conditions' => $conditions, 'unknown_condition_format' => $unknown, 'recognized_popup_flags' => $popup, 'popup_inspection_complete' => false, 'frontend_assignment_verified' => false, 'write_supported' => false );
	}

	private static function pro_template_inventory( $a ) {
		$types = self::pro_types();
		$pt = get_post_type_object( 'elementor_library' );
		if ( ! $pt || ! current_user_can( $pt->cap->edit_posts ) ) {
			throw new Exception( 'Template inventory permission required.' );
		}
		$page = max( 1, min( 1000, (int) ( $a['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) );
		$status = $a['status'] ?? 'draft';
		if ( ! in_array( $status, array( 'draft', 'publish' ), true ) ) {
			throw new Exception( 'Invalid template status.' );
		}
		$query = new WP_Query( array( 'post_type' => 'elementor_library', 'post_status' => $status, 'posts_per_page' => $limit + 1, 'offset' => ( $page - 1 ) * $limit, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true, 'update_post_term_cache' => false, 'update_post_meta_cache' => false ) );
		$registered = array_column( array_filter( $types, static function ( $row ) { return $row['registered']; } ), 'type' );
		$items = array();
		foreach ( array_slice( $query->posts, 0, $limit ) as $p ) {
			if ( ! $p instanceof WP_Post || '' !== $p->post_password || ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$doc = \Elementor\Plugin::$instance->documents->get( $p->ID );
			if ( ! $doc || ! is_callable( array( $doc, 'get_name' ) ) ) {
				continue;
			}
			$type = $doc->get_name();
			if ( ! in_array( $type, $registered, true ) ) {
				continue;
			}
			$items[] = array( 'id' => (int) $p->ID, 'type' => $type, 'title' => $p->post_title, 'status' => $p->post_status, 'edit_url' => admin_url( 'post.php?post=' . $p->ID . '&action=elementor' ) );
		}
		return array( 'templates' => $items, 'page' => $page, 'has_more' => count( $query->posts ) > $limit, 'assignment_verified' => false );
	}

	private static function theme_part( $a ) {
		self::cap( 'edit_theme_options' );
		if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			throw new Exception( 'Elementor Pro required.' );
		}
		$available = array_column( self::pro_types(), null, 'type' );
		if ( empty( $available[ $a['part'] ]['draft_creation_supported'] ) || '' === trim( sanitize_text_field( $a['title'] ) ) ) {
			throw new Exception( 'Requested native document type or title unavailable.' );
		}
		$pt = get_post_type_object( 'elementor_library' );
		if ( ! $pt || ! current_user_can( $pt->cap->create_posts ) ) {
			throw new Exception( 'Template creation permission required.' );
		}
		$manager = \Elementor\Plugin::$instance->documents;
		if ( ! is_callable( array( $manager, 'get_document_types' ) ) || ! is_callable( array( $manager, 'create' ) ) || ! isset( $manager->get_document_types()[ $a['part'] ] ) ) {
			throw new Exception( 'This Elementor Pro version does not expose the requested document type.' );
		}
		$data = self::elementor( $a['items'] );
		$doc  = $manager->create(
			$a['part'],
			array(
				'post_type'   => 'elementor_library',
				'post_status' => 'draft',
				'post_title'  => sanitize_text_field( $a['title'] ),
				'post_author' => get_current_user_id(),
			)
		);
		if ( is_wp_error( $doc ) || ! is_object( $doc ) || ! is_callable( array( $doc, 'get_main_id' ) ) ) {
			throw new Exception( 'Template creation failed.' );
		}
		$id = (int) $doc->get_main_id();
		try {
			if ( ! $id || get_post_status( $id ) !== 'draft' || get_post_type( $id ) !== 'elementor_library' || ! current_user_can( 'edit_post', $id ) ) {
				throw new Exception( 'Draft template verification failed.' );
			}
			if ( ! is_callable( array( $doc, 'get_name' ) ) || $doc->get_name() !== $a['part'] ) {
				throw new Exception( 'Native document type differs from request.' );
			}
			if ( ! is_callable( array( $doc, 'save' ) ) || ! $doc->save( array( 'elements' => $data ) ) ) {
				throw new Exception( 'Template save failed.' );
			}
			if ( get_post_status( $id ) !== 'draft' || ! get_post_meta( $id, '_elementor_data', true ) ) {
				throw new Exception( 'Template persistence verification failed.' );
			}
		} catch ( Throwable $e ) {
			if ( $id && current_user_can( 'delete_post', $id ) && get_post_status( $id ) === 'draft' ) {
				wp_trash_post( $id );
			}throw $e;}
		return array(
			'id'                 => $id,
			'status'             => 'draft',
			'part'               => $a['part'],
			'edit_url'           => admin_url( 'post.php?post=' . $id . '&action=elementor' ),
			'assigned'           => false,
			'display_conditions' => 'Configure manually in Elementor Pro after review.',
		);
	}
	/** Use core gallery and nested image blocks rather than raw HTML widgets. */
	private static function gallery( $a ) {
		$ids = $a['image_ids'] ?? null;
		$columns = $a['columns'] ?? 3;
		$crop = $a['crop'] ?? true;
		if ( ! is_array( $ids ) || count( $ids ) < 2 || count( $ids ) > 20 || count( array_unique( $ids ) ) !== count( $ids ) || ! is_int( $columns ) || $columns < 1 || $columns > 6 || ! is_bool( $crop ) ) {
			throw new Exception( 'Invalid gallery settings.' );
		}
		$registry = WP_Block_Type_Registry::get_instance();
		if ( ! $registry->is_registered( 'core/gallery' ) || ! $registry->is_registered( 'core/image' ) ) {
			throw new Exception( 'Native gallery blocks unavailable.' );
		}
		$images = array();
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				throw new Exception( 'Invalid gallery attachment.' );
			}
			$p = get_post( $id );
			if ( ! $p instanceof WP_Post || 'attachment' !== $p->post_type || 'trash' === $p->post_status || ( $p->post_parent && ( ! ( $parent = get_post( $p->post_parent ) ) instanceof WP_Post || ! WordPress_MCP_Bridge::can_read_content( $parent ) ) ) ) {
				throw new Exception( 'Gallery attachment unavailable.' );
			}
			$m = self::img( array( 'image_id' => $id ) );
			if ( ! is_string( $m['url'] ) || '' === esc_url( $m['url'] ) ) {
				throw new Exception( 'Gallery image URL unavailable.' );
			}
			$images[] = self::block( 'image', array( 'id' => $id, 'sizeSlug' => 'full', 'linkDestination' => 'none' ), '<figure class="wp-block-image size-full"><img src="' . esc_url( $m['url'] ) . '" alt="' . esc_attr( $m['alt'] ) . '" class="wp-image-' . $id . '"/></figure>' );
		}
		$open = '<figure class="wp-block-gallery has-nested-images columns-' . $columns . ( $crop ? ' is-cropped' : '' ) . '">';
		$parts = array_merge( array( $open ), array_fill( 0, count( $images ), null ), array( '</figure>' ) );
		return serialize_block( self::block( 'gallery', array( 'columns' => $columns, 'imageCrop' => $crop, 'linkTo' => 'none' ), $open . '</figure>', $images, $parts ) );
	}

	/** Refuse mixed or proprietary layouts and preserve native block boundaries. */
	private static function editable_block_state( $id ) {
		$p = self::page( $id );
		if ( 'draft' !== $p->post_status || '' !== $p->post_password || strlen( $p->post_content ) > 300000 || ! has_blocks( $p ) || get_post_meta( $id, '_elementor_data', true ) || get_post_meta( $id, '_bricks_page_content_2', true ) || 'on' === get_post_meta( $id, '_et_pb_use_builder', true ) || has_shortcode( $p->post_content, 'vc_row' ) || has_shortcode( $p->post_content, 'et_pb_section' ) || false !== strpos( $p->post_content, '<!-- wp:divi/' ) ) {
			throw new Exception( 'Supported native Gutenberg draft required.' );
		}
		$blocks = parse_blocks( $p->post_content );
		if ( count( $blocks ) > 300 || serialize_blocks( $blocks ) !== $p->post_content ) {
			throw new Exception( 'Layout cannot be safely round-tripped.' );
		}
		return array( 'post' => $p, 'blocks' => $blocks, 'sha256' => hash( 'sha256', $p->post_content ) );
	}

	private static function editable_block_name( $block ) {
		return in_array( $block['blockName'] ?? null, array( 'core/heading', 'core/paragraph', 'core/image', 'core/buttons', 'core/spacer', 'core/separator', 'core/gallery' ), true );
	}

	private static function block_outline( $state ) {
		$rows = array();
		foreach ( $state['blocks'] as $index => $block ) {
			$rows[] = array( 'index' => $index, 'name' => $block['blockName'], 'editable' => self::editable_block_name( $block ), 'text' => wp_html_excerpt( wp_strip_all_tags( $block['innerHTML'] ), 160, '…' ), 'children' => count( $block['innerBlocks'] ) );
		}
		return array( 'id' => (int) $state['post']->ID, 'sha256' => $state['sha256'], 'blocks' => $rows );
	}

	/** Traverse bounded native block trees without evaluating dynamic blocks. */
	private static function tree_rows( $blocks, $prefix, &$rows ) {
		if ( count( $prefix ) >= 8 ) {
			return;
		}
		foreach ( $blocks as $index => $block ) {
			if ( count( $rows ) >= 300 ) {
				throw new Exception( 'Block tree exceeds inspection limit.' );
			}
			$path = array_merge( $prefix, array( $index ) );
			$rows[] = array( 'path' => $path, 'name' => $block['blockName'], 'children' => count( $block['innerBlocks'] ), 'text' => wp_html_excerpt( wp_strip_all_tags( $block['innerHTML'] ), 160, '…' ) );
			self::tree_rows( $block['innerBlocks'], $path, $rows );
		}
	}

	/** Recursively replace a same-type leaf, preserving wrapper tokens and sibling nodes. */
	private static function replace_nested_leaf( $blocks, $path, $replacement, $parent = null ) {
		$index = array_shift( $path );
		if ( ! is_int( $index ) || ! isset( $blocks[ $index ] ) ) {
			throw new Exception( 'Invalid block path.' );
		}
		$block = $blocks[ $index ];
		if ( ! $path ) {
			if ( ! empty( $block['innerBlocks'] ) || ! empty( $replacement['innerBlocks'] ) || $block['blockName'] !== $replacement['blockName'] || ! in_array( $block['blockName'], array( 'core/paragraph', 'core/heading', 'core/image', 'core/spacer', 'core/separator' ), true ) || ( 'core/gallery' === $parent && 'core/image' !== $block['blockName'] ) ) {
				throw new Exception( 'Only same-type supported leaf replacements are allowed.' );
			}
			$blocks[ $index ] = $replacement;
			return $blocks;
		}
		if ( ! in_array( $block['blockName'], array( 'core/group', 'core/columns', 'core/column', 'core/cover', 'core/gallery' ), true ) || count( array_filter( $block['innerContent'], static function ( $part ) { return null === $part; } ) ) !== count( $block['innerBlocks'] ) ) {
			throw new Exception( 'Unsupported nested wrapper.' );
		}
		$blocks[ $index ]['innerBlocks'] = self::replace_nested_leaf( $block['innerBlocks'], $path, $replacement, $block['blockName'] );
		return $blocks;
	}

	private static function replace_nested_block( $a ) {
		$id = $a['id'];
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Content edit busy.' );
		}
		try {
			clean_post_cache( $id );
			$state = self::editable_block_state( $id );
			$path = $a['path'] ?? null;
			if ( ! is_array( $path ) || count( $path ) < 2 || count( $path ) > 8 || ! is_string( $a['expected_sha256'] ?? null ) || ! hash_equals( $state['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Block path invalid or document changed.' );
			}
			$rows = array();
			self::tree_rows( $state['blocks'], array(), $rows );
			$replacement = parse_blocks( self::gutenberg( array( $a['item'] ) ) );
			if ( 1 !== count( $replacement ) ) {
				throw new Exception( 'Single native replacement required.' );
			}
			$blocks = self::replace_nested_leaf( $state['blocks'], $path, $replacement[0] );
			$new = serialize_blocks( $blocks );
			if ( strlen( $new ) > 300000 || serialize_blocks( parse_blocks( $new ) ) !== $new ) {
				throw new Exception( 'Nested layout exceeds limit or fails round-trip validation.' );
			}
			WP_MCP_Content_Recovery::capture( $id, 'before_gutenberg_nested_edit' );
			clean_post_cache( $id );
			if ( ! hash_equals( $state['sha256'], self::editable_block_state( $id )['sha256'] ) ) {
				throw new Exception( 'Document changed during preparation.' );
			}
			$saved = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $new ) ), true );
			clean_post_cache( $id );
			$actual = self::page( $id );
			if ( is_wp_error( $saved ) || ! $saved || 'draft' !== $actual->post_status || $new !== $actual->post_content ) {
				throw new Exception( 'Nested block save not verified; inspect before retrying.' );
			}
			return array( 'id' => $id, 'path' => $path, 'sha256' => hash( 'sha256', $new ), 'verified' => true );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	private static function edit_block( $a ) {
		$id = $a['id'];
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Content edit busy.' );
		}
		try {
			clean_post_cache( $id );
			$state = self::editable_block_state( $id );
			$blocks = $state['blocks'];
			$i = $a['index'] ?? null;
			$action = $a['action'] ?? null;
			if ( ! is_string( $a['expected_sha256'] ?? null ) || ! hash_equals( $state['sha256'], $a['expected_sha256'] ) || ! is_int( $i ) || ! isset( $blocks[ $i ] ) || ! self::editable_block_name( $blocks[ $i ] ) ) {
				throw new Exception( 'Block changed or is not supported.' );
			}
			if ( 'replace' === $action && isset( $a['item'] ) && ! isset( $a['destination'] ) ) {
				$new_blocks = parse_blocks( self::gutenberg( array( $a['item'] ) ) );
				if ( 1 !== count( $new_blocks ) || ! self::editable_block_name( $new_blocks[0] ) ) {
					throw new Exception( 'Unsupported replacement.' );
				}
				$blocks[ $i ] = $new_blocks[0];
			} elseif ( 'remove' === $action && ! isset( $a['item'], $a['destination'] ) && ! isset( $a['item'] ) && ! isset( $a['destination'] ) ) {
				array_splice( $blocks, $i, 1 );
			} elseif ( 'move' === $action && ! isset( $a['item'] ) && is_int( $a['destination'] ?? null ) && $a['destination'] >= 0 && $a['destination'] < count( $blocks ) ) {
				$moved = array_splice( $blocks, $i, 1 );
				array_splice( $blocks, $a['destination'], 0, $moved );
			} else {
				throw new Exception( 'Invalid block operation.' );
			}
			$new = serialize_blocks( $blocks );
			if ( strlen( $new ) > 300000 || ! has_blocks( $new ) ) {
				throw new Exception( 'Result must retain native blocks within the size limit.' );
			}
			WP_MCP_Content_Recovery::capture( $id, 'before_gutenberg_block_edit' );
			clean_post_cache( $id );
			if ( ! hash_equals( $state['sha256'], self::editable_block_state( $id )['sha256'] ) ) {
				throw new Exception( 'Content changed during preparation.' );
			}
			$saved = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $new ) ), true );
			clean_post_cache( $id );
			$actual = self::page( $id );
			if ( is_wp_error( $saved ) || ! $saved || 'draft' !== $actual->post_status || $new !== $actual->post_content ) {
				throw new Exception( 'Native block save not verified; inspect before retrying.' );
			}
			return array( 'id' => $id, 'action' => $action, 'sha256' => hash( 'sha256', $new ), 'verified' => true, 'edit_url' => get_edit_post_link( $id, 'raw' ) );
		} finally {
			WP_MCP_Lock::release( $lock );
		}
	}

	private static function append_draft( $n, $a ) {
		$p = self::page( $a['id'] );
		if ( $p->post_status !== 'draft' ) {
			throw new Exception( 'Only draft pages may be appended; never edit a live builder page.' );
		}
		$id   = (int) $p->ID;
		$lock = 'wp_mcp_builder_lock_' . $id;
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Another MCP builder edit is active.' );
		}
		try {
			$p = self::page( $id );
			if ( $p->post_status !== 'draft' ) {
				throw new Exception( 'Page status changed.' );
			}
			if ( in_array( $n, array( 'wp_append_gutenberg_blocks', 'wp_append_gutenberg_gallery' ), true ) ) {
				if ( get_post_meta( $id, '_elementor_data', true ) || ! has_blocks( $p ) || has_shortcode( $p->post_content, 'vc_row' ) || get_post_meta( $id, '_bricks_page_content_2', true ) || get_post_meta( $id, '_et_pb_use_builder', true ) === 'on' ) {
					throw new Exception( 'Native Gutenberg draft required.' );
				}
				$old = $p->post_content;
				if ( ! hash_equals( hash( 'sha256', $old ), $a['expected_sha256'] ) ) {
					throw new Exception( 'Content changed. Read the draft again.' );
				}
				$new = $old . "\n\n" . ( 'wp_append_gutenberg_gallery' === $n ? self::gallery( $a ) : self::gutenberg( $a['items'] ) );
				if ( strlen( $new ) > 300000 ) {
					throw new Exception( 'Layout exceeds supported size.' );
				}
				WP_MCP_Content_Recovery::capture( $id, 'before_gutenberg_append' );
				$saved = wp_update_post(
					wp_slash(
						array(
							'ID'           => $id,
							'post_content' => $new,
						)
					),
					true
				);
				if ( is_wp_error( $saved ) ) {
					throw new Exception( 'Native draft update failed.' );
				}
				$actual = get_post( $id );
				if ( $actual->post_status !== 'draft' || $actual->post_content !== $new ) {
					throw new Exception( 'Saved content differs; inspect draft.' );
				}
				return array(
					'id'             => $id,
					'status'         => 'draft',
					'builder'        => 'gutenberg',
					'content_sha256' => hash( 'sha256', $actual->post_content ),
					'edit_url'       => get_edit_post_link( $id, 'raw' ),
				);
			}
			$raw = get_post_meta( $id, '_elementor_data', true );
			if ( ! is_string( $raw ) || ! $raw || strlen( $raw ) > 150000 || ! hash_equals( hash( 'sha256', $raw ), $a['expected_sha256'] ) ) {
				throw new Exception( 'Layout unavailable, oversized or changed.' );
			}
			$existing = json_decode( $raw, true );
			if ( ! is_array( $existing ) || array_values( $existing ) !== $existing || ! $existing ) {
				throw new Exception( 'Unsupported Elementor layout.' );
			}
			foreach ( $existing as $node ) {
				if ( ! is_array( $node ) || ! in_array( $node['elType'] ?? '', array( 'section', 'container' ), true ) ) {
					throw new Exception( 'Unsupported Elementor layout type.' );
				}
			}
			$doc = \Elementor\Plugin::$instance->documents->get( $id );
			if ( ! $doc || ! is_callable( array( $doc, 'save' ) ) ) {
				throw new Exception( 'Unsupported Elementor document API.' );
			}
			$new = array_merge( $existing, self::elementor( $a['items'] ) );
			if ( strlen( wp_json_encode( $new ) ) > 300000 ) {
				throw new Exception( 'Layout too large.' );
			}
			// Verify against the last-read version before save. The lock protects
			// against other MCP requests, not simultaneous edits in the WP editor.
			if ( ! hash_equals( hash( 'sha256', (string) get_post_meta( $id, '_elementor_data', true ) ), $a['expected_sha256'] ) ) {
				throw new Exception( 'Layout changed.' );
			}
			if ( ! $doc->save( array( 'elements' => $new ) ) ) {
				throw new Exception( 'Elementor save failed.' );
			}
			$actual  = get_post_meta( $id, '_elementor_data', true );
			$decoded = json_decode( $actual, true );
			if ( get_post_status( $id ) !== 'draft' || ! is_array( $decoded ) || count( $decoded ) !== count( $new ) ) {
				throw new Exception( 'Saved layout differs; inspect draft.' );
			}
			foreach ( $existing as $i => $node ) {
				if ( ( $decoded[ $i ]['id'] ?? null ) !== ( $node['id'] ?? null ) ) {
					throw new Exception( 'Existing element IDs differ; inspect draft.' );
				}
			}
			return array(
				'id'            => $id,
				'status'        => 'draft',
				'builder'       => 'elementor',
				'layout_sha256' => hash( 'sha256', $actual ),
				'edit_url'      => admin_url( 'post.php?post=' . $id . '&action=elementor' ),
			);
		} finally {
			WP_MCP_Lock::release( $lock );}
	}
	public static function dispatch( $n, $a ) {
		self::cap( 'edit_pages' );
		if ( 'wp_get_gutenberg_tree' === $n ) {
			$state = self::editable_block_state( $a['id'] );
			$rows = array();
			self::tree_rows( $state['blocks'], array(), $rows );
			return array( 'id' => (int) $state['post']->ID, 'sha256' => $state['sha256'], 'blocks' => $rows, 'max_depth' => 8 );
		}
		if ( 'wp_replace_gutenberg_nested_block' === $n ) {
			return self::replace_nested_block( $a );
		}
		if ( 'wp_get_gutenberg_outline' === $n ) {
			return self::block_outline( self::editable_block_state( $a['id'] ) );
		}
		if ( 'wp_edit_gutenberg_block' === $n ) {
			return self::edit_block( $a );
		}
		if ( $n === 'wp_builder_status' ) {
			return array(
				'gutenberg'             => function_exists( 'serialize_blocks' ),
				'elementor'             => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
				'elementor_pro'         => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : null,
				'block_theme'           => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
				'theme'                 => wp_get_theme()->get( 'Name' ),
				'supported_writes'      => array( 'native_gutenberg_draft', 'native_elementor_draft_when_available' ),
				'wpbakery'              => defined( 'WPB_VC_VERSION' ) ? WPB_VC_VERSION : null,
				'divi_detected'         => defined( 'ET_BUILDER_VERSION' ) ? ET_BUILDER_VERSION : null,
				'divi4_draft_available' => self::divi4_available(),
				'bricks_detected'       => defined( 'BRICKS_VERSION' ),
				'other_builders'        => 'WPBakery and Divi 4 basic draft when available; Divi 5 and Bricks write adapters pending',
			);
		}
		if ( $n === 'wp_list_elementor_widgets' ) {
			$rows = array();foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $k => $w ) {
				$rows[] = array(
					'name'  => $k,
					'title' => $w->get_title(),
				);
			}return $rows;
		}
		if ( in_array( $n, array( 'wp_append_gutenberg_blocks', 'wp_append_gutenberg_gallery', 'wp_append_elementor_widgets' ), true ) ) {
			return self::append_draft( $n, $a );
		}
		if ( $n === 'wp_get_page_builder' ) {
			$p   = self::page( $a['id'] );
			$raw = get_post_meta( $p->ID, '_elementor_data', true );
			if ( is_string( $raw ) && $raw !== '' ) {
				return array(
					'id'            => $p->ID,
					'builder'       => 'elementor',
					'layout_bytes'  => strlen( $raw ),
					'layout_sha256' => hash( 'sha256', $raw ),
					'elements'      => strlen( $raw ) <= 150000 ? json_decode( $raw, true ) : null,
				);
			}
			$bricks = get_post_meta( $p->ID, '_bricks_page_content_2', true );
			if ( is_array( $bricks ) && $bricks ) {
				$json = wp_json_encode( $bricks );return array(
					'id'              => $p->ID,
					'builder'         => 'bricks',
					'layout_sha256'   => hash( 'sha256', $json ),
					'elements'        => strlen( $json ) <= 150000 ? $bricks : null,
					'write_supported' => false,
				);}
			if ( has_shortcode( $p->post_content, 'et_pb_section' ) ) {
				return array(
					'id'              => $p->ID,
					'builder'         => 'divi_legacy',
					'content_sha256'  => hash( 'sha256', $p->post_content ),
					'write_supported' => false,
				);
			}
			if ( has_shortcode( $p->post_content, 'vc_row' ) ) {
				return array(
					'id'              => $p->ID,
					'builder'         => 'wpbakery',
					'content_sha256'  => hash( 'sha256', $p->post_content ),
					'write_supported' => false,
				);
			}
			return array(
				'id'             => $p->ID,
				'builder'        => has_blocks( $p ) ? 'gutenberg' : 'classic_or_other',
				'content_sha256' => hash( 'sha256', $p->post_content ),
				'blocks'         => strlen( $p->post_content ) <= 150000 ? parse_blocks( $p->post_content ) : null,
			);
		}
		if ( 'wp_elementor_pro_document_types' === $n ) {
			$types = self::pro_types();
			return array( 'elementor_pro_version' => ELEMENTOR_PRO_VERSION, 'types' => $types, 'live_assignment_supported' => false );
		}
		if ( 'wp_get_elementor_pro_display_settings' === $n ) {
			return self::pro_display_settings( $a );
		}
		if ( 'wp_list_elementor_pro_templates' === $n ) {
			return self::pro_template_inventory( $a );
		}
		if ( $n === 'wp_create_elementor_theme_part' ) {
			return self::theme_part( $a );
		}
		$title = sanitize_text_field( $a['title'] );
		if ( ! $title ) {
			throw new Exception( 'Title required.' );
		}
		$elementor = $n === 'wp_create_elementor_page';
		$wpbakery  = $n === 'wp_create_wpbakery_page';
		$divi      = $n === 'wp_create_divi4_page';
		$data      = $elementor ? self::elementor( $a['items'] ) : ( $wpbakery ? self::wpbakery( $a['items'] ) : ( $divi ? self::divi4( $a['items'] ) : self::gutenberg( $a['items'] ) ) );
		$id        = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $title,
					'post_content' => $elementor ? '' : $data,
					'post_author'  => get_current_user_id(),
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			throw new Exception( 'Draft creation failed.' );
		}
		if ( $divi ) {
			update_post_meta( $id, '_et_pb_use_builder', 'on' );
			if ( get_post_meta( $id, '_et_pb_use_builder', true ) !== 'on' || get_post_status( $id ) !== 'draft' || ! has_shortcode( get_post( $id )->post_content, 'et_pb_section' ) ) {
				wp_trash_post( $id );
				throw new Exception( 'Divi draft verification failed.' );}
		}
		if ( $elementor ) {
			try {
				$doc = \Elementor\Plugin::$instance->documents->get( $id );
				if ( ! $doc || ! is_callable( array( $doc, 'save' ) ) || ! is_callable( array( $doc, 'set_is_built_with_elementor' ) ) ) {
					throw new Exception( 'Unsupported Elementor document API.' );
				}
				$doc->set_is_built_with_elementor( true );
				if ( ! $doc->save( array( 'elements' => $data ) ) ) {
					throw new Exception( 'Elementor document save failed.' );
				}
				if ( get_post_status( $id ) !== 'draft' || ! get_post_meta( $id, '_elementor_data', true ) ) {
					throw new Exception( 'Elementor save verification failed.' );
				}
			} catch ( Throwable $e ) {
				wp_trash_post( $id );
				throw new Exception( 'Draft creation failed and cleanup attempted.' );}
		}
		return array(
			'id'          => $id,
			'status'      => get_post_status( $id ),
			'builder'     => $elementor ? 'elementor' : ( $wpbakery ? 'wpbakery' : ( $divi ? 'divi4' : 'gutenberg' ) ),
			'edit_url'    => $elementor ? admin_url( 'post.php?post=' . $id . '&action=elementor' ) : get_edit_post_link( $id, 'raw' ),
			'preview_url' => get_preview_post_link( $id ),
		);
	}
}
