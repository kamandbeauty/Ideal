<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded stable reads from a canonical local file. No advisory-lock assumption. */
final class WP_MCP_Stable_File {
	public static function regular( $st ) {
		return is_array( $st ) && isset( $st['mode'], $st['dev'], $st['ino'], $st['size'] ) && ( $st['mode'] & 0170000 ) === 0100000;}
	public static function same( $a, $b ) {
		return self::regular( $a ) && self::regular( $b ) && $a['dev'] === $b['dev'] && $a['ino'] === $b['ino'] && $a['size'] === $b['size'] && $a['mtime'] === $b['mtime'] && $a['ctime'] === $b['ctime'];
	}
	public static function snapshot( $path, $limit ) {
		clearstatcache( true );
		if ( ! is_string( $path ) || realpath( $path ) !== $path ) {
			throw new Exception( 'File changed during read; retry.' );
		}
		$before = @lstat( $path );
		if ( ! self::regular( $before ) || $before['size'] < 0 || $before['size'] > $limit ) {
			throw new Exception( 'File unavailable or too large.' );
		}
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			throw new Exception( 'File unavailable or too large.' );
		}
		try {
			$opened = fstat( $fh );
			if ( ! self::same( $before, $opened ) ) {
				throw new Exception( 'File changed during read; retry.' );
			}
			$data = stream_get_contents( $fh, $limit + 1 );
			if ( ! is_string( $data ) || strlen( $data ) !== (int) $opened['size'] || fseek( $fh, 0 ) !== 0 ) {
				throw new Exception( 'File changed during read; retry.' );
			}
			$check = stream_get_contents( $fh, $limit + 1 );
			clearstatcache( true );
			if ( ! is_string( $check ) || $check !== $data || ! self::same( $opened, fstat( $fh ) ) || ! self::same( $opened, @lstat( $path ) ) || realpath( $path ) !== $path ) {
				throw new Exception( 'File changed during read; retry.' );
			}
			return $data;
		} finally {
			fclose( $fh );}
	}
}
