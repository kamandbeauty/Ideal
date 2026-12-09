<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Opt-in, self-only enrollment. Host configuration remains authoritative. */
final class WP_MCP_TOTP_Enrollment {
	private static function key() {
		if ( ! defined( 'WP_MCP_TOTP_ENCRYPTION_KEY' ) || ! is_string( WP_MCP_TOTP_ENCRYPTION_KEY ) || ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return false;
		}
		$key = base64_decode( WP_MCP_TOTP_ENCRYPTION_KEY, true );
		return is_string( $key ) && strlen( $key ) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ? $key : false;
	}
	private static function allowed( $uid ) {
		$all   = defined( 'WP_MCP_TOTP_SECRETS' ) ? WP_MCP_TOTP_SECRETS : array();
		$users = defined( 'WP_MCP_MANAGED_TOTP_USERS' ) ? WP_MCP_MANAGED_TOTP_USERS : array();
		return WP_MCP_Step_Up::enabled() && is_array( $all ) && ! array_key_exists( $uid, $all ) && is_array( $users ) && count( $users ) <= 100 && in_array( $uid, $users, true ) && self::key() !== false;
	}
	private static function option( $uid ) {
		return 'wp_mcp_totp_managed_' . (int) $uid;}
	private static function state( $uid ) {
		$v = WP_MCP_Lock::fresh_option( self::option( $uid ), null );
		if ( $v === null ) {
			return null;
		}
		if ( ! is_array( $v ) || ( $v['uid'] ?? null ) !== $uid || ! in_array( $v['state'] ?? '', array( 'pending', 'active' ), true ) || ! is_string( $v['box'] ?? null ) || strlen( $v['box'] ) > 512 ) {
			throw new Exception( 'Invalid authenticator state.' );
		}
		if ( $v['state'] === 'pending' && ( ! is_int( $v['expires'] ?? null ) || ! is_string( $v['session'] ?? null ) ) ) {
			throw new Exception( 'Invalid pending enrollment.' );
		}
		if ( $v['state'] === 'active' && ( ! is_int( $v['last'] ?? null ) || ! is_array( $v['recovery'] ?? null ) || count( $v['recovery'] ) > 10 ) ) {
			throw new Exception( 'Invalid authenticator record.' );
		}
		return $v;
	}
	private static function seal( $uid, $secret ) {
		$key = self::key();
		if ( $key === false ) {
			throw new Exception( 'Encryption unavailable.' );
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( (string) $uid . ':' . $secret, $nonce, $key ) );
	}
	private static function open( $uid, $box ) {
		$key = self::key();
		$raw = base64_decode( $box, true );
		if ( $key === false || ! is_string( $raw ) || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return false;
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain  = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, $key );
		$prefix = (string) $uid . ':';
		if ( ! is_string( $plain ) || strpos( $plain, $prefix ) !== 0 || strlen( $plain ) !== strlen( $prefix ) + 20 ) {
			return false;
		}
		return substr( $plain, strlen( $prefix ) );
	}
	private static function base32( $raw ) {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits     = 0;
		$buffer   = 0;
		$out      = '';
		foreach ( str_split( $raw ) as $ch ) {
			$buffer = ( $buffer << 8 ) | ord( $ch );
			$bits  += 8;
			while ( $bits >= 5 ) {
				$bits   -= 5;
				$out    .= $alphabet[ ( $buffer >> $bits ) & 31 ];
				$buffer &= ( 1 << $bits ) - 1;}
		}
		if ( $bits ) {
			$out .= $alphabet[ ( $buffer << ( 5 - $bits ) ) & 31 ];
		}
		return $out;
	}
	private static function session( $uid ) {
		$token = wp_get_session_token();
		if ( ! is_string( $token ) || $token === '' ) {
			throw new Exception( 'Browser session required.' );
		}
		return hash_hmac( 'sha256', $uid . '|' . $token, self::key() );
	}
	private static function store( $uid, $before, $after ) {
		$key = self::option( $uid );
		if ( $before === null ) {
			if ( ! add_option( $key, $after, '', false ) || self::state( $uid ) !== $after ) {
				throw new Exception( 'Enrollment changed.' );
			}
		} else {
			WP_MCP_Lock::transition( $key, $before, $after );
		}
	}
	private static function begin( $uid, $session, $now ) {
		if ( ! self::allowed( $uid ) ) {
			throw new Exception( 'Enrollment is not enabled for this account.' );
		}
		$before = self::state( $uid );
		if ( $before !== null && $before['state'] === 'active' ) {
			throw new Exception( 'Authenticator already active; host reset required.' );
		}
		$secret = random_bytes( 20 );
		$after  = array(
			'uid'     => $uid,
			'state'   => 'pending',
			'box'     => self::seal( $uid, $secret ),
			'expires' => $now + 600,
			'session' => $session,
		);
		self::store( $uid, $before, $after );
		return self::base32( $secret );
	}
	private static function recovery_hash( $uid, $code ) {
		return hash_hmac( 'sha256', 'mcp-recovery-v1|' . $uid . '|' . $code, self::key() );}
	private static function confirm( $uid, $session, $code, $now ) {
		if ( ! self::allowed( $uid ) ) {
			throw new Exception( 'Enrollment unavailable.' );
		}
		$before = self::state( $uid );
		if ( ! $before || $before['state'] !== 'pending' || $before['expires'] < $now || ! hash_equals( $before['session'], $session ) ) {
			throw new Exception( 'Enrollment expired or session changed.' );
		}
		$secret  = self::open( $uid, $before['box'] );
		$matched = WP_MCP_Step_Up::match_step( $secret, $code, $now );
		if ( $matched < 0 ) {
			throw new Exception( 'Invalid authenticator code.' );
		}
		$codes  = array();
		$hashes = array();
		for ( $i = 0;$i < 10;$i++ ) {
			$c        = bin2hex( random_bytes( 12 ) );
			$codes[]  = $c;
			$hashes[] = self::recovery_hash( $uid, $c );
		}
		$after = array(
			'uid'      => $uid,
			'state'    => 'active',
			'box'      => $before['box'],
			'last'     => $matched,
			'recovery' => $hashes,
		);
		self::store( $uid, $before, $after );
		WP_MCP_Admin_Tools::log( 'totp_enrolled', true );
		return $codes;
	}
	public static function verify( $uid, $code, $now ) {
		try {
			if ( ! self::allowed( $uid ) || ! is_string( $code ) ) {
				return false;
			}
			$before = self::state( $uid );
			if ( ! $before || $before['state'] !== 'active' ) {
				return false;
			}
			$secret = self::open( $uid, $before['box'] );
			if ( $secret === false ) {
				return false;
			}
			$after    = $before;
			$recovery = false;
			if ( preg_match( '/^[a-f0-9]{24}$/D', $code ) ) {
				$hash  = self::recovery_hash( $uid, $code );
				$index = null;
				foreach ( $before['recovery'] as $i => $h ) {
					if ( is_string( $h ) && hash_equals( $h, $hash ) ) {
						$index = $i;
					}
				}
				if ( $index === null ) {
					return false;
				}
				unset( $after['recovery'][ $index ] );
				$after['recovery'] = array_values( $after['recovery'] );
				$recovery          = true;
			} else {
				$matched = WP_MCP_Step_Up::match_step( $secret, $code, $now );
				if ( $matched < 0 || $matched <= $before['last'] ) {
					return false;
				}
				$after['last'] = $matched;
			}
			self::store( $uid, $before, $after );
			if ( $recovery ) {
				WP_MCP_Admin_Tools::log( 'totp_recovery_used', true );
			}
			return true;
		} catch ( Throwable $e ) {
			return false;}
	}
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_totp_enroll', array( __CLASS__, 'handle' ) );
	}
	public static function menu() {
		add_options_page( 'MCP Authenticator', 'MCP احراز هویت دومرحله‌ای', 'manage_options', 'wp-mcp-totp', array( __CLASS__, 'page' ) );}
	private static function form( $mode ) {
		ob_start();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_totp_enroll"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '">';
		wp_nonce_field( 'wp_mcp_totp_enroll' );
		if ( $mode === 'begin' ) {
			echo '<label>رمز عبور فعلی وردپرس <input type="password" name="password" autocomplete="current-password" required></label>';
		} else {
			echo '<label>کد ۶ رقمی برنامه <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>';
		}
		echo '<p><button class="button button-primary">ادامه</button></p></form>';
		return ob_get_clean();
	}
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap" dir="rtl"><h1>احراز هویت دومرحله‌ای MCP</h1><p>برای تأیید عملیات حساس MCP؛ جایگزین ورود دومرحله‌ای وردپرس نیست.</p>';
		$uid = get_current_user_id();
		if ( ! is_ssl() || ! self::allowed( $uid ) ) {
			echo '<p>ثبت‌نام این حساب از طریق هاست فعال نشده یا حساب از کلید ثابت هاست استفاده می‌کند. HTTPS الزامی است.</p></div>';
			return;}
		try {
			$s = self::state( $uid );
			if ( $s && $s['state'] === 'active' ) {
				echo '<p>فعال است. تعداد کدهای بازیابی باقی‌مانده: ' . esc_html( count( $s['recovery'] ) ) . '. برای تغییر یا بازیابی کلید با مدیر هاست تماس بگیرید.</p>';
			} else {
				echo '<p>با رمز عبور فعلی، کلید را ایجاد کنید. سپس آن را به‌صورت دستی در برنامه authenticator با نوع زمانی، ۶ رقم، SHA-1 و ۳۰ ثانیه وارد کنید.</p>' . self::form( 'begin' );
			}
		} catch ( Throwable $e ) {
			echo '<p>وضعیت قابل بررسی نیست؛ با مدیر هاست تماس بگیرید.</p>';}
		echo '</div>';
	}
	public static function handle() {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		$uid = get_current_user_id();
		if ( ! is_ssl() || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' || ! current_user_can( 'manage_options' ) || ! self::allowed( $uid ) || WP_MCP_Security_Policy::stopped() ) {
			wp_die( 'Enrollment denied.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp_mcp_totp_enroll' );
		if ( ! WP_MCP_OAuth::throttle( 'stepup_enroll', 'user:' . $uid, 5, 300 ) ) {
			wp_die( 'Too many enrollment attempts.', '', array( 'response' => 429 ) );
		}
		try {
			$session = self::session( $uid );
			$mode    = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? wp_unslash( $_POST['mode'] ) : '';
			if ( $mode === 'begin' ) {
				$password = $_POST['password'] ?? null;
				$u        = get_userdata( $uid );
				if ( ! is_string( $password ) || strlen( $password ) > 4096 || ! $u || ! wp_check_password( wp_unslash( $password ), $u->user_pass, $uid ) ) {
					throw new Exception( 'Password verification failed.' );
				}
				$secret = self::begin( $uid, $session, time() );
				$body   = '<p>کلید ثبت‌نام را فقط در برنامه احراز هویت خود وارد کنید:</p><pre dir="ltr">' . esc_html( $secret ) . '</pre><p>نوع TOTP، شش رقم، SHA-1، بازه ۳۰ ثانیه. اعتبار ثبت‌نام ۱۰ دقیقه.</p>' . self::form( 'confirm' );
			} elseif ( $mode === 'confirm' ) {
				$code  = isset( $_POST['code'] ) && is_string( $_POST['code'] ) ? wp_unslash( $_POST['code'] ) : null;
				if ( ! is_string( $code ) || ! preg_match( '/^[0-9]{6}$/D', $code ) ) {
					throw new Exception( 'Invalid authenticator code.' );
				}
				$codes = self::confirm( $uid, $session, $code, time() );
				$body  = '<p>احراز هویت فعال شد. این ۱۰ کد بازیابی فقط همین یک‌بار نمایش داده می‌شوند. آفلاین و امن ذخیره کنید.</p><pre dir="ltr">' . esc_html( implode( "\n", $codes ) ) . '</pre>';
			} else {
				throw new Exception( 'Invalid enrollment request.' );
			}
		} catch ( Throwable $e ) {
			WP_MCP_Admin_Tools::log( 'totp_enrollment_denied', false );
			wp_die( 'Enrollment failed. Reopen the setup page and verify your password or fresh code.', '', array( 'response' => 403 ) );}
		wp_die(
			'<div dir="rtl">' . $body . '<p><a href="' . esc_url( admin_url( 'options-general.php?page=wp-mcp-totp' ) ) . '">بازگشت به تنظیمات</a></p></div>',
			'MCP Authenticator',
			array(
				'response'  => 200,
				'back_link' => false,
			)
		);
	}
}
