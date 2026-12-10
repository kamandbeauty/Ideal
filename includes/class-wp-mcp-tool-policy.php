<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Browser-only, opt-in per-account policy; never expands host or OAuth authority. */
final class WP_MCP_Tool_Policy {
	const KEY  = 'wp_mcp_tool_policy_v1';
	const LOCK = 'wp_mcp_tool_policy_lock';
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_tool_policy', array( __CLASS__, 'save' ) );
	}
	private static function initial() {
		return array(
			'enabled'  => false,
			'rules'    => array(),
			'revision' => 'initial',
		);}
	private static function state() {
		$v = WP_MCP_Lock::fresh_option( self::KEY, null );
		if ( $v === null ) {
			return self::initial();
		}
		if ( ! is_array( $v ) || ! isset( $v['enabled'], $v['rules'], $v['revision'] ) || ! is_bool( $v['enabled'] ) || ! is_array( $v['rules'] ) || count( $v['rules'] ) > 100 || ! is_string( $v['revision'] ) || ! preg_match( '/^[a-f0-9]{32}$/D', $v['revision'] ) ) {
			throw new Exception( 'Invalid policy state.' );
		}
		foreach ( $v['rules'] as $uid => $list ) {
			if ( ! is_int( $uid ) || $uid < 1 || ! is_array( $list ) || count( $list ) > 500 ) {
				throw new Exception( 'Invalid policy rule.' );
			}
			foreach ( $list as $name ) {
				if ( ! is_string( $name ) || ! preg_match( '/^[A-Za-z0-9_]{1,128}$/D', $name ) ) {
					throw new Exception( 'Invalid policy tool.' );
				}
			}
		}
		return $v;
	}
	public static function allows( $uid, $name ) {
		try {
			$s = self::state();
			return ! $s['enabled'] || in_array( $name, $s['rules'][ (int) $uid ] ?? array(), true );
		} catch ( Throwable $e ) {
			return false;}
	}
	private static function tools() {
		$out = array();
		foreach ( WordPress_MCP_Bridge::registered_tools() as $t ) {
			if ( isset( $t['name'] ) && is_string( $t['name'] ) && preg_match( '/^[A-Za-z0-9_]{1,128}$/D', $t['name'] ) ) {
				$out[ $t['name'] ] = ! empty( $t['annotations']['readOnlyHint'] );
			}
		}
		ksort( $out );
		return $out;
	}
	private static function apply( $revision, $mode, $uid, $selected, $confirm ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Permission denied.' );
		}
		if ( ! is_string( $revision ) || ! in_array( $mode, array( 'enable', 'disable', 'save', 'remove' ), true ) ) {
			throw new Exception( 'Invalid policy request.' );
		}
		if ( ! WP_MCP_Lock::acquire( self::LOCK ) ) {
			throw new Exception( 'Policy locked.' );
		}
		try {
			$before = self::state();
			if ( ! hash_equals( $before['revision'], $revision ) ) {
				throw new Exception( 'Policy changed; reload.' );
			}
			$next = $before;
			if ( $mode === 'enable' ) {
				$next['enabled'] = true;
			} elseif ( $mode === 'disable' ) {
				if ( $confirm !== true ) {
					throw new Exception( 'Explicit confirmation required.' );
				}
				$next['enabled'] = false;
			} else {
				if ( ! is_int( $uid ) || $uid < 1 ) {
					throw new Exception( 'Invalid user.' );
				}
				if ( $mode === 'remove' ) {
					unset( $next['rules'][ $uid ] );
				} else {
					if ( ! get_userdata( $uid ) || ! is_user_member_of_blog( $uid ) || ! is_array( $selected ) || count( $selected ) > 500 ) {
						throw new Exception( 'Invalid user or selection.' );
					}
					$known = self::tools();
					foreach ( $selected as $name ) {
						if ( ! is_string( $name ) || ! array_key_exists( $name, $known ) ) {
							throw new Exception( 'Unknown tool.' );
						}
					}
					$list = array_values( array_unique( $selected ) );
					sort( $list, SORT_STRING );
					$next['rules'][ $uid ] = $list;
					if ( count( $next['rules'] ) > 100 ) {
						throw new Exception( 'Account limit reached.' );
					}
				}
			}
			$next['revision'] = bin2hex( random_bytes( 16 ) );
			if ( $before['revision'] === 'initial' ) {
				if ( ! add_option( self::KEY, $next, '', false ) || self::state() !== $next ) {
					throw new Exception( 'Policy write failed.' );
				}
			} else {
				WP_MCP_Lock::transition( self::KEY, $before, $next );
			}
			WP_MCP_Admin_Tools::log( 'tool_policy_' . $mode, true );
		} finally {
			WP_MCP_Lock::release( self::LOCK );}
	}
	public static function menu() {
		add_options_page( 'MCP Access', 'MCP دسترسی کاربران', 'manage_options', 'wp-mcp-tool-policy', array( __CLASS__, 'page' ) );}
	private static function start( $s ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_tool_policy"><input type="hidden" name="revision" value="' . esc_attr( $s['revision'] ) . '">';
		wp_nonce_field( 'wp_mcp_tool_policy' );
		WP_MCP_Step_Up::field();
	}
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		try {
			$s = self::state();} catch ( Throwable $e ) {
			echo '<div class="wrap"><h1>MCP</h1><p>خطای سیاست دسترسی؛ همه ابزارهای MCP مسدود شده‌اند. با مدیر هاست تماس بگیرید.</p></div>';
			return;}
			$uid    = isset( $_GET['uid'] ) && is_string( $_GET['uid'] ) ? absint( $_GET['uid'] ) : get_current_user_id();
			$search = isset( $_GET['search'] ) && is_string( $_GET['search'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['search'] ) ), 0, 100 ) : '';
			echo '<div class="wrap" dir="rtl"><h1>مدیریت دسترسی ابزارهای MCP</h1><p>وضعیت: ' . esc_html( $s['enabled'] ? 'محدودیت فعال؛ حساب‌های بدون مجوز مسدودند.' : 'محدودیت پنل غیرفعال است.' ) . '</p><p>مجوزهای وردپرس، OAuth و محدودیت هاست همچنان الزامی هستند. این پنل فقط دسترسی را محدود می‌کند.</p>';
			if ( defined( 'WP_MCP_ALLOWED_TOOLS_BY_USER' ) ) {
				echo '<p>محدودیت اجباری هاست فعال است؛ فقط اشتراک مجوزهای هاست و پنل قابل استفاده است.</p>';
			}
			self::start( $s );
			if ( ! $s['enabled'] ) {
				echo '<button class="button button-primary" name="mode" value="enable">فعال‌سازی محدودیت</button>';
			} else {
				echo '<label><input type="checkbox" name="confirm_disable" value="yes"> تأیید می‌کنم که غیرفعال‌سازی ممکن است دسترسی حساب‌ها را افزایش دهد.</label> <button class="button" name="mode" value="disable">غیرفعال‌سازی</button>';
			}
			echo '</form><hr><form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '"><input type="hidden" name="page" value="wp-mcp-tool-policy"><label>نام کاربری یا نام نمایشی <input name="search" value="' . esc_attr( $search ) . '"></label> <button class="button">جستجو</button></form>';
			$args = array(
				'number'  => 50,
				'fields'  => array( 'ID', 'user_login', 'display_name' ),
				'orderby' => 'ID',
				'order'   => 'ASC',
			);
			if ( $search !== '' ) {
				$args['search']         = '*' . $search . '*';
				$args['search_columns'] = array( 'user_login', 'display_name' );}
			echo '<p>حداکثر ۵۰ نتیجه؛ برای انتخاب حساب دیگر جستجو کنید.</p><ul>';
			foreach ( get_users( $args ) as $u ) {
				$url = add_query_arg(
					array(
						'page' => 'wp-mcp-tool-policy',
						'uid'  => $u->ID,
					),
					admin_url( 'options-general.php' )
				);
				echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( $u->display_name . ' (' . $u->user_login . ') #' . $u->ID ) . '</a></li>';
			}
			echo '</ul><h2>حساب‌های دارای قانون</h2><ul>';
			foreach ( $s['rules'] as $id => $list ) {
				$url = add_query_arg(
					array(
						'page' => 'wp-mcp-tool-policy',
						'uid'  => $id,
					),
					admin_url( 'options-general.php' )
				);
				echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( '#' . $id . ' — ' . count( $list ) . ' ابزار' ) . '</a></li>';
			}
			echo '</ul>';
			$u = get_userdata( $uid );
			if ( $u && is_user_member_of_blog( $uid ) ) {
				echo '<h2>مجوزهای ' . esc_html( $u->user_login . ' #' . $uid ) . '</h2><p>فقط ابزارهای ثبت‌شده در این سایت نمایش داده می‌شوند. ذخیره، فهرست مجوزهای حساب را جایگزین می‌کند.</p>';
				self::start( $s );
				echo '<input type="hidden" name="uid" value="' . esc_attr( $uid ) . '"><table class="widefat striped"><thead><tr><th>مجاز</th><th>ابزار</th><th>نوع</th></tr></thead><tbody>';
				foreach ( self::tools() as $name => $read ) {
					echo '<tr><td><input aria-label="' . esc_attr( $name ) . '" type="checkbox" name="tools[]" value="' . esc_attr( $name ) . '" ' . checked( in_array( $name, $s['rules'][ $uid ] ?? array(), true ), true, false ) . '></td><td dir="ltr">' . esc_html( $name ) . '</td><td>' . esc_html( $read ? 'خواندنی' : 'عملیاتی' ) . '</td></tr>';
				}
				echo '</tbody></table><p><button class="button button-primary" name="mode" value="save">ذخیره مجوزها</button> <button class="button" name="mode" value="remove">حذف قانون حساب</button></p></form>';
			} elseif ( isset( $s['rules'][ $uid ] ) ) {
				self::start( $s );
				echo '<input type="hidden" name="uid" value="' . esc_attr( $uid ) . '"><button class="button" name="mode" value="remove">حذف قانون حساب ناموجود</button></form>';
			}
			echo '</div>';
	}
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
			wp_die( 'Permission denied.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp_mcp_tool_policy' );
		$uid = 0;
		try {
			if ( isset( $_POST['uid'] ) ) {
				$raw_uid = is_string( $_POST['uid'] ) ? wp_unslash( $_POST['uid'] ) : '';
				if ( ! preg_match( '/^[1-9][0-9]{0,18}$/D', $raw_uid ) || (string) (int) $raw_uid !== $raw_uid ) {
					throw new Exception( 'Invalid account ID.' );
				}
				$uid = (int) $raw_uid;
			}
			$revision = isset( $_POST['revision'] ) && is_string( $_POST['revision'] ) ? wp_unslash( $_POST['revision'] ) : '';
			$mode     = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? wp_unslash( $_POST['mode'] ) : '';
			if ( ! preg_match( '/^(?:initial|[a-f0-9]{32})$/D', $revision ) || ! in_array( $mode, array( 'enable', 'disable', 'save', 'remove' ), true ) ) {
				throw new Exception( 'Invalid policy request.' );
			}
			$selected = array();
			if ( isset( $_POST['tools'] ) ) {
				if ( ! is_array( $_POST['tools'] ) || count( $_POST['tools'] ) > 500 ) {
					throw new Exception( 'Invalid tool selection.' );
				}
				foreach ( $_POST['tools'] as $raw_tool ) {
					if ( ! is_string( $raw_tool ) || strlen( $raw_tool ) > 128 || ! preg_match( '/^[A-Za-z0-9_]{1,128}$/D', $raw_tool ) ) {
						throw new Exception( 'Invalid tool name.' );
					}
					$selected[] = $raw_tool;
				}
			}
			$confirm = isset( $_POST['confirm_disable'] ) && is_string( $_POST['confirm_disable'] ) && 'yes' === wp_unslash( $_POST['confirm_disable'] );
			$state = self::state();
			if ( ! hash_equals( $state['revision'], $revision ) || ( 'disable' === $mode && ! $confirm ) || ( in_array( $mode, array( 'save', 'remove' ), true ) && $uid < 1 ) ) {
				throw new Exception( 'Policy request is stale or incomplete.' );
			}
			if ( 'save' === $mode ) {
				if ( ! get_userdata( $uid ) || ! is_user_member_of_blog( $uid ) || array_diff( $selected, array_keys( self::tools() ) ) ) {
					throw new Exception( 'Invalid account or tool selection.' );
				}
			}
			WP_MCP_Step_Up::require_code();
			self::apply( $revision, $mode, $uid, $selected, $confirm );
		} catch ( Throwable $e ) {
			wp_die( 'Policy not saved. Reload the page and review permissions.', '', array( 'response' => 409 ) );}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => 'wp-mcp-tool-policy',
					'uid'  => $uid ?: get_current_user_id(),
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}
}
