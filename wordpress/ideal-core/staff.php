<?php
defined( 'ABSPATH' ) || exit;

function ideal_staff_roles( $building, $actor ) {
	$id = $building['id'] ?? '';
	if ( ! $id || ! is_string( $actor ) ) {
		return array();
	}
	return array_values(
		array_intersect(
			array( 'accountant', 'guard', 'technician' ),
			array_diff( $building['members'][ $actor ][ $id ] ?? array(), array_keys( $building['invites'][ $actor ][ $id ] ?? array() ) )
		)
	);
}

function ideal_staff_directory( $building ) {
	$rows = array();
	foreach ( $building['members'] ?? array() as $actor => $units ) {
		if ( ! is_string( $actor ) || ! str_starts_with( $actor, 'app:' ) ) {
			continue;
		}
		foreach ( array_intersect( $units[ $building['id'] ?? '' ] ?? array(), array( 'accountant', 'guard', 'technician' ) ) as $role ) {
			$rows[] = array(
				'member' => substr( $actor, 4 ),
				'role'   => $role,
				'active' => in_array( $role, ideal_staff_roles( $building, $actor ), true ),
			);
		}
	}
	return $rows;
}

function ideal_staff_assignments( $history ) {
	$assigned = array();
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'repair_assign' ) {
			$assigned[ $e['target'] ] = $e['member'];
		}
	}
	return $assigned;
}

function ideal_staff_can_repair( $building, $history, $actor, $target ) {
	return in_array( 'technician', ideal_staff_roles( $building, $actor ), true )
		&& ( ideal_staff_assignments( $history )[ $target ] ?? null ) === $actor;
}

function ideal_staff_view( $building, $history, $actor, $manager = false ) {
	$roles = $manager ? array( 'accountant', 'guard', 'technician' ) : ideal_staff_roles( $building, $actor );
	$view  = array(
		'roles'    => $roles,
		'repairs'  => array(),
		'bookings' => array(),
		'finance'  => array(),
	);
	if ( $manager ) {
		$view['directory'] = ideal_staff_directory( $building );
	}
	$assignments = ideal_staff_assignments( $history );
	$completed   = array();
	$arrived     = array();
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'done' ) {
			$completed[ $e['target'] ] = true;
		}
		if ( ( $e['type'] ?? '' ) === 'guard_arrival' ) {
			$arrived[ $e['target'] ] = true;
		}
	}
	if ( in_array( 'technician', $roles, true ) ) {
		foreach ( $history as $e ) {
			if ( ( $e['type'] ?? '' ) !== 'repair' || ( ! $manager && ( $assignments[ $e['id'] ] ?? null ) !== $actor ) ) {
				continue;
			}
			$row         = array_intersect_key( $e, array_flip( array( 'id', 'unit', 'title', 'body', 'at', 'has_image' ) ) );
			$row['done'] = isset( $completed[ $e['id'] ] );
			if ( $manager ) {
				$row['assigned'] = substr( $assignments[ $e['id'] ] ?? '', 4 );
			}
			$view['repairs'][] = $row;
		}
	}
	if ( in_array( 'guard', $roles, true ) ) {
		foreach ( ideal_space_state( $history )['bookings'] as $b ) {
			if ( $b['status'] !== 'approved' ) {
				continue;
			}
			$view['bookings'][] = array_intersect_key( $b, array_flip( array( 'id', 'title', 'unit', 'on', 'start', 'end', 'guests' ) ) ) + array( 'arrived' => isset( $arrived[ $b['id'] ] ) );
		}
	}
	if ( in_array( 'accountant', $roles, true ) ) {
		$funds = ideal_fund_state( $history );
		if ( ! is_wp_error( $funds ) ) {
			$view['finance']['funds'] = array_values( $funds );
		}
		$view['finance']['events'] = array();
		foreach ( $history as $e ) {
			if ( in_array( $e['type'] ?? '', array( 'invoice', 'payment', 'expense', 'purchase_doc', 'sale_doc', 'fund_transfer' ), true ) ) {
				$view['finance']['events'][] = array_intersect_key( $e, array_flip( array( 'id', 'type', 'title', 'unit', 'role', 'amount', 'at', 'fund', 'target', 'from', 'to', 'number' ) ) );
			}
		}
	}
	return $view;
}

function ideal_staff_entry( $p, $building, $history, $actor, $manager ) {
	$type   = $p['type'] ?? '';
	$target = $p['target'] ?? '';
	$by_id  = array_column( $history, null, 'id' );
	$base   = array(
		'id'     => $p['id'],
		'type'   => $type,
		'target' => $target,
		'actor'  => $actor,
		'at'     => gmdate( 'c' ),
		'number' => count( $history ) + 1,
	);
	if ( $type === 'repair_assign' ) {
		if ( ! $manager ) {
			return ideal_fail( 'فقط مدیر می‌تواند تعمیرکار تعیین کند.', 403 );
		}
		if ( ( $by_id[ $target ]['type'] ?? '' ) !== 'repair' ) {
			return ideal_fail( 'درخواست تعمیر پیدا نشد.', 404 );
		}
		foreach ( $history as $e ) {
			if ( ( $e['type'] ?? '' ) === 'done' && $e['target'] === $target ) {
				return ideal_fail( 'تعمیر تکمیل شده است.', 409 );
			}
		}
		$phone  = ideal_phone( $p['member'] ?? null );
		$member = 'app:' . $phone;
		if ( ! $phone || ! in_array( 'technician', ideal_staff_roles( $building, $member ), true ) ) {
			return ideal_fail( 'تعمیرکار فعال پیدا نشد.', 403 );
		}
		return $base + array( 'member' => $member );
	}
	if ( $type === 'staff_done' ) {
		if ( ! $manager && ! ideal_staff_can_repair( $building, $history, $actor, $target ) ) {
			return ideal_fail( 'این تعمیر به شما واگذار نشده است.', 403 );
		}
		return ideal_entry(
			array(
				'type'   => 'done',
				'id'     => $p['id'],
				'target' => $target,
			),
			$building,
			$history,
			$actor
		);
	}
	if ( $type === 'guard_arrival' ) {
		if ( ! $manager && ! in_array( 'guard', ideal_staff_roles( $building, $actor ), true ) ) {
			return ideal_fail( 'دسترسی ندارید.', 403 );
		}
		$booking = ideal_space_state( $history )['bookings'][ $target ] ?? null;
		$today   = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'Y-m-d' );
		if ( ! $booking || $booking['status'] !== 'approved' || $booking['on'] !== $today ) {
			return ideal_fail( 'رزرو تأییدشده امروز پیدا نشد.', 409 );
		}
		foreach ( $history as $e ) {
			if ( ( $e['type'] ?? '' ) === 'guard_arrival' && $e['target'] === $target ) {
				return ideal_fail( 'ورود قبلاً ثبت شده است.', 409 );
			}
		}
		return $base;
	}
	return ideal_fail( 'عملیات نامعتبر است.' );
}
