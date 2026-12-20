<?php
/**
 * Apartano community module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validate a building announcement or rule.
 *
 * @param array $request REST request.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_community_entry( $request, $actor ) {
	$raw   = $request['body'] ?? null;
	$title = sanitize_text_field( $request['title'] ?? '' );
	if ( ! is_string( $raw ) || strlen( $raw ) > 12000 || '' === $title ) {
		return ideal_fail( 'عنوان و متن معتبر وارد کنید.' );
	}
	$body = sanitize_textarea_field( $raw );
	if ( '' === $body ) {
		return ideal_fail( 'متن را وارد کنید.' );
	}
	return array(
		'id'    => $request['id'],
		'type'  => $request['type'],
		'title' => $title,
		'body'  => $body,
		'at'    => gmdate( 'c' ),
		'actor' => $actor,
	);
}

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'ideal-core', 'کاربران ساختمان‌ها', 'کاربران و نقش‌ها', 'manage_options', 'ideal-directory', 'ideal_directory_page' );
	},
	20
);

/**
 * Render the administrator membership directory.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_directory_page() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	[$buildings] = ideal_tables();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current building and unit membership from the plugin-owned table for the administrator directory.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,snapshot FROM %i ORDER BY id', $buildings ) );
	?>
	<div class="wrap" dir="rtl"><h1>کاربران و نقش‌های ساختمان</h1>
	<p>دعوت در انتظار پس از پذیرش به دسترسی فعال تبدیل می‌شود.</p>
	<?php
	foreach ( $rows as $row ) {
		$building = json_decode( $row->snapshot, true );
		if ( ! is_array( $building ) ) {
			continue;
		}
		$numbers = array_column( $building['units'] ?? array(), 'number', 'id' );
		echo '<h2>' . esc_html( ( $building['name'] ?? '' ) . ' · ' . substr( $row->id, 0, 8 ) ) . '</h2>';
		$manager = ideal_phone( $building['app_manager'] ?? null );
		echo '<p>' . esc_html( $manager ? 'مدیر · ' . $manager : 'مدیر اپ تعیین نشده' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>موبایل</th><th>واحد</th><th>نقش</th><th>وضعیت</th></tr></thead><tbody>';
		foreach ( $building['members'] ?? array() as $member => $units ) {
			if ( ! str_starts_with( $member, 'app:' ) ) {
				continue;
			}
			$phone = ideal_phone( substr( $member, 4 ) );
			if ( ! $phone ) {
				continue;
			}
			foreach ( $units as $unit => $roles ) {
				foreach ( $roles as $role ) {
					if ( ! in_array( $role, array( 'owner', 'resident', 'accountant', 'guard', 'technician' ), true ) ) {
						continue;
					}
					$pending = $building['invites'][ $member ][ $unit ][ $role ] ?? null;
					$status  = $pending ? ( ( $pending['expires'] ?? 0 ) > time() ? 'در انتظار پذیرش' : 'دعوت منقضی شده' ) : 'فعال';
					echo '<tr>';
					foreach ( array(
						$phone,
						$numbers[ $unit ] ?? 'کل ساختمان',
						array(
							'owner'      => 'مالک',
							'resident'   => 'ساکن / مستأجر',
							'accountant' => 'حسابدار',
							'guard'      => 'نگهبان',
							'technician' => 'تعمیرکار',
						)[ $role ],
						$status,
					) as $value ) {
						echo '<td>' . esc_html( (string) $value ) . '</td>';
					}
					echo '</tr>';
				}
			}
		}
		echo '</tbody></table>';
	}
	?>
	</div>
	<?php
}

/**
 * Normalize and validate a numeric unit identifier.
 *
 * @param mixed $number Unit number.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_unit_number( $number ) {
	if ( ! is_string( $number ) ) {
		return '';
	}
	$number = strtr( trim( $number ), array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
	if ( ! preg_match( '/^[0-9]{1,12}$/D', $number ) ) {
		return '';
	}
	return ltrim( $number, '0' );
}
/**
 * Validate extended unit details.
 *
 * @param array $row Unit data.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_unit_details( $row ) {
	$out = array();
	foreach ( array( 'occupants', 'parking', 'storage' ) as $key ) {
		if ( ! array_key_exists( $key, $row ) ) {
			continue;
		}
		$value = $row[ $key ];
		if ( ! is_int( $value ) || $value < 0 || $value > 1000 ) {
			return ideal_fail( 'تعداد ساکنان، پارکینگ یا انباری نامعتبر است.' );
		}
		$out[ $key ] = $value;
	}
	if ( array_key_exists( 'default_charge', $row ) ) {
		$value = $row['default_charge'];
		if ( '' !== $value && ( ! is_int( $value ) || $value < 0 || $value > 1000000000000 ) ) {
			return ideal_fail( 'شارژ پیشنهادی واحد نامعتبر است.' );
		}
		$out['default_charge'] = '' === $value ? null : $value;
	}
	foreach ( array( 'owner_name', 'owner_phone', 'tenant_name', 'tenant_phone', 'block' ) as $key ) {
		if ( ! array_key_exists( $key, $row ) ) {
			continue;
		}
		if ( ! is_string( $row[ $key ] ) || strlen( $row[ $key ] ) > 400 ) {
			return ideal_fail( 'اطلاعات واحد نامعتبر است.' );
		}
		$value = sanitize_text_field( $row[ $key ] );
		if ( str_ends_with( $key, '_phone' ) && '' !== $value ) {
			$value = ideal_phone( $value );
			if ( ! $value ) {
				return ideal_fail( 'شماره موبایل نامعتبر است.' );
			}
		}
		$out[ $key ] = $value;
	}
	return $out;
}
/**
 * Apply validated unit fields while retaining recent manager-only contact edits.
 *
 * Contact labels are separate from membership and tenancy authorization.
 *
 * @param array  $unit Existing unit.
 * @param array  $details Validated unit fields.
 * @param string $at UTC timestamp.
 * @return array Updated unit.
 */
function ideal_unit_update_details( $unit, $details, $at ) {
	$updated = array_replace( $unit, $details );
	$changes = array();
	foreach ( array( 'owner_name', 'owner_phone', 'tenant_name', 'tenant_phone' ) as $key ) {
		$before = $unit[ $key ] ?? '';
		$after  = $updated[ $key ] ?? '';
		if ( $before !== $after ) {
			$changes[ $key ] = array(
				'before' => $before,
				'after'  => $after,
			);
		}
	}
	if ( $changes ) {
		$history                    = $unit['contact_history'] ?? array();
		$history[]                  = array(
			'at'      => $at,
			'changes' => $changes,
		);
		$updated['contact_history'] = array_slice( $history, -50 );
	}
	return $updated;
}

/**
 * Validate all import rows before constructing a new unit list.
 *
 * @param array $building Building snapshot.
 * @param mixed $floor Floor identifier.
 * @param mixed $rows Submitted rows.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_bulk_units( $building, $floor, $rows ) {
	if ( ! is_string( $floor ) || ! in_array( $floor, array_column( $building['floors'] ?? array(), 'id' ), true )
		|| ! is_array( $rows ) || ! $rows || count( $rows ) > 100 ) {
		return ideal_fail( 'طبقه و حداکثر ۱۰۰ واحد وارد کنید.' );
	}
	$units = $building['units'];
	if ( count( $units ) + count( $rows ) > 500 ) {
		return ideal_fail( 'سقف ۵۰۰ واحد در ساختمان تکمیل است.' );
	}
	$numbers = array();
	foreach ( $units as $unit ) {
		if ( ( $unit['floor'] ?? '' ) === $floor ) {
			$numbers[ wp_json_encode( array( $unit['block'] ?? '', ideal_unit_number( (string) $unit['number'] ) ) ) ] = true;
		}
	}
	foreach ( array_values( $rows ) as $index => $row ) {
		if ( ! is_array( $row ) ) {
			return ideal_fail( 'ردیف نامعتبر: ' . ( $index + 1 ) );
		}
		$number  = ideal_unit_number( $row['number'] ?? null );
		$area    = $row['area'] ?? null;
		$details = ideal_unit_details( $row );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		if ( ! $number || ! is_int( $area ) || $area < 1 || $area > 1000000 ) {
			return ideal_fail( 'شماره واحد و متراژ مثبت لازم است؛ ردیف ' . ( $index + 1 ) );
		}
		$key = wp_json_encode( array( $details['block'] ?? '', $number ) );
		if ( isset( $numbers[ $key ] ) ) {
			return ideal_fail( 'شماره واحد در طبقه و بلوک تکراری است؛ ردیف ' . ( $index + 1 ), 409 );
		}
		$numbers[ $key ] = true;
		$units[]         = array(
			'id'     => wp_generate_uuid4(),
			'number' => $number,
			'area'   => $area,
			'floor'  => $floor,
			'people' => array(),
		) + $details;
	}
	return $units;
}

/**
 * Project poll options and vote visibility.
 *
 * @param array $polls Stored polls.
 * @param array $roles Authorized unit roles.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_poll_views( $polls, $roles = array() ) {
	$result = array();
	foreach ( $polls as $poll ) {
		$votes            = $poll['votes'] ?? array();
		$view             = array_intersect_key( $poll, array_flip( array( 'id', 'title', 'options', 'closed' ) ) );
		$view['eligible'] = array_values( array_diff( array_keys( $roles ), array_keys( $votes ) ) );
		if ( $poll['closed'] ) {
			$view['counts'] = array_fill( 0, count( $poll['options'] ), 0 );
			foreach ( $votes as $choice ) {
				++$view['counts'][ $choice ];
			}
		}
		$result[] = $view;
	}
	return $result;
}

/**
 * Apply an authorized poll creation or vote.
 *
 * @param array $polls Stored polls.
 * @param array $p Validated operation payload.
 * @param bool  $can_manage Whether the actor can manage polls.
 * @param array $roles Authorized unit roles.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_poll_update( $polls, $p, $can_manage, $roles ) {
	$type = $p['type'];
	if ( 'poll_create' === $type ) {
		if ( ! $can_manage ) {
			return ideal_fail( 'فقط مدیر می‌تواند نظرخواهی ایجاد کند.', 403 );
		}
		if ( isset( $polls[ $p['id'] ] ) ) {
			return ideal_fail( 'نظرخواهی قبلاً ثبت شده است.', 409 );
		}
		$title = sanitize_text_field( $p['title'] ?? '' );
		$raw   = $p['body'] ?? null;
		if ( ! $title || ! is_string( $raw ) || strlen( $raw ) > 2400 ) {
			return ideal_fail( 'عنوان و گزینه‌ها را بررسی کنید.' );
		}
		$options = array_values(
			array_unique(
				array_filter(
					array_map( 'sanitize_text_field', preg_split( '/\R/', $raw ) ),
					static function ( $option ) {
						return '' !== $option;
					}
				)
			)
		);
		if ( count( $options ) < 2 || count( $options ) > 10 ) {
			return ideal_fail( '۲ تا ۱۰ گزینهٔ متفاوت وارد کنید.' );
		}
		$polls[ $p['id'] ] = array(
			'id'      => $p['id'],
			'title'   => $title,
			'options' => $options,
			'votes'   => array(),
			'closed'  => false,
		);
		return $polls;
	}
	$id   = $p['target'] ?? '';
	$poll = $polls[ $id ] ?? null;
	if ( ! $poll || $poll['closed'] ) {
		return ideal_fail( 'نظرخواهی باز پیدا نشد.', 409 );
	}
	if ( 'poll_publish' === $type ) {
		if ( ! $can_manage ) {
			return ideal_fail( 'فقط مدیر می‌تواند نتیجه را منتشر کند.', 403 );
		}
		$polls[ $id ]['closed'] = true;
		return $polls;
	}
	$unit   = $p['unit'] ?? '';
	$choice = $p['choice'] ?? null;
	if ( empty( $roles[ $unit ] ) ) {
		return ideal_fail( 'برای این واحد حق رأی ندارید.', 403 );
	}
	if ( array_key_exists( $unit, $poll['votes'] ) ) {
		return ideal_fail( 'رأی این واحد قبلاً ثبت شده است.', 409 );
	}
	if ( ! is_int( $choice ) || ! isset( $poll['options'][ $choice ] ) ) {
		return ideal_fail( 'گزینه معتبر نیست.' );
	}
	$polls[ $id ]['votes'][ $unit ] = $choice;
	return $polls;
}
