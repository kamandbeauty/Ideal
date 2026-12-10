<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Owner-configured local log, bounded severity counts only. No raw lines. */
final class WP_MCP_PHP_Log_Summary {
	public static function definitions() {
		return array(
			array(
				'wp_php_log_summary',
				'Read bounded counts of recognizable PHP severity markers in an owner-configured private local log. Does not disclose raw messages, paths, request data, credentials or stack traces.',
				array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				true,
			),
		);}
	public static function find( $n ) {
		return $n === 'wp_php_log_summary' ? self::definitions()[0] : null;}
	private static function inside( $p, $root ) {
		return $root && ( $p === $root || strpos( $p, $root . DIRECTORY_SEPARATOR ) === 0 );}
	private static function regular( $st ) {
		return is_array( $st ) && isset( $st['mode'], $st['dev'], $st['ino'], $st['size'] ) && ( $st['mode'] & 0170000 ) === 0100000;}
	private static function same_file( $a, $b ) {
		return self::regular( $a ) && self::regular( $b ) && $a['dev'] === $b['dev'] && $a['ino'] === $b['ino'];}
	public static function dispatch( $n, $a ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		if ( ! defined( 'WP_MCP_PHP_LOG_FILE' ) || ! is_string( WP_MCP_PHP_LOG_FILE ) ) {
			return array(
				'available' => false,
				'reason'    => 'owner_private_log_configuration_required',
			);
		}
		$file = WP_MCP_PHP_LOG_FILE;
		clearstatcache( true );
		$path = realpath( $file );
		if ( ! $path || is_link( $file ) || ! is_file( $path ) || ! is_readable( $path ) || ! is_string( $file ) || $file !== $path ) {
			throw new Exception( 'Canonical local regular log file required.' );
		}
		$roots = array( realpath( ABSPATH ), realpath( WP_CONTENT_DIR ) );
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$roots[] = realpath( $_SERVER['DOCUMENT_ROOT'] );
		}
		foreach ( $roots as $root ) {
			if ( self::inside( $path, $root ) ) {
				throw new Exception( 'Log must be outside public WordPress directories.' );
			}
		}
		// Verify that the opened handle still refers to the validated regular file.
		clearstatcache( true, $path );
		$before = @lstat( $path );
		if ( ! self::regular( $before ) || realpath( $path ) !== $path ) {
			throw new Exception( 'Private log changed; retry.' );
		}
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			throw new Exception( 'Cannot open private log.' );
		}
		try {
			$st = fstat( $fh );
			clearstatcache( true, $path );
			$after = @lstat( $path );
			if ( ! self::same_file( $before, $st ) || ! self::same_file( $st, $after ) || realpath( $path ) !== $path ) {
				throw new Exception( 'Private log changed; retry.' );
			}
			$size    = (int) $st['size'];
			$start   = max( 0, $size - 262144 );
			$partial = false;
			$previous = null;
			if ( $start > 0 ) {
				if ( fseek( $fh, $start - 1, SEEK_SET ) !== 0 ) {
					throw new Exception( 'Cannot read log tail.' );
				}
				$previous = fread( $fh, 1 );
				if ( ! is_string( $previous ) || strlen( $previous ) !== 1 ) {
					throw new Exception( 'Private log changed; retry.' );
				}
				$partial = $previous !== "\n" && $previous !== "\r";
			}
			if ( fseek( $fh, $start, SEEK_SET ) !== 0 ) {
				throw new Exception( 'Cannot read log tail.' );
			}
			$data = stream_get_contents( $fh, min( 262144, $size - $start ) );
			if ( ! is_string( $data ) || strlen( $data ) !== min( 262144, $size - $start ) ) {
				throw new Exception( 'Private log changed; retry.' );
			}
			// Read the same bounded range again. Appends are allowed, but
			// rotation, copytruncate or changed bytes invalidate the sample.
			if ( $start > 0 ) {
				if ( fseek( $fh, $start - 1, SEEK_SET ) !== 0 || fread( $fh, 1 ) !== $previous ) {
					throw new Exception( 'Private log record boundary changed; retry.' );
				}
			}
			if ( fseek( $fh, $start, SEEK_SET ) !== 0 ) {
				throw new Exception( 'Private log changed; retry.' );
			}
			$again = stream_get_contents( $fh, min( 262144, $size - $start ) );
			clearstatcache( true );
			$final   = fstat( $fh );
			$current = @lstat( $path );
			if ( ! is_string( $again ) || $again !== $data || ! self::same_file( $st, $final ) || ! self::same_file( $final, $current ) || $final['size'] < $size || $current['size'] < $size || realpath( $path ) !== $path ) {
				throw new Exception( 'Private log changed; retry.' );
			}
			// Ignore a writer's unfinished trailing record.
			$trailing_partial = false;
			if ( $data !== '' && substr( $data, -1 ) !== "\n" && substr( $data, -1 ) !== "\r" ) {
				$trailing_partial = true;
				$last = max( strrpos( $data, "\n" ) === false ? -1 : strrpos( $data, "\n" ), strrpos( $data, "\r" ) === false ? -1 : strrpos( $data, "\r" ) );
				$data = $last < 0 ? '' : substr( $data, 0, $last + 1 );
			}
			if ( $partial ) {
				$p    = strcspn( $data, "\r\n" );
				$data = $p === strlen( $data ) ? '' : substr( $data, $p + 1 );}
		} finally {
			fclose( $fh );}
		$counts  = array(
			'fatal'      => 0,
			'parse'      => 0,
			'warning'    => 0,
			'notice'     => 0,
			'deprecated' => 0,
			'other_php'  => 0,
		);
		$lines   = 0;
		$matched = 0;
		foreach ( preg_split( '/\r\n|\n|\r/', $data ) as $line ) {
			if ( $line === '' ) {
				continue;
			}
			$lines++;
			if ( ! preg_match( '/^(?:\[[^\]\r\n]{1,100}\]\s*)?PHP\s+(Fatal error|Parse error|Warning|Notice|Deprecated|Recoverable fatal error|Strict Standards|Error)\s*:/i', $line, $m ) ) {
				continue;
			}
			$map = array(
				'fatal error'             => 'fatal',
				'recoverable fatal error' => 'fatal',
				'parse error'             => 'parse',
				'warning'                 => 'warning',
				'notice'                  => 'notice',
				'deprecated'              => 'deprecated',
			);
			$counts[ $map[ strtolower( $m[1] ) ] ?? 'other_php' ]++;
			$matched++;
		}
		return array(
			'available'              => true,
			'bytes_examined'         => strlen( $data ),
			'tail_only'              => $start > 0,
			'leading_partial_record_skipped' => $partial,
			'trailing_partial_record_skipped' => $trailing_partial,
			'rotated_history_included' => false,
			'bounded_range_read_twice' => true,
			'nonempty_lines'         => $lines,
			'recognized_php_entries' => $matched,
			'severity_counts'        => $counts,
			'raw_log_returned'       => false,
			'scope'                  => 'Last at most 256 KiB of complete records in the current log; rotated history excluded. Recognizes common PHP error-log formats only. No claim that unmatched lines are harmless or that zero counts mean a healthy site.',
		);
	}
}
