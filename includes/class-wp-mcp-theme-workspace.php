<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Theme workspaces are inert database records, never executable live theme files. */
final class WP_MCP_Theme_Workspace {
	const MAX_TOTAL = 8388608;
	const MAX_FILE  = 1048576;
	const MAX_FILES = 500;
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$key  = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{32}$',
		);
		$slug = array(
			'type'    => 'string',
			'pattern' => '^[a-zA-Z0-9_-]{1,80}$',
		);
		$path = array(
			'type'      => 'string',
			'maxLength' => 240,
		);
		$hash = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		return array(
			array(
				'wp_theme_workspace_create',
				'Copy an installed theme into an inert private workspace, or start a basic classic theme. No live file writes.',
				self::schema(
					array(
						'mode'         => array(
							'type' => 'string',
							'enum' => array( 'clone', 'classic' ),
						),
						'source_theme' => $slug,
						'slug'         => $slug,
						'name'         => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 80,
						),
					),
					array( 'mode', 'slug', 'name' )
				),
				false,
			),
			array( 'wp_theme_workspace_list', 'List your private theme workspaces.', self::schema( array() ), true ),
			array( 'wp_theme_workspace_files', 'List workspace files, byte counts and SHA256 hashes.', self::schema( array( 'workspace_id' => $key ), array( 'workspace_id' ) ), true ),
			array(
				'wp_theme_workspace_read',
				'Read an inert text source file from a private workspace.',
				self::schema(
					array(
						'workspace_id' => $key,
						'path'         => $path,
					),
					array( 'workspace_id', 'path' )
				),
				true,
			),
			array(
				'wp_theme_workspace_write',
				'Create or replace one inert text file; existing files require their exact SHA256.',
				self::schema(
					array(
						'workspace_id'    => $key,
						'path'            => $path,
						'content'         => array(
							'type'      => 'string',
							'maxLength' => 262144,
						),
						'expected_sha256' => $hash,
					),
					array( 'workspace_id', 'path', 'content' )
				),
				false,
			),
			array(
				'wp_theme_workspace_delete_file',
				'Remove one workspace file, never a live theme file.',
				self::schema(
					array(
						'workspace_id'    => $key,
						'path'            => $path,
						'expected_sha256' => $hash,
					),
					array( 'workspace_id', 'path', 'expected_sha256' )
				),
				false,
			),
			array(
				'wp_theme_workspace_search',
				'Search literal text in bounded private workspace source files; no regular expressions or live file access.',
				self::schema(
					array(
						'workspace_id' => $key,
						'query'        => array(
							'type'      => 'string',
							'minLength' => 2,
							'maxLength' => 120,
						),
						'path_prefix'  => $path,
					),
					array( 'workspace_id', 'query' )
				),
				true,
			),
			array(
				'wp_theme_workspace_rename_file',
				'Rename one workspace file without overwriting an existing path; requires current SHA256.',
				self::schema(
					array(
						'workspace_id'    => $key,
						'path'            => $path,
						'new_path'        => $path,
						'expected_sha256' => $hash,
					),
					array( 'workspace_id', 'path', 'new_path', 'expected_sha256' )
				),
				false,
			),
			array(
				'wp_theme_workspace_add_image',
				'Copy an existing local media image into a new workspace asset path; no remote retrieval or live writes.',
				self::schema(
					array(
						'workspace_id'  => $key,
						'path'          => $path,
						'attachment_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					array( 'workspace_id', 'path', 'attachment_id' )
				),
				false,
			),
			array( 'wp_theme_workspace_export', 'Get administrator-only ZIP review/download link. Manual staging installation is required.', self::schema( array( 'workspace_id' => $key ), array( 'workspace_id' ) ), true ),
			array( 'wp_theme_workspace_discard', 'Discard your private workspace; installed themes remain unchanged.', self::schema( array( 'workspace_id' => $key ), array( 'workspace_id' ) ), false ),
		);
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}
		return null;}
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_theme_workspace_zip', array( __CLASS__, 'download' ) );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );}
	private static function cap() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_themes' ) || ! current_user_can( 'install_themes' ) || is_multisite() ) {
			throw new Exception( 'Single-site theme administrator required.' );
		}
	}
	private static function key( $id ) {
		return 'wp_mcp_theme_workspace_' . $id;}
	private static function id_ok( $id ) {
		return is_string( $id ) && preg_match( '/^[a-f0-9]{32}$/D', $id );}
	private static function path_ok( $path ) {
		if ( ! is_string( $path ) || strlen( $path ) > 240 || ! preg_match( '~^[a-zA-Z0-9_-][a-zA-Z0-9_. /-]*$~D', $path ) || strpos( $path, '\\' ) !== false ) {
			return false;
		}
		foreach ( explode( '/', $path ) as $p ) {
			if ( $p === '' || $p[0] === '.' || trim( $p ) !== $p || in_array( strtolower( $p ), array( 'node_modules', 'vendor', 'wp-config.php', 'composer.lock', '.env' ), true ) ) {
				return false;
			}
		}
		return true;
	}
	private static function text_path( $p ) {
		return self::path_ok( $p ) && preg_match( '/\.(php|css|js|json|html|txt|md|po|pot|xml)$/iD', $p );}
	private static function allowed( $p ) {
		return self::text_path( $p ) || ( self::path_ok( $p ) && preg_match( '/\.(png|jpe?g|gif|webp|avif|ico|svg|woff2?|ttf|otf|eot|mo)$/iD', $p ) );}
	private static function record( $id ) {
		self::cap();
		if ( ! self::id_ok( $id ) ) {
			throw new Exception( 'Invalid workspace.' );
		}
		$r = WP_MCP_Lock::fresh_option( self::key( $id ) );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() || $r['expires'] < time() ) {
			throw new Exception( 'Workspace unavailable or expired.' );
		}
		return $r;
	}
	private static function summary( $r ) {
		return array(
			'workspace_id' => $r['id'],
			'slug'         => $r['slug'],
			'name'         => $r['name'],
			'source_theme' => $r['source'],
			'files'        => count( $r['files'] ),
			'bytes'        => array_sum(
				array_map(
					function ( $x ) {
						return $x['bytes'];},
					$r['files']
				)
			),
			'expires_at'   => gmdate( 'c', $r['expires'] ),
			'skipped'      => $r['skipped'],
			'scope'        => 'inert_private_workspace',
		);}
	private static function file_record( $data ) {
		if ( strlen( $data ) > self::MAX_FILE ) {
			throw new Exception( 'File exceeds 1 MiB.' );
		}
		return array(
			'data'   => base64_encode( $data ),
			'bytes'  => strlen( $data ),
			'sha256' => hash( 'sha256', $data ),
		);
	}
	private static function limits( $files ) {
		if ( count( $files ) > self::MAX_FILES || array_sum( array_column( $files, 'bytes' ) ) > self::MAX_TOTAL ) {
			throw new Exception( 'Workspace exceeds 500 files or 8 MiB.' );
		}
	}
	private static function list_owned() {
		global $wpdb;
		$out  = array();
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500", $wpdb->esc_like( 'wp_mcp_theme_workspace_' ) . '%' ) );
		foreach ( $keys as $k ) {
			$id = substr( $k, strlen( 'wp_mcp_theme_workspace_' ) );
			if ( ! self::id_ok( $id ) ) {
				continue;
			}
			$r = WP_MCP_Lock::fresh_option( $k );
			if ( is_array( $r ) && $r['uid'] === get_current_user_id() && $r['expires'] >= time() ) {
				$out[] = self::summary( $r );
			}
		}return $out;
	}
	private static function create( $a ) {
		$slug = strtolower( $a['slug'] );
		$name = trim( sanitize_text_field( $a['name'] ) );
		if ( ! wp_is_file_mod_allowed( 'theme' ) ) {
			throw new Exception( 'Theme file modifications disabled by site policy.' );
		}
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,79}$/D', $slug ) || $name === '' || strpbrk( $name, "\r\n" ) !== false || strpos( $name, '*/' ) !== false || wp_get_theme( $slug )->exists() ) {
			throw new Exception( 'Choose a new valid theme slug and name.' );
		}
		if ( count( self::list_owned() ) >= 3 ) {
			throw new Exception( 'Maximum three active workspaces per administrator.' );
		}
		$files   = array();
		$skipped = array();
		$source  = null;
		if ( $a['mode'] === 'clone' ) {
			$source = $a['source_theme'] ?? '';
			if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,80}$/D', $source ) ) {
				throw new Exception( 'Source theme required.' );
			}
			$theme = wp_get_theme( $source );
			if ( ! $theme->exists() ) {
				throw new Exception( 'Source theme not installed.' );
			}
			clearstatcache( true );
			$root = realpath( $theme->get_stylesheet_directory() );
			if ( ! $root || ! is_dir( $root ) ) {
				throw new Exception( 'Source unavailable.' );
			}
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
			$visited  = 0;
			foreach ( $iterator as $f ) {
				if ( ++$visited > 5000 ) {
					throw new Exception( 'Theme scan exceeds bounded file count.' );
				}
				$relative = substr( $f->getPathname(), strlen( $root ) + 1 );
				if ( ! $f->isFile() || $f->isLink() || ! self::allowed( $relative ) || $f->getSize() > self::MAX_FILE ) {
					if ( count( $skipped ) < 100 ) {
						$skipped[] = $relative;
					}
					continue;}
				$actual = $f->getRealPath();
				if ( ! $actual || strpos( $actual, $root . DIRECTORY_SEPARATOR ) !== 0 ) {
					throw new Exception( 'Invalid source path.' );
				}
				$data               = WP_MCP_Stable_File::snapshot( $actual, self::MAX_FILE );
				$files[ $relative ] = self::file_record( $data );
				self::limits( $files );
			}
			if ( empty( $files['style.css'] ) ) {
				throw new Exception( 'Source stylesheet missing.' );
			}
			$css = base64_decode( $files['style.css']['data'], true );
			$css = preg_replace_callback(
				'/^(\s*(?:\*\s*)?Theme Name\s*:\s*).*$/mi',
				function ( $m ) use ( $name ) {
					return $m[1] . $name;
				},
				$css,
				1,
				$changed
			);
			if ( ! $changed ) {
				throw new Exception( 'Cannot locate theme name header.' );
			}
			$files['style.css'] = self::file_record( $css );
		} else {
			$plain = array(
				'style.css'     => "/*\nTheme Name: " . $name . "\nVersion: 1.0.0\n*/\nbody{margin:0;color:#172b35;background:#fff;font-family:system-ui,sans-serif;}main{max-width:1120px;margin:auto;padding:2rem;}img{max-width:100%;height:auto;}\n",
				'functions.php' => "<?php\nif(!defined('ABSPATH'))exit;\nadd_action('after_setup_theme',function(){add_theme_support('title-tag');add_theme_support('post-thumbnails');});\nadd_action('wp_enqueue_scripts',function(){wp_enqueue_style('mcp-theme-style',get_stylesheet_uri());});\n",
				'header.php'    => "<!doctype html>\n<html <?php language_attributes(); ?>><head><meta charset=\"<?php bloginfo('charset'); ?>\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><?php wp_head(); ?></head><body <?php body_class(); ?>><?php wp_body_open(); ?><header><a href=\"<?php echo esc_url(home_url('/')); ?>\"><?php bloginfo('name'); ?></a></header>\n",
				'index.php'     => "<?php get_header(); ?><main><?php if(have_posts()):while(have_posts()):the_post(); ?><article><h2><a href=\"<?php the_permalink(); ?>\"><?php the_title(); ?></a></h2><?php the_content(); ?></article><?php endwhile; the_posts_pagination(); endif; ?></main><?php get_footer(); ?>\n",
				'footer.php'    => "<footer></footer><?php wp_footer(); ?></body></html>\n",
			);
			foreach ( $plain as $path => $data ) {
				$files[ $path ] = self::file_record( $data );
			}
		}
		self::limits( $files );
		$id = bin2hex( random_bytes( 16 ) );
		$r  = array(
			'id'      => $id,
			'uid'     => get_current_user_id(),
			'name'    => $name,
			'slug'    => $slug,
			'source'  => $source,
			'created' => time(),
			'expires' => time() + 7 * DAY_IN_SECONDS,
			'files'   => $files,
			'skipped' => $skipped,
		);
		if ( ! add_option( self::key( $id ), $r, '', false ) ) {
			throw new Exception( 'Unable to persist workspace.' );
		}
		return self::summary( $r );
	}
	private static function edit( $n, $a ) {
		$id = $a['workspace_id'];
		if ( ! self::id_ok( $id ) ) {
			throw new Exception( 'Invalid workspace.' );
		}
		$lock = self::key( $id ) . '_lock';
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Workspace is busy.' );
		}
		try {
			$r = self::record( $id );
			if ( $n === 'wp_theme_workspace_discard' ) {
				delete_option( self::key( $id ) );return array(
					'discarded'          => true,
					'live_theme_changed' => false,
				);}
			$p = $a['path'];
			if ( ! self::path_ok( $p ) ) {
				throw new Exception( 'Invalid workspace path.' );
			}
			$old = $r['files'][ $p ] ?? null;
			if ( $n === 'wp_theme_workspace_add_image' ) {
				if ( $old || ! preg_match( '/\.(jpg|jpeg|png|webp|gif)$/iD', $p ) || ! wp_attachment_is_image( $a['attachment_id'] ) || ! current_user_can( 'read_post', $a['attachment_id'] ) ) {
					throw new Exception( 'New image asset path and accessible image attachment required.' );
				}
				$attachment = get_post( $a['attachment_id'] );
				$parent     = $attachment && $attachment->post_parent ? get_post( $attachment->post_parent ) : null;
				if ( ! $attachment || $attachment->post_status === 'trash' || ( $parent && ( $parent->post_status !== 'publish' || $parent->post_password !== '' ) ) ) {
					throw new Exception( 'Only public or unattached library images may become theme assets.' );
				}
				clearstatcache( true );
				$upload = wp_get_upload_dir();
				$root   = realpath( $upload['basedir'] );
				$file   = get_attached_file( $a['attachment_id'], true );
				$real   = $file ? realpath( $file ) : false;
				if ( ! $root || ! $real || strpos( $real, $root . DIRECTORY_SEPARATOR ) !== 0 || ! is_file( $real ) || is_link( $file ) || filesize( $real ) > self::MAX_FILE ) {
					throw new Exception( 'Local bounded media file required.' );
				}
				$data  = WP_MCP_Stable_File::snapshot( $real, self::MAX_FILE );
				$img   = is_string( $data ) ? @getimagesizefromstring( $data ) : false;
				$types = array(
					'jpg'  => 'image/jpeg',
					'jpeg' => 'image/jpeg',
					'png'  => 'image/png',
					'webp' => 'image/webp',
					'gif'  => 'image/gif',
				);
				if ( ! $img || ( $img['mime'] ?? '' ) !== $types[ strtolower( pathinfo( $p, PATHINFO_EXTENSION ) ) ] ) {
					throw new Exception( 'Actual image format must match asset extension.' );
				}
				$r['files'][ $p ] = self::file_record( $data );
				self::limits( $r['files'] );
				update_option( self::key( $id ), $r, false );
				$saved = self::record( $id );
				if ( ( $saved['files'][ $p ]['sha256'] ?? null ) !== $r['files'][ $p ]['sha256'] ) {
					throw new Exception( 'Asset save verification failed.' );
				}
				return array(
					'path'               => $p,
					'sha256'             => $saved['files'][ $p ]['sha256'],
					'bytes'              => $saved['files'][ $p ]['bytes'],
					'live_theme_changed' => false,
				);
			}
			if ( $old && ( ! isset( $a['expected_sha256'] ) || ! hash_equals( $old['sha256'], $a['expected_sha256'] ) ) ) {
				throw new Exception( 'File changed; read current SHA256.' );
			}
			if ( ! $old && isset( $a['expected_sha256'] ) ) {
				throw new Exception( 'File missing; read workspace again.' );
			}
			if ( $n === 'wp_theme_workspace_rename_file' ) {
				$dest = $a['new_path'];
				if ( ! $old || ! self::allowed( $dest ) || isset( $r['files'][ $dest ] ) || strtolower( pathinfo( $p, PATHINFO_EXTENSION ) ) !== strtolower( pathinfo( $dest, PATHINFO_EXTENSION ) ) ) {
					throw new Exception( 'Rename requires existing source, unused destination and unchanged extension.' );
				}
				$r['files'][ $dest ] = $old;
				unset( $r['files'][ $p ] );
				update_option( self::key( $id ), $r, false );
				$saved = self::record( $id );
				if ( isset( $saved['files'][ $p ] ) || ( $saved['files'][ $dest ]['sha256'] ?? null ) !== $old['sha256'] ) {
					throw new Exception( 'Rename verification failed.' );
				}
				return array(
					'old_path'                 => $p,
					'path'                     => $dest,
					'sha256'                   => $old['sha256'],
					'live_theme_changed'       => false,
					'references_not_rewritten' => true,
				);
			}
			if ( $n === 'wp_theme_workspace_delete_file' ) {
				if ( ! $old ) {
					throw new Exception( 'File not found.' );
				}
				unset( $r['files'][ $p ] );
			} else {
				if ( ! self::text_path( $p ) || strlen( $a['content'] ) > 262144 || strpos( $a['content'], "\0" ) !== false ) {
					throw new Exception( 'Only bounded UTF-8 text source files can be written.' );
				}
				if ( strtolower( pathinfo( $p, PATHINFO_EXTENSION ) ) === 'json' ) {
					json_decode( $a['content'], true, 64 );
					if ( json_last_error() !== JSON_ERROR_NONE ) {
						throw new Exception( 'Invalid JSON source.' );
					}
				}
				$r['files'][ $p ] = self::file_record( $a['content'] );
			}
			self::limits( $r['files'] );
			$changed = update_option( self::key( $id ), $r, false );
			$saved   = self::record( $id );
			if ( ( $saved['files'][ $p ]['sha256'] ?? null ) !== ( $r['files'][ $p ]['sha256'] ?? null ) ) {
				throw new Exception( 'Workspace save verification failed.' );
			}
			return array(
				'path'               => $p,
				'sha256'             => $saved['files'][ $p ]['sha256'] ?? null,
				'deleted'            => $n === 'wp_theme_workspace_delete_file',
				'live_theme_changed' => false,
				'workspace'          => self::summary( $saved ),
			);
		} finally {
			WP_MCP_Lock::release( $lock );}
	}
	public static function dispatch( $n, $a ) {
		self::cap();
		if ( $n === 'wp_theme_workspace_create' ) {
			return self::create( $a );
		}
		if ( $n === 'wp_theme_workspace_list' ) {
			return self::list_owned();
		}
		if ( in_array( $n, array( 'wp_theme_workspace_write', 'wp_theme_workspace_delete_file', 'wp_theme_workspace_discard', 'wp_theme_workspace_rename_file', 'wp_theme_workspace_add_image' ), true ) ) {
			return self::edit( $n, $a );
		}
		$r = self::record( $a['workspace_id'] );
		if ( $n === 'wp_theme_workspace_files' ) {
			$rows = array();foreach ( $r['files'] as $p => $v ) {
				$rows[] = array(
					'path'     => $p,
					'bytes'    => $v['bytes'],
					'sha256'   => $v['sha256'],
					'editable' => self::text_path( $p ),
				);
			}return array(
				'workspace' => self::summary( $r ),
				'files'     => $rows,
			);}
		if ( $n === 'wp_theme_workspace_read' ) {
			$p = $a['path'];
			$f = $r['files'][ $p ] ?? null;
			if ( ! $f || ! self::text_path( $p ) || $f['bytes'] > 262144 ) {
				throw new Exception( 'Bounded text file required.' );
			}
			return array(
				'path'    => $p,
				'sha256'  => $f['sha256'],
				'content' => base64_decode( $f['data'], true ),
			);
		}
		if ( $n === 'wp_theme_workspace_search' ) {
			$query  = $a['query'];
			$prefix = $a['path_prefix'] ?? '';
			if ( ! is_string( $query ) || strlen( $query ) < 2 || strlen( $query ) > 480 || strpos( $query, "\0" ) !== false || strpbrk( $query, "\r\n" ) !== false ) {
				throw new Exception( 'Single-line literal search required.' );
			}
			if ( $prefix !== '' && ! self::path_ok( rtrim( $prefix, '/' ) ) ) {
				throw new Exception( 'Invalid path prefix.' );
			}
			$hits      = array();
			$truncated = false;
			$scanned   = 0;
			foreach ( $r['files'] as $path => $f ) {
				if ( ! self::text_path( $path ) || $f['bytes'] > 262144 || ( $prefix !== '' && strpos( $path, $prefix ) !== 0 ) ) {
					continue;
				}
				$scanned++;
				$data = base64_decode( $f['data'], true );
				if ( ! is_string( $data ) ) {
					continue;
				}
				foreach ( preg_split( '/\r\n|\n|\r/', $data ) as $line => $content ) {
					if ( stripos( $content, $query ) === false ) {
						continue;
					}
					if ( count( $hits ) >= 100 ) {
						$truncated = true;
						break 2;}
					$pos     = stripos( $content, $query );
					$offset  = max( 0, $pos - 100 );
					$snippet = substr( $content, $offset, 240 );
					if ( function_exists( 'mb_strcut' ) ) {
						$snippet = mb_strcut( $content, $offset, 240, 'UTF-8' );
					}
					$hits[] = array(
						'path'    => $path,
						'line'    => $line + 1,
						'excerpt' => wp_check_invalid_utf8( $snippet, true ),
						'sha256'  => $f['sha256'],
					);
				}
			}
			return array(
				'matches'       => $hits,
				'truncated'     => $truncated,
				'files_scanned' => $scanned,
				'scope'         => 'private_workspace_only',
			);
		}
		if ( $n === 'wp_theme_workspace_export' ) {
			return array(
				'workspace'                       => self::summary( $r ),
				'review_url'                      => admin_url( 'themes.php?page=wp-mcp-theme-workspace&workspace_id=' . $r['id'] ),
				'manual_staging_install_required' => true,
			);
		}
		throw new Exception( 'Unknown workspace operation.' );
	}
	public static function menu() {
		add_theme_page( 'MCP Theme Workspace', 'MCP محیط قالب', 'manage_options', 'wp-mcp-theme-workspace', array( __CLASS__, 'page' ) );}
	public static function page() {
		try {
			$r = self::record( isset( $_GET['workspace_id'] ) && is_string( $_GET['workspace_id'] ) ? wp_unslash( $_GET['workspace_id'] ) : '' );} catch ( Throwable $e ) {
			echo '<div class="wrap">Open the workspace review link.</div>';
			return;}
			echo '<div class="wrap" dir="rtl"><h1>محیط خصوصی قالب</h1><p>هیچ فایل زنده تغییر نکرده است. پیش از نصب در سایت آزمایشی، کد PHP/JS، وابستگی‌ها و مجوز فایل‌ها را بررسی کنید. فایل‌های حذف‌شده از کپی ممکن است برای عملکرد قالب ضروری باشند.</p><pre dir="ltr">' . esc_html( wp_json_encode( self::summary( $r ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_theme_workspace_zip"><input type="hidden" name="workspace_id" value="' . esc_attr( $r['id'] ) . '">';
			wp_nonce_field( 'wp_mcp_workspace_zip_' . $r['id'] );
			WP_MCP_Step_Up::field();
			echo '<button class="button button-primary">دریافت ZIP برای نصب آزمایشی</button></form></div>';
	}
	public static function package( $r, $temp ) {
		if ( ! class_exists( 'ZipArchive' ) || ! isset( $r['files']['style.css'] ) || ( ! isset( $r['files']['index.php'] ) && ! isset( $r['files']['templates/index.html'] ) && ! isset( $r['files']['block-templates/index.html'] ) && strpos( base64_decode( $r['files']['style.css']['data'], true ), 'Template:' ) === false ) ) {
			throw new Exception( 'ZIP support and valid theme entry files required.' );
		}
		$z = new ZipArchive();
		if ( $z->open( $temp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) {
			throw new Exception( 'Cannot create archive.' );
		}
		try {
			foreach ( $r['files'] as $p => $v ) {
				if ( ! self::allowed( $p ) ) {
					throw new Exception( 'Invalid archive path.' );
				}
				$data = base64_decode( $v['data'], true );
				if ( $data === false || ! hash_equals( $v['sha256'], hash( 'sha256', $data ) ) || ! $z->addFromString( $r['slug'] . '/' . $p, $data ) ) {
					throw new Exception( 'Archive verification failed.' );
				}
			}
		} finally {
			$z->close();}
	}
	public static function download() {
		$tmp = null;
		try {
			$id = isset( $_POST['workspace_id'] ) && is_string( $_POST['workspace_id'] ) ? wp_unslash( $_POST['workspace_id'] ) : '';
			$r  = self::record( $id );
			check_admin_referer( 'wp_mcp_workspace_zip_' . $id );
			WP_MCP_Step_Up::require_code();
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$tmp = WP_MCP_Temp::create();
			if ( ! $tmp ) {
				throw new Exception( 'Temporary file unavailable.' );
			}
			self::package( $r, $tmp );
			nocache_headers();
			header( 'Content-Type: application/zip' );
			header( 'Content-Disposition: attachment; filename="' . $r['slug'] . '.zip"' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Length: ' . filesize( $tmp ) );
			readfile( $tmp );
			WP_MCP_Temp::release( $tmp );
			exit;
		} catch ( Throwable $e ) {
			if ( $tmp ) {
				WP_MCP_Temp::release( $tmp );
			}
			wp_die( esc_html( WP_MCP_Public_Error::message( $e ) ), '', array( 'response' => 400 ) );}
	}
	public static function cleanup() {
		WP_MCP_Lock::maintenance(
			'workspace_cleanup',
			function () {
				self::cleanup_locked();
			}
		);
	}
	private static function cleanup_locked() {
		global $wpdb;
		$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500", $wpdb->esc_like( 'wp_mcp_theme_workspace_' ) . '%' ) );
		foreach ( $keys as $k ) {
			$id = substr( $k, strlen( 'wp_mcp_theme_workspace_' ) );
			if ( ! self::id_ok( $id ) ) {
				continue;
			}
			$r = WP_MCP_Lock::fresh_option( $k );
			if ( ! is_array( $r ) || ( $r['expires'] ?? 0 ) >= time() || ! WP_MCP_Lock::acquire( $k . '_lock' ) ) {
				continue;
			}try {
						$r = WP_MCP_Lock::fresh_option( $k );
				if ( is_array( $r ) && ( $r['expires'] ?? 0 ) < time() ) {
					delete_option( $k );
				}
			} finally {
				WP_MCP_Lock::release( $k . '_lock' );}
		}
	}
}
