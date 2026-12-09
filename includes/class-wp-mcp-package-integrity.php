<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Optional strict WordPress.org published SHA-256 file manifest verification before native installation. */
final class WP_MCP_Package_Integrity {
	public static function required() {
		return defined( 'WP_MCP_REQUIRE_PLUGIN_SHA256' ) && WP_MCP_REQUIRE_PLUGIN_SHA256 === true;}
	private static function path( $p ) {
		return is_string( $p ) && strlen( $p ) <= 512 && $p !== '' && $p[0] !== '/' && strpos( $p, chr( 92 ) ) === false && ! preg_match( '/[\x00-\x1f\x7f]/', $p ) && ! array_intersect( explode( '/', $p ), array( '', '.', '..' ) );
	}
	public static function manifest( $slug, $version ) {
		if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,79}$/D', $slug ) || ! is_string( $version ) || ! preg_match( '/^[0-9][0-9A-Za-z._-]{0,39}$/D', $version ) ) {
			throw new Exception( 'Invalid package checksum identity.' );
		}
		$r = wp_safe_remote_get(
			'https://downloads.wordpress.org/plugin-checksums/' . $slug . '/' . $version . '.json',
			array(
				'timeout'             => 15,
				'redirection'         => 0,
				'sslverify'           => true,
				'limit_response_size' => 4194305,
			)
		);
		if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) !== 200 ) {
			throw new Exception( 'Official SHA256 manifest unavailable.' );
		}
		$body = wp_remote_retrieve_body( $r );
		if ( ! is_string( $body ) || strlen( $body ) > 4194304 ) {
			throw new Exception( 'Official SHA256 manifest unavailable.' );
		}
		$json  = json_decode( $body, true, 16 );
		$files = $json['files'] ?? null;
		if ( ! is_array( $files ) || ! $files || count( $files ) > 10000 ) {
			throw new Exception( 'Invalid official SHA256 manifest.' );
		}
		$out = array();
		foreach ( $files as $p => $v ) {
			if ( ! self::path( $p ) || ! is_array( $v ) || ! isset( $v['sha256'] ) ) {
				throw new Exception( 'Invalid official SHA256 manifest.' );
			}
			$hashes = (array) $v['sha256'];
			if ( ! $hashes || count( $hashes ) > 8 ) {
				throw new Exception( 'Invalid official SHA256 manifest.' );
			}
			foreach ( $hashes as &$h ) {
				if ( ! is_string( $h ) || ! preg_match( '/^[a-fA-F0-9]{64}$/D', $h ) ) {
					throw new Exception( 'Invalid official SHA256 manifest.' );
				}
				$h = strtolower( $h );
			}unset( $h );
			$out[ $p ] = $hashes;
		}
		return $out;
	}
	public static function verify_tree( $source, $remote, $slug, $manifest ) {
		clearstatcache( true );
		$root = realpath( $source );
		$base = realpath( $remote );
		if ( ! $root || ! $base || basename( $root ) !== $slug || strpos( $root, $base . DIRECTORY_SEPARATOR ) !== 0 || is_link( rtrim( $source, '/\\' ) ) ) {
			throw new Exception( 'Unexpected extracted package directory.' );
		}
		$seen    = array();
		$total   = 0;
		$entries = 0;
		$it      = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $it as $f ) {
			if ( ++$entries > 10000 || $f->isLink() ) {
				throw new Exception( 'Extracted package integrity check failed.' );
			}
			if ( $f->isDir() ) {
				continue;
			}
			$p   = $f->getPathname();
			$rel = substr( $p, strlen( $root ) + 1 );
			clearstatcache( true, $p );
			$st = @lstat( $p );
			if ( ! self::path( $rel ) || ! isset( $manifest[ $rel ] ) || ! WP_MCP_Stable_File::regular( $st ) || realpath( $p ) !== $p || ( $total += $st['size'] ) > 134217728 ) {
				throw new Exception( 'Extracted package integrity check failed.' );
			}
			$fh = @fopen( $p, 'rb' );
			if ( ! $fh ) {
				throw new Exception( 'Extracted package integrity check failed.' );
			}
			try {
				if ( ! WP_MCP_Stable_File::same( $st, fstat( $fh ) ) ) {
					throw new Exception( 'Extracted package integrity check failed.' );
				}
				$ctx = hash_init( 'sha256' );
				$n   = hash_update_stream( $ctx, $fh, $st['size'] + 1 );
				$h   = hash_final( $ctx );
				clearstatcache( true, $p );
				if ( $n !== $st['size'] || ! WP_MCP_Stable_File::same( $st, fstat( $fh ) ) || ! WP_MCP_Stable_File::same( $st, @lstat( $p ) ) || ! in_array( $h, $manifest[ $rel ], true ) ) {
					throw new Exception( 'Extracted package integrity check failed.' );
				}
			} finally {
				fclose( $fh );}
			$seen[ $rel ] = true;
		}
		if ( count( $seen ) !== count( $manifest ) ) {
			throw new Exception( 'Extracted package integrity check failed.' );
		}
		return true;
	}
}
