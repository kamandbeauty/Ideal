<?php
/**
 * Apartano tenancies module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Find the currently active occupancy period.
 *
 * @param array  $building Building snapshot.
 * @param string $unit Unit identifier.
 * @param string $role Account role.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_tenancy_current( $building, $unit, $role ) {
	$periods = $building['tenancies'][ $unit ][ $role ] ?? array();
	foreach ( array_reverse( $periods ) as $period ) {
		if ( empty( $period['end'] ) ) {
			return $period;
		}
	}
	return null;
}
/**
 * Check whether occupancy periods are managed for the account.
 *
 * @param array  $building Building snapshot.
 * @param string $unit Unit identifier.
 * @param string $role Account role.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_tenancy_managed( $building, $unit, $role ) {
	return isset( $building['tenancies'][ $unit ][ $role ] );
}
/**
 * Return the active period identifier.
 *
 * @param array  $building Building snapshot.
 * @param string $unit Unit identifier.
 * @param string $role Account role.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_tenancy_id( $building, $unit, $role ) {
	return ideal_tenancy_current( $building, $unit, $role )['id'] ?? '';
}
/**
 * Authorize account access within the active tenancy.
 *
 * @param array $building Building snapshot.
 * @param array $source Source ledger record.
 * @param mixed $actor Authenticated actor identifier.
 * @param array $roles Authorized unit roles.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_tenancy_owns( $building, $source, $actor, $roles ) {
	$unit = $source['unit'] ?? '';
	$role = $source['role'] ?? '';
	if ( ! in_array( $role, $roles[ $unit ] ?? array(), true ) ) {
		return false;
	}
	if ( ! ideal_tenancy_managed( $building, $unit, $role ) ) {
		return empty( $source['tenancy'] );
	}
	$current = ideal_tenancy_current( $building, $unit, $role );
	return $current && $current['member'] === $actor && ( $source['tenancy'] ?? '' ) === $current['id'];
}
/**
 * Project occupancy history according to actor permissions.
 *
 * @param array $building Building snapshot.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_tenancy_view( $building, $actor, $manager ) {
	$out = array();
	foreach ( $building['tenancies'] ?? array() as $unit => $roles ) {
		foreach ( $roles as $role => $periods ) {
			foreach ( $periods as $p ) {
				if ( ! $manager && ( $p['member'] !== $actor || ! empty( $p['end'] ) ) ) {
					continue;
				}
				$row = $p + array(
					'unit' => $unit,
					'role' => $role,
				);
				unset( $row['member'] );
				if ( $manager ) {
					$row['phone'] = substr( $p['member'], 4 );
				}
				$out[] = $row;
			}
		}
	}
	return $out;
}
/**
 * Check unresolved rentals and reservations before changing occupancy.
 *
 * @param array       $history Building ledger events in sequence.
 * @param string      $unit Unit identifier.
 * @param string      $role Account role.
 * @param string|null $today Effective Gregorian date.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_tenancy_transition_allowed( $history, $unit, $role, $today ) {
	$required_end = null;
	foreach ( ideal_rental_state( $history )['requests'] as $r ) {
		if ( $r['role'] !== $role || ( $r['unit'] !== $unit && $r['owner_unit'] !== $unit ) ) {
			continue;
		}
		if ( 'pending' === $r['status'] ) {
			return false;
		}
		if ( 'approved' !== $r['status'] ) {
			continue;
		}
		if ( $r['end'] >= $today ) {
			return false;
		}
		$required_end = null === $required_end ? $r['end'] : max( $required_end, $r['end'] );
	}
	if ( null !== $required_end ) {
		$closed_end = null;
		foreach ( $history as $e ) {
			if ( 'rental_cycle' !== ( $e['type'] ?? '' ) || $role !== ( $e['role'] ?? '' ) ) {
				continue;
			}
			$bounds = ideal_rental_recorded_bounds( $e );
			if ( null === $bounds ) {
				return false;
			}
			$closed_end = null === $closed_end ? $bounds['end'] : max( $closed_end, $bounds['end'] );
		}
		if ( null === $closed_end || $closed_end < $required_end ) {
			return false;
		}
	}
	if ( ( ideal_rental_balances( $history, $role )[ $unit ] ?? 0 ) !== 0 ) {
		return false;
	}
	foreach ( ideal_space_state( $history )['bookings'] as $b ) {
		if ( $b['unit'] === $unit && $b['role'] === $role && ( 'pending' === $b['status'] || ( 'approved' === $b['status'] && $b['on'] >= $today ) ) ) {
			return false;
		}
	}
	return true;
}
/**
 * Validate and apply an occupancy change and invitation.
 *
 * @param array       $p Operation payload.
 * @param array       $building Building snapshot.
 * @param array       $history Building ledger events in sequence.
 * @param string|null $today Effective Gregorian date.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_tenancy_change( $p, $building, $history, $today = null ) {
	$today = $today ?? ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'Y-m-d' );
	$unit  = $p['unit'] ?? '';
	$role  = $p['role'] ?? '';
	if ( ! in_array( $unit, array_column( $building['units'] ?? array(), 'id' ), true ) || ! in_array( $role, array( 'owner', 'resident' ), true ) ) {
		return ideal_fail( 'واحد یا نقش نامعتبر است.' );
	}
	if ( ! is_string( $p['member'] ?? '' ) ) {
		return ideal_fail( 'شماره موبایل نامعتبر است.' );
	}
	$phone = ( $p['member'] ?? '' ) === '' ? '' : ideal_phone( $p['member'] );
	if ( ( $p['member'] ?? '' ) !== '' && ! $phone ) {
		return ideal_fail( 'شماره موبایل نامعتبر است.' );
	}
	$periods = $building['tenancies'][ $unit ][ $role ] ?? array();
	foreach ( $building['tenancies'] ?? array() as $accounts ) {
		foreach ( $accounts as $previous ) {
			foreach ( $previous as $period ) {
				if ( $period['id'] === $p['id'] ) {
					return ideal_fail( 'شناسه دوره تکراری است.', 409 );
				}
			}
		}
	}
	$current = ideal_tenancy_current( $building, $unit, $role );
	if ( $current && ( $current['start'] >= $today || ( $phone && ( 'app:' . $phone ) === $current['member'] ) ) ) {
		return ideal_fail( 'دوره جاری از امروز شروع شده یا همان شخص انتخاب شده است.', 409 );
	}
	if ( ! $current && ! $phone ) {
		return ideal_fail( 'دوره فعالی برای پایان وجود ندارد.', 409 );
	}
	if ( ! ideal_tenancy_transition_allowed( $history, $unit, $role, $today ) ) {
		return ideal_fail( 'ابتدا اجاره، بستانکاری اجاره و رزروهای در انتظار را تعیین تکلیف کنید.', 409 );
	}
	foreach ( $periods as &$period ) {
		if ( empty( $period['end'] ) ) {
			$period['end'] = $today;
		}
	}
	unset( $period );
	foreach ( $building['members'] ?? array() as $member => $units ) {
		$roles = array_values( array_diff( $units[ $unit ] ?? array(), array( $role ) ) );
		if ( $roles ) {
			$building['members'][ $member ][ $unit ] = $roles;
		} else {
			unset( $building['members'][ $member ][ $unit ] );
		}
		unset( $building['invites'][ $member ][ $unit ][ $role ] );
		if ( empty( $building['members'][ $member ] ) ) {
			unset( $building['members'][ $member ] );
		}
	}
	$invite = '';
	if ( $phone ) {
		$member                                    = 'app:' . $phone;
		$periods[]                                 = array(
			'id'     => $p['id'],
			'member' => $member,
			'start'  => $today,
			'end'    => '',
		);
		$building['members'][ $member ][ $unit ][] = $role;
		// Always require explicit acceptance of a newly assigned period, even for an existing account.
		$token = bin2hex( random_bytes( 32 ) );
		$building['invites'][ $member ][ $unit ][ $role ] = array(
			'hash'    => hash( 'sha256', $token ),
			'expires' => time() + 2 * DAY_IN_SECONDS,
		);
		$invite = home_url( '/?ideal_app=1' ) . '#invite=' . $building['id'] . '.' . $unit . '.' . $role . '.' . $token;
	}
	$building['tenancies'][ $unit ][ $role ] = $periods;
	return array(
		'building' => $building,
		'invite'   => $invite,
	);
}
