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
			'status'     => 'awaiting_provider',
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
