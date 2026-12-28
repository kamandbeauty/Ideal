<?php
/**
 * Apartano notifications module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/adjustments.php';

/**
 * Normalize the actor identifier for notification matching.
 *
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_notice_actor( $actor ) {
	return is_int( $actor ) || ctype_digit( (string) $actor ) ? 'wp:' . $actor : (string) $actor;
}

/**
 * Return the outstanding balance of an invoice.
 *
 * @param array $history Building ledger events in sequence.
 * @param array $invoice Invoice record.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_notice_debt( $history, $invoice ) {
	return ideal_invoice_balance( $history, $invoice )['due'];
}

/**
 * Derive notices visible to the requesting actor.
 *
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_notice_view( $building, $history, $actor, $manager ) {
	$roles    = $manager ? array() : ideal_active_roles( $building, $actor );
	$read     = array();
	$items    = array();
	$sources  = array_column( $history, null, 'id' );
	$identity = ideal_notice_actor( $actor );
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'notice_read' && $e['reader'] === $identity ) {
			$read[ $e['target'] ] = true;
		}
	}
	foreach ( $history as $e ) {
		$type   = $e['type'] ?? '';
		$title  = null;
		$target = '';
		$page   = 'home';
		$owns   = static function ( $source ) use ( $building, $actor, $roles ) {
			return ideal_tenancy_owns( $building, $source, $actor, $roles );
		};
		if ( ! $manager && 'invoice' === $type && $owns( $e ) ) {
			$title = 'صورتحساب جدید: ' . $e['title'];
			$page  = 'list';}
		if ( ! $manager && 'payment' === $type && isset( $sources[ $e['target'] ] ) && $owns( $sources[ $e['target'] ] ) ) {
			$title = 'دریافت ثبت شد';
			$page  = 'list';}
		if ( in_array( $type, array( 'announcement', 'rule' ), true ) ) {
			$title = $e['title'];
			$page  = 'community';}
		if ( $manager && in_array( $type, array( 'repair', 'rental_request', 'space_book' ), true ) ) {
			$title = array(
				'repair'         => 'درخواست تعمیر جدید',
				'rental_request' => 'درخواست اجاره جدید',
				'space_book'     => 'درخواست رزرو جدید',
			)[ $type ];
			$page  = array(
				'repair'         => 'repairs',
				'rental_request' => 'rentals',
				'space_book'     => 'spaces',
			)[ $type ];
		}
		if ( ! $manager && in_array( $type, array( 'done', 'rental_approve', 'rental_reject', 'space_approve', 'space_reject', 'space_cancel' ), true ) ) {
			$s = $sources[ $e['target'] ?? '' ] ?? array();
			if ( ( $s['actor'] ?? null ) === $actor && ( 'done' === $type ? ! empty( $roles[ $s['unit'] ?? '' ] ) : $owns( $s ) ) ) {
				$title = array(
					'done'           => 'تعمیر انجام شد',
					'rental_approve' => 'اجاره تأیید شد',
					'rental_reject'  => 'اجاره رد شد',
					'space_approve'  => 'رزرو تأیید شد',
					'space_reject'   => 'رزرو رد شد',
					'space_cancel'   => 'رزرو لغو شد',
				)[ $type ];
				$page  = 'done' === $type ? 'repairs' : ( str_starts_with( $type, 'rental_' ) ? 'rentals' : 'spaces' );
			}
		}
		if ( 'message_send' === $type ) {
			if ( ( $manager && 'member' === $e['side'] ) || ( ! $manager && 'manager' === $e['side'] && $e['member'] === $actor && $owns( $e ) ) ) {
				$title  = 'پیام خصوصی جدید';
				$page   = 'message_thread';
				$target = $e['thread'];
			}
		}
		if ( ! $manager && 'debt_reminder' === $type && $owns( $e ) ) {
			$title = 'یادآوری بدهی شارژ؛ مانده در زمان ارسال: ' . number_format( $e['amount'] ) . ' تومان';
			$page  = 'list';}
		if ( null !== $title ) {
			$items[] = array(
				'id'     => $e['id'],
				'title'  => $title,
				'at'     => $e['at'],
				'page'   => $page,
				'target' => $target,
				'read'   => isset( $read[ $e['id'] ] ),
			);
		}
	}
	return array_reverse( $items );
}

/**
 * Validate a notice read marker, preference or reminder.
 *
 * @param array $p Operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_notice_entry( $p, $building, $history, $actor, $manager ) {
	$type   = $p['type'] ?? '';
	$target = $p['target'] ?? '';
	$base   = array(
		'id'     => $p['id'],
		'type'   => $type,
		'number' => count( $history ) + 1,
		'at'     => gmdate( 'c' ),
		'actor'  => $actor,
		'target' => $target,
	);
	if ( 'notice_read' === $type ) {
		foreach ( ideal_notice_view( $building, $history, $actor, $manager ) as $notice ) {
			if ( $notice['id'] === $target && ! $notice['read'] ) {
				return $base + array( 'reader' => ideal_notice_actor( $actor ) );
			}
		}
		return ideal_fail( 'اعلان خوانده‌نشده در دسترس نیست.', 403 );
	}
	if ( 'notice_preference' === $type ) {
		if ( $manager || ! ideal_active_roles( $building, $actor ) || ! is_bool( $p['sms'] ?? null ) ) {
			return ideal_fail( 'تنظیم نامعتبر است.', 403 );
		}
		return $base + array( 'sms' => $p['sms'] );
	}
	if ( 'debt_reminder' !== $type || ! $manager ) {
		return ideal_fail( 'دسترسی ندارید.', 403 );
	}
	$invoice = null;
	foreach ( $history as $e ) {
		if ( ( $e['id'] ?? '' ) === $target && ( $e['type'] ?? '' ) === 'invoice' ) {
			$invoice = $e;
		}
	}
	if ( ! $invoice ) {
		return ideal_fail( 'صورتحساب پیدا نشد.', 404 );
	}
	$amount = ideal_notice_debt( $history, $invoice );
	if ( ! $amount ) {
		return ideal_fail( 'صورتحساب تسویه شده است.', 409 );
	}
	$day = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'Y-m-d' );
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'debt_reminder' && $e['target'] === $target && $e['day'] === $day ) {
			return ideal_fail( 'امروز برای این صورتحساب یادآوری ثبت شده است.', 409 );
		}
	}
	$entry = $base + array(
		'unit'    => $invoice['unit'],
		'role'    => $invoice['role'],
		'tenancy' => $invoice['tenancy'] ?? '',
		'amount'  => $amount,
		'day'     => $day,
	);
	if ( ( $p['sms'] ?? false ) === true ) {
		$recipients = array();
		foreach ( $building['members'] ?? array() as $member => $units ) {
			if ( ! str_starts_with( $member, 'app:' ) || ! ideal_notice_sms_consent( $history, $member ) ) {
				continue;
			}
			if ( ideal_tenancy_owns( $building, $invoice, $member, ideal_active_roles( $building, $member ) ) ) {
				$recipients[] = substr( $member, 4 );
			}
		}
		$entry['sms_outbox'] = array(
			'status'  => 'awaiting_provider',
			'recipients' => array_values( array_unique( $recipients ) ),
		);
	}
	return $entry;
}

/**
 * Return the latest SMS consent for an actor.
 *
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_notice_sms_consent( $history, $actor ) {
	$enabled = false;
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'notice_preference' && $e['actor'] === $actor ) {
			$enabled = $e['sms'];
		}
	}
	return $enabled;
}

/**
 * Summarize pending reminder delivery records.
 *
 * @param array $history Building ledger events in sequence.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_notice_outbox( $history ) {
	$items = array();
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'debt_reminder' && isset( $e['sms_outbox'] ) ) {
			$items[] = array(
				'id'      => $e['id'],
				'invoice' => $e['target'],
				'at'      => $e['at'],
				'count'   => count( $e['sms_outbox']['recipients'] ),
				'status'  => $e['sms_outbox']['status'],
			);
		}
	}
	return array_reverse( $items );
}

/**
 * Calculate at most twenty in-app reminders for open, currently assigned invoices.
 *
 * @param array             $building Locked snapshot.
 * @param array             $history  Current ledger.
 * @param DateTimeImmutable $now      Tehran clock.
 * @return array[]
 */
function ideal_due_reminders( $building, $history, $now ) {
	$days = $building['reminder_days'] ?? 0;
	if ( ! in_array( $days, array( 7, 14, 30 ), true ) ) {
		return array();
	}
	$day       = $now->format( 'Y-m-d' );
	$cutoff    = $now->modify( '-' . $days . ' days' )->format( 'Y-m-d' );
	$cooldown  = $now->modify( '-7 days' )->format( 'Y-m-d' );
	$latest    = array();
	$active    = array();
	$reminders = array();
	foreach ( $building['members'] ?? array() as $member => $units ) {
		if ( is_string( $member ) && str_starts_with( $member, 'app:' ) ) {
			$roles = ideal_active_roles( $building, $member );
			if ( $roles ) {
				$active[ $member ] = $roles;
			}
		}
	}
	foreach ( $history as $entry ) {
		if ( 'debt_reminder' === ( $entry['type'] ?? '' ) ) {
			$target            = $entry['target'];
			$latest[ $target ] = max( $latest[ $target ] ?? '', $entry['day'] ?? '' );
		}
	}
	foreach ( $history as $invoice ) {
		if ( 'invoice' !== ( $invoice['type'] ?? '' ) || empty( $invoice['at'] ) || ( $latest[ $invoice['id'] ] ?? '' ) > $cooldown ) {
			continue;
		}
		$issued = strtotime( $invoice['at'] );
		if ( ! $issued || wp_date( 'Y-m-d', $issued, $now->getTimezone() ) > $cutoff ) {
			continue;
		}
		$eligible = false;
		foreach ( $active as $member => $roles ) {
			if ( ideal_tenancy_owns( $building, $invoice, $member, $roles ) ) {
				$eligible = true;
				break;
			}
		}
		if ( ! $eligible ) {
			continue;
		}
		$amount = ideal_notice_debt( $history, $invoice );
		if ( $amount <= 0 ) {
			continue;
		}
		$reminders[] = array(
			'id'      => wp_generate_uuid4(),
			'type'    => 'debt_reminder',
			'number'  => count( $history ) + count( $reminders ) + 1,
			'at'      => $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' ),
			'actor'   => 'system:reminder',
			'target'  => $invoice['id'],
			'unit'    => $invoice['unit'],
			'role'    => $invoice['role'],
			'tenancy' => $invoice['tenancy'] ?? '',
			'amount'  => $amount,
			'day'     => $day,
		);
		if ( count( $reminders ) >= 20 ) {
			break;
		}
	}
	return $reminders;
}

/**
 * Run one building under the same row lock as ordinary financial writes.
 *
 * @param string                 $id  Building ID.
 * @param DateTimeImmutable|null $now Optional clock for disposable tests.
 * @return int Number of recorded notices, or -1 on failure.
 */
function ideal_reminder_run_building( $id, $now = null ) {
	global $wpdb;
	list( $buildings, $events ) = ideal_tables();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Use the live transaction and row lock shared with workspace writes.
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		return -1;
	}
	try {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read locked current policy and tenancy.
		$raw      = $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s FOR UPDATE', $buildings, $id ) );
		$building = json_decode( $raw ?? '', true );
		if ( $wpdb->last_error ) {
			return -1;
		}
		if ( ! is_array( $building ) || empty( $building['reminder_days'] ) || ideal_plan_summary( $building )['read_only'] ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Recompute balances under the building lock.
		$history = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $id ) ) );
		if ( $wpdb->last_error || is_wp_error( $history ) ) {
			return -1;
		}
		$entries = ideal_due_reminders( $building, $history, $now ?? new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) );
		foreach ( $entries as $entry ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert the private, in-app-only notice in the locked transaction.
			if ( 1 !== $wpdb->insert(
				$events,
				array(
					'building'  => $id,
					'request_id' => $entry['id'],
					'payload'   => wp_json_encode( $entry ),
				)
			) ) {
				return -1;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Commit the complete set of in-app reminders.
		return false === $wpdb->query( 'COMMIT' ) ? -1 : count( $entries );
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back an unsuccessful batch and release the lock.
		$wpdb->query( 'ROLLBACK' );
	}
}

add_action( 'ideal_due_reminders_tick', 'ideal_due_reminders_tick' );

/**
 * Process a bounded rotating batch of buildings each hour.
 */
function ideal_due_reminders_tick() {
	global $wpdb;
	list( $buildings ) = ideal_tables();
	$cursor = get_option( 'ideal_due_reminders_cursor', '' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Keyset pagination bounds the work of each scheduler invocation.
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id > %s ORDER BY id LIMIT 20', $buildings, $cursor ) );
	if ( $wpdb->last_error ) {
		return;
	}
	foreach ( $ids as $id ) {
		ideal_reminder_run_building( $id );
	}
	update_option( 'ideal_due_reminders_cursor', count( $ids ) < 20 ? '' : end( $ids ), false );
}

add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'ideal_due_reminders_tick' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'ideal_due_reminders_tick' );
		}
	}
);
