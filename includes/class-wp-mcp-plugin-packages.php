<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Install/update only reviewed wordpress.org packages using the native upgrader. */
final class WP_MCP_Plugin_Packages {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$slug    = array(
			'type'    => 'string',
			'pattern' => '^[a-z0-9][a-z0-9-]{0,79}$',
		);
		$version = array(
			'type'    => 'string',
			'pattern' => '^[0-9][0-9A-Za-z._-]{0,39}$',
		);
		return array(
			array( 'wp_plugin_directory_info', 'Read official WordPress.org plugin metadata, including latest version and requirements.', self::schema( array( 'slug' => $slug ), array( 'slug' ) ), true ),
			array(
				'wp_request_plugin_install',
				'Stage installation of an official WordPress.org plugin at an exact version. Does not activate.',
				self::schema(
					array(
						'slug'             => $slug,
						'expected_version' => $version,
					),
					array( 'slug', 'expected_version' )
				),
				false,
			),
			array(
				'wp_request_plugin_update',
				'Stage an official plugin update with exact installed and target versions; never update MCP itself.',
				self::schema(
					array(
						'slug'              => $slug,
						'plugin'            => array(
							'type'    => 'string',
							'pattern' => '^[a-zA-Z0-9_-]+/[a-zA-Z0-9_.-]+\.php$',
						),
						'installed_version' => $version,
						'target_version'    => $version,
					),
					array( 'slug', 'plugin', 'installed_version', 'target_version' )
				),
				false,
			),
		);
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}
		return null;}
	private static function cap( $action ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( $action ) || is_multisite() ) {
			throw new Exception( 'Single-site administrator permission required.' );
		}
		if ( $action !== 'install_plugins' && $action !== 'update_plugins' ) {
			return;
		}
		if ( ! wp_is_file_mod_allowed( 'plugin' ) ) {
			throw new Exception( 'File modifications disabled by site policy.' );
		}
	}
	private static function info( $slug ) {
		if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,79}$/D', $slug ) ) {
			throw new Exception( 'Invalid plugin slug.' );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$r = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'sections'     => false,
					'versions'     => false,
					'reviews'      => false,
					'banners'      => false,
					'icons'        => false,
					'contributors' => false,
				),
			)
		);
		if ( is_wp_error( $r ) || ! is_object( $r ) || ( $r->slug ?? null ) !== $slug || empty( $r->version ) ) {
			throw new Exception( 'Official plugin information unavailable.' );
		}
		return $r;
	}
	private static function package( $r, $slug, $version ) {
		$url      = $r->download_link ?? '';
		$expected = 'https://downloads.wordpress.org/plugin/' . $slug . '.' . $version . '.zip';
		if ( ! is_string( $url ) || $url !== $expected ) {
			throw new Exception( 'Only exact versioned WordPress.org ZIP packages are accepted.' );
		}
		return $url;
	}
	private static function requirements( $r ) {
		if ( ! empty( $r->requires ) && version_compare( get_bloginfo( 'version' ), $r->requires, '<' ) ) {
			throw new Exception( 'WordPress version too old.' );
		}
		if ( ! empty( $r->requires_php ) && version_compare( PHP_VERSION, $r->requires_php, '<' ) ) {
			throw new Exception( 'PHP version too old.' );
		}
	}
	public static function dispatch( $n, $a ) {
		if ( $n === 'wp_plugin_directory_info' ) {
			self::cap( 'install_plugins' );
			$r = self::info( $a['slug'] );
			return array(
				'slug'         => $r->slug,
				'name'         => wp_strip_all_tags( $r->name ?? '' ),
				'version'      => $r->version,
				'requires'     => $r->requires ?? null,
				'requires_php' => $r->requires_php ?? null,
				'tested'       => $r->tested ?? null,
				'last_updated' => $r->last_updated ?? null,
				'source'       => 'wordpress.org',
			);
		}
		if ( $n === 'wp_request_plugin_install' ) {
			return WP_MCP_Operation_Review::stage( 'plugin_install', $a );
		}
		if ( $n === 'wp_request_plugin_update' ) {
			return WP_MCP_Operation_Review::stage( 'plugin_update', $a );
		}
		throw new Exception( 'Unknown package operation.' );
	}
	public static function review_operation( $kind, $a, $write ) {
		$install = $kind === 'plugin_install';
		self::cap( $install ? 'install_plugins' : 'update_plugins' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$slug    = $a['slug'];
		$all     = get_plugins();
		$version = $install ? $a['expected_version'] : $a['target_version'];
		if ( $install ) {
			foreach ( $all as $key => $v ) {
				if ( strpos( $key, $slug . '/' ) === 0 || $key === $slug . '.php' ) {
					throw new Exception( 'Plugin already installed.' );
				}
			}
			if ( file_exists( WP_PLUGIN_DIR . '/' . $slug ) || is_link( WP_PLUGIN_DIR . '/' . $slug ) ) {
				throw new Exception( 'Plugin directory already exists.' );
			}
		} else {
			$key = $a['plugin'];
			if ( strpos( $key, $slug . '/' ) !== 0 || ! isset( $all[ $key ] ) || $all[ $key ]['Version'] !== $a['installed_version'] || ! version_compare( $version, $a['installed_version'], '>' ) ) {
				throw new Exception( 'Installed plugin or version changed.' );
			}
			if ( $key === plugin_basename( dirname( __DIR__ ) . '/wordpress-mcp.php' ) || strpos( $key, 'wordpress-mcp.php' ) !== false ) {
				throw new Exception( 'MCP self-update is disabled.' );
			}
			// Verify that the native WordPress update metadata points to the
			// same official package; do not overwrite a commercial/custom fork.
			$updates = get_site_transient( 'update_plugins' );
			$update  = $updates->response[ $key ] ?? null;
			if ( ! is_object( $update ) || ( $update->slug ?? '' ) !== $slug || ( $update->new_version ?? '' ) !== $version ) {
				throw new Exception( 'Matching native plugin update is not available.' );
			}
		}
		$r = self::info( $slug );
		if ( $r->version !== $version ) {
			throw new Exception( 'Official plugin version changed; review a new proposal.' );
		}
		self::requirements( $r );
		$package = self::package( $r, $slug, $version );
		if ( ! $install && ( $update->package ?? '' ) !== $package ) {
			throw new Exception( 'Update package is not the expected official ZIP.' );
		}
		if ( ! $write ) {
			return;
		}
		// Never request or retain FTP credentials. On managed hosts, use the
		// normal WordPress updates UI if direct filesystem access is unavailable.
		if ( get_filesystem_method( array(), WP_PLUGIN_DIR ) !== 'direct' ) {
			throw new Exception( 'Direct filesystem access unavailable; use native WordPress admin.' );
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';
		$skin     = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		return WP_MCP_Package_Recovery::lock(
			function () use ( $install, $upgrader, $package, $a, $slug, $version ) {
				// Revalidate after acquiring the common package lock.
				self::review_operation( $install ? 'plugin_install' : 'plugin_update', $a, false );
				$strict     = WP_MCP_Package_Integrity::required();
				$verified   = false;
				$filter     = null;
				$checkpoint = null;
				if ( $strict ) {
					$manifest = WP_MCP_Package_Integrity::manifest( $slug, $version );
					$filter   = function ( $source, $remote, $instance, $extra ) use ( $upgrader, $slug, $manifest, &$verified ) {
						if ( $instance !== $upgrader || is_wp_error( $source ) ) {
							return $source;
						}
						try {
							WP_MCP_Package_Integrity::verify_tree( $source, $remote, $slug, $manifest );
							$verified = true;
							return $source;} catch ( Throwable $e ) {
													return new WP_Error( 'mcp_package_integrity', 'Extracted package integrity check failed.' );}
					};
					add_filter( 'upgrader_source_selection', $filter, PHP_INT_MAX, 4 );
				}
				try {
					if ( $install ) {
						$result = $upgrader->install(
							$package,
							array(
								'overwrite_package'  => false,
								'clear_update_cache' => true,
							)
						);
					} else {
						$checkpoint = WP_MCP_Package_Recovery::capture_under_lock( 'plugin', $slug );
						if ( ! is_array( $checkpoint ) || empty( $checkpoint['checkpoint_id'] ) || ! is_string( $checkpoint['checkpoint_id'] ) ) {
							throw new Exception( 'Cannot persist checkpoint.' );
						}
						$result = $upgrader->upgrade( $a['plugin'] );
					}
				} finally {
					if ( $filter ) {
						remove_filter( 'upgrader_source_selection', $filter, PHP_INT_MAX );
					}
				}
				if ( is_wp_error( $result ) || $result !== true || ( $strict && ! $verified ) ) {
					throw new Exception( 'Native package operation failed.' );
				}
				wp_clean_plugins_cache( true );
				$now = get_plugins();
				if ( $install ) {
					$matches = array();
					foreach ( $now as $key => $v ) {
						if ( strpos( $key, $slug . '/' ) === 0 && ( $v['Version'] ?? '' ) === $version ) {
							$matches[] = $key;
						}
					}
					if ( count( $matches ) !== 1 || is_plugin_active( $matches[0] ) ) {
						throw new Exception( 'Installed package readback differs.' );
					}
					return array(
						'plugin'                   => $matches[0],
						'version'                  => $version,
						'active'                   => false,
						'official_sha256_verified' => $verified,
					);
				}
				if ( ! is_array( $checkpoint ) || empty( $checkpoint['checkpoint_id'] ) || ( $now[ $a['plugin'] ]['Version'] ?? null ) !== $version ) {
					throw new Exception( 'Updated version readback differs.' );
				}
				return array(
					'plugin'                   => $a['plugin'],
					'version'                  => $version,
					'active'                   => is_plugin_active( $a['plugin'] ),
					'health_check_required'    => true,
					'undo_checkpoint'          => $checkpoint['checkpoint_id'],
					'official_sha256_verified' => $verified,
				);
			}
		);
	}
}
