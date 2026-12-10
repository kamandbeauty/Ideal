<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Private, bounded whole-directory file checkpoints. No database restoration. */
final class WP_MCP_Package_Recovery {
	const MAX_BYTES = 134217728;
	const MAX_FILES = 10000;
	const JOURNAL   = 'wp_mcp_package_restore_journal';
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$kind   = array(
			'type' => 'string',
			'enum' => array( 'plugin', 'theme' ),
		);$slug = array(
			'type'    => 'string',
			'pattern' => '^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$',
		);
		$id     = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{32}$',
		);$hash = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		return array(
			array( 'wp_package_recovery_status', 'Check private package recovery storage readiness and limits.', self::schema( array() ), true ),
			array(
				'wp_get_package_fingerprint',
				'Hash the complete supported installed plugin/theme directory and report activation state.',
				self::schema(
					array(
						'kind' => $kind,
						'slug' => $slug,
					),
					array( 'kind', 'slug' )
				),
				true,
			),
			array(
				'wp_create_package_checkpoint',
				'Create a private whole-directory file checkpoint of an installed plugin or theme.',
				self::schema(
					array(
						'kind' => $kind,
						'slug' => $slug,
					),
					array( 'kind', 'slug' )
				),
				false,
			),
			array( 'wp_list_package_checkpoints', 'List private package checkpoints, without exposing archive paths or contents.', self::schema( array() ), true ),
			array(
				'wp_request_package_restore',
				'Stage exact file restoration of a checkpoint. Target must be inactive; current hash and separate browser approval required.',
				self::schema(
					array(
						'checkpoint_id'   => $id,
						'expected_sha256' => $hash,
					),
					array( 'checkpoint_id', 'expected_sha256' )
				),
				false,
			),
			array( 'wp_request_package_checkpoint_delete', 'Stage deletion of a recovery checkpoint; does not change installed files.', self::schema( array( 'checkpoint_id' => $id ), array( 'checkpoint_id' ) ), false ),
		);
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}
		return null;}
	private static function cap( $kind = null ) {
		if ( ! current_user_can( 'manage_options' ) || is_multisite() ) {
			throw new Exception( 'Single-site administrator required.' );
		}
		if ( $kind && ! current_user_can( $kind === 'plugin' ? 'update_plugins' : 'update_themes' ) ) {
			throw new Exception( 'Package update permission required.' );
		}
		if ( $kind && ! wp_is_file_mod_allowed( $kind ) ) {
			throw new Exception( 'Package file modifications disabled.' );
		}
	}
	private static function inside( $p, $root ) {
		return $p === $root || strpos( $p, $root . DIRECTORY_SEPARATOR ) === 0;}
	private static function root( $create = true ) {
		if ( ! defined( 'WP_MCP_RECOVERY_DIR' ) || ! is_string( WP_MCP_RECOVERY_DIR ) || ! class_exists( 'ZipArchive' ) ) {
			throw new Exception( 'Configure a private WP_MCP_RECOVERY_DIR outside the web root and enable ZIP.' );
		}
		clearstatcache( true );
		$root = realpath( WP_MCP_RECOVERY_DIR );
		if ( ! $root || ! is_dir( $root ) || is_link( WP_MCP_RECOVERY_DIR ) || ! is_writable( $root ) || ( fileperms( $root ) & 0077 ) !== 0 ) {
			throw new Exception( 'Recovery directory must exist, be writable and have private 0700 permissions.' );
		}
		$public = array( realpath( ABSPATH ), realpath( WP_CONTENT_DIR ) );
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$public[] = realpath( $_SERVER['DOCUMENT_ROOT'] );
		}
		foreach ( array_filter( $public ) as $p ) {
			if ( $p !== DIRECTORY_SEPARATOR && ( self::inside( $root, $p ) || self::inside( $p, $root ) ) ) {
				throw new Exception( 'Recovery directory must be separate from public directories.' );
			}
		}
		$dir = $root . DIRECTORY_SEPARATOR . 'site-' . substr( hash( 'sha256', realpath( ABSPATH ) . '|' . home_url( '/' ) ), 0, 32 );
		// A readiness check is observational. Only a write path may initialize storage.
		if ( is_link( $dir ) ) {
			throw new Exception( 'Unsafe private site directory.' );
		}
		if ( ! file_exists( $dir ) ) {
			if ( ! $create ) {
				return $dir;
			}
			if ( ! mkdir( $dir, 0700 ) ) {
				throw new Exception( 'Cannot create private site directory.' );
			}
		}
		if ( ! is_dir( $dir ) || realpath( $dir ) !== $dir || ! is_writable( $dir ) || ( fileperms( $dir ) & 0077 ) !== 0 ) {
			throw new Exception( 'Unsafe private site directory.' );
		}
		return $dir;
	}
	private static function package( $kind, $slug ) {
		self::cap( $kind );
		clearstatcache( true );
		if ( ! in_array( $kind, array( 'plugin', 'theme' ), true ) || ! is_string( $slug ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D', $slug ) ) {
			throw new Exception( 'Invalid package.' );
		}
		$active  = false;
		$version = null;
		if ( $kind === 'plugin' ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			if ( dirname( plugin_basename( dirname( __DIR__ ) . '/wordpress-mcp.php' ) ) === $slug ) {
				throw new Exception( 'MCP cannot restore its own executable files.' );
			}
			$base    = realpath( WP_PLUGIN_DIR );
			$matches = array();
			foreach ( get_plugins() as $key => $v ) {
				if ( strpos( $key, $slug . '/' ) === 0 ) {
					$matches[] = $key;
					$active    = $active || is_plugin_active( $key );
					$version   = $v['Version'];}
			}
			if ( count( $matches ) !== 1 ) {
				throw new Exception( 'Exactly one directory-based plugin entry required.' );
			}
		} else {
			$theme = wp_get_theme( $slug );
			if ( ! $theme->exists() ) {
				throw new Exception( 'Theme not installed.' );
			}
			$base    = realpath( $theme->get_theme_root() );
			$version = $theme->get( 'Version' );
			$active  = in_array( $slug, array( get_stylesheet(), get_template() ), true );
		}
		if ( ! $base ) {
			throw new Exception( 'Package root unavailable.' );
		}
		$path = $base . DIRECTORY_SEPARATOR . $slug;
		if ( ! is_dir( $path ) || is_link( $path ) || realpath( $path ) !== $path ) {
			throw new Exception( 'Local non-symlink package directory required.' );
		}
		return array(
			'kind'    => $kind,
			'slug'    => $slug,
			'path'    => $path,
			'version' => $version,
			'active'  => $active,
		);
	}
	private static function valid_path( $p ) {
		if ( ! is_string( $p ) || $p === '' || strlen( $p ) > 512 || strpos( $p, '\\' ) !== false || preg_match( '/[\x00-\x1f\x7f:]/', $p ) || ! preg_match( '//u', $p ) ) {
			return false;
		}
		foreach ( explode( '/', $p ) as $x ) {
			if ( $x === '' || $x === '.' || $x === '..' ) {
				return false;
			}
		}
		return true;
	}
	private static function scan( $path, $zip = null ) {
		clearstatcache( true );
		$files = array();
		$bytes = 0;
		$count = 0;
		$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $it as $f ) {
			if ( ++$count > self::MAX_FILES ) {
				throw new Exception( 'Package exceeds 10000 entries.' );
			}
			$rel = substr( $f->getPathname(), strlen( $path ) + 1 );
			if ( ! self::valid_path( $rel ) || $f->isLink() || ( ! $f->isDir() && ! $f->isFile() ) || ! self::inside( $f->getRealPath(), $path ) ) {
				throw new Exception( 'Unsupported package path or symlink.' );
			}
			if ( $f->isDir() ) {
				$files[ $rel ] = array( 'type' => 'dir' );
				if ( $zip && ! $zip->addEmptyDir( $rel ) ) {
					throw new Exception( 'Archive directory failed.' );
				}
				continue;}
			$file = $f->getPathname();
			clearstatcache( true, $file );
			$before = @lstat( $file );
			if ( ! WP_MCP_Stable_File::regular( $before ) || realpath( $file ) !== $file ) {
				throw new Exception( 'Package changed during checkpoint.' );
			}
			$size   = (int) $before['size'];
			$bytes += $size;
			if ( $size < 0 || $bytes > self::MAX_BYTES ) {
				throw new Exception( 'Package exceeds 128 MiB.' );
			}
			$fh = @fopen( $file, 'rb' );
			if ( ! $fh ) {
				throw new Exception( 'Package hash failed.' );
			}
			try {
				if ( ! WP_MCP_Stable_File::same( $before, fstat( $fh ) ) ) {
					throw new Exception( 'Package changed during checkpoint.' );
				}
				$ctx  = hash_init( 'sha256' );
				$read = hash_update_stream( $ctx, $fh, $size + 1 );
				$hash = hash_final( $ctx );
				clearstatcache( true, $file );
				if ( $read !== $size || ! WP_MCP_Stable_File::same( $before, fstat( $fh ) ) || ! WP_MCP_Stable_File::same( $before, @lstat( $file ) ) || realpath( $file ) !== $file ) {
					throw new Exception( 'Package changed during checkpoint.' );
				}
			} finally {
				fclose( $fh );}
			$files[ $rel ] = array(
				'type'   => 'file',
				'bytes'  => $size,
				'sha256' => $hash,
				'mode'   => $before['mode'] & 0777,
			);
			if ( $zip && ! $zip->addFile( $f->getPathname(), $rel ) ) {
				throw new Exception( 'Archive file failed.' );
			}
		}
		ksort( $files, SORT_STRING );
		$json = wp_json_encode( $files );
		if ( ! is_string( $json ) ) {
			throw new Exception( 'Manifest encoding failed.' );
		}
		return array(
			'sha256'  => hash( 'sha256', $json ),
			'files'   => $files,
			'bytes'   => $bytes,
			'entries' => $count,
		);
	}
	private static function index() {
		$r = WP_MCP_Lock::fresh_option( 'wp_mcp_package_checkpoints', array() );
		if ( ! is_array( $r ) || count( $r ) > 20 ) {
			throw new Exception( 'Invalid checkpoint index; inspect on host.' );
		}
		foreach ( $r as $id => $row ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) || ! is_array( $row ) || $id !== ( $row['checkpoint_id'] ?? null ) || ! in_array( $row['kind'] ?? null, array( 'plugin', 'theme' ), true ) || ! is_string( $row['slug'] ?? null ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D', $row['slug'] ) || ! is_string( $row['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $row['sha256'] ) || ! is_string( $row['archive_sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $row['archive_sha256'] ) ) {
				throw new Exception( 'Invalid checkpoint record; inspect on host.' );
			}
		}
		return $r;
	}
	private static function record( $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new Exception( 'Invalid checkpoint ID.' );
		}
		$r = self::index()[ $id ] ?? null;
		if ( ! is_array( $r ) ) {
			throw new Exception( 'Checkpoint not found.' );
		}
		self::cap( $r['kind'] );
		return $r;
	}
	public static function lock( $fn ) {
		$key = 'wp_mcp_package_recovery_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Package recovery busy.' );
		}
		try {
			if ( WP_MCP_Lock::fresh_option( self::JOURNAL, false ) !== false ) {
				throw new Exception( 'Interrupted package restore requires host reconciliation.' );
			}
			return $fn();} finally {
			WP_MCP_Lock::release( $key );}
	}
	private static function save( $kind, $slug ) {
		$p     = self::package( $kind, $slug );
		$root  = self::root();
		$index = self::index();
		$before_index = $index;
		if ( count( $index ) >= 20 ) {
			throw new Exception( 'Maximum 20 recovery checkpoints; review and remove an older checkpoint.' );
		}
		$id   = bin2hex( random_bytes( 16 ) );
		$file = $root . '/' . $id . '.zip';
		$z    = new ZipArchive();
		if ( $z->open( $file, ZipArchive::CREATE | ZipArchive::EXCL ) !== true ) {
			throw new Exception( 'Cannot create checkpoint archive.' );
		}
		$metadata_attempted = false;
		try {
			try {
				$manifest = self::scan( $p['path'], $z );} finally {
				if ( ! $z->close() ) {
					throw new Exception( 'Cannot finalize archive.' );
				}
				}
				if ( ! chmod( $file, 0600 ) ) {
					throw new Exception( 'Cannot secure archive permissions.' );
				}
				// Catch edits during archive creation, and verify each stored byte.
				if ( self::scan( $p['path'] )['sha256'] !== $manifest['sha256'] ) {
					throw new Exception( 'Package changed during checkpoint.' );
				}
				self::verify_archive( $file, $manifest['files'] );
				$r = array(
					'checkpoint_id'  => $id,
					'kind'           => $kind,
					'slug'           => $slug,
					'version'        => $p['version'],
					'was_active'     => $p['active'],
					'created'        => gmdate( 'c' ),
					'sha256'         => $manifest['sha256'],
					'archive_sha256' => hash_file( 'sha256', $file ),
					'entries'        => $manifest['entries'],
					'bytes'          => $manifest['bytes'],
				);
				if ( ! is_string( $r['archive_sha256'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $r['archive_sha256'] ) ) {
					throw new Exception( 'Cannot fingerprint checkpoint archive.' );
				}
				// Once any metadata write is attempted, preserve the archive even
				// on uncertain DB outcomes. Host inspection can reconcile orphans.
				$metadata_attempted = true;
				$manifest_key = 'wp_mcp_package_manifest_' . $id;
				if ( ! add_option( $manifest_key, $manifest['files'], '', false ) || WP_MCP_Lock::fresh_option( $manifest_key, null ) !== $manifest['files'] ) {
					throw new Exception( 'Cannot verify stored manifest; private archive preserved.' );
				}
				$index[ $id ] = $r;
				$stored_index = WP_MCP_Lock::fresh_option( 'wp_mcp_package_checkpoints', null );
				if ( null === $stored_index && array() === $before_index ) {
					if ( ! add_option( 'wp_mcp_package_checkpoints', $index, '', false ) || self::index() !== $index ) {
						throw new Exception( 'Cannot verify initial checkpoint index; private archive preserved.' );
					}
				} else {
					if ( $stored_index !== $before_index ) {
						throw new Exception( 'Checkpoint index changed; private archive preserved.' );
					}
					WP_MCP_Lock::transition( 'wp_mcp_package_checkpoints', $before_index, $index );
				}
				return $r;
		} catch ( Throwable $e ) {
			if ( ! $metadata_attempted && is_file( $file ) && ! is_link( $file ) ) {
				unlink( $file );
			}
			throw $e;}
	}
	private static function verify_archive( $file, $manifest, $dest = null ) {
		if ( ! is_file( $file ) || is_link( $file ) || ! is_array( $manifest ) || count( $manifest ) > self::MAX_FILES ) {
			throw new Exception( 'Invalid recovery archive.' );
		}
		$z = new ZipArchive();
		if ( $z->open( $file, ZipArchive::RDONLY ) !== true ) {
			throw new Exception( 'Cannot open recovery archive.' );
		}
		try {
			if ( $z->numFiles !== count( $manifest ) ) {
				throw new Exception( 'Archive entry count differs.' );
			}
			$seen  = array();
			$total = 0;
			for ( $i = 0;$i < $z->numFiles;$i++ ) {
				$stat = $z->statIndex( $i );
				$name = $stat['name'] ?? '';
				$dir  = substr( $name, -1 ) === '/';
				$rel  = $dir ? rtrim( $name, '/' ) : $name;
				if ( ! self::valid_path( $rel ) || isset( $seen[ $rel ] ) || ! isset( $manifest[ $rel ] ) || ( $manifest[ $rel ]['type'] === 'dir' ) !== $dir ) {
					throw new Exception( 'Archive path or manifest mismatch.' );
				}
				$seen[ $rel ] = true;
				$entry        = $manifest[ $rel ];
				if ( $dir ) {
					if ( $dest && ! is_dir( $dest . '/' . $rel ) && ! mkdir( $dest . '/' . $rel, 0700, true ) ) {
						throw new Exception( 'Cannot create staged directory.' );
					}
					continue;}
				$total += (int) $stat['size'];
				if ( $total > self::MAX_BYTES || (int) $stat['size'] !== $entry['bytes'] ) {
					throw new Exception( 'Archive size mismatch.' );
				}
				$in = $z->getStream( $name );
				if ( ! $in ) {
					throw new Exception( 'Archive read failed.' );
				}
				$out = null;
				try {
					if ( $dest ) {
						$parent = dirname( $dest . '/' . $rel );
						if ( ! is_dir( $parent ) && ! mkdir( $parent, 0700, true ) ) {
							throw new Exception( 'Cannot stage parent directory.' );
						}
						$out = fopen( $dest . '/' . $rel, 'xb' );
						if ( ! $out ) {
							throw new Exception( 'Cannot stage file.' );
						}
					}
					$ctx  = hash_init( 'sha256' );
					$read = 0;
					while ( ! feof( $in ) ) {
						$b = fread( $in, 65536 );
						if ( $b === false ) {
							throw new Exception( 'Archive read error.' );
						}
						$read += strlen( $b );
						if ( $read > $entry['bytes'] ) {
							throw new Exception( 'Archive expanded past manifest.' );
						}
						hash_update( $ctx, $b );
						if ( $out && fwrite( $out, $b ) !== strlen( $b ) ) {
							throw new Exception( 'Staged file write failed.' );
						}
					}
					if ( $read !== $entry['bytes'] || ! hash_equals( $entry['sha256'], hash_final( $ctx ) ) ) {
						throw new Exception( 'Archive content hash mismatch.' );
					}
				} finally {
					fclose( $in );
					if ( $out ) {
						fclose( $out );
					}
				}
				if ( $dest && ! chmod( $dest . '/' . $rel, $entry['mode'] & 0777 ) ) {
					throw new Exception( 'Cannot restore file permissions.' );
				}
			}
		} finally {
			$z->close();}
	}
	private static function remove_tree( $path ) {
		if ( ! is_dir( $path ) || is_link( $path ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			if ( $f->isLink() || ! $f->isDir() ) {
				unlink( $f->getPathname() );
			} else {
				rmdir( $f->getPathname() );
			}
		}
		rmdir( $path );
	}
	public static function capture_under_lock( $kind, $slug ) {
		return self::save( $kind, $slug );}
	public static function capture( $kind, $slug ) {
		self::cap( $kind );
		return self::lock(
			function () use ( $kind, $slug ) {
				return self::save( $kind, $slug );
			}
		);}
	public static function dispatch( $n, $a ) {
		self::cap();
		if ( $n === 'wp_package_recovery_status' ) {
			try {
				$dir         = self::root( false );
				$ready       = true;
				$initialized = is_dir( $dir );} catch ( Throwable $e ) {
				$ready       = false;
				$initialized = false;}
				return array(
					'ready'                           => $ready,
					'storage_initialized'             => $initialized,
					'requires_private_config'         => ! $ready,
					'checkpoint_count'                => count( self::index() ),
					'max_entries'                     => self::MAX_FILES,
					'max_bytes'                       => self::MAX_BYTES,
					'database_covered'                => false,
					'restore_reconciliation_required' => WP_MCP_Lock::fresh_option( self::JOURNAL, false ) !== false,
				);
		}
		if ( $n === 'wp_list_package_checkpoints' ) {
			return array_values( self::index() );
		}
		if ( $n === 'wp_get_package_fingerprint' ) {
			self::assert_idle();
			$p = self::package( $a['kind'], $a['slug'] );
			$s = self::scan( $p['path'] );
			if ( self::scan( $p['path'] )['sha256'] !== $s['sha256'] ) {
				throw new Exception( 'Package changed during checkpoint.' );
			}
			self::assert_idle();
			unset( $p['path'], $s['files'] );
			return array_merge( $p, $s );}
		if ( $n === 'wp_create_package_checkpoint' ) {
			return self::capture( $a['kind'], $a['slug'] );
		}
		if ( $n === 'wp_request_package_restore' ) {
			return WP_MCP_Operation_Review::stage( 'package_restore', $a );
		}
		if ( $n === 'wp_request_package_checkpoint_delete' ) {
			return WP_MCP_Operation_Review::stage( 'package_checkpoint_delete', $a );
		}
		throw new Exception( 'Unknown package recovery operation.' );
	}
	/** Host-only diagnostics and conservative rollback after all workers are stopped. */
	public static function host_journal() {
		$r = WP_MCP_Lock::fresh_option( self::JOURNAL, false );
		if ( $r === false ) {
			return null;
		}
		if ( ! is_array( $r ) || ! preg_match( '/^[a-f0-9]{32}$/D', $r['id'] ?? '' ) || ! in_array( $r['kind'] ?? '', array( 'plugin', 'theme' ), true ) || ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}$/D', $r['slug'] ?? '' ) || ! is_string( $r['target'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $r['before'] ?? '' ) || ! preg_match( '/^[a-f0-9]{64}$/D', $r['after'] ?? '' ) ) {
			throw new Exception( 'Invalid restore journal; inspect host backup.' );
		}
		return $r;
	}
	public static function host_restore_original( $id ) {
		if ( is_multisite() || ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'WP_MCP_EMERGENCY_STOP' ) || WP_MCP_EMERGENCY_STOP !== true ) {
			throw new Exception( 'Host recovery requires hard emergency stop.' );
		}
		$r = self::host_journal();
		if ( ! $r || ! hash_equals( $r['id'], $id ) ) {
			throw new Exception( 'Restore journal changed.' );
		}
		$root   = self::root( false );
		$stage  = $root . '/stage-' . $id;
		$old    = $root . '/previous-' . $id;
		$target = $r['target'];
		clearstatcache( true );
		$parent = realpath( dirname( $target ) );
		if ( ! $parent || $target !== $parent . '/' . $r['slug'] || is_link( $target ) || is_link( $old ) || is_link( $stage ) ) {
			throw new Exception( 'Unsafe recovery path.' );
		}
		if ( $r['kind'] === 'plugin' ) {
			if ( $parent !== realpath( WP_PLUGIN_DIR ) ) {
				throw new Exception( 'Package root changed.' );
			}
			foreach ( (array) get_option( 'active_plugins', array() ) as $key ) {
				if ( strpos( $key, $r['slug'] . '/' ) === 0 ) {
					throw new Exception( 'Target activated; inspect manually.' );
				}
			}
		} else {
			$roots = array_map( 'realpath', array_values( (array) ( $GLOBALS['wp_theme_directories'] ?? array() ) ) );
			if ( ! in_array( $parent, $roots, true ) || in_array( $r['slug'], array( get_stylesheet(), get_template() ), true ) ) {
				throw new Exception( 'Theme root or activation changed.' );
			}
		}
		// Never overwrite a live tree. If it is already exactly the original or
		// approved destination, acknowledge that verified state instead.
		if ( is_dir( $target ) ) {
			$actual = self::scan( $target )['sha256'];
			if ( ! hash_equals( $r['before'], $actual ) && ! hash_equals( $r['after'], $actual ) ) {
				throw new Exception( 'Target differs from journal; manual recovery required.' );
			}
			$state = hash_equals( $r['before'], $actual ) ? 'original_present' : 'approved_restore_present';
		} else {
			if ( file_exists( $target ) || ! is_dir( $old ) || ! hash_equals( $r['before'], self::scan( $old )['sha256'] ) ) {
				throw new Exception( 'Original package unavailable or changed; manual recovery required.' );
			}
			if ( ! rename( $old, $target ) ) {
				throw new Exception( 'Cannot restore original directory.' );
			}
			clearstatcache( true );
			if ( ! hash_equals( $r['before'], self::scan( $target )['sha256'] ) ) {
				throw new Exception( 'Original readback failed.' );
			}
			$state = 'original_restored';
		}
		if ( $r['kind'] === 'plugin' ) {
			wp_clean_plugins_cache( true );
		} else {
			wp_clean_themes_cache( true );
		}
		if ( ! delete_option( self::JOURNAL ) || WP_MCP_Lock::fresh_option( self::JOURNAL, false ) !== false ) {
			throw new Exception( 'Cannot finalize restore journal.' );
		}
		// Intentionally keep all remaining private trees for operator inspection.
		return array(
			'state'                       => $state,
			'private_artifacts_preserved' => true,
			'review_original_proposal'    => true,
		);
	}
	private static function assert_idle() {
		if ( WP_MCP_Lock::fresh_option( 'wp_mcp_package_recovery_lock', false ) !== false || WP_MCP_Lock::fresh_option( self::JOURNAL, false ) !== false ) {
			throw new Exception( 'Package recovery busy.' );
		}}
	public static function review_operation( $kind, $a, $write ) {
		self::cap();
		$fn = function () use ( $kind, $a, $write ) {
			$r    = self::record( $a['checkpoint_id'] );
			$root = self::root( false );
			$zip  = $root . '/' . $r['checkpoint_id'] . '.zip';
			if ( ! is_file( $zip ) || is_link( $zip ) || ! hash_equals( $r['archive_sha256'], hash_file( 'sha256', $zip ) ) ) {
				throw new Exception( 'Checkpoint integrity failed.' );
			}
			if ( $kind === 'package_checkpoint_delete' ) {
				if ( ! $write ) {
					return;
				}
				$before = self::index();
				$index = $before;
				unset( $index[ $r['checkpoint_id'] ] );
				// Unpublish the index entry before destroying the archive. On an
				// uncertain database write, preserve the bytes for host recovery.
				WP_MCP_Lock::transition( 'wp_mcp_package_checkpoints', $before, $index );
				$manifest_key = 'wp_mcp_package_manifest_' . $r['checkpoint_id'];
				delete_option( $manifest_key );
				if ( null !== WP_MCP_Lock::fresh_option( $manifest_key, null ) ) {
					throw new Exception( 'Checkpoint deletion incomplete; private archive retained for host inspection.' );
				}
				clearstatcache( true, $zip );
				if ( ! is_file( $zip ) || is_link( $zip ) || hash_file( 'sha256', $zip ) !== $r['archive_sha256'] || ! unlink( $zip ) ) {
					throw new Exception( 'Checkpoint unindexed; private archive cleanup requires host inspection.' );
				}
				return array(
					'deleted'                 => true,
					'installed_files_changed' => false,
				);
			}
			$p = self::package( $r['kind'], $r['slug'] );
			if ( $p['active'] ) {
				throw new Exception( 'Deactivate plugin or switch away from theme and its parent before restoring files.' );
			}
			$current = self::scan( $p['path'] );
			if ( ! hash_equals( $current['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Installed files changed; read fingerprint again.' );
			}
			$manifest = WP_MCP_Lock::fresh_option( 'wp_mcp_package_manifest_' . $r['checkpoint_id'] );
			if ( ! is_array( $manifest ) || ! hash_equals( $r['sha256'], hash( 'sha256', wp_json_encode( $manifest ) ) ) ) {
				throw new Exception( 'Checkpoint manifest integrity failed.' );
			}
			$root_stat    = stat( $root );
			$package_stat = stat( dirname( $p['path'] ) );
			if ( ! $root_stat || ! $package_stat || $root_stat['dev'] !== $package_stat['dev'] ) {
				throw new Exception( 'Private recovery storage must be on the same filesystem for atomic directory moves.' );
			}
			if ( ! $write ) {
				return;
			}
			$undo      = self::save( $r['kind'], $r['slug'] );
			if ( ! hash_equals( $current['sha256'], $undo['sha256'] ) || ! is_string( $undo['archive_sha256'] ?? null ) ) {
				throw new Exception( 'Package changed before undo checkpoint; no file swap attempted.' );
			}
			$operation = bin2hex( random_bytes( 16 ) );
			$stage     = $root . '/stage-' . $operation;
			$old       = $root . '/previous-' . $operation;
			if ( ! mkdir( $stage, 0700 ) ) {
				throw new Exception( 'Cannot stage package.' );
			}
			$swapped   = false;
			$journaled = false;
			try {
				self::verify_archive( $zip, $manifest, $stage );
				if ( self::scan( $stage )['sha256'] !== $r['sha256'] ) {
					throw new Exception( 'Staged tree does not match checkpoint.' );
				}
				// Match public directory traversal permissions of the installed tree.
				if ( ! chmod( $stage, fileperms( $p['path'] ) & 0777 ) ) {
					throw new Exception( 'Cannot set staged directory permissions.' );
				}
				$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $stage, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
				foreach ( $it as $f ) {
					if ( $f->isDir() && ! chmod( $f->getPathname(), 0755 ) ) {
						throw new Exception( 'Cannot set staged subdirectory permissions.' );
					}
				}
				if ( self::scan( $p['path'] )['sha256'] !== $current['sha256'] || self::package( $r['kind'], $r['slug'] )['active'] ) {
					throw new Exception( 'Package changed during restore.' );
				}
				$journal = array(
					'id'              => $operation,
					'kind'            => $r['kind'],
					'slug'            => $r['slug'],
					'target'          => $p['path'],
					'before'          => $current['sha256'],
					'after'           => $r['sha256'],
					'undo_checkpoint' => $undo['checkpoint_id'],
					'created'         => time(),
				);
				// Set before the DB call: uncertain commit must retain staging.
				$journaled = true;
				if ( ! add_option( self::JOURNAL, $journal, '', false ) || WP_MCP_Lock::fresh_option( self::JOURNAL ) !== $journal ) {
					throw new Exception( 'Cannot verify restore journal; private staging retained.' );
				}
				clearstatcache( true );
				$fresh_package = self::package( $r['kind'], $r['slug'] );
				if ( $fresh_package['path'] !== $p['path'] || $fresh_package['active'] || self::scan( $p['path'] )['sha256'] !== $current['sha256'] || self::scan( $stage )['sha256'] !== $r['sha256'] || file_exists( $old ) || is_link( $old ) || WP_MCP_Security_Policy::stopped() ) {
					throw new Exception( 'Restore preconditions changed; journal and staging retained for host inspection.' );
				}
				clearstatcache( true );
				if ( ! rename( $p['path'], $old ) ) {
					throw new Exception( 'Cannot move current package.' );
				}
				clearstatcache( true );
				if ( file_exists( $p['path'] ) || is_link( $p['path'] ) || ! is_dir( $old ) || is_link( $old ) || self::scan( $old )['sha256'] !== $current['sha256'] ) {
					throw new Exception( 'Original move verification failed; preserve journal and private trees.' );
				}
				if ( ! rename( $stage, $p['path'] ) ) {
					clearstatcache( true );
					if ( file_exists( $p['path'] ) || is_link( $p['path'] ) || ! rename( $old, $p['path'] ) ) {
						throw new Exception( 'Restore interrupted; original remains in private recovery storage. Host administrator recovery required.' );
					}
					throw new Exception( 'Restore swap failed; original put back.' );
				}
				$swapped = true;
				clearstatcache( true );
				if ( self::scan( $p['path'] )['sha256'] !== $r['sha256'] ) {
					// A mismatched live tree may belong to a concurrent native
					// updater. Never move or overwrite it on uncertain readback.
					throw new Exception( 'Restored files differ from checkpoint; preserve live tree, original and journal for host inspection.' );
				}
				if ( $r['kind'] === 'plugin' ) {
					wp_clean_plugins_cache( true );
				} else {
					wp_clean_themes_cache( true );
				}
				// Commit the journal only after readback. The original remains
				// intact until that durable state change; cleanup may be retried.
				if ( ! delete_option( self::JOURNAL ) || WP_MCP_Lock::fresh_option( self::JOURNAL, false ) !== false ) {
					throw new Exception( 'Cannot finalize restore journal.' );
				}
				$journaled = false;
				clearstatcache( true );
				if ( is_dir( $old ) && ! is_link( $old ) && self::scan( $old )['sha256'] === $current['sha256'] ) {
					self::remove_tree( $old );
				}
				return array(
					'restored_checkpoint'   => $r['checkpoint_id'],
					'undo_checkpoint'       => $undo['checkpoint_id'],
					'kind'                  => $r['kind'],
					'slug'                  => $r['slug'],
					'sha256'                => $r['sha256'],
					'files_restored'        => true,
					'active'                => false,
					'database_restored'     => false,
					'health_check_required' => true,
				);
			} finally {
				if ( ! $journaled && is_dir( $stage ) && ! $swapped ) {
					self::remove_tree( $stage );
				}
			}
		};
		if ( $write ) {
			return self::lock( $fn );
		}
		self::assert_idle();
		$result = $fn();
		self::assert_idle();
		return $result;
	}
}
