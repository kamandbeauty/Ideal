<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Official theme packages and explicitly reviewed theme switches. */
final class WP_MCP_Theme_Packages {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$slug   = array(
			'type'    => 'string',
			'pattern' => '^[a-z0-9][a-z0-9-]{0,79}$',
		);$ver  = array(
			'type'    => 'string',
			'pattern' => '^[0-9][0-9A-Za-z._-]{0,39}$',
		);$hash = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		return array(
			array( 'wp_theme_directory_info', 'Read official WordPress.org theme metadata.', self::schema( array( 'slug' => $slug ), array( 'slug' ) ), true ),
			array(
				'wp_request_theme_install',
				'Stage installation of the exact official theme version without activation.',
				self::schema(
					array(
						'slug'             => $slug,
						'expected_version' => $ver,
					),
					array( 'slug', 'expected_version' )
				),
				false,
			),
			array(
				'wp_request_theme_update',
				'Stage official theme update; a verified prior package checkpoint is mandatory.',
				self::schema(
					array(
						'slug'              => $slug,
						'installed_version' => $ver,
						'target_version'    => $ver,
					),
					array( 'slug', 'installed_version', 'target_version' )
				),
				false,
			),
			array( 'wp_get_active_theme_state', 'Read active stylesheet and parent template with current fingerprint.', self::schema( array() ), true ),
			array(
				'wp_request_theme_switch',
				'Stage switching to an installed theme with expected active-theme state and exact target version. A previous active theme can be switched back separately.',
				self::schema(
					array(
						'slug'             => $slug,
						'expected_sha256'  => $hash,
						'expected_version' => $ver,
					),
					array( 'slug', 'expected_sha256', 'expected_version' )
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
			throw new Exception( 'Single-site theme administrator required.' );
		}
		if ( in_array( $action, array( 'install_themes', 'update_themes' ), true ) && ! wp_is_file_mod_allowed( 'theme' ) ) {
			throw new Exception( 'Theme file modifications disabled.' );
		}
	}
	private static function active() {
		$r           = array(
			'stylesheet' => get_stylesheet(),
			'template'   => get_template(),
			'version'    => wp_get_theme()->get( 'Version' ),
		);
		$r['sha256'] = hash( 'sha256', wp_json_encode( $r ) );
		return $r;
	}
	private static function info( $slug ) {
		if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,79}$/D', $slug ) ) {
			throw new Exception( 'Invalid theme slug.' );
		}
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		$r = themes_api(
			'theme_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'sections' => false,
					'tags'     => false,
					'reviews'  => false,
					'versions' => false,
				),
			)
		);
		if ( is_wp_error( $r ) || ! is_object( $r ) || ( $r->slug ?? null ) !== $slug || empty( $r->version ) ) {
			throw new Exception( 'Official theme information unavailable.' );
		}
		return $r;
	}
	private static function requirements( $r ) {
		if ( ! empty( $r->requires ) && version_compare( get_bloginfo( 'version' ), $r->requires, '<' ) ) {
			throw new Exception( 'WordPress version too old.' );
		}
		if ( ! empty( $r->requires_php ) && version_compare( PHP_VERSION, $r->requires_php, '<' ) ) {
			throw new Exception( 'PHP version too old.' );
		}
	}
	private static function validate_package( $kind, $a ) {
		$install = $kind === 'theme_install';
		self::cap( $install ? 'install_themes' : 'update_themes' );
		$slug  = $a['slug'];
		$v     = $install ? $a['expected_version'] : $a['target_version'];
		$theme = wp_get_theme( $slug );
		if ( $install ) {
			if ( $theme->exists() || file_exists( get_theme_root() . '/' . $slug ) || is_link( get_theme_root() . '/' . $slug ) ) {
				throw new Exception( 'Theme already exists.' );
			}
		} else {
			if ( ! $theme->exists() || $theme->get( 'Version' ) !== $a['installed_version'] || ! version_compare( $v, $a['installed_version'], '>' ) ) {
				throw new Exception( 'Installed theme or version changed.' );
			}
			$updates = get_site_transient( 'update_themes' );
			$u       = $updates->response[ $slug ] ?? null;
			if ( is_object( $u ) ) {
				$u = (array) $u;
			}
			if ( ! is_array( $u ) || ( $u['new_version'] ?? '' ) !== $v ) {
				throw new Exception( 'Matching native theme update unavailable.' );
			}
		}
		$r = self::info( $slug );
		if ( $r->version !== $v ) {
			throw new Exception( 'Official theme version changed.' );
		}
		self::requirements( $r );
		$url = 'https://downloads.wordpress.org/theme/' . $slug . '.' . $v . '.zip';
		if ( ( $r->download_link ?? '' ) !== $url || ( ! $install && ( $u['package'] ?? '' ) !== $url ) ) {
			throw new Exception( 'Exact official theme package required.' );
		}
		return array(
			'slug'    => $slug,
			'version' => $v,
			'url'     => $url,
		);
	}
	public static function dispatch( $n, $a ) {
		if ( $n === 'wp_theme_directory_info' ) {
			self::cap( 'install_themes' );
			$r = self::info( $a['slug'] );
			return array(
				'slug'         => $r->slug,
				'name'         => wp_strip_all_tags( $r->name ?? '' ),
				'version'      => $r->version,
				'requires'     => $r->requires ?? null,
				'requires_php' => $r->requires_php ?? null,
				'source'       => 'wordpress.org',
			);
		}
		if ( $n === 'wp_get_active_theme_state' ) {
			self::cap( 'switch_themes' );
			return self::active();}
		$map = array(
			'wp_request_theme_install' => 'theme_install',
			'wp_request_theme_update'  => 'theme_update',
			'wp_request_theme_switch'  => 'theme_switch',
		);
		if ( ! isset( $map[ $n ] ) ) {
			throw new Exception( 'Unknown theme package operation.' );
		}
		return WP_MCP_Operation_Review::stage( $map[ $n ], $a );
	}
	public static function review_operation( $kind, $a, $write ) {
		if ( $kind === 'theme_switch' ) {
			$fn = function () use ( $a, $write ) {
				self::cap( 'switch_themes' );
				$before = self::active();
				$theme  = wp_get_theme( $a['slug'] );
				if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) || ! $theme->exists() || $theme->errors() || $theme->get( 'Version' ) !== $a['expected_version'] ) {
					throw new Exception( 'Current or target theme changed.' );
				}
				if ( $theme->get_stylesheet() === $before['stylesheet'] ) {
					throw new Exception( 'Theme is already active.' );
				}
				$required = $theme->get( 'RequiresWP' );
				$php      = $theme->get( 'RequiresPHP' );
				if ( ( $required && version_compare( get_bloginfo( 'version' ), $required, '<' ) ) || ( $php && version_compare( PHP_VERSION, $php, '<' ) ) ) {
					throw new Exception( 'Theme requirements not met.' );
				}
				if ( ! $write ) {
					return;
				}
				// Keep previous theme installed. Native switch may run hooks;
				// never claim it reverses arbitrary database changes.
				switch_theme( $theme->get_stylesheet() );
				$after = self::active();
				if ( $after['stylesheet'] !== $theme->get_stylesheet() ) {
					throw new Exception( 'Theme switch verification failed.' );
				}
				return array(
					'before'                => $before,
					'after'                 => $after,
					'switch_back_slug'      => $before['stylesheet'],
					'switch_back_version'   => $before['version'],
					'health_check_required' => true,
					'database_restored'     => false,
				);
			};
			return $write ? WP_MCP_Package_Recovery::lock( $fn ) : $fn();
		}
		$p = self::validate_package( $kind, $a );
		if ( ! $write ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( get_filesystem_method( array(), get_theme_root() ) !== 'direct' ) {
			throw new Exception( 'Direct filesystem access unavailable.' );
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-theme-upgrader.php';
		return WP_MCP_Package_Recovery::lock(
			function () use ( $kind, $a ) {
				$p          = self::validate_package( $kind, $a );
				$install    = $kind === 'theme_install';
				$checkpoint = null;
				if ( ! $install ) {
					$checkpoint = WP_MCP_Package_Recovery::capture_under_lock( 'theme', $p['slug'] );
				}
				$upgrader = new Theme_Upgrader( new Automatic_Upgrader_Skin() );
				$result   = $install ? $upgrader->install(
					$p['url'],
					array(
						'overwrite_package'  => false,
						'clear_update_cache' => true,
					)
				) : $upgrader->upgrade( $p['slug'] );
				if ( is_wp_error( $result ) || $result !== true ) {
					throw new Exception( 'Native theme package operation failed.' );
				}
				wp_clean_themes_cache( true );
				$theme = wp_get_theme( $p['slug'] );
				if ( ! $theme->exists() || $theme->get( 'Version' ) !== $p['version'] ) {
					throw new Exception( 'Theme version readback differs.' );
				}
				$active = in_array( $p['slug'], array( get_stylesheet(), get_template() ), true );
				if ( $install && $active ) {
					throw new Exception( 'Unexpected activation after installation.' );
				}
				return array(
					'theme'                 => $p['slug'],
					'version'               => $p['version'],
					'active'                => $active,
					'undo_checkpoint'       => $checkpoint ? $checkpoint['checkpoint_id'] : null,
					'health_check_required' => true,
				);
			}
		);
	}
}
