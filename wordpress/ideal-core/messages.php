<?php
/**
 * Apartano messages module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/tenancies.php';

/**
 * Derive a stable conversation identifier for a tenancy.
 *
 * @param string $unit Unit identifier.
 * @param string $role Account role.
 * @param string $member Member account identifier.
 * @param string $tenancy Occupancy period identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_message_key( $unit, $role, $member, $tenancy = '' ) {
	$identity = array( $unit, $role, $member );
	if ( '' !== $tenancy ) {
		$identity[] = $tenancy;
	}
	return hash( 'sha256', wp_json_encode( $identity ) );
}

/**
 * List active contacts authorized for private messaging.
 *
 * @param array $building Building snapshot.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_message_contacts( $building, $actor, $manager ) {
	$contacts = array();
	$units    = array_column( $building['units'] ?? array(), 'number', 'id' );
	$members  = $manager ? array_keys( $building['members'] ?? array() ) : array( $actor );
	foreach ( $members as $member ) {
		if ( ! is_string( $member ) || ! str_starts_with( $member, 'app:' ) ) {
			continue;
		}
		foreach ( ideal_active_roles( $building, $member ) as $unit => $roles ) {
			if ( ! array_key_exists( $unit, $units ) ) {
				continue;
			}
			foreach ( $roles as $role ) {
				if ( ! in_array( $role, array( 'owner', 'resident' ), true ) ) {
					continue;
				}
				$tenancy = ideal_tenancy_id( $building, $unit, $role );
				if ( ideal_tenancy_managed( $building, $unit, $role ) && ( ! $tenancy || ideal_tenancy_current( $building, $unit, $role )['member'] !== $member ) ) {
					continue;
				}
				$key              = ideal_message_key( $unit, $role, $member, $tenancy );
				$contacts[ $key ] = array(
					'id'      => $key,
					'unit'    => $unit,
					'role'    => $role,
					'member'  => $member,
					'tenancy' => $tenancy,
					'active'  => true,
				);
			}
		}
	}
	return $contacts;
}

/**
 * Reconstruct private conversations and read positions.
 *
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_message_threads( $building, $history, $actor, $manager ) {
	$threads = ideal_message_contacts( $building, $actor, $manager );
	foreach ( $threads as &$thread ) {
		$thread += array(
			'messages' => array(),
			'read'     => array(
				'manager' => 0,
				'member'  => 0,
			),
		);
	}
	unset( $thread );
	foreach ( $history as $index => $e ) {
		if ( ! in_array( $e['type'] ?? '', array( 'message_send', 'message_read' ), true ) ) {
			continue;
		}
		$key = $e['thread'] ?? '';
		if ( ! isset( $threads[ $key ] ) ) {
			// Managers may audit former members; revoked members never see old conversations.
			if ( ! $manager || 'message_send' !== $e['type'] ) {
				continue;
			}
			$threads[ $key ] = array(
				'id'       => $key,
				'unit'     => $e['unit'],
				'role'     => $e['role'],
				'member'   => $e['member'],
				'tenancy'  => $e['tenancy'] ?? '',
				'active'   => false,
				'messages' => array(),
				'read'     => array(
					'manager' => 0,
					'member'  => 0,
				),
			);
		}
		if ( 'message_send' === $e['type'] ) {
			$threads[ $key ]['messages'][] = array(
				'id'   => $e['id'],
				'body' => $e['body'],
				'side' => $e['side'],
				'at'   => $e['at'],
				'seq'  => $index + 1,
			);
		} else {
			$side                             = $e['side'];
			$threads[ $key ]['read'][ $side ] = max( $threads[ $key ]['read'][ $side ], $e['through'] );
		}
	}
	return $threads;
}

/**
 * Project messages visible to the requesting actor.
 *
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_message_view( $building, $history, $actor, $manager ) {
	$side   = $manager ? 'manager' : 'member';
	$result = array();
	foreach ( ideal_message_threads( $building, $history, $actor, $manager ) as $thread ) {
		$thread['unread'] = 0;
		foreach ( $thread['messages'] as $message ) {
			if ( $message['side'] !== $side && $message['seq'] > $thread['read'][ $side ] ) {
				++$thread['unread'];
			}
		}
		unset( $thread['read'] );
		if ( ! $manager ) {
			unset( $thread['member'] );
		} else {
			$thread['member'] = substr( $thread['member'], 4 );
		}
		$result[] = $thread;
	}
	return $result;
}

/**
 * Validate a private message or read marker.
 *
 * @param array $p Validated operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_message_entry( $p, $building, $history, $actor, $manager ) {
	$type = $p['type'] ?? '';
	$key  = $p['target'] ?? '';
	if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{64}$/D', $key ) ) {
		return ideal_fail( 'گفتگو نامعتبر است.' );
	}
	$threads = ideal_message_threads( $building, $history, $actor, $manager );
	$thread  = $threads[ $key ] ?? null;
	if ( ! $thread || ! $thread['active'] ) {
		return ideal_fail( 'دسترسی به گفتگو ندارید.', 403 );
	}
	$side  = $manager ? 'manager' : 'member';
	$entry = array(
		'id'     => $p['id'],
		'type'   => $type,
		'thread' => $key,
		'side'   => $side,
		'actor'  => $actor,
		'at'     => gmdate( 'c' ),
		'number' => count( $history ) + 1,
	);
	if ( 'message_send' === $type ) {
		$body = $p['body'] ?? null;
		if ( ! is_string( $body ) || strlen( $body ) > 12000 ) {
			return ideal_fail( 'متن پیام نامعتبر است.' );
		}
		$body = trim( sanitize_textarea_field( $body ) );
		if ( '' === $body ) {
			return ideal_fail( 'متن پیام را وارد کنید.' );
		}
		return $entry + array(
			'unit'    => $thread['unit'],
			'role'    => $thread['role'],
			'member'  => $thread['member'],
			'tenancy' => $thread['tenancy'] ?? '',
			'body'    => $body,
		);
	}
	if ( 'message_read' === $type ) {
		$through = 0;
		foreach ( $thread['messages'] as $message ) {
			if ( $message['side'] !== $side ) {
				$through = max( $through, $message['seq'] );
			}
		}
		if ( ! $through || $through <= $thread['read'][ $side ] ) {
			return ideal_fail( 'پیام خوانده‌نشده‌ای وجود ندارد.', 409 );
		}
		return $entry + array( 'through' => $through );
	}
	return ideal_fail( 'عملیات نامعتبر است.' );
}
