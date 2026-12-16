<?php
/**
 * Apartano payments module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read the configured PIN for a payment purpose.
 *
 * @param string $purpose Payment purpose.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_gateway_pin( $purpose ) {
	$key = 'charge' === $purpose ? 'IDEAL_AQAYEPARDAKHT_CHARGE_PIN' : 'IDEAL_AQAYEPARDAKHT_PIN';
	return defined( $key ) ? (string) constant( $key ) : '';
}

/**
 * Submit a request to the configured payment provider.
 *
 * @param string $method Provider operation.
 * @param array  $fields Provider request fields.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_gateway_call( $method, $fields ) {
	$response = wp_remote_post(
		'https://panel.aqayepardakht.ir/api/v2/' . $method,
		array(
			'timeout'     => 12,
			'redirection' => 0,
			'headers'     => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body'        => wp_json_encode( $fields ),
		)
	);
	if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
		return array();
	}
	$result = json_decode( wp_remote_retrieve_body( $response ), true );
	return is_array( $result ) ? $result : array();
}

/**
 * Validate the payment purpose and compute the amount.
 *
 * @param array       $building Building snapshot.
 * @param array       $events Building ledger events.
 * @param string|null $phone Mobile number.
 * @param array       $data Operation data.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_gateway_quote( $building, $events, $phone, $data ) {
	$kind    = $data['purpose'] ?? '';
	$quote   = array(
		'purpose' => $kind,
		'phone'   => $phone,
	);
	$manager = ( $building['app_manager'] ?? '' ) === $phone;
	if ( 'membership' === $kind ) {
		return ideal_fail( 'خرید عضویت فقط از نسخهٔ بازار انجام می‌شود.', 409 );
	}
	if ( 'sms' === $kind && $manager ) {
		return $quote + array(
			'amount' => $data['amount'] ?? null,
			'title'  => 'شارژ کیف پول پیامک',
		);
	}
	if ( 'charge' === $kind && ideal_valid_iban( $building['settlement_iban'] ?? '' ) ) {
		$roles = ideal_active_roles( $building, 'app:' . $phone );
		foreach ( $events as $entry ) {
			if ( 'invoice' !== $entry['type'] || ( $data['target'] ?? null ) !== $entry['id'] ) {
				continue;
			}
			if ( ! ideal_tenancy_owns( $building, $entry, 'app:' . $phone, $roles ) ) {
				break;
			}
			$due = ideal_invoice_balance( $events, $entry )['due'];
			return $quote + array(
				'amount' => $due,
				'target' => $entry['id'],
				'iban'   => $building['settlement_iban'],
				'title'  => 'شارژ ساختمان · ' . $entry['title'],
			);
		}
	}
	return ideal_fail( 'این پرداخت برای حساب شما در دسترس نیست.', 403 );
}

/**
 * Create an authenticated payment order.
 *
 * @param WP_REST_Request $request REST request.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_gateway_start( $request ) {
	global $wpdb;
	$session = ideal_app_session();
	if ( ! $session ) {
		return ideal_fail( 'ورود لازم است.', 401 );
	}
	if ( strlen( $request->get_body() ) > 4096 ) {
		return ideal_fail( 'حجم درخواست نامعتبر است.', 413 );
	}
	$p = $request->get_json_params();
	if ( ! is_array( $p ) ) {
		return ideal_fail( 'درخواست نامعتبر است.' );
	}
	$building_id = $p['building'] ?? null;
	$kind        = $p['purpose'] ?? '';
	if ( ! is_string( $building_id ) || ! wp_is_uuid( $building_id ) || ! in_array( $kind, array( 'membership', 'sms', 'charge' ), true ) ) {
		return ideal_fail( 'درخواست نامعتبر.' );
	}
	if ( 'membership' === $kind ) {
		return ideal_fail( 'خرید عضویت فقط از نسخهٔ بازار انجام می‌شود.', 409 );
	}
	if ( 'charge' === $kind ) {
		return ideal_fail( 'پرداخت آنلاین شارژ در نسخه بعدی فعال خواهد شد.', 409 );
	}
	$pin = ideal_gateway_pin( $kind );
	if ( ! $pin ) {
		return ideal_fail( 'درگاه این پرداخت هنوز فعال نشده است.', 503 );
	}
	[$table, $events] = ideal_tables();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current building membership and settlement configuration from the plugin-owned table before accepting a payment request.
	$building         = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s', $table, $building_id ) ) ?? '', true );
	if ( ! is_array( $building ) || ! is_array( $building['units'] ?? null ) ) {
		return ideal_fail( 'ساختمان در دسترس نیست.', 404 );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current ordered accounting history from the plugin-owned events table; cached balances could permit duplicate or excess payment.
	$history = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $building_id ) ) );
	if ( $wpdb->last_error || is_wp_error( $history ) ) {
		return ideal_fail( 'خواندن صورتحساب ناموفق بود.', 500 );
	}
	$order = ideal_gateway_quote( $building, $history, $session['phone'], $p );
	if ( is_wp_error( $order ) ) {
		return $order;
	}
	if ( ! is_int( $order['amount'] ) || $order['amount'] < 100 || $order['amount'] > 50000000 ) {
		return ideal_fail( 'مبلغ باید بین ۱۰۰ تا ۵۰ میلیون تومان باشد.' );
	}
	// Require confirmation of the displayed amount before forwarding the customer.
	if ( ( $p['amount'] ?? null ) !== $order['amount'] ) {
		return ideal_fail( 'مبلغ تغییر کرده است. صفحه را بازخوانی کنید.', 409 );
	}
	$id     = wp_generate_uuid4();
	$order += array(
		'id'       => $id,
		'building' => $building_id,
		'transid'  => '',
	);
	if ( ! add_option( 'ideal_order_' . $id, $order, '', false ) ) {
		return ideal_fail( 'ساخت سفارش ناموفق بود.', 500 );
	}
	$result  = ideal_gateway_call(
		'create',
		array(
			'pin'        => $pin,
			'amount'     => $order['amount'],
			'invoice_id' => $id,
			'callback'   => add_query_arg(
				'ideal_payment',
				$id,
				home_url( '/' )
			),
		)
	);
	$transid = $result['transid'] ?? null;
	if ( ( $result['status'] ?? '' ) !== 'success' || ! is_scalar( $transid ) || ! preg_match( '/^[A-Za-z0-9_-]{1,120}$/D', (string) $transid ) ) {
		return ideal_fail( 'درگاه سفارش را نپذیرفت. دوباره تلاش کنید.', 502 );
	}
	$order['transid'] = (string) $transid;
	if ( ! update_option( 'ideal_order_' . $id, $order, false ) ) {
		return ideal_fail( 'ذخیره شناسه درگاه ناموفق بود.', 500 );
	}
	return array( 'url' => 'https://panel.aqayepardakht.ir/startpay/' . rawurlencode( $order['transid'] ) );
}

/**
 * Apply a verified provider payment to the ledger.
 *
 * @param array $order Provider order.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $now Reference time for calculation.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_gateway_apply( $order, $building, $history, $now ) {
	$id = $order['id'];
	if ( isset( $building['online_receipts'][ $id ] ) ) {
		return array( $building, null );
	}
	$amount = $order['amount'];
	$at     = gmdate( 'c', $now );
	$entry  = null;
	$status = 'posted';
	if ( 'membership' === $order['purpose'] ) {
		$dates                      = ideal_membership_dates( $building['membership_end'] ?? 0, $order['days'], $now );
		$building['membership_end'] = $dates['ends_at'];
		$building['membership_log'][ hash( 'sha256', 'gateway:' . $id ) ] = array(
			'reference'   => $order['transid'],
			'paid'        => $amount,
			'days'        => $order['days'],
			'quote'       => $order['plan'],
			'recorded_at' => $now,
			'actor'       => 'gateway',
		) + $dates;
	} elseif ( 'sms' === $order['purpose'] ) {
		$building['sms_balance']                                   = ( $building['sms_balance'] ?? 0 ) + $amount;
		$building['sms_log'][ hash( 'sha256', 'gateway:' . $id ) ] = array(
			'ref'      => $order['transid'],
			'kind'     => 'credit',
			'quantity' => $amount,
			'amount'   => $amount,
			'balance'  => $building['sms_balance'],
			'rate'     => null,
			'at'       => $at,
			'actor'    => 'gateway',
		);
	} else {
		$entry = ideal_entry(
			array(
				'id'        => $id,
				'type'      => 'payment',
				'target'    => $order['target'],
				'amount'    => $amount,
				'method'    => 'bank',

				'reference' => 'AQ-' . $order['transid'],
			),
			$building,
			$history,
			'app:' . $order['phone']
		);
		if ( is_wp_error( $entry ) ) {
			$entry  = null;
			$status = 'review';
		} else {
			$entry['settlement_iban'] = $order['iban'];
		}
	}
	$building['online_receipts'][ $id ] = array(
		'purpose'   => $order['purpose'],
		'title'     => $order['title'],
		'amount'    => $amount,
		'reference' => $order['transid'],
		'phone'     => $order['phone'],
		'at'        => $at,
		'status'    => $status,
		'target'    => $order['target'] ?? null,
	);
	return array( $building, $entry );
}

/**
 * Commit a verified provider payment transaction.
 *
 * @param array $order Provider order.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_gateway_post( $order ) {
	global $wpdb;
	[$table, $events] = ideal_tables();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
	if ( $wpdb->query( 'START TRANSACTION' ) === false ) {
		return false;
	}
	try {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read and lock the current plugin-owned building row inside the transaction; caching would bypass the row lock.
		$building = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s FOR UPDATE', $table, $order['building'] ) ) ?? '', true );
		if ( ! $building ) {
			return false;
		}
		if ( isset( $building['online_receipts'][ $order['id'] ] ) ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current ordered accounting history from the plugin-owned events table; cached balances could permit duplicate or excess payment.
		$history = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $order['building'] ) ) );
		if ( $wpdb->last_error || is_wp_error( $history ) ) {
			return false;
		}
		[$updated, $entry] = ideal_gateway_apply( $order, $building, $history, time() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
		if ( $entry && ! $wpdb->insert(
			$events,
			array(
				'building'   => $order['building'],
				'request_id' => $order['id'],
				'payload'    => wp_json_encode( $entry ),
			)
		) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
		return $wpdb->update( $table, array( 'snapshot' => wp_json_encode( $updated ) ), array( 'id' => $order['building'] ) ) === 1
			&& $wpdb->query( 'COMMIT' ) !== false;
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
		$wpdb->query( 'ROLLBACK' ); }
}

/**
 * Project gateway receipts for the requested account.
 *
 * @param array       $building Building snapshot.
 * @param string|null $phone Mobile number.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_gateway_receipts( $building, $phone = null ) {
	$result = array();
	foreach ( $building['online_receipts'] ?? array() as $receipt ) {
		if ( null !== $phone && $receipt['phone'] !== $phone ) {
			continue;
		}
		unset( $receipt['phone'] );
		$result[] = $receipt;
	}
	return array_reverse( $result );
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'ideal/v1',
			'/payment_start',
			array(
				'methods'             => 'POST',
				'callback'            => 'ideal_gateway_start',
				'permission_callback' => 'ideal_app_request',
			)
		);
	}
);

add_action(
	'template_redirect',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Provider callback uses a stored order UUID and authenticated server-to-server verification, not a WordPress user nonce.
		$id = sanitize_text_field( wp_unslash( $_GET['ideal_payment'] ?? '' ) );
		if ( ! wp_is_uuid( $id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- External callback must match the stored transaction ID and verified provider amount before any ledger write.
		$transid = isset( $_POST['transid'] ) && is_string( $_POST['transid'] ) ? sanitize_text_field( wp_unslash( $_POST['transid'] ) ) : '';
		$order   = get_option( 'ideal_order_' . $id );
		$status  = 'unconfirmed';
		if ( $order && preg_match( '/^[A-Za-z0-9_-]{1,120}$/D', $transid ) && hash_equals( $order['transid'], $transid ) ) {
			$pin = ideal_gateway_pin( $order['purpose'] );
			if ( $pin ) {
				$result = ideal_gateway_call(
					'verify',
					array(
						'pin'     => $pin,
						'amount'  => $order['amount'],
						'transid' => $order['transid'],
					)
				);
				if ( in_array( (string) ( $result['code'] ?? '' ), array( '1', '2' ), true ) ) {
					$status = ideal_gateway_post( $order ) ? 'recorded' : 'review';
				}
			}
		}
		nocache_headers();
		wp_safe_redirect(
			add_query_arg(
				array(
					'ideal_app'      => 1,
					'payment_result' => $status,
				),
				home_url( '/' )
			),
			303
		);
		exit;
	},
	0
);
