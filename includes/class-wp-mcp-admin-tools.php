<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded operational tools; no arbitrary PHP, shell, SQL or unrestricted REST execution. */
final class WP_MCP_Admin_Tools {
	public static function definitions() {
		$id     = array(
			'type'    => 'integer',
			'minimum' => 1,
		);$txt  = array(
			'type'      => 'string',
			'maxLength' => 200,
		);
		$schema = function ( $props = array(), $req = array() ) {
			return array(
				'type'                 => 'object',
				'properties'           => $props,
				'required'             => $req,
				'additionalProperties' => false,
			);
		};
		return array(
			array( 'wp_system_health', 'Inspect local site configuration, theme, plugins, scheduled events and server facts. Not a vulnerability scan.', $schema(), true ),
			array( 'wp_list_installed_plugins', 'List installed plugin versions and available updates; does not execute plugin code.', $schema(), true ),
			array( 'wp_list_installed_themes', 'List installed themes and available updates.', $schema(), true ),
			array( 'wp_list_menus', 'List classic menu IDs, locations and item targets.', $schema(), true ),
			array( 'wp_create_menu', 'Create an unassigned classic navigation menu.', $schema( array( 'name' => $txt ), array( 'name' ) ), false ),
			array(
				'wp_add_menu_page',
				'Add a published page to an existing classic menu; does not assign menu to live theme.',
				$schema(
					array(
						'menu_id'        => $id,
						'page_id'        => $id,
						'parent_item_id' => $id,
					),
					array( 'menu_id', 'page_id' )
				),
				false,
			),
			array(
				'wp_rest_read',
				'Read allowlisted WordPress REST routes with native endpoint permissions.',
				$schema(
					array(
						'route'  => $txt,
						'page'   => $id,
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
						),
						'search' => $txt,
					),
					array( 'route' )
				),
				true,
			),
			array( 'wp_list_abilities', 'Discover registered WordPress Abilities API names; not permission grants.', $schema(), true ),
			array( 'wp_get_ability_info', 'Get a registered ability schema and description.', $schema( array( 'name' => $txt ), array( 'name' ) ), true ),
			array( 'wp_get_public_html', 'Fetch bounded HTML from a public permalink on this site; no redirects or arbitrary URL.', $schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array( 'wp_inspect_theme_files', 'List bounded relative paths of source files in an installed theme.', $schema( array( 'theme' => $txt ), array( 'theme' ) ), true ),
			array(
				'wp_read_theme_source',
				'Read a non-PHP CSS/JS/JSON/HTML theme source file; no secrets or arbitrary paths.',
				$schema(
					array(
						'theme' => $txt,
						'path'  => $txt,
					),
					array( 'theme', 'path' )
				),
				true,
			),
			array(
				'wp_cli_inspect',
				'Safe structured equivalents of selected WP-CLI read commands; no shell execution.',
				$schema(
					array(
						'command' => array(
							'type' => 'string',
							'enum' => array( 'core version', 'plugin list', 'theme list', 'menu list' ),
						),
					),
					array( 'command' )
				),
				true,
			),
			array( 'wp_content_snapshot', 'Save a private revision snapshot of one post or page. No full database backup.', $schema( array( 'id' => $id ), array( 'id' ) ), false ),
			array( 'wp_list_content_snapshots', 'List accessible WordPress revisions for a post or page.', $schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array(
				'wp_request_content_restore',
				'Request admin approval to restore a specific saved revision.',
				$schema(
					array(
						'id'          => $id,
						'revision_id' => $id,
					),
					array( 'id', 'revision_id' )
				),
				false,
			),
			array(
				'wp_request_plugin_action',
				'Request admin approval to activate or deactivate an installed plugin. No remote installation.',
				$schema(
					array(
						'plugin' => $txt,
						'action' => array(
							'type' => 'string',
							'enum' => array( 'activate', 'deactivate' ),
						),
					),
					array( 'plugin', 'action' )
				),
				false,
			),
			array(
				'wp_get_approval_status',
				'Check your pending or completed operation approval.',
				$schema(
					array(
						'approval_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{32}$',
						),
					),
					array( 'approval_id' )
				),
				true,
			),
			array( 'wp_get_activity_log', 'Read recent MCP tool activity (no payloads or credentials).', $schema(), true ),
			array(
				'wp_stage_theme_css',
				'Create a private CSS text proposal for the active theme; never changes live files.',
				$schema(
					array(
						'css' => array(
							'type'      => 'string',
							'maxLength' => 50000,
						),
					),
					array( 'css' )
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
		}return null;}
	private static function cap( $c, $id = null ) {
		if ( ! ( $id === null ? current_user_can( $c ) : current_user_can( $c, $id ) ) ) {
			throw new Exception( 'Permission denied.' );
		}}
	public static function boot() {
		add_action( 'admin_init', array( __CLASS__, 'activate' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_approve', array( __CLASS__, 'approve' ) );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );}
	public static function activate() {
		if ( ! wp_next_scheduled( 'wp_mcp_maintenance' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'wp_mcp_maintenance' );
		}}
	public static function deactivate() {
		wp_clear_scheduled_hook( 'wp_mcp_maintenance' );}
	private static function admin() {
		self::cap( 'manage_options' );}
	private static function plugins() {
		self::cap( 'activate_plugins' );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$updates = get_site_transient( 'update_plugins' );
		$out     = array();
		foreach ( get_plugins() as $key => $v ) {
			$out[] = array(
				'plugin'  => $key,
				'name'    => $v['Name'],
				'version' => $v['Version'],
				'active'  => is_plugin_active( $key ),
				'update'  => $updates->response[ $key ]->new_version ?? null,
			);
		}
		return $out;
	}
	private static function themes() {
		self::cap( 'switch_themes' );
		$updates = get_site_transient( 'update_themes' );
		$out     = array();
		foreach ( wp_get_themes() as $key => $v ) {
			$out[] = array(
				'theme'   => $key,
				'name'    => $v->get( 'Name' ),
				'version' => $v->get( 'Version' ),
				'active'  => $key === get_stylesheet(),
				'update'  => $updates->response[ $key ]['new_version'] ?? null,
			);
		}
		return $out;
	}
	private static function menus() {
		self::cap( 'edit_theme_options' );
		$rows = array();
		foreach ( wp_get_nav_menus() as $m ) {
			$items = array();foreach ( wp_get_nav_menu_items( $m->term_id ) ?: array() as $i ) {
				$items[] = array(
					'id'        => $i->ID,
					'title'     => $i->title,
					'url'       => $i->url,
					'parent_id' => (int) $i->menu_item_parent,
					'object_id' => (int) $i->object_id,
				);
			}$rows[] = array(
				'id'    => $m->term_id,
				'name'  => $m->name,
				'items' => $items,
			);}
		return array(
			'menus'                => $rows,
			'registered_locations' => get_registered_nav_menus(),
			'assigned_locations'   => get_nav_menu_locations(),
			'scope'                => 'classic_navigation',
		);
	}
	private static function post( $id ) {
		$p = get_post( $id );
		if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) ) {
			throw new Exception( 'Post or page required.' );
		}self::cap( 'edit_post', $id );
		return $p;}
	private static function theme_root( $slug ) {
		self::cap( 'edit_theme_options' );
		if ( ! is_string( $slug ) || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $slug ) ) {
			throw new Exception( 'Invalid theme slug.' );
		}
		$theme = wp_get_theme( $slug );
		if ( ! $theme->exists() ) {
			throw new Exception( 'Theme not installed.' );
		}
		$root = realpath( $theme->get_stylesheet_directory() );
		if ( ! $root || ! is_dir( $root ) ) {
			throw new Exception( 'Theme unavailable.' );
		}return $root;
	}
	private static function safe_source( $p ) {
		return preg_match( '/\.(css|js|json|html)$/iD', $p ) && ! preg_match( '/(^|\/)(\.|node_modules\/|vendor\/)/', $p );}
	private static function approval_key( $id ) {
		return 'wp_mcp_approval_' . $id;}
	private static function request( $type, $args ) {
		self::admin();
		$id = bin2hex( random_bytes( 16 ) );$record = array(
			'id'      => $id,
			'type'    => $type,
			'args'    => $args,
			'uid'     => get_current_user_id(),
			'state'   => 'pending',
			'expires' => time() + 1800,
		);
		if ( ! add_option( self::approval_key( $id ), $record, '', false ) ) {
			throw new Exception( 'Unable to queue approval.' );
		}
		return array(
			'approval_id'  => $id,
			'state'        => 'pending',
			'expires_in'   => 1800,
			'approval_url' => admin_url( 'options-general.php?page=wp-mcp-approvals&approval_id=' . $id ),
			'message'      => 'A WordPress administrator must explicitly approve this action in the browser.',
		);
	}
	public static function menu() {
		add_options_page( 'MCP Approvals', 'MCP تأیید عملیات', 'manage_options', 'wp-mcp-approvals', array( __CLASS__, 'approval_page' ) );}
	public static function approval_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$id = isset( $_GET['approval_id'] ) && is_string( $_GET['approval_id'] ) ? sanitize_text_field( wp_unslash( $_GET['approval_id'] ) ) : '';
		echo '<div class="wrap" dir="rtl"><h1>تأیید عملیات MCP</h1>';
		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			echo '<p>لینک تأیید را از پاسخ ابزار باز کنید.</p></div>';
			return;}
		$r = WP_MCP_Lock::fresh_option( self::approval_key( $id ) );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() || $r['expires'] < time() ) {
			echo '<p>درخواست در دسترس نیست یا منقضی شده است.</p></div>';
			return;}
		echo '<p>' . esc_html( $r['type'] ) . ' / ' . esc_html( $r['state'] ) . '</p><pre dir="ltr">' . esc_html( wp_json_encode( $r['args'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
		if ( $r['state'] === 'pending' ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_approve"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( 'wp_mcp_approve_' . $id );
			WP_MCP_Step_Up::field();
			echo '<button class="button button-primary" name="decision" value="approve">تأیید و اجرا</button> <button class="button" name="decision" value="deny">رد</button></form>';}
		echo '</div>';
	}
	public static function approve() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.' );
		}
		$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			wp_die( 'Invalid approval.' );
		}
		check_admin_referer( 'wp_mcp_approve_' . $id );
		$decision = isset( $_POST['decision'] ) && is_string( $_POST['decision'] ) ? wp_unslash( $_POST['decision'] ) : '';
		if ( ! in_array( $decision, array( 'approve', 'deny' ), true ) ) {
			wp_die( 'Invalid decision.', '', array( 'response' => 400 ) );
		}
		if ( 'approve' === $decision ) {
			WP_MCP_Step_Up::require_code();
		}
		$key = self::approval_key( $id );
		$r   = WP_MCP_Lock::fresh_option( $key );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() || $r['state'] !== 'pending' || $r['expires'] < time() ) {
			wp_die( 'Approval unavailable.' );
		}
		// Use an atomic unique option lock to prevent duplicate execution.
		$lock = $key . '_lock';
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			wp_die( 'Already processing.' );
		}
		// Re-read under the lock: a prior reviewer might have completed
		// between the initial read and acquisition of the lock.
		$r = WP_MCP_Lock::fresh_option( $key );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() || $r['state'] !== 'pending' || $r['expires'] < time() ) {
			WP_MCP_Lock::release( $lock );
			wp_die( 'Approval unavailable.' );}
		$before     = $r;
		$executing  = null;
		$r['state'] = 'denied';
		try {
			if ( 'approve' === $decision ) {
				$r['state'] = 'executing';
				WP_MCP_Lock::transition( $key, $before, $r );
				$executing = $r;
				$a         = $r['args'];
				if ( $r['type'] === 'restore' ) {
					$content_lock = 'wp_mcp_builder_lock_' . (int) $a['id'];
					if ( ! WP_MCP_Lock::acquire( $content_lock ) ) {
						throw new Exception( 'Content edit busy.' );
					}
					try {
						clean_post_cache( (int) $a['id'] );
						$p   = self::post( $a['id'] );
						$rev = wp_get_post_revision( $a['revision_id'] );
						if ( ! $rev || (int) $rev->post_parent !== (int) $a['id'] ) {
							throw new Exception( 'Revision not found.' );
						}
						$state = WP_MCP_Content_Recovery::dispatch( 'wp_get_content_checkpoint_state', array( 'id' => $p->ID ) );
						if ( $state['builder'] !== 'native' || ! isset( $a['expected_sha256'] ) || ! hash_equals( $state['sha256'], $a['expected_sha256'] ) ) {
							throw new Exception( 'Content changed or requires native builder checkpoint.' );
						}
						WP_MCP_Content_Recovery::capture( $p->ID, 'before_legacy_revision_restore' );
						if ( ! wp_restore_post_revision( $rev->ID ) ) {
							throw new Exception( 'Restore failed.' );
						}
					} finally {
						WP_MCP_Lock::release( $content_lock );}
				} elseif ( $r['type'] === 'plugin' ) {
					$r['result'] = WP_MCP_Package_Recovery::lock(
						function () use ( $a ) {
							self::plugin_allowed( $a );
							$before = is_plugin_active( $a['plugin'] );
							if ( ! isset( $a['was_active'] ) || $before !== $a['was_active'] ) {
								throw new Exception( 'Plugin activation state changed.' );
							}
							if ( $a['action'] === 'activate' ) {
								$err = activate_plugin( $a['plugin'], '', false );
								if ( is_wp_error( $err ) ) {
									throw new Exception( 'Plugin activation failed.' );
								}
							} else {
								deactivate_plugins( $a['plugin'], false, false );
							}
							if ( is_plugin_active( $a['plugin'] ) !== ( $a['action'] === 'activate' ) ) {
								throw new Exception( 'Plugin state did not change.' );
							}
								return array(
									'was_active'        => $before,
									'active'            => is_plugin_active( $a['plugin'] ),
									'reverse_action'    => $before ? 'activate' : 'deactivate',
									'database_restored' => false,
								);
						}
					);
				} else {
					throw new Exception( 'Unknown operation.' );
				}
				$r['state'] = 'completed';
			}
		} catch ( Throwable $e ) {
			if ( $executing === null ) {
				throw $e;
			}$r['state'] = 'needs_review';
			$r['error']  = 'Operation failed; inspect site state.';} finally {
			try {
				if ( $executing !== null || $r['state'] === 'denied' ) {
					WP_MCP_Lock::transition( $key, $executing ?? $before, $r );
				}
			} finally {
				WP_MCP_Lock::release( $lock );}
			}
			wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-approvals&approval_id=' . $id ) );
			exit;
	}
	private static function plugin_allowed( $a ) {
		self::cap( 'activate_plugins' );
		if ( is_multisite() ) {
			throw new Exception( 'Plugin actions on multisite require manual network administration.' );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( ! isset( get_plugins()[ $a['plugin'] ] ) || strpos( $a['plugin'], 'wordpress-mcp.php' ) !== false ) {
			throw new Exception( 'Invalid or protected plugin.' );
		}
	}
	public static function log( $name, $success ) {
		// No payloads, errors, HTML or credentials.
		WP_MCP_Audit_Log::append( $name, (bool) $success );
	}
	public static function cleanup() {
		global $wpdb;
		$prefix = $wpdb->esc_like( 'wp_mcp_approval_' ) . '%';
		$keys   = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500", $prefix ) );
		foreach ( $keys as $key ) {
			if ( ! preg_match( '/^wp_mcp_approval_[a-f0-9]{32}$/D', $key ) ) {
				continue;
			}
			$lock = $key . '_lock';
			if ( ! WP_MCP_Lock::acquire( $lock ) ) {
				continue;
			}
			try {
				$r = WP_MCP_Lock::fresh_option( $key );
				if ( is_array( $r ) && ( $r['expires'] ?? 0 ) < time() - 86400 && in_array( $r['state'] ?? '', array( 'pending', 'denied', 'completed' ), true ) ) {
					delete_option( $key );
				}
			} finally {
				WP_MCP_Lock::release( $lock );}
		}
	}
	public static function dispatch( $n, $a ) {
		switch ( $n ) {
			case 'wp_system_health':
				self::admin();return array(
					'wordpress'     => get_bloginfo( 'version' ),
					'php'           => PHP_VERSION,
					'https'         => is_ssl(),
					'multisite'     => is_multisite(),
					'theme'         => wp_get_theme()->get( 'Name' ),
					'memory_limit'  => ini_get( 'memory_limit' ),
					'upload_limit'  => wp_max_upload_size(),
					'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
					'debug_enabled' => defined( 'WP_DEBUG' ) && WP_DEBUG,
					'rest_url'      => rest_url(),
					'scope'         => 'configuration_only',
				);
				case 'wp_list_installed_plugins':
					return self::plugins();
				case 'wp_list_installed_themes':
					return self::themes();
				case 'wp_list_menus':
					return self::menus();
				case 'wp_create_menu':
					self::cap( 'edit_theme_options' );
					$id = wp_create_nav_menu( sanitize_text_field( $a['name'] ) );
					if ( is_wp_error( $id ) ) {
						throw new Exception( 'Menu creation failed.' );
					}return array(
						'id'       => $id,
						'assigned' => false,
					);
					case 'wp_add_menu_page':
						self::cap( 'edit_theme_options' );
						$menu = wp_get_nav_menu_object( $a['menu_id'] );
						$p    = get_post( $a['page_id'] );
						if ( ! $menu || ! $p || $p->post_type !== 'page' || $p->post_status !== 'publish' || $p->post_password !== '' ) {
							throw new Exception( 'Invalid menu or page.' );
						}
						$parent = (int) ( $a['parent_item_id'] ?? 0 );
						if ( $parent && ! in_array( $parent, array_map( 'intval', wp_list_pluck( wp_get_nav_menu_items( $menu->term_id ) ?: array(), 'ID' ) ), true ) ) {
							throw new Exception( 'Parent not in menu.' );
						}
						// Do not mutate a currently assigned live menu.
						if ( in_array( (int) $menu->term_id, array_map( 'intval', get_nav_menu_locations() ), true ) ) {
							throw new Exception( 'Edit a draft/unassigned menu instead.' );
						}
						$id = wp_update_nav_menu_item(
							$menu->term_id,
							0,
							array(
								'menu-item-object-id' => $p->ID,
								'menu-item-object'    => 'page',
								'menu-item-type'      => 'post_type',
								'menu-item-status'    => 'publish',
								'menu-item-parent-id' => $parent,
							)
						);
						if ( is_wp_error( $id ) ) {
							throw new Exception( 'Menu item save failed.' );
						}return array(
							'item_id' => $id,
							'menu_id' => $menu->term_id,
						);
						case 'wp_rest_read':
							self::cap( 'read' );
							$route = $a['route'];
							if ( ! preg_match( '~^/wp/v2/(posts|pages|categories|tags|media)(/[1-9][0-9]*)?$~D', $route ) ) {
								throw new Exception( 'REST route not allowlisted.' );
							}
							if ( strpos( $route, '/media' ) !== false ) {
								self::cap( 'upload_files' );
							}
							$r = new WP_REST_Request( 'GET', $route );$q = array(
								'context'  => 'view',
								'per_page' => (int) ( $a['limit'] ?? 10 ),
								'page'     => (int) ( $a['page'] ?? 1 ),
							);
							if ( isset( $a['search'] ) ) {
								$q['search'] = sanitize_text_field( $a['search'] );
							}$r->set_query_params( $q );
							$res = rest_do_request( $r );
							if ( $res->is_error() ) {
								throw new Exception( 'Native REST read failed.' );
							}$data = $res->get_data();
							if ( strlen( wp_json_encode( $data ) ) > 300000 ) {
								throw new Exception( 'Response too large; request fewer items.' );
							}return $data;
						case 'wp_list_abilities':
							self::admin();if ( ! function_exists( 'wp_get_abilities' ) ) {
								return array(
									'available'         => false,
									'minimum_wordpress' => '6.9',
								);
							}
							$rows = array();foreach ( wp_get_abilities() as $key => $ability ) {
								$rows[] = array(
									'name'        => $key,
									'description' => $ability->get_description(),
								);
							}return array(
								'available' => true,
								'abilities' => array_slice( $rows, 0, 300 ),
							);
							case 'wp_get_ability_info':
								self::admin();
								if ( ! function_exists( 'wp_get_ability' ) || ! ( $ab = wp_get_ability( $a['name'] ) ) ) {
									throw new Exception( 'Ability unavailable.' );
								}
								return array(
									'name'          => $a['name'],
									'description'   => $ab->get_description(),
									'input_schema'  => $ab->get_input_schema(),
									'output_schema' => $ab->get_output_schema(),
									'execution'     => 'Only explicitly integrated abilities may run.',
								);
							case 'wp_get_public_html':
								self::cap( 'read' );
								$p = get_post( $a['id'] );
								if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! is_post_publicly_viewable( $p ) ) {
									throw new Exception( 'Public permalink required.' );
								}
								$url = get_permalink( $p );
								if ( strcasecmp( (string) wp_parse_url( $url, PHP_URL_HOST ), (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) !== 0 ) {
									throw new Exception( 'Off-site permalink.' );
								}
								$start = microtime( true );$r = wp_safe_remote_get(
									$url,
									array(
										'timeout'     => 10,
										'redirection' => 0,
										'limit_response_size' => 200000,
									)
								);
								if ( is_wp_error( $r ) ) {
									throw new Exception( 'Site health request failed.' );
								}$body = wp_remote_retrieve_body( $r );return array(
									'url'                => $url,
									'status'             => wp_remote_retrieve_response_code( $r ),
									'fetch_ms'           => (int) ( ( microtime( true ) - $start ) * 1000 ),
									'bytes'              => strlen( $body ),
									'possibly_truncated' => strlen( $body ) >= 200000,
									'html'               => $body,
									'scope'              => 'server_fetch_not_browser_lighthouse',
								);
								case 'wp_inspect_theme_files':
									$root = self::theme_root( $a['theme'] );
									$out  = array();
									$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );foreach ( $it as $file ) {
										if ( $file->isLink() || ! $file->isFile() ) {
											continue;
										}$rel = substr( $file->getPathname(), strlen( $root ) + 1 );if ( self::safe_source( $rel ) ) {
											$out[] = array(
												'path'  => $rel,
												'bytes' => $file->getSize(),
											);
										}if ( count( $out ) >= 200 ) {
											break;
										}
									}return $out;
								case 'wp_read_theme_source':
									$root = self::theme_root( $a['theme'] );
									$rel  = $a['path'];
									if ( ! self::safe_source( $rel ) || strpos( $rel, '..' ) !== false || strpos( $rel, '\\' ) !== false ) {
										throw new Exception( 'Invalid source path.' );
									}clearstatcache( true );
									$p = realpath( $root . '/' . $rel );
									if ( ! $p || strpos( $p, $root . DIRECTORY_SEPARATOR ) !== 0 || ! is_file( $p ) || filesize( $p ) > 100000 ) {
										throw new Exception( 'File unavailable or too large.' );
									}return array(
										'path'   => $rel,
										'source' => WP_MCP_Stable_File::snapshot( $p, 100000 ),
									);
									case 'wp_cli_inspect':
										self::admin();switch ( $a['command'] ) {
											case 'core version':
												return array( 'version' => get_bloginfo( 'version' ) );
											case 'plugin list':
												return self::plugins();
											case 'theme list':
												return self::themes();
											case 'menu list':
												return self::menus();
										}break;
									case 'wp_content_snapshot':
										$p = self::post( $a['id'] );
										if ( ! wp_revisions_enabled( $p ) ) {
											throw new Exception( 'Revisions disabled.' );
										}$id = wp_save_post_revision( $p->ID );
										if ( is_wp_error( $id ) ) {
											throw new Exception( 'Revision creation failed.' );
										}if ( ! $id ) {
											$revs = wp_get_post_revisions( $p->ID, array( 'posts_per_page' => 1 ) );
											$id   = $revs ? reset( $revs )->ID : 0;
										}if ( ! $id ) {
											throw new Exception( 'No revision created.' );
										}return array(
											'id'          => $p->ID,
											'revision_id' => $id,
											'scope'       => 'post_revision_only',
										);
										case 'wp_list_content_snapshots':
											$p = self::post( $a['id'] );return array_values(
												array_map(
													function ( $r ) {
																return array(
																	'id'   => $r->ID,
																	'date' => $r->post_date_gmt,
																);},
													wp_get_post_revisions( $p->ID, array( 'posts_per_page' => 30 ) )
												)
											);
			case 'wp_request_content_restore':
				self::post( $a['id'] );
				$rev = wp_get_post_revision( $a['revision_id'] );
				if ( ! $rev || (int) $rev->post_parent !== (int) $a['id'] ) {
					throw new Exception( 'Revision not found.' );
				}
				$state = WP_MCP_Content_Recovery::dispatch( 'wp_get_content_checkpoint_state', array( 'id' => $a['id'] ) );
				if ( $state['builder'] !== 'native' ) {
					throw new Exception( 'Use the native builder checkpoint restore.' );
				}
				$a['expected_sha256'] = $state['sha256'];
				return self::request( 'restore', $a );
			case 'wp_request_plugin_action':
				self::plugin_allowed( $a );
				$a['was_active'] = is_plugin_active( $a['plugin'] );
				if ( $a['was_active'] === ( $a['action'] === 'activate' ) ) {
					throw new Exception( 'Plugin is already in the requested state.' );
				}return self::request( 'plugin', $a );
			case 'wp_get_approval_status':
				self::admin();
				$r = WP_MCP_Lock::fresh_option( self::approval_key( $a['approval_id'] ) );
				if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() ) {
					throw new Exception( 'Approval not found.' );
				}return array(
					'state'  => $r['state'] === 'pending' && $r['expires'] < time() ? 'expired' : $r['state'],
					'id'     => $r['id'],
					'error'  => $r['error'] ?? null,
					'result' => $r['result'] ?? null,
				);
				case 'wp_get_activity_log':
					self::admin();
					return WP_MCP_Audit_Log::recent();
				case 'wp_stage_theme_css':
					self::cap( 'edit_theme_options' );
					$css = $a['css'];
					if ( preg_match( '/<|@import|url\s*\(/i', $css ) ) {
						throw new Exception( 'External URLs/imports and markup are not permitted in CSS proposals.' );
					}$id = wp_insert_post(
						wp_slash(
							array(
								'post_type'    => 'post',
								'post_status'  => 'draft',
								'post_title'   => 'MCP CSS proposal — ' . get_stylesheet(),
								'post_content' => '<pre>' . esc_html( $css ) . '</pre>',
								'post_author'  => get_current_user_id(),
							)
						),
						true
					);
					if ( is_wp_error( $id ) ) {
						throw new Exception( 'CSS proposal creation failed.' );
					}return array(
						'id'       => $id,
						'status'   => 'draft_proposal_only',
						'edit_url' => get_edit_post_link( $id, 'raw' ),
					);
		}
		throw new Exception( 'Unknown operational tool.' );
	}
}
