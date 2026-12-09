<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Local, private temporary leases. Kernel locks, not lock-file existence, represent ownership. */
final class WP_MCP_Temp {
	const MAX_LEASES       = 32;
	const MIN_FREE         = 67108864;
	private static $leases = array();
	public static function boot() {
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );}
	private static function inside( $p, $root ) {
		return $p === $root || strpos( $p, $root . DIRECTORY_SEPARATOR ) === 0;}
	private static function private_dir( $p ) {
		clearstatcache( true );
		return is_dir( $p ) && ! is_link( $p ) && realpath( $p ) === $p && ( fileperms( $p ) & 0777 ) === 0700 && ( ! function_exists( 'posix_geteuid' ) || fileowner( $p ) === posix_geteuid() );
	}
	private static function root( $create ) {
		$configured = defined( 'WP_MCP_TEMP_DIR' ) ? WP_MCP_TEMP_DIR : null;
		if ( $configured !== null && ( ! is_string( $configured ) || ! self::private_dir( $configured ) ) ) {
			throw new Exception( 'Private MCP temporary directory unavailable.' );
		}
		$base = realpath( $configured ?? sys_get_temp_dir() );
		if ( ! $base || ! is_dir( $base ) || ! is_writable( $base ) ) {
			throw new Exception( 'Private MCP temporary directory unavailable.' );
		}
		$root   = $base . '/wp-mcp-temp-' . substr( hash( 'sha256', realpath( ABSPATH ) . '|' . get_current_blog_id() ), 0, 32 );
		$public = array( realpath( ABSPATH ), realpath( WP_CONTENT_DIR ) );
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$public[] = realpath( $_SERVER['DOCUMENT_ROOT'] );
		}
		foreach ( array_filter( $public ) as $p ) {
			if ( $p !== DIRECTORY_SEPARATOR && ( self::inside( $root, $p ) || self::inside( $p, $root ) ) ) {
				throw new Exception( 'Private MCP temporary directory unavailable.' );
			}
		}
		if ( ! is_dir( $root ) && $create ) {
			@mkdir( $root, 0700 );
		}
		if ( ! is_dir( $root ) && ! $create && ! is_link( $root ) ) {
			return null;
		}
		if ( ! self::private_dir( $root ) ) {
			throw new Exception( 'Private MCP temporary directory unavailable.' );
		}
		return $root;
	}
	private static function handle( $path, $mode ) {
		clearstatcache( true, $path );
		if ( is_link( $path ) ) {
			return false;
		}
		$fh = @fopen( $path, $mode );
		if ( ! $fh ) {
			return false;
		}
		@chmod( $path, 0600 );
		$a = fstat( $fh );
		clearstatcache( true, $path );
		$b = @lstat( $path );
		if ( ! WP_MCP_Stable_File::regular( $a ) || ! WP_MCP_Stable_File::regular( $b ) || $a['dev'] !== $b['dev'] || $a['ino'] !== $b['ino'] || ( $b['mode'] & 0077 ) !== 0 || ! flock( $fh, LOCK_EX | LOCK_NB ) ) {
			fclose( $fh );
			return false;
		}
		return $fh;
	}
	private static function remove_dir( $dir, $lease ) {
		// Never follow symlinks or recursively delete arbitrary contents.
		if ( ! self::private_dir( $dir ) ) {
			return false;
		}
		$names = array_values( array_diff( scandir( $dir ) ?: array(), array( '.', '..' ) ) );
		if ( array_diff( $names, array( '.lease', 'payload.tmp', 'payload.tmp.webp' ) ) ) {
			return false;
		}
		foreach ( $names as $n ) {
			$p = $dir . '/' . $n;
			clearstatcache( true, $p );
			if ( is_link( $p ) || ! is_file( $p ) ) {
				return false;
			}
		}
		$path = $dir . '/.lease';
		$a    = fstat( $lease );
		clearstatcache( true, $path );
		$b = @lstat( $path );
		if ( ! WP_MCP_Stable_File::regular( $a ) || ! WP_MCP_Stable_File::regular( $b ) || $a['dev'] !== $b['dev'] || $a['ino'] !== $b['ino'] ) {
			return false;
		}
		foreach ( array( 'payload.tmp', 'payload.tmp.webp' ) as $n ) {
			if ( is_file( $dir . '/' . $n ) && ! @unlink( $dir . '/' . $n ) ) {
				return false;
			}
		}
		if ( ! @unlink( $path ) ) {
			return false;
		}
		return @rmdir( $dir );
	}
	public static function create() {
		$root       = self::root( true );
		$allocation = self::handle( $root . '/.allocation.lock', 'c+b' );
		if ( ! $allocation ) {
			throw new Exception( 'Temporary storage busy; retry.' );
		}
		$dir   = null;
		$lease = null;
		try {
			$count = 0;
			foreach ( new DirectoryIterator( $root ) as $f ) {
				if ( preg_match( '/^job-[a-f0-9]{32}$/D', $f->getFilename() ) && ++$count >= self::MAX_LEASES ) {
					throw new Exception( 'MCP temporary storage capacity reached.' );
				}
			}
			$free = @disk_free_space( $root );
			if ( $free === false || $free < self::MIN_FREE ) {
				throw new Exception( 'MCP temporary storage capacity reached.' );
			}
			$dir = $root . '/job-' . bin2hex( random_bytes( 16 ) );
			if ( ! mkdir( $dir, 0700 ) || ! self::private_dir( $dir ) ) {
				throw new Exception( 'Private MCP temporary directory unavailable.' );
			}
			$lease = self::handle( $dir . '/.lease', 'x+b' );
			if ( ! $lease ) {
				throw new Exception( 'Cannot allocate temporary file.' );
			}
			$file = $dir . '/payload.tmp';
			$fh   = @fopen( $file, 'x+b' );
			if ( ! $fh ) {
				throw new Exception( 'Cannot allocate temporary file.' );
			}
			try {
				if ( ! chmod( $file, 0600 ) ) {
					throw new Exception( 'Cannot allocate temporary file.' );
				}
			} finally {
				fclose( $fh );}
				self::$leases[ $file ] = $lease;
				$lease                 = null;
				return $file;
		} catch ( Throwable $e ) {
			if ( is_resource( $lease ) ) {
				self::remove_dir( $dir, $lease );
				fclose( $lease );
			} elseif ( $dir && is_dir( $dir ) && ! is_link( $dir ) ) {
				@rmdir( $dir );
			}
			throw $e;
		} finally {
			fclose( $allocation );}
	}
	public static function release( $file ) {
		if ( ! isset( self::$leases[ $file ] ) ) {
			return;
		}
		$lease = self::$leases[ $file ];
		unset( self::$leases[ $file ] );
		try {
			if ( ! self::remove_dir( dirname( $file ), $lease ) ) {
				error_log( 'WordPress MCP: temporary lease needs cleanup.' );
			}
		} finally {
			fclose( $lease );}
	}
	public static function cleanup() {
		try {
			$root = self::root( false );
			if ( ! $root ) {
				return;
			}
			$allocation = self::handle( $root . '/.allocation.lock', 'c+b' );
			if ( ! $allocation ) {
				return;
			}
			try {
				$checked = 0;
				foreach ( new DirectoryIterator( $root ) as $f ) {
					if ( ! preg_match( '/^job-[a-f0-9]{32}$/D', $f->getFilename() ) ) {
						continue;
					}
					if ( ++$checked > self::MAX_LEASES ) {
						break;
					}
					$dir = $f->getPathname();
					clearstatcache( true, $dir );
					if ( ! self::private_dir( $dir ) || filemtime( $dir ) > time() - DAY_IN_SECONDS ) {
						continue;
					}
					$path = $dir . '/.lease';
					if ( ! file_exists( $path ) && ! is_link( $path ) ) {
						@rmdir( $dir );
						continue;}
					// Only dead owners have released the kernel lock. The
					// timestamp limits retention, not whether a lock is active.
					$lease = self::handle( $path, 'r+b' );
					if ( ! $lease ) {
						continue;
					}
					try {
						self::remove_dir( $dir, $lease );} finally {
						fclose( $lease );}
				}
			} finally {
				fclose( $allocation );}
		} catch ( Throwable $e ) {
			error_log( 'WordPress MCP: temporary cleanup unavailable.' );}
	}
}
