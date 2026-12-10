<?php
/**
 * Private temporary file leases and bounded cleanup.
 *
 * @package WordPress_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Local, private temporary leases. Kernel locks, not lock-file existence, represent ownership. */
final class WP_MCP_Temp {
	const MAX_LEASES = 32;
	const MAX_SCAN_ENTRIES = 256;
	const MIN_FREE   = 67108864;
	/**
	 * Request-owned open lease handles indexed by payload path.
	 *
	 * @var array<string, resource>
	 */
	private static $leases = array();
	/**
	 * Register the scheduled maintenance callback.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );
	}
	/**
	 * Check canonical path containment at directory boundaries.
	 *
	 * @param string $p    Candidate path.
	 * @param string $root Directory root.
	 * @return bool
	 */
	private static function inside( $p, $root ) {
		return $p === $root || 0 === strpos( $p, $root . DIRECTORY_SEPARATOR );
	}
	/**
	 * Verify private directory identity, permissions and ownership.
	 *
	 * @param string $p Directory path.
	 * @return bool
	 */
	private static function private_dir( $p ) {
		clearstatcache( true );
		return is_dir( $p ) && ! is_link( $p ) && realpath( $p ) === $p && 0700 === ( fileperms( $p ) & 0777 ) && ( ! function_exists( 'posix_geteuid' ) || fileowner( $p ) === posix_geteuid() );
	}
	/**
	 * Resolve the private per-site temporary directory.
	 *
	 * @param bool $create Whether creation is permitted.
	 * @return string|null
	 * @throws Exception If private temporary storage is unavailable.
	 */
	private static function root( $create ) {
		$configured = defined( 'WP_MCP_TEMP_DIR' ) ? WP_MCP_TEMP_DIR : null;
		if ( null !== $configured && ( ! is_string( $configured ) || ! self::private_dir( $configured ) ) ) {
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
			if ( DIRECTORY_SEPARATOR !== $p && ( self::inside( $root, $p ) || self::inside( $p, $root ) ) ) {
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
	/**
	 * Acquire an exclusive nonblocking kernel lock on a verified file.
	 *
	 * @param string $path Lease path.
	 * @param string $mode File open mode.
	 * @return resource|false
	 */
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
		if ( ! WP_MCP_Stable_File::regular( $a ) || ! WP_MCP_Stable_File::regular( $b ) || $a['dev'] !== $b['dev'] || $a['ino'] !== $b['ino'] || 0 !== ( $b['mode'] & 0077 ) || ! flock( $fh, LOCK_EX | LOCK_NB ) ) {
			fclose( $fh );
			return false;
		}
		return $fh;
	}
	/**
	 * Remove only recognized lease files while the caller owns the lock.
	 *
	 * @param string   $dir   Private lease directory.
	 * @param resource $lease Locked lease handle.
	 * @return bool
	 */
	private static function remove_dir( $dir, $lease ) {
		// Never follow symlinks or recursively delete arbitrary contents.
		if ( ! self::private_dir( $dir ) ) {
			return false;
		}
		$names = array_values( array_diff( scandir( $dir ) ?: array(), array( '.', '..' ) ) );
		if ( array_diff( $names, array( '.lease', 'payload.tmp', 'payload.tmp.webp', 'state.json', 'state.new' ) ) ) {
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
		foreach ( array( 'payload.tmp', 'payload.tmp.webp', 'state.json', 'state.new' ) as $n ) {
			if ( is_file( $dir . '/' . $n ) && ! @unlink( $dir . '/' . $n ) ) {
				return false;
			}
		}
		if ( ! @unlink( $path ) ) {
			return false;
		}
		return @rmdir( $dir );
	}
	/**
	 * Allocate a private payload under a retained lease.
	 *
	 * @return string
	 * @throws Exception If private temporary storage is unavailable.
	 */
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
			$scanned = 0;
			foreach ( new DirectoryIterator( $root ) as $f ) {
				if ( ++$scanned > self::MAX_SCAN_ENTRIES ) {
					throw new Exception( 'Temporary storage contains unexpected entries; host review required.' );
				}
				if ( preg_match( '/^job-[a-f0-9]{32}$/D', $f->getFilename() ) && ++$count >= self::MAX_LEASES ) {
					throw new Exception( 'MCP temporary storage capacity reached.' );
				}
			}
			$free = @disk_free_space( $root );
			if ( false === $free || $free < self::MIN_FREE ) {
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
				fclose( $fh );
			}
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
			fclose( $allocation );
		}
	}
	/**
	 * Persist bounded metadata in a private, currently locked lease.
	 * Atomic rename prevents readers from observing a partial state record.
	 */
	public static function save_state( $file, $state ) {
		if ( ! isset( self::$leases[ $file ] ) || ! is_array( $state ) ) {
			throw new Exception( 'Upload lease unavailable.' );
		}
		$json = wp_json_encode( $state );
		$dir = dirname( $file );
		$tmp = $dir . '/state.new';
		if ( ! is_string( $json ) || strlen( $json ) > 16384 || is_link( $tmp ) || is_link( $dir . '/state.json' ) ) {
			throw new Exception( 'Invalid upload state.' );
		}
		$fh = @fopen( $tmp, 'wb' );
		if ( ! $fh ) {
			throw new Exception( 'Upload state unavailable.' );
		}
		try {
			if ( ! chmod( $tmp, 0600 ) || fwrite( $fh, $json ) !== strlen( $json ) || ! fflush( $fh ) || ( function_exists( 'fsync' ) && ! fsync( $fh ) ) ) {
				throw new Exception( 'Upload state unavailable.' );
			}
		} finally {
			fclose( $fh );
		}
		if ( ! rename( $tmp, $dir . '/state.json' ) || WP_MCP_Stable_File::snapshot( $dir . '/state.json', 16384 ) !== $json ) {
			throw new Exception( 'Upload state persistence could not be verified.' );
		}
	}

	/** Read metadata only while the caller owns the kernel lease. */
	public static function load_state( $file ) {
		$p = dirname( $file ) . '/state.json';
		if ( ! isset( self::$leases[ $file ] ) || is_link( $p ) || ! is_file( $p ) ) {
			throw new Exception( 'Upload lease unavailable.' );
		}
		$raw = WP_MCP_Stable_File::snapshot( $p, 16384 );
		$state = is_string( $raw ) && strlen( $raw ) <= 16384 ? json_decode( $raw, true, 12 ) : null;
		if ( ! is_array( $state ) ) {
			throw new Exception( 'Invalid upload state.' );
		}
		return $state;
	}

	/** Return a non-path identifier for a currently locked lease. */
	public static function lease_id( $file ) {
		if ( ! isset( self::$leases[ $file ] ) || ! preg_match( '/^job-([a-f0-9]{32})$/D', basename( dirname( $file ) ), $m ) ) {
			throw new Exception( 'Upload lease unavailable.' );
		}
		return $m[1];
	}

	/** Reopen a persisted lease without creating anything from caller input. */
	public static function resume( $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new Exception( 'Invalid upload identifier.' );
		}
		$root = self::root( false );
		$dir = $root ? $root . '/job-' . $id : '';
		if ( ! $dir || ! self::private_dir( $dir ) || is_link( $dir . '/state.json' ) || ! is_file( $dir . '/state.json' ) ) {
			throw new Exception( 'Upload lease unavailable.' );
		}
		$lease = self::handle( $dir . '/.lease', 'r+b' );
		if ( ! $lease ) {
			throw new Exception( 'Upload lease busy or unavailable.' );
		}
		$file = $dir . '/payload.tmp';
		if ( ! self::private_dir( $dir ) || is_link( $file ) || ( file_exists( $file ) && ! is_file( $file ) ) || isset( self::$leases[ $file ] ) ) {
			fclose( $lease );
			throw new Exception( 'Upload lease unavailable.' );
		}
		self::$leases[ $file ] = $lease;
		return $file;
	}

	/** Close the lock without deleting persisted bytes. */
	public static function pause( $file ) {
		if ( isset( self::$leases[ $file ] ) ) {
			fclose( self::$leases[ $file ] );
			unset( self::$leases[ $file ] );
		}
	}

	/**
	 * Release a request-owned lease and attempt bounded cleanup.
	 *
	 * @param string $file Allocated payload path.
	 * @return void
	 */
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
			fclose( $lease );
		}
	}
	/**
	 * Scan bounded expired leases without stealing active kernel locks.
	 *
	 * @return void
	 */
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
				$scanned = 0;
				foreach ( new DirectoryIterator( $root ) as $f ) {
					if ( ++$scanned > self::MAX_SCAN_ENTRIES ) {
						break;
					}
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
						continue;
					}
					// Only dead owners have released the kernel lock. The
					// timestamp limits retention, not whether a lock is active.
					$lease = self::handle( $path, 'r+b' );
					if ( ! $lease ) {
						continue;
					}
					try {
						// Recheck age after acquiring the lease: a recently resumed
						// writer may have updated its state before releasing it.
						clearstatcache( true, $dir );
						$mtime = @filemtime( $dir );
						if ( ! is_int( $mtime ) || $mtime > time() - DAY_IN_SECONDS ) {
							continue;
						}
						$state_path = $dir . '/state.json';
						clearstatcache( true, $state_path );
						if ( file_exists( $state_path ) || is_link( $state_path ) ) {
							try {
								$state = json_decode( WP_MCP_Stable_File::snapshot( $state_path, 16384 ), true, 12 );
							} catch ( Throwable $e ) {
								// An unreadable record may be evidence of an interrupted write.
								continue;
							}
							if ( ! is_array( $state ) || 'chunked_document_v2' !== ( $state['type'] ?? null ) || ! in_array( $state['status'] ?? null, array( 'receiving', 'complete' ), true ) || ! is_int( $state['expires'] ?? null ) || $state['expires'] > time() ) {
								continue;
							}
						}
						self::remove_dir( $dir, $lease );
					} finally {
						fclose( $lease );}
				}
			} finally {
				fclose( $allocation );}
		} catch ( Throwable $e ) {
			error_log( 'WordPress MCP: temporary cleanup unavailable.' );
		}
	}
}
