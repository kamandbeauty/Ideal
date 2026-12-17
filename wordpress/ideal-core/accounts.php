<?php
/**
 * Apartano accounts module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validate an Iranian mobile number.
 *
 * @param mixed $value Value to validate.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_phone( $value ) {
	return is_string( $value ) && preg_match( '/^09[0-9]{9}$/D', $value ) ? $value : '';
}

/**
 * Resolve an unexpired authenticated app session.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_app_session() {
	$token = sanitize_text_field( wp_unslash( $_COOKIE['ideal_session'] ?? '' ) );
	if ( ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
		return null;
	}
	$phone = get_transient( 'ideal_s_' . hash( 'sha256', $token ) );
	if ( ! $phone ) {
		return null;
	}
	$account = get_option( 'ideal_account_' . $phone );
	return is_array( $account ) ? array(
		'phone' => $phone,
		'name'  => $account['name'],
	) : null;
}

/**
 * Create a phone-bound account if absent.
 *
 * @param string $phone Mobile number.
 * @param mixed  $name Account name.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_account_create( $phone, $name ) {
	if ( get_option( 'ideal_account_' . $phone ) ) {
		return true;
	}
	if ( ! is_string( $name ) ) {
		return false;
	}
	$name = sanitize_text_field( $name );
	return '' !== $name && add_option( 'ideal_account_' . $phone, array( 'name' => $name ), '', false );
}

/**
 * Rotate the session and set a protected cookie.
 *
 * @param string $phone Mobile number.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_start_session( $phone ) {
	$signed_out = ideal_app_signout();
	if ( is_wp_error( $signed_out ) ) {
		return $signed_out;
	}
	$token = bin2hex( random_bytes( 32 ) );
	if ( headers_sent() || ! set_transient( 'ideal_s_' . hash( 'sha256', $token ), $phone, DAY_IN_SECONDS ) ) {
		return ideal_fail( 'ایجاد نشست ناموفق بود', 500 );
	}
	$cookie_set = setcookie(
		'ideal_session',
		$token,
		array(
			'expires'  => time() + DAY_IN_SECONDS,
			'path'     => '/',
			'secure'   => true,
			'httponly' => true,
			'samesite' => 'Strict',
		)
	);
	if ( ! $cookie_set ) {
		delete_transient( 'ideal_s_' . hash( 'sha256', $token ) );
		return ideal_fail( 'ایجاد نشست ناموفق بود', 500 );
	}
	return array( 'ok' => true );
}

/**
 * Revoke the current session and expire its cookie.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_app_signout() {
	$token = sanitize_text_field( wp_unslash( $_COOKIE['ideal_session'] ?? '' ) );
	if ( preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
		$key = 'ideal_s_' . hash( 'sha256', $token );
		if ( false !== get_transient( $key ) && ! delete_transient( $key ) && false !== get_transient( $key ) ) {
			return ideal_fail( 'خروج از حساب ناموفق بود. دوباره تلاش کنید.', 503 );
		}
	}
	$cleared = setcookie(
		'ideal_session',
		'',
		array(
			'expires'  => 1,
			'path'     => '/',
			'secure'   => true,
			'httponly' => true,
			'samesite' => 'Strict',
		)
	);
	if ( ! $cleared ) {
		return ideal_fail( 'خروج از حساب ناموفق بود. دوباره تلاش کنید.', 503 );
	}
	return array( 'ok' => true );
}

/**
 * Check the app request header and origin.
 *
 * @param WP_REST_Request $request REST request.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_app_request( $request ) {
	// A cross-origin call can never mutate app state, even with a permissive CORS configuration.
	$origin      = $request->get_header( 'origin' );
	$url         = wp_parse_url( home_url() );
	$site_origin = $url['scheme'] . '://' . $url['host'] . ( isset( $url['port'] ) ? ':' . $url['port'] : '' );
	return $request->get_header( 'x-ideal-app' ) === '1' && $origin === $site_origin;
}

/**
 * Allow same-origin app profile access; browsers omit Origin on same-origin GET.
 *
 * @param WP_REST_Request $request REST request.
 * @return bool Whether the request originates from the app.
 */
function ideal_profile_request( $request ) {
	if ( 'GET' === $request->get_method() && in_array( $request->get_header( 'origin' ), array( null, '' ), true ) ) {
		return '1' === $request->get_header( 'x-ideal-app' );
	}
	return ideal_app_request( $request );
}

/**
 * Read or update only the authenticated account's display name.
 *
 * The phone is the stable login identity; never accept it or a role in the body.
 *
 * @param WP_REST_Request $request REST request.
 * @return mixed Operation result or error, as applicable.
 */
function ideal_app_profile( $request ) {
	$session = ideal_app_session();
	if ( ! $session ) {
		return ideal_fail( 'ورود لازم است', 401 );
	}
	$phone = $session['phone'];
	$name  = $session['name'];
	if ( 'POST' === $request->get_method() ) {
		if ( strlen( $request->get_body() ) > 2048 ) {
			return ideal_fail( 'درخواست نامعتبر است.', 413 );
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) || 1 !== count( $params ) || ! is_string( $params['name'] ?? null ) ) {
			return ideal_fail( 'فقط نام حساب قابل تغییر است.' );
		}
		$name = trim( sanitize_text_field( $params['name'] ) );
		if ( ! preg_match( '/^.{1,80}$/uD', $name ) ) {
			return ideal_fail( 'نام باید بین ۱ تا ۸۰ نویسه باشد.' );
		}
		$key     = 'ideal_account_' . $phone;
		$account = get_option( $key );
		if ( ! is_array( $account ) ) {
			return ideal_fail( 'ورود لازم است', 401 );
		}
		if ( $name !== ( $account['name'] ?? '' ) ) {
			$account['name'] = $name;
			if ( ! update_option( $key, $account, false ) ) {
				return ideal_fail( 'ذخیره نام ناموفق بود. دوباره تلاش کنید.', 503 );
			}
		}
	}
	$response = new WP_REST_Response(
		array(
			'name'  => $name,
			'phone' => $phone,
		)
	);
	$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
	return $response;
}

/**
 * Validate the invitation token and expiry.
 *
 * @param array  $snapshot Building snapshot.
 * @param string $phone Mobile number.
 * @param string $unit Unit identifier.
 * @param string $role Account role.
 * @param string $token Invitation token.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_invite_valid( $snapshot, $phone, $unit, $role, $token ) {
	$member = 'app:' . $phone;
	$record = $snapshot['invites'][ $member ][ $unit ][ $role ] ?? null;
	return $record && $record['expires'] > time()
		&& hash_equals( $record['hash'], hash( 'sha256', $token ) )
		&& in_array( $role, $snapshot['members'][ $member ][ $unit ] ?? array(), true );
}

/**
 * Resolve a pending invitation for the authenticated phone.
 *
 * @param mixed  $invite Invitation payload.
 * @param string $phone Mobile number.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_invite_read( $invite, $phone ) {
	global $wpdb;
	if ( ! is_string( $invite ) || strlen( $invite ) > 200 ) {
		return false;
	}
	$parts = explode( '.', $invite );
	if ( count( $parts ) !== 4 ) {
		return false;
	}
	[$building, $unit, $role, $token] = $parts;
	if ( ! wp_is_uuid( $building ) || ! in_array( $role, array( 'owner', 'resident', 'accountant', 'guard', 'technician' ), true ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
		return false;
	}
	[$table] = ideal_tables();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current membership and invitation state from the plugin-owned building table before validating access.
	$snapshot = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s', $table, $building ) ) ?? '', true );
	return ideal_invite_valid( $snapshot, $phone, $unit, $role, $token ) ? $parts : false;
}

/**
 * Send a verification code through the configured Bale provider.
 *
 * @param string $phone Mobile number.
 * @param string $code Verification code.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_bale_send( $phone, $code ) {
	$settings = ideal_bale_settings();
	if ( ! $settings['key'] || ! $settings['bot'] ) {
		return false;
	}
	$response = wp_remote_post(
		'https://safir.bale.ai/api/v3/send_message',
		array(
			'timeout'     => 8,
			'redirection' => 0,
			'headers'     => array(
				'api-access-key' => $settings['key'],
				'Content-Type'   => 'application/json',
			),
			'body'        => wp_json_encode(
				array(
					'request_id'   => wp_generate_uuid4(),
					'bot_id'       => (int) $settings['bot'],
					'phone_number' => '98' . substr( $phone, 1 ),
					'message_data' => array(
						'otp_message' => array( 'otp' => $code ),
						'is_secure'   => true,
					),
				)
			),
		)
	);
	if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
		return false;
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	return ! empty( $body['message_id'] ) && empty( $body['error_data'] );
}

/**
 * Serialize OTP operations with a database lock.
 *
 * @param string   $phone Mobile number.
 * @param callable $callback Operation to execute under lock.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_otp_lock( $phone, $callback ) {
	global $wpdb;
	$lock = 'ideal_' . substr( hash( 'sha256', $wpdb->options . ':' . $phone ), 0, 48 );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-scoped OTP lock must execute on this connection; a cached result cannot acquire or release a lock.
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) !== 1 ) {
		return ideal_fail( 'کمی بعد دوباره تلاش کنید', 429 );
	}
	try {
		return $callback(); } finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-scoped OTP lock must execute on this connection; a cached result cannot acquire or release a lock.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
}

/**
 * Read the current phone-specific daily OTP window.
 *
 * @param string $phone Mobile number.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_otp_daily_window( $phone ) {
	$now = new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) );
	return array(
		'key' => 'ideal_otp_fail_' . $now->format( 'Ymd' ) . '_' . $phone,
		'ttl' => $now->modify( 'tomorrow' )->getTimestamp() - $now->getTimestamp(),
	);
}

/**
 * Return the daily OTP quota error.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_otp_daily_blocked() {
	return ideal_fail( 'به دلیل پنج تلاش ناموفق، ورود تا فردا مسدود است.', 429 );
}

/**
 * Validate and issue a rate-limited login code.
 *
 * @param WP_REST_Request $request REST request.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_app_request_code( $request ) {
	if ( strlen( $request->get_body() ) > 4096 ) {
		return ideal_fail( 'درخواست نامعتبر است.', 413 );
	}
	$address = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$limited = ideal_otp_network_limit( 'send', $address );
	if ( is_wp_error( $limited ) ) {
		return $limited;
	}
	$params = $request->get_json_params();
	if ( ! is_array( $params ) ) {
		return ideal_fail( 'درخواست نامعتبر است.' );
	}
	$phone = ideal_phone( $params['phone'] ?? null );
	if ( ! $phone ) {
		return ideal_fail( 'شماره موبایل نامعتبر است' );
	}
	$invite = $params['invite'] ?? '';
	if ( ! is_string( $invite ) ) {
		return ideal_fail( 'دعوت نامعتبر است' );
	}
	$signup = ( $params['signup'] ?? false ) === true && '' === $invite;
	if ( $signup && ( ! is_string( $params['name'] ?? null ) || ! trim( $params['name'] ) ) ) {
		return ideal_fail( 'نام را وارد کنید' );
	}
	return ideal_otp_lock(
		$phone,
		static function () use ( $phone, $invite, $signup ) {
			$day      = ideal_otp_daily_window( $phone );
			$failures = (int) get_transient( $day['key'] );
			if ( $failures >= 5 ) {
				return ideal_otp_daily_blocked();
			}
			$key   = 'ideal_otp_' . $phone;
			$limit = 'ideal_send_' . $phone;
			if ( get_transient( $limit ) ) {
				return ideal_fail( 'برای درخواست مجدد یک دقیقه صبر کنید', 429 );
			}
			if ( ! set_transient( $limit, 1, MINUTE_IN_SECONDS ) ) {
				return ideal_fail( 'کنترل درخواست ورود در دسترس نیست.', 503 );
			}
			if ( ! $signup && ! get_option( 'ideal_account_' . $phone ) && ! ideal_invite_read( $invite, $phone ) ) {
				return array( 'ok' => true );
			}
			$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
			if ( ! set_transient(
				$key,
				array(
					'signup'  => $signup,
					'hash'    => hash_hmac( 'sha256', $code, wp_salt( 'auth' ) ),
					'invite'  => hash( 'sha256', $invite ),
					'expires' => time() + 300,
				),
				300
			) ) {
				return ideal_fail( 'ایجاد کد ناموفق بود', 503 );
			}
			if ( ! ideal_bale_send( $phone, $code ) ) {
				delete_transient( $key );
				return ideal_fail( 'ارسال کد در بله در دسترس نیست', 503 );
			}
			return array( 'ok' => true );
		}
	);
}

/**
 * Verify a code and accept a valid invitation.
 *
 * @param WP_REST_Request $request REST request.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_app_verify_code( $request ) {
	if ( strlen( $request->get_body() ) > 4096 ) {
		return ideal_fail( 'درخواست نامعتبر است.', 413 );
	}
	$address = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$limited = ideal_otp_network_limit( 'verify', $address );
	if ( is_wp_error( $limited ) ) {
		return $limited;
	}
	$params = $request->get_json_params();
	if ( ! is_array( $params ) ) {
		return ideal_fail( 'درخواست نامعتبر است.' );
	}
	$phone  = ideal_phone( $params['phone'] ?? null );
	$code   = $params['code'] ?? null;
	$invite = $params['invite'] ?? '';
	if ( ! $phone || ! is_string( $invite ) || ! is_string( $code ) || ! preg_match( '/^[0-9]{6}$/D', $code ) ) {
		return ideal_fail( 'کد نامعتبر است' );
	}
	return ideal_otp_lock(
		$phone,
		static function () use ( $phone, $code, $invite, $params ) {
			global $wpdb;
			$day      = ideal_otp_daily_window( $phone );
			$failures = (int) get_transient( $day['key'] );
			if ( $failures >= 5 ) {
				return ideal_otp_daily_blocked();
			}
			$key   = 'ideal_otp_' . $phone;
			$state = get_transient( $key );
			if ( ! $state || $state['expires'] <= time() ) {
				return ideal_fail( 'کد نامعتبر یا منقضی شده است', 401 );
			}
			if ( ! hash_equals( $state['hash'], hash_hmac( 'sha256', $code, wp_salt( 'auth' ) ) ) || ! hash_equals( $state['invite'], hash( 'sha256', $invite ) ) ) {
				$failures++;
				set_transient( $day['key'], $failures, $day['ttl'] );
				if ( $failures >= 5 ) {
					delete_transient( $key );
					return ideal_otp_daily_blocked();
				}
				return ideal_fail( 'کد نامعتبر است', 401 );
			}
			if ( ! delete_transient( $key ) ) {
				return ideal_fail( 'اعتبارسنجی کد ناموفق بود', 503 );
			}
			if ( ! empty( $state['signup'] ) ) {
				if ( ! ideal_account_create( $phone, $params['name'] ?? null ) ) {
					return ideal_fail( 'ثبت حساب ناموفق بود', 500 );
				}
			} elseif ( '' !== $invite ) {
				$parts = ideal_invite_read( $invite, $phone );
				if ( ! $parts ) {
					return ideal_fail( 'دعوت نامعتبر است', 403 );
				}
				[$building,$unit,$role,$token] = $parts;
				[$table]                       = ideal_tables();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
				if ( $wpdb->query( 'START TRANSACTION' ) === false ) {
					return ideal_fail( 'ثبت حساب ناموفق بود', 500 );
				}
				try {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read and lock the current plugin-owned building row inside the transaction; caching would bypass the row lock.
					$snapshot = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s FOR UPDATE', $table, $building ) ) ?? '', true );
					if ( ! ideal_invite_valid( $snapshot, $phone, $unit, $role, $token ) ) {
						return ideal_fail( 'دعوت نامعتبر است', 403 );
					}
					unset( $snapshot['invites'][ 'app:' . $phone ][ $unit ][ $role ] );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
					if ( $wpdb->update( $table, array( 'snapshot' => wp_json_encode( $snapshot ) ), array( 'id' => $building ) ) === false ) {
						return ideal_fail( 'پذیرش دعوت ناموفق بود', 500 );
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
					if ( ! ideal_account_create( $phone, $params['name'] ?? null ) || $wpdb->query( 'COMMIT' ) === false ) {
						return ideal_fail( 'ثبت حساب ناموفق بود', 500 );
					}
				} finally {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
					$wpdb->query( 'ROLLBACK' ); }
			}
			if ( ! get_option( 'ideal_account_' . $phone ) ) {
				return ideal_fail( 'حساب یافت نشد', 403 );
			}
			return ideal_start_session( $phone );
		}
	);
}

/**
 * Read the configured Bale credentials.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_bale_settings() {
	$settings = get_option( 'ideal_bale_settings', array() );
	return array(
		'key' => defined( 'IDEAL_BALE_ACCESS_KEY' ) ? IDEAL_BALE_ACCESS_KEY : ( $settings['key'] ?? '' ),
		'bot' => defined( 'IDEAL_BALE_BOT_ID' ) ? IDEAL_BALE_BOT_ID : ( $settings['bot'] ?? 0 ),
	);
}

add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'ideal-core',
			'تنظیمات بله',
			'ورود با بله',
			'manage_options',
			'ideal-bale',
			static function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}
				$settings = ideal_bale_settings();
				if ( isset( $_POST['ideal_save'] ) ) {
					check_admin_referer( 'ideal_bale_save' );
					$key       = isset( $_POST['access_key'] ) && is_string( $_POST['access_key'] ) ? trim( wp_unslash( $_POST['access_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Opaque provider credential; strict printable ASCII validation immediately below preserves its exact bytes.
					$valid_key = strlen( $key ) <= 512 && ! preg_match( '/[^\x21-\x7e]/', $key );
					$bot_raw   = isset( $_POST['bot'] ) && is_string( $_POST['bot'] ) ? sanitize_text_field( wp_unslash( $_POST['bot'] ) ) : '';
					$bot       = filter_var( $bot_raw, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
					if ( $bot && ( '' !== $key || $settings['key'] ) && $valid_key ) {
						update_option(
							'ideal_bale_settings',
							array(
								'key' => '' !== $key ? $key : $settings['key'],
								'bot' => $bot,
							),
							false
						);
						$settings = ideal_bale_settings();
						echo '<p>تنظیمات ثبت شد.</p>';
					} else {
						echo '<p>شناسه بازو و کلید دسترسی معتبر لازم است.</p>';
					}
				}
				?>
		<div class="wrap"><h1>ورود به آپارتمان‌یار با سفیر بله</h1>
				<?php
				if ( defined( 'IDEAL_BALE_ACCESS_KEY' ) || defined( 'IDEAL_BALE_BOT_ID' ) ) {
					echo '<p>تنظیمات سرور اولویت دارند.</p>';
				}
				?>
		<form method="post">
				<?php wp_nonce_field( 'ideal_bale_save' ); ?>
		<p><label>شناسه بازو <input required name="bot" type="number" min="1" value="<?php echo esc_attr( $settings['bot'] ? $settings['bot'] : '' ); ?>"></label></p>
		<p><label>کلید دسترسی سفیر <input type="password" name="access_key" autocomplete="new-password"></label></p>
				<?php
				if ( $settings['key'] ) {
					echo '<p>کلید تنظیم شده است. برای حفظ آن این فیلد را خالی بگذارید.</p>';}
				?>
				<?php submit_button( 'ذخیره تنظیمات', 'primary', 'ideal_save' ); ?>
		</form></div>
				<?php
			}
		);
	},
	20
);
