<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded, read-only local graph. No crawling, shortcodes, remote requests or writes. */
final class WP_MCP_Orphan_Content {
	const MAX_POSTS = 200;
	const MAX_TOTAL = 4194304;
	private static function extract( $html, $url, $targets ) {
		$dom = new DOMDocument( '1.0', 'UTF-8' );
		$old = libxml_use_internal_errors( true );
		try {
			$ok = $dom->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $old );}
			if ( ! $ok ) {
				throw new Exception( 'Unable to parse source.' );
			}
			$out = array();
			foreach ( $dom->getElementsByTagName( 'a' ) as $node ) {
				$skip = false;
				for ( $p = $node;$p instanceof DOMElement;$p = $p->parentNode ) {
					if ( in_array( strtolower( $p->tagName ), array( 'nav', 'header', 'footer', 'aside', 'script', 'style', 'template', 'svg', 'code', 'pre', 'button' ), true ) || $p->hasAttribute( 'hidden' ) || $p->getAttribute( 'aria-hidden' ) === 'true' ) {
						$skip = true;
						break;}
				}
				if ( $skip ) {
					continue;
				}
				$key = WP_MCP_Internal_Link_Engine::url_key( $node->getAttribute( 'href' ), $url );
				if ( $key !== null && isset( $targets[ $key ] ) ) {
					$out[ $targets[ $key ] ] = true;
				}
			}
			return $out;
	}
	private static function normalized( $s ) {
		return trim( preg_replace( '/[\p{Z}\s\x{200c}]+/u', ' ', mb_strtolower( wp_strip_all_tags( $s ), 'UTF-8' ) ) );
	}
	public static function scan( $offset, $limit ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new WP_MCP_Public_Error( 'Administrator permission required.' );
		}
		if ( ! is_int( $offset ) || $offset < 0 || $offset > 200 || ! is_int( $limit ) || $limit < 1 || $limit > 50 || ! class_exists( 'DOMDocument' ) || ! function_exists( 'mb_strtolower' ) ) {
			throw new Exception( 'Invalid graph request or missing DOM extension.' );
		}
		$cfg       = WP_MCP_Internal_Linking::config();
		$q         = new WP_Query(
			array(
				'post_type'              => $cfg['post_types'],
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => self::MAX_POSTS + 1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		$bounded   = count( $q->posts ) > self::MAX_POSTS;
		$posts     = array_slice( $q->posts, 0, self::MAX_POSTS );
		$nodes     = array();
		$urls      = array();
		$ambiguous = array();
		foreach ( $posts as $p ) {
			if ( ! is_post_publicly_viewable( $p ) || ! current_user_can( 'read_post', $p->ID ) ) {
				continue;
			}
			$id  = (int) $p->ID;
			$url = get_permalink( $p );
			$key = is_string( $url ) ? WP_MCP_Internal_Link_Engine::url_key( $url, home_url( '/' ) ) : null;
			if ( $key === null ) {
				continue;
			}
			if ( isset( $urls[ $key ] ) ) {
				$ambiguous[ $key ] = true;
				continue;}
			$urls[ $key ] = $id;$nodes[ $id ] = array(
				'id'          => $id,
				'title'       => get_the_title( $p ),
				'url'         => $url,
				'incoming'    => 0,
				'sources'     => array(),
				'suggestions' => array(),
			);
		}
		foreach ( $ambiguous as $key => $_ ) {
			unset( $urls[ $key ] );
		}
		$texts   = array();
		$bytes   = 0;
		$skipped = 0;
		$scanned = 0;
		foreach ( $posts as $p ) {
			$id = (int) $p->ID;
			if ( ! isset( $nodes[ $id ] ) ) {
				continue;
			}
			// Do not execute provider output. Explicitly flag missing evidence.
			if ( get_post_meta( $id, '_elementor_data', true ) || get_post_meta( $id, '_bricks_page_content_2', true ) || get_post_meta( $id, '_et_pb_use_builder', true ) === 'on' || preg_match( '/\[[A-Za-z_][^\]]*\]/', $p->post_content ) ) {
				$skipped++;
				continue;}
			$areas = array( $p->post_content );
			if ( $p->post_type === 'product' && $p->post_excerpt !== '' ) {
				$areas[] = $p->post_excerpt;
			}
			$size = array_sum( array_map( 'strlen', $areas ) );
			if ( $size > WP_MCP_Internal_Link_Engine::MAX_BYTES || $bytes + $size > self::MAX_TOTAL ) {
				$skipped++;
				continue;}
			$bytes += $size;
			$url    = $nodes[ $id ]['url'];
			try {
				$linked = array();
				foreach ( $areas as $html ) {
					$linked += self::extract( $html, $url, $urls );
				}
				if ( $cfg['enabled'] && in_array( $p->post_type, $cfg['post_types'], true ) ) {
					$eligible = array();
					if ( in_array( 'editor', $cfg['content_areas'], true ) ) {
						$eligible[] = $areas[0];
					}
					if ( isset( $areas[1] ) && in_array( 'product_short', $cfg['content_areas'], true ) ) {
						$eligible[] = $areas[1];
					}
					if ( $eligible ) {
						$r = WP_MCP_Internal_Link_Engine::render( $eligible, $cfg, $url, $id, (int) get_option( 'page_on_front' ) === $id );
						if ( ! in_array( $r['status'], array( 'ok', 'disabled_or_excluded' ), true ) ) {
							$skipped++;
						} else {
							foreach ( $r['areas'] as $html ) {
								$linked += self::extract( $html, $url, $urls );
							}
						}
					}
				}
				unset( $linked[ $id ] );
				foreach ( $linked as $target => $_ ) {
					$nodes[ $target ]['incoming']++;
					if ( count( $nodes[ $target ]['sources'] ) < 5 ) {
						$nodes[ $target ]['sources'][] = $id;
					}
				}
				$texts[ $id ] = self::normalized( implode( ' ', $areas ) );
				$scanned++;
			} catch ( Throwable $e ) {
				$skipped++;}
		}
		$candidates = array();
		foreach ( $nodes as $id => $row ) {
			if ( $row['incoming'] || $id === (int) get_option( 'page_on_front' ) || in_array( $id, $cfg['excluded_pages'], true ) ) {
				continue;
			}
			$phrase = self::normalized( $row['title'] );
			if ( mb_strlen( $phrase, 'UTF-8' ) >= 4 && strlen( $phrase ) <= 240 ) {
				foreach ( $texts as $source => $text ) {
					if ( $source === $id || ! current_user_can( 'edit_post', $source ) ) {
						continue;
					}
					if ( preg_match( '~(?<![\p{L}\p{N}\p{M}])' . preg_quote( $phrase, '~' ) . '(?![\p{L}\p{N}\p{M}])~u', $text ) ) {
						$row['suggestions'][] = array(
							'source_id'    => $source,
							'source_title' => $nodes[ $source ]['title'],
							'keyword'      => $phrase,
						);
						if ( count( $row['suggestions'] ) >= 5 ) {
							break;
						}
					}
				}
			}
			$candidates[] = $row;
		}
		usort(
			$candidates,
			function ( $a, $b ) {
				return count( $b['suggestions'] ) <=> count( $a['suggestions'] ) ?: $a['id'] <=> $b['id'];
			}
		);
		return array(
			'scope'           => 'bounded_local_editor_graph_possible_orphans_only',
			'sampled_posts'   => count( $nodes ),
			'scanned_sources' => $scanned,
			'skipped_sources' => $skipped,
			'truncated'       => $bounded,
			'ambiguous_urls'  => count( $ambiguous ),
			'candidate_count' => count( $candidates ),
			'results'         => array_slice( $candidates, $offset, $limit ),
			'requires_review' => true,
			'limitations'     => 'No navigation, widgets, dynamically rendered builder output, external sources, redirects or crawl evidence. A zero incoming count is not proof of orphanhood.',
		);
	}
}
