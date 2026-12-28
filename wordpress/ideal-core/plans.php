<?php
/**
 * Apartano plans module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/persian-calendar.php';

/**
 * Return default membership and SMS pricing settings.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_default_plans() {
	return array(
		'period'             => 'ماه',
		'tiers'              => array(
			array(
				'min'  => 0,
				'name' => 'رایگان',
				'rate' => 0,
			),
			array(
				'min'  => 5,
				'name' => 'پایه',
				'rate' => 15000,
			),
			array(
				'min'  => 10,
				'name' => 'استاندارد',
				'rate' => 13000,
			),
			array(
				'min'  => 20,
				'name' => 'حرفه‌ای',
				'rate' => 10000,
			),
			array(
				'min'  => 50,
				'name' => 'پلاتینیوم',
				'rate' => 8000,
			),
		),
		'otp'                => null,
		'reminder'           => null,
		'require_membership' => false,
	);
}

/**
 * Validate a bounded integer plan value.
 *
 * @param mixed $input Input to validate.
 * @param int   $max Maximum permitted integer.
 *
 * @throws InvalidArgumentException If the supplied values fail validation.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_plan_number( $input, $max = 1000000000 ) {
	if ( ! is_scalar( $input ) ) {
		return null;
	}
	$value = strtr(
		trim( (string) $input ),
		array_combine(
			preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ),
			str_split( '01234567890123456789' )
		)
	);
	if ( '' === $value ) {
		return null;
	}
	if ( ! preg_match( '/^[0-9]+$/D', $value ) || (int) $value > $max ) {
		throw new InvalidArgumentException( 'عدد صحیح در محدوده مجاز وارد کنید.' );
	}
	return (int) $value;
}

/**
 * Validate the administrator pricing form.
 *
 * @param array $form Submitted form values.
 *
 * @throws InvalidArgumentException If the supplied values fail validation.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_validate_plans( $form ) {
	$period = sanitize_text_field( $form['period'] ?? '' );
	if ( '' === $period ) {
		throw new InvalidArgumentException( 'عنوان دوره را مشخص کنید.' );
	}
	$tiers     = array();
	$previous  = -1;
	$last_rate = null;
	foreach ( $form['tiers'] ?? array() as $row ) {
		$name = sanitize_text_field( $row['name'] ?? '' );
		$min  = ideal_plan_number( $row['min'] ?? '', 1000000 );
		$rate = ideal_plan_number( $row['rate'] ?? '' );
		if ( ! $name || null === $min || $min <= $previous || ( ! $tiers && ( 0 !== $min || 0 !== $rate ) ) ) {
			throw new InvalidArgumentException( 'پلن اول باید از صفر و رایگان باشد. شروع هر ردیف باید از قبلی بزرگ‌تر باشد.' );
		}
		if ( $tiers && null !== $rate ) {
			if ( ! $rate || ( null !== $last_rate && $rate > $last_rate ) ) {
				throw new InvalidArgumentException( 'نرخ هر واحد باید مثبت و حداکثر برابر نرخ ردیف قبلی باشد.' );
			}
			$last_rate = $rate;
		}
		$tiers[]  = compact( 'name', 'min', 'rate' );
		$previous = $min;
	}
	if ( count( $tiers ) !== 5 ) {
		throw new InvalidArgumentException( 'پنج ردیف لازم است.' );
	}
	$result = compact( 'tiers', 'period' ) + array( 'require_membership' => ( $form['require_membership'] ?? '' ) === '1' );
	foreach ( array( 'otp', 'reminder' ) as $type ) {
		$result[ $type ] = ideal_plan_number( $form[ $type ] ?? '' );
		if ( 0 === $result[ $type ] ) {
			throw new InvalidArgumentException( 'نرخ پیامک باید مثبت باشد یا خالی بماند.' );
		}
	}
	return $result;
}

/**
 * Calculate a membership quote for a unit count.
 *
 * @param array $settings Configured pricing settings.
 * @param int   $count Number of units.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_quote( $settings, $count ) {
	$tiers    = $settings['tiers'] ? $settings['tiers'] : ideal_default_plans()['tiers'];
	$selected = $tiers[0];
	foreach ( $tiers as $tier ) {
		if ( $count < $tier['min'] ) {
			break;
		}
		$selected = $tier;
	}
	return $selected + array(
		'units'  => $count,
		'period' => $settings['period'],
		'total'  => null === $selected['rate'] ? null : $selected['rate'] * $count,
	);
}

/**
 * Return the public pricing schedule without wallet, payment or enforcement settings.
 *
 * @return array Public period and unit tiers.
 */
function ideal_public_membership_pricing() {
	$settings = get_option( 'ideal_plans', ideal_default_plans() );
	$tiers    = $settings['tiers'] ? $settings['tiers'] : ideal_default_plans()['tiers'];
	return array(
		'period' => $settings['period'],
		'tiers'  => array_map(
			static function ( $tier ) {
				return array(
					'min'  => $tier['min'],
					'rate' => $tier['rate'],
				);
			},
			$tiers
		),
	);
}

/**
 * Calculate SMS cost using configured rates.
 *
 * @param array  $settings Configured pricing settings.
 * @param string $kind Operation category.
 * @param int    $parts Number of SMS parts.
 *
 * @throws InvalidArgumentException If the supplied values fail validation.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_sms_cost( $settings, $kind, $parts ) {
	if ( ! in_array( $kind, array( 'otp', 'reminder' ), true ) || null === $settings[ $kind ] || ! $parts ) {
		throw new InvalidArgumentException( 'تعرفه و تعداد قطعات صورتحساب ملی‌پیامک لازم است.' );
	}
	return $settings[ $kind ] * $parts;
}

/**
 * Calculate the membership extension interval.
 *
 * @param mixed $previous_end Previous membership end.
 * @param int   $days Extension duration in days.
 * @param mixed $now Reference time for calculation.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_membership_dates( $previous_end, $days, $now ) {
	$start = max( $previous_end, $now );
	return array(
		'starts_at' => $start,
		'ends_at'   => $start + $days * DAY_IN_SECONDS,
	);
}

/**
 * Record a membership purchase transaction.
 *
 * @param array $form Submitted form values.
 *
 * @throws InvalidArgumentException If the supplied values fail validation.
 * @throws RuntimeException If the requested operation cannot complete.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_membership_record( $form ) {
	global $wpdb;
	[$table]   = ideal_tables();
	$id        = $form['building'] ?? '';
	$reference = sanitize_text_field( $form['reference'] ?? '' );
	$days      = ideal_plan_number( $form['days'] ?? '', 366 );
	$paid      = ideal_plan_number( $form['paid'] ?? '' );
	if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! $days || null === $paid || '' === $reference ) {
		throw new InvalidArgumentException( 'ساختمان، مدت، مبلغ و شناسه سند را بررسی کنید.' );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
	if ( $wpdb->query( 'START TRANSACTION' ) === false ) {
		throw new RuntimeException( 'شروع تراکنش ناموفق بود.' );
	}
	try {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read and lock the current plugin-owned building row inside the transaction; caching would bypass the row lock.
		$raw  = $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s FOR UPDATE', $table, $id ) );
		$data = json_decode( $raw ?? '', true );
		if ( ! $data ) {
			throw new InvalidArgumentException( 'ساختمان پیدا نشد.' );
		}
		$key = hash( 'sha256', $reference );
		if ( isset( $data['membership_log'][ $key ] ) ) {
			throw new InvalidArgumentException( 'این سند قبلاً برای ساختمان ثبت شده است.' );
		}
		$quote = ideal_quote( get_option( 'ideal_plans', ideal_default_plans() ), count( $data['units'] ) );
		if ( ! $quote['rate'] ) {
			throw new InvalidArgumentException( 'ساختمان رایگان است یا تعرفهٔ پلن تعیین نشده است.' );
		}
		$dates                          = ideal_membership_dates( $data['membership_end'] ?? 0, $days, time() );
		$data['membership_end']         = $dates['ends_at'];
		$data['membership_log'][ $key ] = compact( 'reference', 'paid', 'days', 'quote' ) + $dates + array(
			'actor'       => get_current_user_id(),
			'recorded_at' => time(),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
		if ( $wpdb->update( $table, array( 'snapshot' => wp_json_encode( $data ) ), array( 'id' => $id ) ) !== 1 || $wpdb->query( 'COMMIT' ) === false ) {
			throw new RuntimeException( 'ثبت عضویت ناموفق بود.' );
		}
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
		$wpdb->query( 'ROLLBACK' ); }
}

/**
 * Determine whether the membership restricts writes.
 *
 * @param array $settings Configured pricing settings.
 * @param array $quote Calculated quote.
 * @param mixed $end Membership end.
 * @param mixed $now Reference time for calculation.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_membership_read_only( $settings, $quote, $end, $now ) {
	return ! empty( $settings['require_membership'] ) && null !== $quote['rate']
		&& $quote['rate'] > 0 && $end <= $now;
}

/**
 * Summarize the building membership and SMS wallet.
 *
 * @param array $building Building snapshot.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_plan_summary( $building ) {
	$settings = get_option( 'ideal_plans', ideal_default_plans() );
	$quote    = ideal_quote( $settings, count( $building['units'] ) );
	$end      = $building['membership_end'] ?? 0;
	return $quote + array(
		'ends_at'   => $end,
		'read_only' => ideal_membership_read_only( $settings, $quote, $end, time() ),
		'status'    => 0 === $quote['rate'] ? 'free' : ( $end > time() ? 'active' : ( $end ? 'expired' : 'pending' ) ),
		'balance'   => $building['sms_balance'] ?? 0,
		'otp'       => $settings['otp'],
		'reminder'  => $settings['reminder'],
	);
}

/**
 * Record an authorized SMS wallet movement.
 *
 * @param array $form Submitted form values.
 *
 * @throws InvalidArgumentException If the supplied values fail validation.
 * @throws RuntimeException If the requested operation cannot complete.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_sms_record( $form ) {
	global $wpdb;
	[$table]  = ideal_tables();
	$id       = $form['building'] ?? '';
	$ref      = sanitize_text_field( $form['reference'] ?? '' );
	$kind     = $form['kind'] ?? '';
	$quantity = ideal_plan_number( $form['quantity'] ?? '', 'credit' === $kind ? 1000000000 : 100000 );
	if ( ! wp_is_uuid( $id ) || ! $quantity || '' === $ref ) {
		throw new InvalidArgumentException( 'ساختمان، مقدار مثبت و شناسه سند لازم است.' );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
	if ( $wpdb->query( 'START TRANSACTION' ) === false ) {
		throw new RuntimeException( 'شروع تراکنش ناموفق بود.' );
	}
	try {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read and lock the current plugin-owned building row inside the transaction; caching would bypass the row lock.
		$data = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s FOR UPDATE', $table, $id ) ) ?? '', true );
		if ( ! $data ) {
			throw new InvalidArgumentException( 'ساختمان پیدا نشد.' );
		}
		$key = hash( 'sha256', $ref );
		if ( isset( $data['sms_log'][ $key ] ) ) {
			throw new InvalidArgumentException( 'این سند قبلاً ثبت شده است.' );
		}
		$settings = get_option( 'ideal_plans', ideal_default_plans() );
		$amount   = 'credit' === $kind ? $quantity : -ideal_sms_cost( $settings, $kind, $quantity );
		$balance  = ( $data['sms_balance'] ?? 0 ) + $amount;
		if ( $balance < 0 ) {
			throw new InvalidArgumentException( 'اعتبار پیامک کافی نیست.' );
		}
		$data['sms_balance']     = $balance;
		$data['sms_log'][ $key ] = compact( 'ref', 'kind', 'quantity', 'amount', 'balance' ) + array(
			'rate'  => $settings[ $kind ] ?? null,
			'at'    => gmdate( 'c' ),
			'actor' => get_current_user_id(),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
		if ( $wpdb->update( $table, array( 'snapshot' => wp_json_encode( $data ) ), array( 'id' => $id ) ) !== 1 || $wpdb->query( 'COMMIT' ) === false ) {
			throw new RuntimeException( 'ذخیره گردش ناموفق بود.' );
		}
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
		$wpdb->query( 'ROLLBACK' ); }
}

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'ideal-core', 'پلن‌های عضویت', 'عضویت و پیامک', 'manage_options', 'ideal-plans', 'ideal_plans_page' );
	},
	20
);

/**
 * Format a plan price for display.
 *
 * @param mixed $amount Amount to format.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_price_label( $amount ) {
	return null === $amount ? 'تعیین نشده' : number_format( $amount ) . ' تومان';
}

/**
 * Request a provider estimate for a sample message.
 *
 * @param array $form Submitted form values.
 *
 * @throws InvalidArgumentException If the supplied values fail validation.
 * @throws RuntimeException If the requested operation cannot complete.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_provider_quote( $form ) {
	if ( ! defined( 'IDEAL_MELI_USER' ) || ! defined( 'IDEAL_MELI_PASSWORD' ) || ! defined( 'IDEAL_MELI_FROM' ) || ! class_exists( 'SoapClient' ) ) {
		throw new RuntimeException( 'برای استعلام، تنظیمات ملی‌پیامک روی سرور و افزونه SOAP لازم است.' );
	}
	$text   = sanitize_textarea_field( $form['sample'] ?? '' );
	$first  = ideal_plan_number( $form['irancell'] ?? '', 100000 );
	$second = ideal_plan_number( $form['mtn'] ?? '', 100000 );
	if ( ! $text || ! ( $first + $second ) ) {
		throw new InvalidArgumentException( 'متن نمونه و تعداد گیرندگان را وارد کنید.' );
	}
	try {
		$endpoint = 'https://api.payamak-panel.com/post/send.asmx';
		$client   = new SoapClient(
			$endpoint . '?wsdl',
			array(
				'location'           => $endpoint,
				'connection_timeout' => 6,
				'exceptions'         => true,
				'stream_context'     => stream_context_create(
					array(
						'http' => array(
							'timeout'         => 8,
							'follow_location' => 0,
						),
					)
				),
			)
		);
		$answer   = $client->GetSmsPrice(
			array(
				'username'      => IDEAL_MELI_USER,
				'password'      => IDEAL_MELI_PASSWORD,
				'from'          => IDEAL_MELI_FROM,
				'text'          => $text,
				'irancellCount' => (int) $first,
				'mtnCount'      => (int) $second,
			)
		);
		$price    = $answer->{'GetSmsPriceResult'} ?? null;
		if ( ! is_numeric( $price ) || $price <= 0 ) {
			throw new RuntimeException();
		}
		return 'برآورد کل نمونه در واحد حساب ملی‌پیامک — ' . $price . '؛ واحد پول را پیش از ثبت تعرفه بررسی کنید.';
	} catch ( Throwable $e ) {
		throw new RuntimeException( 'استعلام ملی‌پیامک ناموفق بود. تنظیمات و دسترسی سرویس را بررسی کنید.' );
	}
}

/**
 * Aggregate membership activity over a reporting interval.
 *
 * @param array $buildings Building snapshots.
 * @param int   $from Inclusive start timestamp.
 * @param int   $until Exclusive end timestamp.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_membership_report( $buildings, $from, $until ) {
	$result = array(
		'payments'  => 0,
		'revenue'   => 0,
		'free'      => 0,
		'active'    => 0,
		'expired'   => 0,
		'pending'   => 0,
		'unpriced'  => 0,
		'buildings' => array(),
	);
	foreach ( $buildings as $id => $building ) {
		if ( ! is_array( $building ) || ! isset( $building['units'] ) ) {
			continue;
		}
		$plan   = ideal_plan_summary( $building );
		$status = null === $plan['rate'] && 'pending' === $plan['status'] ? 'unpriced' : $plan['status'];
		++$result[ $status ];
		$row = array(
			'id'       => (string) $id,
			'name'     => (string) ( $building['name'] ?? '' ),
			'payments' => 0,
			'revenue'  => 0,
		);
		foreach ( $building['membership_log'] ?? array() as $record ) {
			$at = $record['recorded_at'] ?? 0;
			if ( $at < $from || $at >= $until || ! isset( $record['paid'] ) ) {
				continue;
			}
			++$result['payments'];
			$result['revenue'] += (int) $record['paid'];
			++$row['payments'];
			$row['revenue'] += (int) $record['paid'];
		}
		$result['buildings'][] = $row;
	}
	return $result;
}

/**
 * Convert a Solar Hijri report day to a Tehran civil midnight.
 *
 * @param mixed $input Persian date in YYYY/MM/DD form.
 * @return DateTimeImmutable|null
 */
function ideal_membership_report_day( $input ) {
	if ( ! is_string( $input ) ) {
		return null;
	}
	$value = strtr( trim( $input ), array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
	if ( ! preg_match( '/^([0-9]{4})\/([0-9]{1,2})\/([0-9]{1,2})$/D', $value, $parts ) ) {
		return null;
	}
	$bounds = ideal_persian_month_bounds( (int) $parts[1], (int) $parts[2] );
	$day    = (int) $parts[3];
	if ( ! $bounds || $day < 1 ) {
		return null;
	}
	$start = new DateTimeImmutable( $bounds['start'], new DateTimeZone( 'Asia/Tehran' ) );
	$civil = $start->modify( '+' . ( $day - 1 ) . ' days' );
	return $civil->format( 'Y-m-d' ) <= $bounds['end'] ? $civil : null;
}

/**
 * Format a stored timestamp as a Solar Hijri Tehran date.
 *
 * @param int  $timestamp Unix timestamp.
 * @param bool $with_time Show the local time.
 * @return string
 */
function ideal_membership_date_label( $timestamp, $with_time = false ) {
	$local = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( new DateTimeZone( 'Asia/Tehran' ) );
	$parts = ideal_persian_date_parts( $local->format( 'Y-m-d' ) );
	if ( ! $parts ) {
		return '—';
	}
	$label = sprintf( '%04d/%02d/%02d', $parts['year'], $parts['month'], $parts['day'] ) . ( $with_time ? ' ' . $local->format( 'H:i' ) : '' );
	return strtr( $label, array_combine( str_split( '0123456789' ), preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ) ) );
}

/**
 * Render the administrator pricing and wallet page.
 *
 * @throws RuntimeException If the requested operation cannot complete.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_plans_page() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice = '';
	$error  = false;
	if ( isset( $_POST['ideal_action'] ) ) {
		check_admin_referer( 'ideal_plans' );
		$form = wp_unslash( $_POST );
		try {
			if ( 'rates' === $form['ideal_action'] ) {
				$next = ideal_validate_plans( $form );
				update_option( 'ideal_plans', $next, false );
				if ( get_option( 'ideal_plans' ) !== $next ) {
					throw new RuntimeException( 'نرخ‌ها ذخیره نشدند.' );
				}
				$notice = 'نرخ‌ها ذخیره شدند.';
			} elseif ( 'quote' === $form['ideal_action'] ) {
				$notice = ideal_provider_quote( $form );
			} elseif ( 'membership' === $form['ideal_action'] ) {
				ideal_membership_record( $form );
				$notice = 'عضویت ثبت شد.';
			} elseif ( 'sms' === $form['ideal_action'] ) {
				ideal_sms_record( $form );
				$notice = 'گردش پیامک ثبت شد.';
			}
		} catch ( Exception $exception ) {
			$notice = $exception->getMessage();
			$error  = true;
		}
	}
	$settings  = get_option( 'ideal_plans', ideal_default_plans() );
	[$table]   = ideal_tables();
	$buildings = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current plan and SMS balances from the plugin-owned building table for the administrator page.
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id,snapshot FROM %i ORDER BY id', $table ) ) as $row ) {
		$buildings[ $row->id ] = json_decode( $row->snapshot, true );
	}
	$labels = array(
		'credit'   => 'شارژ تأییدشده',
		'otp'      => 'کد ورود پیامکی',
		'reminder' => 'یادآوری پرداخت شارژ',
	);
	?>
	<div class="wrap" dir="rtl">
	<h1>پلن‌های عضویت و اعتبار پیامک</h1>
	<?php
	if ( $notice ) {
		?>
		<div class="notice <?php echo $error ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $notice ); ?></p></div><?php } ?>
	<form method="post">
	<?php wp_nonce_field( 'ideal_plans' ); ?>
	<input type="hidden" name="ideal_action" value="rates">
	<p><label>دوره محاسبه <input name="period" required maxlength="40" value="<?php echo esc_attr( $settings['period'] ); ?>"></label></p>
	<p>شروع هر ردیف، پایان ردیف قبلی را تعیین می‌کند. نرخ هر ردیف در کل تعداد واحدها ضرب می‌شود. همهٔ پلن‌ها به تمام امکانات دسترسی دارند.</p>
	<div style="overflow:auto"><table class="widefat striped">
	<thead><tr><th>نام پلن</th><th>از چند واحد</th><th>تا چند واحد</th><th>تومان برای هر واحد در دوره</th></tr></thead><tbody>
	<?php
	foreach ( $settings['tiers'] as $i => $tier ) {
		$prefix   = 'tiers[' . $i . ']';
		$readonly = 0 === $i ? 'readonly' : '';
		?>
		<tr><td><input required aria-label="نام پلن" name="<?php echo esc_attr( $prefix ); ?>[name]" value="<?php echo esc_attr( $tier['name'] ); ?>"></td>
		<td><input required aria-label="شروع بازه" type="number" min="0" max="1000000" <?php echo esc_attr( $readonly ); ?> name="<?php echo esc_attr( $prefix ); ?>[min]" value="<?php echo (int) $tier['min']; ?>"></td>
		<td><?php echo isset( $settings['tiers'][ $i + 1 ] ) ? (int) $settings['tiers'][ $i + 1 ]['min'] - 1 : 'بدون سقف'; ?></td>
		<td><input aria-label="نرخ واحد" inputmode="numeric" placeholder="تعیین نشده" <?php echo esc_attr( $readonly ); ?> name="<?php echo esc_attr( $prefix ); ?>[rate]" value="<?php echo esc_attr( $tier['rate'] ?? '' ); ?>"></td></tr>
	<?php } ?>
	</tbody></table></div>
	<p><label><input type="checkbox" name="require_membership" value="1" <?php checked( ! empty( $settings['require_membership'] ) ); ?>> ساختمان‌های دارای تعرفهٔ قطعی و بدون عضویت فعال فقط خواندنی باشند</label></p>
	<h2>تعرفه ملی‌پیامک</h2>
	<p>نرخ نهایی هر قطعه را به تومان از قرارداد یا صورتحساب ملی‌پیامک وارد کنید. برای نرخ نامشخص فیلد را خالی بگذارید. ورود از طریق بله فعلاً رایگان است و از اعتبار پیامک کسر نمی‌شود.</p>
	<?php foreach ( array( 'otp', 'reminder' ) as $kind ) { ?>
		<p><label><?php echo esc_html( $labels[ $kind ] ); ?> <input inputmode="numeric" name="<?php echo esc_attr( $kind ); ?>" value="<?php echo esc_attr( $settings[ $kind ] ?? '' ); ?>"></label></p>
		<?php
	}
	submit_button( 'ذخیره پلن‌ها و تعرفه‌ها' );
	?>
	</form>
	<details><summary>استعلام پیش از ارسال از ملی‌پیامک</summary>
	<p>فقط از متن نمونه بدون اطلاعات شخصی استفاده کنید. نرخ پترن را از صورتحساب سرویس بررسی کنید.</p>
	<form method="post">
	<?php wp_nonce_field( 'ideal_plans' ); ?>
	<input type="hidden" name="ideal_action" value="quote">
	<label>متن نمونه <textarea name="sample" required maxlength="1000"></textarea></label>
	<label>irancellCount <input type="number" min="0" name="irancell" value="1"></label>
	<label>mtnCount <input type="number" min="0" name="mtn" value="0"></label>
	<?php submit_button( 'استعلام هزینه', 'secondary' ); ?>
	</form></details>
	<h2>گزارش عضویت و مبالغ ثبت‌شده</h2>
	<?php
	$today        = new DateTimeImmutable( 'today', new DateTimeZone( 'Asia/Tehran' ) );
	$current_day  = ideal_membership_date_label( $today->getTimestamp() );
	$default_from = implode( '/', array_slice( explode( '/', $current_day ), 0, 2 ) ) . '/۰۱';
	$from_text    = isset( $_GET['from'] ) && is_string( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : $default_from;
	$to_text      = isset( $_GET['to'] ) && is_string( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : $current_day;
	$from         = ideal_membership_report_day( $from_text );
	$to           = ideal_membership_report_day( $to_text );
	$valid_range  = $from && $to && $to >= $from;
	$report       = ideal_membership_report( $buildings, $valid_range ? $from->getTimestamp() : 0, $valid_range ? $to->modify( '+1 day' )->getTimestamp() : 0 );
	$statuses     = array(
		'free'     => 'رایگان',
		'active'   => 'فعال',
		'expired'  => 'منقضی',
		'pending'  => 'در انتظار ثبت',
		'unpriced' => 'بدون تعرفه',
	);
	?>
	<form method="get">
		<input type="hidden" name="page" value="ideal-plans">
		<label>از تاریخ شمسی <input type="text" name="from" dir="ltr" maxlength="10" placeholder="۱۴۰۵/۱۰/۰۱" required value="<?php echo esc_attr( $from_text ); ?>"></label>
		<label>تا تاریخ شمسی <input type="text" name="to" dir="ltr" maxlength="10" placeholder="۱۴۰۵/۱۰/۳۰" required value="<?php echo esc_attr( $to_text ); ?>"></label>
		<?php submit_button( 'نمایش گزارش', 'secondary', 'filter', false ); ?>
	</form>
	<?php
	if ( ! $valid_range ) {
		?>
		<p role="alert">تاریخ شمسی معتبر وارد کنید؛ تاریخ پایان باید بعد از تاریخ شروع یا برابر آن باشد.</p><?php } else { ?>
	<p>مبلغ ثبت‌شده در بازه <?php echo esc_html( ideal_price_label( $report['revenue'] ) ); ?> · تعداد اسناد <?php echo (int) $report['payments']; ?></p>
	<p>این مبالغ فقط اسناد عضویت هستند؛ گردش صندوق ساختمان و اعتبار پیامک در این جمع محاسبه نمی‌شوند.</p>
	<div style="overflow:auto"><table class="widefat striped">
	<thead><tr><th>ساختمان</th><th>تعداد اسناد عضویت</th><th>مبلغ ثبت‌شده در بازه (تومان)</th></tr></thead>
	<tbody>
		<?php foreach ( $report['buildings'] as $row ) { ?>
		<tr><td><?php echo esc_html( $row['name'] . ' · ' . substr( $row['id'], 0, 8 ) ); ?></td><td><?php echo (int) $row['payments']; ?></td><td><?php echo esc_html( ideal_price_label( $row['revenue'] ) ); ?></td></tr>
	<?php } ?>
	</tbody><tfoot><tr><th>جمع</th><td><?php echo (int) $report['payments']; ?></td><td><?php echo esc_html( ideal_price_label( $report['revenue'] ) ); ?></td></tr></tfoot>
	</table></div>
	<?php } ?>
	<p>وضعیت فعلی ساختمان‌ها</p>
	<ul><?php foreach ( $statuses as $key => $label ) { ?>
		<li><?php echo esc_html( $label ); ?> · <?php echo (int) $report[ $key ]; ?></li>
	<?php } ?></ul>
	<h2>برآورد دوره جاری</h2>
	<div style="overflow:auto" tabindex="0" role="region" aria-label="برآورد دوره جاری"><table class="widefat striped" style="min-width:720px;overflow-wrap:anywhere"><thead><tr><th>ساختمان</th><th>واحد</th><th>پلن</th><th>وضعیت</th><th>پایان اعتبار</th><th>حق عضویت</th><th>اعتبار پیامک</th></tr></thead><tbody>
	<?php
	foreach ( $buildings as $building ) {
		$quote = ideal_plan_summary( $building );
		?>
		<tr><td><?php echo esc_html( $building['name'] ); ?></td><td><?php echo (int) $quote['units']; ?></td>
		<td><?php echo esc_html( $quote['name'] ); ?></td>
		<td><?php echo esc_html( $statuses[ null === $quote['rate'] && 'pending' === $quote['status'] ? 'unpriced' : $quote['status'] ] ); ?></td>
		<td><?php echo $quote['ends_at'] && 'free' !== $quote['status'] ? esc_html( ideal_membership_date_label( $quote['ends_at'], true ) ) : '—'; ?></td><td><?php echo esc_html( ideal_price_label( $quote['total'] ) ); ?></td>
		<td><?php echo esc_html( ideal_price_label( $quote['balance'] ) ); ?></td></tr>
	<?php } ?>
	</tbody></table></div>
	<h2>ثبت و تمدید دستی عضویت</h2>
	<p>تمدید عضویت فعال از پایان اعتبار فعلی محاسبه می‌شود.</p>
	<form method="post">
	<?php wp_nonce_field( 'ideal_plans' ); ?>
	<input type="hidden" name="ideal_action" value="membership">
	<label>ساختمان <select name="building" required><option value="">انتخاب کنید</option>
	<?php foreach ( $buildings as $id => $building ) { ?>
		<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $building['name'] . ' · ' . substr( $id, 0, 8 ) ); ?></option>
	<?php } ?></select></label>
	<label>مدت اعتبار به روز <input required name="days" type="number" min="1" max="366"></label>
	<label>مبلغ ثبت‌شده به تومان <input required name="paid" inputmode="numeric"></label>
	<label>شناسه یکتای سند <input required name="reference" maxlength="100"></label>
	<?php submit_button( 'ثبت عضویت', 'secondary' ); ?>
	</form>
	<?php
	foreach ( $buildings as $building ) {
		if ( empty( $building['membership_log'] ) ) {
			continue;
		}
		echo '<details><summary>' . esc_html( $building['name'] . ' · پایان اعتبار ' . ideal_membership_date_label( $building['membership_end'], true ) ) . '</summary>';
		foreach ( array_reverse( $building['membership_log'] ) as $row ) {
			echo '<p>' . esc_html(
				implode(
					' · ',
					array(
						$row['reference'],
						$row['quote']['name'],
						$row['days'] . ' روز',
						ideal_price_label( $row['paid'] ),
						'پایان ' . ideal_membership_date_label( $row['ends_at'], true ),
					)
				)
			) . '</p>';
		}
		echo '</details>';
	}
	?>
	<h2>ثبت دستی شارژ و مصرف</h2>
	<form method="post">
	<?php wp_nonce_field( 'ideal_plans' ); ?>
	<input type="hidden" name="ideal_action" value="sms">
	<label>ساختمان <select name="building" required><option value="">انتخاب کنید</option>
	<?php foreach ( $buildings as $id => $building ) { ?>
	<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $building['name'] . ' · ' . substr( $id, 0, 8 ) ); ?></option>
	<?php } ?></select></label>
	<label>نوع <select name="kind"><?php foreach ( $labels as $key => $label ) { ?>
	<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
	<?php } ?></select></label>
	<p><label>مبلغ شارژ به تومان یا تعداد قطعات مصرفی <input required name="quantity" inputmode="numeric"></label>
	<label>شناسه یکتای سند <input required name="reference" maxlength="100"></label></p>
	<?php submit_button( 'ثبت گردش پیامک', 'secondary' ); ?>
	</form>
	<?php
	foreach ( $buildings as $building ) {
		if ( empty( $building['sms_log'] ) ) {
			continue;
		}
		echo '<details><summary>' . esc_html( 'گردش پیامک ' . $building['name'] ) . '</summary>';
		foreach ( array_reverse( $building['sms_log'] ) as $row ) {
			echo '<p>' . esc_html(
				implode(
					' · ',
					array(
						ideal_membership_date_label( (int) strtotime( $row['at'] ), true ),
						$row['ref'],
						$labels[ $row['kind'] ],
						$row['rate'] ? $row['quantity'] . ' × ' . $row['rate'] : 'شارژ',
						ideal_price_label( $row['amount'] ),
						'مانده ' . ideal_price_label( $row['balance'] ),
					)
				)
			) . '</p>';
		}
		echo '</details>';
	}
	?>
	</div>
	<?php
}
