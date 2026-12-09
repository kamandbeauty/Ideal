<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Linking rules: Mohsen Tavoosi, https://mohsentavoosi.com/en/p-en/automate-internal-links-en/
 * Bounded, deterministic render-only engine. Never persists post content.
 */
final class WP_MCP_Internal_Link_Engine {
	const MAX_BYTES   = 524288;
	const MAX_MATCHES = 12000;
	private static function invalid( $message ) {
		throw new WP_MCP_Public_Error( $message );}
	private static function boolean( $a, $k, $default ) {
		if ( ! array_key_exists( $k, $a ) ) {
			return $default; }
		if ( ! is_bool( $a[ $k ] ) ) {
			self::invalid( 'Invalid linking boolean.' ); }
		return $a[ $k ];}
	private static function integer( $v, $min, $max ) {
		if ( ! is_int( $v ) || $v < $min || $v > $max ) {
			self::invalid( 'Invalid linking limit.' ); }
		return $v;}
	private static function list_value( $v, $max ) {
		if ( ! is_array( $v ) || array_values( $v ) !== $v || count( $v ) > $max ) {
			self::invalid( 'Invalid linking list.' ); }
		return $v;}
	private static function keys( $a, $allowed ) {
		if ( ! is_array( $a ) || array_diff( array_keys( $a ), $allowed ) ) {
			self::invalid( 'Unknown linking setting.' ); } }
	public static function defaults() {
		return array(
			'enabled'                 => false,
			'zwnj_as_space'           => true,
			'diversity'               => true,
			'release_long_after_cap'  => false,
			'short_once_inside_long'  => false,
			'link_on_home'            => false,
			'post_types'              => array( 'post', 'page', 'product' ),
			'content_areas'           => array( 'editor', 'product_short', 'category' ),
			'excluded_pages'          => array(),
			'write_to_stored_content' => false,
			'groups'                  => array(),
		);
	}
	private static function norm( $text, $zwnj ) {
		$text = str_replace( "\xc2\xa0", ' ', $text );
		if ( $zwnj ) {
			$text = str_replace( "\xe2\x80\x8c", ' ', $text ); }
		return mb_strtolower( preg_replace( '/[\p{Zs}\t\r\n]+/u', ' ', trim( $text ) ), 'UTF-8' );
	}
	private static function path( $p ) {
		$parts = array();
		foreach ( explode( '/', rawurldecode( $p ) ) as $part ) {
			if ( $part === '' || $part === '.' ) {
				continue; }
			if ( $part === '..' ) {
				array_pop( $parts );
				continue;}
			$parts[] = $part;
		}
		return '/' . implode( '/', $parts );
	}
	/** Normalized comparison key, including relative href resolution. No network. */
	public static function url_key( $url, $base ) {
		if ( ! is_string( $url ) || $url === '' || strpos( $url, chr( 92 ) ) !== false || preg_match( '/[\x00-\x20\x7f]/', $url ) ) {
			return null; }
		$b = wp_parse_url( $base );
		$u = wp_parse_url( $url );
		if ( ! is_array( $b ) || ! is_array( $u ) || isset( $u['user'] ) || isset( $u['pass'] ) ) {
			return null; }
		$scheme = strtolower( $u['scheme'] ?? ( $b['scheme'] ?? '' ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return null; }
		if ( isset( $u['scheme'] ) && ! isset( $u['host'] ) ) {
			return null; }
		$host = strtolower( $u['host'] ?? ( $b['host'] ?? '' ) );
		if ( $host === '' ) {
			return null; }
		$port = $u['port'] ?? ( isset( $u['host'] ) ? null : ( $b['port'] ?? null ) );
		if ( ( $scheme === 'http' && $port === 80 ) || ( $scheme === 'https' && $port === 443 ) ) {
			$port = null; }
		$path = $u['path'] ?? ( isset( $u['host'] ) ? '/' : ( $b['path'] ?? '/' ) );
		if ( ! isset( $u['host'] ) && isset( $u['path'] ) && substr( $path, 0, 1 ) !== '/' ) {
			$path = ( substr( $b['path'] ?? '/', -1 ) === '/' ? ( $b['path'] ?? '/' ) : dirname( $b['path'] ?? '/' ) . '/' ) . $path; }
		$query = $u['query'] ?? ( ! isset( $u['path'] ) && ! isset( $u['host'] ) ? ( $b['query'] ?? '' ) : '' );
		return $host . ( $port ? ':' . $port : '' ) . self::path( $path ) . ( $query !== '' ? '?' . rawurldecode( $query ) : '' );
	}
	private static function target( $url ) {
		if ( ! is_string( $url ) || strlen( $url ) > 2000 || ! preg_match( '~^https?://~i', $url ) || strpos( $url, chr( 92 ) ) !== false || preg_match( '/[\x00-\x20\x7f<>"\x27]/', $url ) ) {
			self::invalid( 'Link target must be an absolute HTTP(S) URL.' ); }
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || strcasecmp( $parts['host'], $home['host'] ?? '' ) !== 0 || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) || self::url_key( $url, home_url( '/' ) ) === null ) {
			self::invalid( 'Link target must belong to this site.' ); }
		$safe = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( $safe === '' || $safe !== $url ) {
			self::invalid( 'Invalid link target URL.' ); }
		return $safe;
	}
	private static function ids( $v ) {
		$out = array();
		foreach ( self::list_value( $v, 100 ) as $id ) {
			$out[] = self::integer( $id, 1, PHP_INT_MAX ); }
		return array_values( array_unique( $out ) );}
	public static function validate( $config ) {
		$d = self::defaults();
		self::keys( $config, array_keys( $d ) );
		$out = $d;
		foreach ( array( 'enabled', 'zwnj_as_space', 'diversity', 'release_long_after_cap', 'short_once_inside_long', 'link_on_home', 'write_to_stored_content' ) as $k ) {
			$out[ $k ] = self::boolean( $config, $k, $d[ $k ] ); }
		// Explicitly refuse unsafe stored-content mode until its full recovery workflow exists.
		if ( $out['write_to_stored_content'] ) {
			self::invalid( 'Stored-content linking is not available; render-only mode is required.' ); }
		foreach ( array( 'post_types', 'content_areas' ) as $k ) {
			$values = self::list_value( $config[ $k ] ?? $d[ $k ], 30 );
			foreach ( $values as $v ) {
				if ( ! is_string( $v ) || ! preg_match( '/^[a-z0-9_-]{1,32}$/D', $v ) || ( $k === 'content_areas' && ! in_array( $v, $d[ $k ], true ) ) ) {
					self::invalid( 'Invalid linking scope.' ); }
			}
			$out[ $k ] = array_values( array_unique( $values ) );
		}
		$out['excluded_pages'] = self::ids( $config['excluded_pages'] ?? array() );
		$urls                  = array();
		$words                 = array();
		$total                 = 0;
		foreach ( self::list_value( $config['groups'] ?? array(), 100 ) as $g ) {
			self::keys( $g, array( 'url', 'keywords', 'max_per_page', 'max_per_paragraph', 'paragraph_mode', 'only_on' ) );
			$url = self::target( $g['url'] ?? null );
			$key = self::url_key( $url, home_url( '/' ) );
			if ( isset( $urls[ $key ] ) ) {
				self::invalid( 'Duplicate target URL.' ); }
			$urls[ $key ] = true;
			$keywords     = array();
			foreach ( self::list_value( $g['keywords'] ?? null, 20 ) as $kw ) {
				if ( ! is_string( $kw ) || strlen( $kw ) > 240 || ! preg_match( '//u', $kw ) || preg_match( '/[\x00-\x1f\x7f<>]/', $kw ) || trim( $kw ) === '' ) {
					self::invalid( 'Invalid linking keyword.' ); }
				$kw = trim( $kw );
				$n  = self::norm( $kw, $out['zwnj_as_space'] );
				if ( $n === '' || ! preg_match( '/[\p{L}\p{N}]/u', $n ) ) {
					self::invalid( 'Invalid linking keyword.' ); }
				if ( isset( $words[ $n ] ) ) {
					self::invalid( 'Duplicate linking keyword.' ); }
				$words[ $n ] = true;
				$keywords[]  = $kw;
				if ( ++$total > 500 ) {
					self::invalid( 'Linking keyword budget exceeded.' ); }
			}
			if ( ! $keywords ) {
				self::invalid( 'A group needs at least one keyword.' ); }
			$mode = $g['paragraph_mode'] ?? 'tag';
			if ( ! in_array( $mode, array( 'tag', 'heading' ), true ) ) {
				self::invalid( 'Invalid paragraph mode.' ); }
			$out['groups'][] = array(
				'url'               => $url,
				'keywords'          => $keywords,
				'max_per_page'      => self::integer( $g['max_per_page'] ?? 1, 1, 100 ),
				'max_per_paragraph' => self::integer( $g['max_per_paragraph'] ?? 0, 0, 100 ),
				'paragraph_mode'    => $mode,
				'only_on'           => self::ids( $g['only_on'] ?? array() ),
			);
		}
		$json = wp_json_encode( $out );
		if ( ! is_string( $json ) || strlen( $json ) > 60000 ) {
			self::invalid( 'Linking configuration exceeds size budget.' ); }
		return $out;
	}
	private static function pattern( $n, $zwnj ) {
		$pieces = explode( ' ', $n );
		$pieces = array_map(
			function ( $x ) {
				return preg_quote( $x, '~' );
			},
			$pieces
		);
		$sep    = $zwnj ? '[\p{Zs}\t\r\n\x{200c}]+' : '[\p{Zs}\t\r\n]+';
		// Adjacent ZWNJ is a word joiner, not an outer boundary.
		return '~(?<![^\s\p{P}])' . implode( $sep, $pieces ) . '(?![^\s\p{P}])~iu';
	}
	private static function forbidden( $e ) {
		$tag = strtolower( $e->tagName );
		if ( in_array( $tag, array( 'script', 'style', 'code', 'pre', 'textarea', 'button', 'svg', 'math', 'template', 'noscript', 'iframe', 'select', 'option', 'input', 'nav', 'header', 'footer', 'aside' ), true ) ) {
			return true; }
		if ( $e->hasAttribute( 'hidden' ) || strtolower( $e->getAttribute( 'aria-hidden' ) ) === 'true' ) {
			return true; }
		if ( preg_match( '/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden)\b/i', $e->getAttribute( 'style' ) ) ) {
			return true; }
		$class = ' ' . $e->getAttribute( 'class' ) . ' ';
		return preg_match( '/\b(?:screen-reader-text|sr-only|elementor-location-header|elementor-location-footer|widget-area|sidebar|menu)\b/i', $class ) === 1;
	}
	private static function parse( $html ) {
		$doc = new DOMDocument( '1.0', 'UTF-8' );
		$id  = 'mcp-link-' . bin2hex( random_bytes( 8 ) );
		$old = libxml_use_internal_errors( true );
		try {
			$ok = $doc->loadHTML( '<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div id="' . $id . '">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $old );}
			$root = $doc->getElementById( $id );
			$body = $doc->getElementsByTagName( 'body' )->item( 0 );
			if ( ! $ok || ! $root || ! $body || $root->parentNode !== $body || $body->childNodes->length !== 1 ) {
				self::invalid( 'Linking HTML could not be safely parsed.' ); }
			return array( $doc, $root );
	}
	private static function walk( $node, $area, &$nodes, &$anchors, &$tag, &$heading, &$order, $depth = 0 ) {
		if ( $depth > 100 ) {
			self::invalid( 'Linking DOM depth exceeded.' ); }
		if ( $node instanceof DOMText ) {
			if ( trim( $node->nodeValue ) !== '' ) {
				$nodes[] = array(
					'node'    => $node,
					'area'    => $area,
					'tag'     => $tag,
					'heading' => $heading,
					'order'   => $order++,
				); }
			return;}
		if ( ! ( $node instanceof DOMElement ) || self::forbidden( $node ) ) {
			return; }
		$name = strtolower( $node->tagName );
		if ( $name === 'br' ) {
			++$tag;
			return;}
		if ( $name === 'p' ) {
			++$tag; }
		if ( preg_match( '/^h[1-6]$/D', $name ) ) {
			++$heading; }
		if ( $name === 'a' ) {
			$anchors[] = array(
				'node'    => $node,
				'area'    => $area,
				'tag'     => $tag,
				'heading' => $heading,
				'order'   => $order++,
			);
			return;
		}
		foreach ( $node->childNodes as $child ) {
			self::walk( $child, $area, $nodes, $anchors, $tag, $heading, $order, $depth + 1 ); }
		if ( $name === 'p' ) {
			++$tag; }
	}
	private static function count_link( $g, $k, $c, &$counts, &$kwcounts, &$paragraphs, $groups ) {
		$counts[ $g ]           = ( $counts[ $g ] ?? 0 ) + 1;
		$kwcounts[ $g ][ $k ]   = ( $kwcounts[ $g ][ $k ] ?? 0 ) + 1;
		$p                      = $c[ $groups[ $g ]['paragraph_mode'] ];
		$paragraphs[ $g ][ $p ] = ( $paragraphs[ $g ][ $p ] ?? 0 ) + 1;
	}
	private static function room( $c, $groups, $counts, $paragraphs ) {
		$g     = $c['g'];
		$group = $groups[ $g ];
		$p     = $c[ $group['paragraph_mode'] ];
		return ( $counts[ $g ] ?? 0 ) < $group['max_per_page'] && ( ! $group['max_per_paragraph'] || ( $paragraphs[ $g ][ $p ] ?? 0 ) < $group['max_per_paragraph'] );
	}
	private static function overlaps( $a, $b ) {
		return $a['n'] === $b['n'] && $a['start'] < $b['end'] && $b['start'] < $a['end'];}
	private static function collision( $c, $spans ) {
		foreach ( $spans[ $c['n'] ] ?? array() as $x ) {
			if ( self::overlaps( $c, $x ) ) {
				return true; }
		}
		return false;}
	private static function ordered( $a, $b ) {
		return ( $a['n'] <=> $b['n'] ) ?: ( $a['start'] <=> $b['start'] ) ?: ( $a['g'] <=> $b['g'] ) ?: ( $a['k'] <=> $b['k'] );}
	public static function render( $areas, $config, $page_url, $page_id = 0, $is_home = false, $force = false ) {
		$original = $areas;
		if ( ! is_array( $areas ) || array_values( $areas ) !== $areas || count( $areas ) > 30 || ! class_exists( 'DOMDocument' ) || ! function_exists( 'mb_strtolower' ) ) {
			return array(
				'areas'     => $original,
				'inserted'  => 0,
				'rewritten' => 0,
				'status'    => 'unsupported',
			); }
		$c = self::validate( $config );
		if ( ( ! $c['enabled'] && ! $force ) || ( $is_home && ! $c['link_on_home'] ) || in_array( (int) $page_id, $c['excluded_pages'], true ) || ! $c['groups'] ) {
			return array(
				'areas'     => $original,
				'inserted'  => 0,
				'rewritten' => 0,
				'status'    => 'disabled_or_excluded',
			); }
		$page = self::url_key( $page_url, home_url( '/' ) );if ( $page === null ) {
			return array(
				'areas'     => $original,
				'inserted'  => 0,
				'rewritten' => 0,
				'status'    => 'invalid_page',
			); }
		$bytes = 0;foreach ( $areas as $html ) {
			if ( ! is_string( $html ) || ( $bytes += strlen( $html ) ) > self::MAX_BYTES || ! preg_match( '//u', $html ) ) {
				return array(
					'areas'     => $original,
					'inserted'  => 0,
					'rewritten' => 0,
					'status'    => 'budget_exceeded',
				); }
		}
		try {
			$groups   = $c['groups'];
			$keywords = array();
			$index    = array();
			foreach ( $groups as $g => $group ) {
				if ( $group['only_on'] && ! in_array( (int) $page_id, $group['only_on'], true ) ) {
					continue; }
				$self = self::url_key( $group['url'], home_url( '/' ) ) === $page;
				foreach ( $group['keywords'] as $k => $kw ) {
					$n = self::norm( $kw, $c['zwnj_as_space'] );$row = array(
						'g'       => $g,
						'k'       => $k,
						'nrm'     => $n,
						'length'  => mb_strlen( $n, 'UTF-8' ),
						'pattern' => self::pattern( $n, $c['zwnj_as_space'] ),
						'self'    => $self,
					);
					$keywords[]  = $row;
					$index[ $n ] = $row;
				}
			}
			usort(
				$keywords,
				function ( $a, $b ) {
					return ( $b['length'] <=> $a['length'] ) ?: ( $a['g'] <=> $b['g'] ) ?: ( $a['k'] <=> $b['k'] );
				}
			);
			$docs    = array();
			$nodes   = array();
			$anchors = array();
			$tag     = 0;
			$heading = 0;
			$order   = 0;
			$dirty   = array();
			foreach ( $areas as $i => $html ) {
				if ( $html === '' ) {
					continue; }
				$docs[ $i ] = self::parse( $html );
				++$tag;
				self::walk( $docs[ $i ][1], $i, $nodes, $anchors, $tag, $heading, $order );
			}
			if ( count( $nodes ) > 15000 || count( $anchors ) > 10000 || count( $nodes ) * count( $keywords ) > 1500000 ) {
				self::invalid( 'Linking node budget exceeded.' ); }
			$counts     = array();
			$kwcounts   = array();
			$paragraphs = array();
			$rewritten  = 0;
			foreach ( $anchors as $a ) {
				$node = $a['node'];
				if ( ! $node->hasAttribute( 'href' ) ) {
					continue; }
				$href = $node->getAttribute( 'href' );
				if ( $href === '' || $href[0] === '#' || preg_match( '~^mailto:~i', $href ) ) {
					continue; }
				$n   = self::norm( $node->textContent, $c['zwnj_as_space'] );
				$row = $index[ $n ] ?? null;
				if ( ! $row || $row['self'] ) {
					continue; }
				$g        = $row['g'];
				$k        = $row['k'];
				$target   = $groups[ $g ]['url'];
				$existing = self::url_key( $href, $page_url );
				if ( $existing === null ) {
					continue; }  // Unknown or non-web link remains untouched.
				if ( $existing !== self::url_key( $target, home_url( '/' ) ) ) {
					$node->setAttribute( 'href', $target );
					$dirty[ $a['area'] ] = true;
					++$rewritten;}
				self::count_link( $g, $k, $a, $counts, $kwcounts, $paragraphs, $groups );
			}
			$reserved   = array();
			$candidates = array();
			$all        = array();
			$seen       = 0;
			foreach ( $keywords as $kw ) {
				foreach ( $nodes as $i => $n ) {
					$ok = preg_match_all( $kw['pattern'], $n['node']->nodeValue, $hits, PREG_OFFSET_CAPTURE );
					if ( $ok === false ) {
						self::invalid( 'Linking matcher failed.' ); }
					foreach ( $hits[0] ?? array() as $hit ) {
						if ( ++$seen > self::MAX_MATCHES ) {
							self::invalid( 'Linking match budget exceeded.' ); }
						$m     = array(
							'n'       => $i,
							'start'   => $hit[1],
							'end'     => $hit[1] + strlen( $hit[0] ),
							'g'       => $kw['g'],
							'k'       => $kw['k'],
							'tag'     => $n['tag'],
							'heading' => $n['heading'],
							'length'  => $kw['length'],
							'self'    => $kw['self'],
						);
						$all[] = $m;
						if ( self::collision( $m, $reserved ) ) {
							continue; }
						$reserved[ $i ][] = $m;
						if ( ! $m['self'] ) {
							$candidates[ $m['g'] ][] = $m; }
					}
				}
			}
			$chosen   = array();
			$inserted = 0;
			foreach ( $groups as $g => $group ) {
				$pool = $candidates[ $g ] ?? array();
				usort( $pool, array( __CLASS__, 'ordered' ) );
				while ( $pool && ( $counts[ $g ] ?? 0 ) < $group['max_per_page'] ) {
					$best = null;
					$rank = null;
					foreach ( $pool as $i => $m ) {
						if ( ! self::room( $m, $groups, $counts, $paragraphs ) ) {
							continue; }
						$r = $c['diversity'] ? array( $kwcounts[ $g ][ $m['k'] ] ?? 0, $m['k'], $m['n'], $m['start'] ) : array( $m['n'], $m['start'] );
						if ( $rank === null || $r < $rank ) {
							$rank = $r;
							$best = $i;}
					}
					if ( $best === null ) {
						break; }
					$m = $pool[ $best ];
					unset( $pool[ $best ] );
					$chosen[ $m['n'] ][] = $m;
					self::count_link( $g, $m['k'], $m, $counts, $kwcounts, $paragraphs, $groups );
					++$inserted;
				}
			}
			if ( $c['release_long_after_cap'] || $c['short_once_inside_long'] ) {
				foreach ( $all as $m ) {
					if ( $m['self'] || ! self::room( $m, $groups, $counts, $paragraphs ) || self::collision( $m, $chosen ) ) {
						continue; }
					$long = null;
					foreach ( $reserved[ $m['n'] ] ?? array() as $r ) {
						if ( $r['length'] > $m['length'] && $r['start'] <= $m['start'] && $r['end'] >= $m['end'] && ! $r['self'] ) {
							$long = $r;
							break;}
					}
					if ( ! $long ) {
						continue; }
					$released = $c['release_long_after_cap'] && ( $counts[ $long['g'] ] ?? 0 ) >= $groups[ $long['g'] ]['max_per_page'];
					$once     = $c['short_once_inside_long'] && ( $kwcounts[ $m['g'] ][ $m['k'] ] ?? 0 ) === 0;
					if ( ! $released && ! $once ) {
						continue; }
					$chosen[ $m['n'] ][] = $m;
					self::count_link( $m['g'], $m['k'], $m, $counts, $kwcounts, $paragraphs, $groups );
					++$inserted;
				}
			}
			foreach ( $chosen as $i => $spans ) {
				$n      = $nodes[ $i ];
				$node   = $n['node'];
				$doc    = $node->ownerDocument;
				$parent = $node->parentNode;
				$text   = $node->nodeValue;
				$pos    = 0;
				usort( $spans, array( __CLASS__, 'ordered' ) );
				foreach ( $spans as $m ) {
					if ( $m['start'] > $pos ) {
						$parent->insertBefore( $doc->createTextNode( substr( $text, $pos, $m['start'] - $pos ) ), $node ); }
					$link = $doc->createElement( 'a' );
					$link->setAttribute( 'href', $groups[ $m['g'] ]['url'] );
					$link->appendChild( $doc->createTextNode( substr( $text, $m['start'], $m['end'] - $m['start'] ) ) );
					$parent->insertBefore( $link, $node );
					$pos = $m['end'];
				}
				if ( $pos < strlen( $text ) ) {
					$parent->insertBefore( $doc->createTextNode( substr( $text, $pos ) ), $node ); }
				$parent->removeChild( $node );
				$dirty[ $n['area'] ] = true;
			}
			foreach ( $dirty as $i => $unused ) {
				$out = '';
				foreach ( $docs[ $i ][1]->childNodes as $child ) {
					$out .= $docs[ $i ][0]->saveHTML( $child ); }
				$areas[ $i ] = $out;}
			return array(
				'areas'     => $areas,
				'inserted'  => $inserted,
				'rewritten' => $rewritten,
				'status'    => 'ok',
			);
		} catch ( Throwable $e ) {
			return array(
				'areas'     => $original,
				'inserted'  => 0,
				'rewritten' => 0,
				'status'    => 'safe_fallback',
			);}
	}
}
