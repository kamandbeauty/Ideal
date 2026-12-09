<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class WP_MCP_Editorial {
	const DEFAULT_PALETTE = 'javid';
	const PALETTES        = array( 'javid', 'javid-warm', 'ocean', 'emerald', 'violet', 'rose', 'amber', 'minimal' );
	public static function boot() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );}
	public static function styles() {
		$p = get_queried_object();
		if ( is_singular() && $p instanceof WP_Post && strpos( $p->post_content, 'mcp-editorial' ) !== false ) {
			wp_enqueue_style( 'wp-mcp-editorial', plugins_url( 'assets/editorial.css', dirname( __DIR__ ) . '/wordpress-mcp.php' ), array(), WordPress_MCP_Bridge::VERSION );
		}
	}
	private static function schema( $p, $r = array() ) {
		$s = array(
			'type'                 => 'object',
			'properties'           => $p,
			'additionalProperties' => false,
		);
		if ( $r ) {
			$s['required'] = $r;
		}return $s; }
	public static function definitions() {
		$short  = array(
			'type'      => 'string',
			'maxLength' => 500,
		);$long = array(
			'type'      => 'string',
			'maxLength' => 20000,
		);$id   = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$block  = self::schema(
			array(
				'kind'      => array(
					'type' => 'string',
					'enum' => array( 'heading', 'paragraph', 'callout', 'list', 'image', 'table', 'quote', 'cta', 'faq', 'internal_link' ),
				),
				'title'     => $short,
				'text'      => $long,
				'level'     => array(
					'type' => 'integer',
					'enum' => array( 2, 3 ),
				),
				'tone'      => array(
					'type' => 'string',
					'enum' => array( 'tip', 'note', 'warning', 'summary' ),
				),
				'items'     => array(
					'type'     => 'array',
					'items'    => $short,
					'maxItems' => 30,
				),
				'image_id'  => $id,
				'alt'       => $short,
				'caption'   => $short,
				'target_id' => $id,
				'anchor'    => $short,
				'headers'   => array(
					'type'     => 'array',
					'items'    => $short,
					'minItems' => 1,
					'maxItems' => 8,
				),
				'rows'      => array(
					'type'     => 'array',
					'items'    => array(
						'type'     => 'array',
						'items'    => $short,
						'maxItems' => 8,
					),
					'maxItems' => 40,
				),
			),
			array( 'kind' )
		);
		return array(
			array(
				'wp_create_styled_article',
				'Create a draft with responsive color palette, headings, real media images with ALT, verified internal links, tables, CTA and FAQs.',
				self::schema(
					array(
						'title'             => $short,
						'excerpt'           => $long,
						'summary'           => $long,
						'palette'           => array(
							'type' => 'string',
							'enum' => self::PALETTES,
						),
						'direction'         => array(
							'type' => 'string',
							'enum' => array( 'rtl', 'ltr' ),
						),
						'blocks'            => array(
							'type'     => 'array',
							'items'    => $block,
							'minItems' => 1,
							'maxItems' => 80,
						),
						'featured_image_id' => $id,
					),
					array( 'title', 'blocks' )
				),
				false,
			),
			array(
				'wp_find_internal_links',
				'Search actual public published posts, pages and products for internal linking.',
				self::schema(
					array(
						'search'     => $short,
						'limit'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
						),
						'exclude_id' => $id,
					),
					array( 'search' )
				),
				true,
			),
			array(
				'wp_schedule_post',
				'Schedule a draft or pending article at an explicit UTC date-time.',
				self::schema(
					array(
						'id'  => $id,
						'utc' => array(
							'type'    => 'string',
							'pattern' => '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$',
						),
					),
					array( 'id', 'utc' )
				),
				false,
			),
			array( 'wp_article_seo_audit', 'Read title, headings, image ALT coverage and internal/external links; heuristic report, not a crawl or ranking test.', self::schema( array( 'id' => $id ), array( 'id' ) ), true ),
		);
	}
	public static function find( $name ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $name ) {
				return $d;
			}
		}return null;}
	private static function cap( $cap, $id = null ) {
		if ( ! ( $id === null ? current_user_can( $cap ) : current_user_can( $cap, $id ) ) ) {
			throw new Exception( 'Permission denied.' );
		}}
	private static function post( $id ) {
		$p = get_post( $id );
		if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) ) {
			throw new Exception( 'Post or page required.' );
		}self::cap( 'edit_post', $p->ID );
		return $p;}
	private static function attachment( $id ) {
		$p = get_post( $id );
		if ( ! $p || $p->post_type !== 'attachment' || ! wp_attachment_is_image( $id ) ) {
			throw new Exception( 'Invalid image ID.' );
		}
		self::cap( 'read_post', $id );
		if ( $p->post_parent ) {
			self::cap( 'read_post', $p->post_parent );
		}return $p;
	}
	private static function link( $id ) {
		$p = get_post( $id );
		if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! in_array( $p->post_type, array( 'post', 'page', 'product' ), true ) || ! is_post_publicly_viewable( $p ) ) {
			throw new Exception( 'Target must be a public published post, page or product.' );
		}
		$url = get_permalink( $p );
		if ( ! $url || strcasecmp( (string) wp_parse_url( $url, PHP_URL_HOST ), (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) !== 0 ) {
			throw new Exception( 'Target URL is not internal.' );
		}
		return array(
			'id'    => $p->ID,
			'title' => get_the_title( $p ),
			'url'   => $url,
			'type'  => $p->post_type,
		);
	}
	private static function rich( $s ) {
		return wp_kses(
			$s,
			array(
				'strong' => array(),
				'em'     => array(),
				'b'      => array(),
				'i'      => array(),
				'code'   => array(),
				'br'     => array(),
			)
		);}
	private static function text( $b, $key ) {
		$s = trim( $b[ $key ] ?? '' );
		if ( $s === '' ) {
			throw new Exception( 'Required editorial block field missing.' );
		}return $s;}
	public static function render( $a ) {
		$palette = $a['palette'] ?? self::DEFAULT_PALETTE;
		if ( ! in_array( $palette, self::PALETTES, true ) ) {
			throw new Exception( 'Unknown palette.' );
		}
		$dir = $a['direction'] ?? ( is_rtl() ? 'rtl' : 'ltr' );
		if ( ! in_array( $dir, array( 'rtl', 'ltr' ), true ) ) {
			throw new Exception( 'Invalid direction.' );
		}
		$h             = '<div class="mcp-editorial mcp-editorial-' . $palette . '" dir="' . $dir . '">';
		$heading_index = 0;
		if ( ! empty( $a['summary'] ) ) {
			$h .= '<aside class="mcp-callout mcp-summary"><strong>' . ( $dir === 'rtl' ? ( in_array( $palette, array( 'javid', 'javid-warm' ), true ) ? 'نگاه سریع' : 'خلاصه مقاله' ) : 'Article at a glance' ) . '</strong><p>' . self::rich( $a['summary'] ) . '</p></aside>';
		}
		foreach ( $a['blocks'] as $b ) {
			switch ( $b['kind'] ) {
				case 'heading':
					$n     = ( $b['level'] ?? 2 ) === 3 ? 3 : 2;
					$class = $n === 2 ? ' class="mcp-heading-' . ( ( $heading_index++ % 3 ) + 1 ) . '"' : '';
					$h    .= '<h' . $n . $class . '>' . esc_html( self::text( $b, 'title' ) ) . '</h' . $n . '>';
					break;
				case 'paragraph':
					$h .= '<p>' . self::rich( self::text( $b, 'text' ) );
					if ( ! empty( $b['target_id'] ) ) {
						$l  = self::link( $b['target_id'] );
						$h .= ' <a href="' . esc_url( $l['url'] ) . '">' . esc_html( $b['anchor'] ?? $l['title'] ) . '</a>';}
					$h .= '</p>';
					break;
				case 'callout':
					$tone = $b['tone'] ?? 'note';
					if ( ! in_array( $tone, array( 'note', 'tip', 'warning', 'summary' ), true ) ) {
						throw new Exception( 'Invalid tone.' );
					}
					$h .= '<aside class="mcp-callout mcp-' . $tone . '">' . ( ! empty( $b['title'] ) ? '<strong>' . esc_html( $b['title'] ) . '</strong>' : '' ) . '<p>' . self::rich( self::text( $b, 'text' ) ) . '</p></aside>';
					break;
				case 'list':
					if ( empty( $b['items'] ) ) {
						throw new Exception( 'List is empty.' );
					}
					$h .= '<ul>';
					foreach ( $b['items'] as $i ) {
						$h .= '<li>' . self::rich( $i ) . '</li>';
					}$h .= '</ul>';
					break;
				case 'image':
					$id = $b['image_id'] ?? 0;
					self::attachment( $id );
					$alt = sanitize_text_field( $b['alt'] ?? get_post_meta( $id, '_wp_attachment_image_alt', true ) );
					if ( trim( $alt ) === '' ) {
						throw new Exception( 'Provide descriptive ALT for every editorial image.' );
					}
					$img = wp_get_attachment_image(
						$id,
						'large',
						false,
						array(
							'alt'      => $alt,
							'loading'  => 'lazy',
							'decoding' => 'async',
						)
					);
					if ( ! $img ) {
						throw new Exception( 'Image unavailable.' );
					}
					$h .= '<figure>' . $img . ( ! empty( $b['caption'] ) ? '<figcaption>' . esc_html( $b['caption'] ) . '</figcaption>' : '' ) . '</figure>';
					break;
				case 'table':
					if ( empty( $b['headers'] ) || empty( $b['rows'] ) ) {
						throw new Exception( 'Table needs headers and rows.' );
					}
					$h .= '<div class="mcp-table-scroll"><table><thead><tr>';
					foreach ( $b['headers'] as $c ) {
						$h .= '<th scope="col">' . esc_html( $c ) . '</th>';
					}$h .= '</tr></thead><tbody>';
					foreach ( $b['rows'] as $row ) {
						if ( count( $row ) !== count( $b['headers'] ) ) {
							throw new Exception( 'Table row width mismatch.' );
						}$h .= '<tr>';
						foreach ( $row as $c ) {
							$h .= '<td>' . esc_html( $c ) . '</td>';
						}$h .= '</tr>';
					}$h .= '</tbody></table></div>';
					break;
				case 'quote':
					$h .= '<blockquote>' . self::rich( self::text( $b, 'text' ) ) . '</blockquote>';
					break;
				case 'cta':
				case 'internal_link':
					$l  = self::link( $b['target_id'] ?? 0 );
					$h .= '<div class="' . ( $b['kind'] === 'cta' ? 'mcp-cta' : 'mcp-related' ) . '">' . ( ! empty( $b['title'] ) ? '<strong>' . esc_html( $b['title'] ) . '</strong>' : '' ) . ( ! empty( $b['text'] ) ? '<p>' . self::rich( $b['text'] ) . '</p>' : '' ) . '<a class="' . ( $b['kind'] === 'cta' ? 'mcp-button' : 'mcp-link' ) . '" href="' . esc_url( $l['url'] ) . '">' . esc_html( $b['anchor'] ?? $l['title'] ) . '</a></div>';
					break;
				case 'faq':
					$h .= '<section class="mcp-faq"><h3>' . esc_html( self::text( $b, 'title' ) ) . '</h3><p>' . self::rich( self::text( $b, 'text' ) ) . '</p></section>';
					break;
				default:
					throw new Exception( 'Unknown block.' );
			}
			if ( strlen( $h ) > 300000 ) {
				throw new Exception( 'Article is too large.' );
			}
		}
		return wp_kses_post( $h . '</div>' );
	}
	public static function dispatch( $name, $a ) {
		if ( $name === 'wp_find_internal_links' ) {
			self::cap( 'read' );$q = new WP_Query(
				array(
					'post_type'      => array( 'post', 'page', 'product' ),
					'post_status'    => 'publish',
					'has_password'   => false,
					's'              => sanitize_text_field( $a['search'] ),
					'posts_per_page' => max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) ),
					'post__not_in'   => empty( $a['exclude_id'] ) ? array() : array( $a['exclude_id'] ),
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$out                   = array();foreach ( $q->posts as $id ) {
				try {
					$out[] = self::link( $id );} catch ( Exception $e ) {
					}
			}return $out;
		}
		if ( $name === 'wp_create_styled_article' ) {
			self::cap( 'edit_posts' );
			$title = sanitize_text_field( $a['title'] );
			if ( trim( $title ) === '' ) {
				throw new Exception( 'Title required.' );
			}
			$content = self::render( $a );
			if ( ! empty( $a['featured_image_id'] ) ) {
				self::attachment( $a['featured_image_id'] );
			}
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => 'post',
						'post_status'  => 'draft',
						'post_title'   => $title,
						'post_content' => $content,
						'post_excerpt' => sanitize_textarea_field( $a['excerpt'] ?? '' ),
						'post_author'  => get_current_user_id(),
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				throw new Exception( 'Editorial content creation failed.' );
			}
			if ( ! empty( $a['featured_image_id'] ) ) {
				set_post_thumbnail( $id, $a['featured_image_id'] );
			}
			return array(
				'id'                => $id,
				'status'            => get_post_status( $id ),
				'edit_url'          => get_edit_post_link( $id, 'raw' ),
				'preview_url'       => get_preview_post_link( $id ),
				'palette'           => $a['palette'] ?? self::DEFAULT_PALETTE,
				'featured_image_id' => (int) get_post_thumbnail_id( $id ),
				'format'            => 'scoped_html',
			);
		}
		if ( $name === 'wp_schedule_post' ) {
			self::cap( 'edit_post', $a['id'] );
			$lock = 'wp_mcp_builder_lock_' . (int) $a['id'];
			if ( ! WP_MCP_Lock::acquire( $lock ) ) {
				throw new Exception( 'Content edit busy.' );
			}
			try {
				clean_post_cache( (int) $a['id'] );
				$p = self::post( $a['id'] );
				if ( $p->post_type !== 'post' || ! in_array( $p->post_status, array( 'draft', 'pending' ), true ) ) {
					throw new Exception( 'Only draft/pending articles can be scheduled.' );
				}
				self::cap( 'publish_posts' );
				$dt = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s\Z', $a['utc'], new DateTimeZone( 'UTC' ) );
				if ( ! $dt || $dt->format( 'Y-m-d\TH:i:s\Z' ) !== $a['utc'] || $dt->getTimestamp() < time() + 120 ) {
					throw new Exception( 'Enter a valid UTC time at least two minutes in the future.' );
				}
				$checkpoint = WP_MCP_Content_Recovery::capture( $p->ID, 'before_schedule' );
				$gmt        = $dt->format( 'Y-m-d H:i:s' );$r = wp_update_post(
					wp_slash(
						array(
							'ID'            => $p->ID,
							'post_status'   => 'future',
							'post_date_gmt' => $gmt,
							'post_date'     => get_date_from_gmt( $gmt ),
						)
					),
					true
				);
				if ( is_wp_error( $r ) ) {
					throw new Exception( 'Editorial content update failed.' );
				}
				$saved = get_post( $r );return array(
					'id'              => $r,
					'status'          => $saved->post_status,
					'utc'             => $saved->post_date_gmt,
					'local'           => $saved->post_date,
					'cron_event'      => wp_next_scheduled( 'publish_future_post', array( $r ) ) ?: null,
					'undo_checkpoint' => $checkpoint['checkpoint_id'],
				);
			} finally {
				WP_MCP_Lock::release( $lock );}
		}
		if ( $name === 'wp_article_seo_audit' ) {
			$p = self::post( $a['id'] );
			if ( ! class_exists( 'DOMDocument' ) ) {
				throw new Exception( 'PHP DOM extension required.' );
			}
			$doc      = new DOMDocument();
			$previous = libxml_use_internal_errors( true );
			try {
				$doc->loadHTML( '<?xml encoding="UTF-8">' . ( $p->post_content ?: '<p></p>' ), LIBXML_NONET );} finally {
				libxml_clear_errors();
				libxml_use_internal_errors( $previous );}
				$headings = array();
				foreach ( array( 'h1', 'h2', 'h3', 'h4' ) as $tag ) {
					$headings[ $tag ] = $doc->getElementsByTagName( $tag )->length;
				}
				$missing     = array();
				$image_count = 0;foreach ( $doc->getElementsByTagName( 'img' ) as $img ) {
					++$image_count;
					if ( trim( $img->getAttribute( 'alt' ) ) === '' ) {
						$missing[] = $img->getAttribute( 'src' );
					}
				}
				$internal = array();
				$external = array();
				$host     = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
				foreach ( $doc->getElementsByTagName( 'a' ) as $link ) {
					$url = $link->getAttribute( 'href' );
					if ( ! $url || strpos( $url, '#' ) === 0 ) {
						continue;
					}$h = wp_parse_url( $url, PHP_URL_HOST );
					if ( ( $h && strcasecmp( $h, $host ) === 0 ) || strpos( $url, '/' ) === 0 && strpos( $url, '//' ) !== 0 ) {
						$internal[] = $url;
					} else {
						$external[] = $url;
					}
				}
				return array(
					'id'             => $p->ID,
					'title'          => $p->post_title,
					'headings'       => $headings,
					'images'         => $image_count,
					'missing_alt'    => $missing,
					'internal_links' => array_values( array_unique( $internal ) ),
					'external_links' => array_values( array_unique( $external ) ),
					'content_sha256' => hash( 'sha256', $p->post_content ),
					'scope'          => 'static_html_only',
				);
		}
		throw new Exception( 'Unknown editorial tool.' );
	}
}
