<?php
/**
 * Block management and isolated petty cash.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Find the block currently assigned to an authenticated app account.
 *
 * @param array $building Building snapshot.
 * @param mixed $actor Authenticated account.
 *
 * @return array|null Assigned block.
 */
function ideal_block_scope( $building, $actor ) {
	foreach ( $building['blocks'] ?? array() as $block ) {
		if ( '' !== ( $block['manager'] ?? '' ) && 'app:' . $block['manager'] === $actor ) {
			return $block;
		}
	}
	return null;
}

/**
 * Return units in the registered block, using the manager-maintained label.
 *
 * @param array $building Building snapshot.
 * @param array $block Registered block.
 *
 * @return array Scoped units.
 */
function ideal_block_units( $building, $block ) {
	return array_values(
		array_filter(
			$building['units'],
			static function ( $unit ) use ( $block ) {
				return ( $unit['block'] ?? '' ) === $block['name'];
			}
		)
	);
}

/**
 * Explicitly project only records needed by this block manager.
 *
 * @param array  $building Building snapshot.
 * @param array  $history Ordered ledger.
 * @param array  $block Registered block.
 * @param array  $roles Available roles.
 * @param string $role Selected role.
 *
 * @return mixed Authorized projection or error.
 */
function ideal_block_view( $building, $history, $block, $roles, $role ) {
	$funds = ideal_fund_state( $history );
	if ( is_wp_error( $funds ) || ! isset( $funds[ $block['id'] ] ) ) {
		return ideal_fail( 'گردش تنخواه نامعتبر است.', 500 );
	}
	$units    = array_map(
		static function ( $unit ) {
			return array_intersect_key( $unit, array_flip( array( 'id', 'number', 'area', 'block', 'floor' ) ) );
		},
		ideal_block_units( $building, $block )
	);
	$unit_ids = array_column( $units, 'id' );
	$invoices = array();
	$events   = array();
	foreach ( $history as $entry ) {
		if ( 'invoice' === $entry['type'] && in_array( $entry['unit'] ?? '', $unit_ids, true ) ) {
			$invoice        = array_intersect_key( $entry, array_flip( array( 'id', 'unit', 'title', 'role', 'amount', 'at' ) ) );
			$invoice['due'] = ideal_invoice_balance( $history, $entry )['due'];
			$invoices[]     = $invoice;
		}
		$entry_block = $entry['block_id'] ?? '';
		if ( $block['id'] === $entry_block && in_array( $entry['block_action'] ?? '', array( 'block_payment', 'block_expense', 'block_topup', 'block_topup_request' ), true ) ) {
			$events[] = array_intersect_key( $entry, array_flip( array( 'id', 'type', 'title', 'amount', 'number', 'at', 'target', 'method', 'reference', 'fund', 'from', 'to', 'has_image', 'block_id', 'block_action' ) ) );
		}
	}
	return array(
		'id'             => $building['id'],
		'name'           => $building['name'],
		'canManage'      => false,
		'view_roles'     => $roles,
		'view_role'      => $role,
		'block_scope'    => array(
			'id'      => $block['id'],
			'name'    => $block['name'],
			'balance' => $funds[ $block['id'] ]['balance'],
		),
		'block_invoices' => $invoices,
		'units'          => $units,
		'events'         => $events,
		'plan'           => array( 'read_only' => ideal_plan_summary( $building )['read_only'] ),
	);
}

/**
 * Execute a block operation inside the caller's locked building transaction.
 *
 * @param array  $p Operation payload.
 * @param array  $building Locked building snapshot, updated by reference.
 * @param array  $history Ordered ledger.
 * @param mixed  $actor Authenticated account.
 * @param bool   $manager Building manager permission.
 * @param bool   $primary Primary manager permission.
 * @param string $view_role Selected role.
 *
 * @return mixed Ledger entry or error.
 */
function ideal_block_command( $p, &$building, $history, $actor, $manager, $primary, $view_role ) {
	$op = $p['type'];
	foreach ( $history as $old ) {
		if ( $old['id'] === $p['id'] ) {
			return ideal_fail( 'درخواست قبلاً ثبت شده است.', 409 );
		}
	}
	$blocks = $building['blocks'] ?? array();
	$id     = $p['block_id'] ?? '';
	$block  = $blocks[ $id ] ?? null;
	$entry  = array(
		'id'     => $p['id'],
		'type'   => 'block_audit',
		'number' => count( $history ) + 1,
		'at'     => gmdate( 'c' ),
		'actor'  => $actor,
	);
	if ( 'block_register' === $op ) {
		if ( ! $primary ) {
			return ideal_fail( 'فقط مدیر اصلی ساختمان مجاز است.', 403 );
		}
		$name = trim( sanitize_text_field( $p['title'] ?? '' ) );
		if ( '' === $name || strlen( $name ) > 200 || in_array( $name, array_column( $blocks, 'name' ), true ) ) {
			return ideal_fail( 'نام بلوک نامعتبر یا تکراری است.', 409 );
		}
		$id    = $p['id'];
		$entry = ideal_cash_entry(
			array(
				'id'     => $id,
				'type'   => 'fund_create',
				'amount' => 0,
				'kind'   => 'cash',
				'title'  => 'تنخواه بلوک ' . $name,
			),
			$building,
			$history,
			$actor
		);
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$building['blocks'][ $id ] = array(
			'id'      => $id,
			'name'    => $name,
			'manager' => '',
		);
	} elseif ( 'block_assign' === $op ) {
		if ( ! $primary || ! $block ) {
			return ideal_fail( 'دسترسی ندارید.', 403 );
		}
		$raw   = $p['member'] ?? '';
		$phone = '' === $raw ? '' : ideal_phone( $raw );
		if ( '' !== $raw && ( ! $phone || ! get_option( 'ideal_account_' . $phone ) ) ) {
			return ideal_fail( 'ابتدا حساب مدیر بلوک ثبت شود.' );
		}
		foreach ( $blocks as $other ) {
			if ( $other['id'] !== $id && '' !== $phone && $other['manager'] === $phone ) {
				return ideal_fail( 'این حساب مدیر بلوک دیگری است.', 409 );
			}
		}
		$building['blocks'][ $id ]['manager'] = $phone;
		$entry['previous_manager']            = $block['manager'];
		$entry['manager']                     = $phone;
		$entry['title']                       = 'تغییر مدیر بلوک';
	} elseif ( 'block_topup' === $op ) {
		if ( ! $manager || ! $block ) {
			return ideal_fail( 'فقط مدیر ساختمان مجاز به شارژ تنخواه است.', 403 );
		}
		$entry = ideal_cash_entry(
			array(
				'id'     => $p['id'],
				'type'   => 'fund_transfer',
				'from'   => 'default',
				'to'     => $id,
				'amount' => $p['amount'] ?? null,
				'title'  => 'شارژ تنخواه بلوک ' . $block['name'],
			),
			$building,
			$history,
			$actor
		);
	} else {
		$scope = ideal_block_scope( $building, $actor );
		if ( 'block_manager' !== $view_role || ! $scope || $scope['id'] !== $id ) {
			return ideal_fail( 'دسترسی به بلوک ندارید.', 403 );
		}
		$amount = $p['amount'] ?? null;
		if ( ! is_int( $amount ) || $amount < 1 || $amount > 1000000000000 ) {
			return ideal_fail( 'مبلغ نامعتبر است.' );
		}
		if ( 'block_payment' === $op ) {
			$units   = array_column( ideal_block_units( $building, $scope ), 'id' );
			$allowed = false;
			$target  = $p['target'] ?? '';
			foreach ( $history as $invoice ) {
				if ( 'invoice' === $invoice['type'] && $invoice['id'] === $target && in_array( $invoice['unit'] ?? '', $units, true ) ) {
					$allowed = true;
					break;
				}
			}
			if ( ! $allowed || 'default' !== ( $p['fund'] ?? 'default' ) ) {
				return ideal_fail( 'دریافت فقط برای واحدهای بلوک و صندوق اصلی مجاز است.', 403 );
			}
			$entry = ideal_entry(
				array_replace(
					$p,
					array(
						'type' => 'payment',
						'fund' => 'default',
					)
				),
				$building,
				$history,
				$actor
			);
		} elseif ( 'block_expense' === $op ) {
			$fund = $p['fund'] ?? $id;
			if ( $id !== $fund ) {
				return ideal_fail( 'هزینه فقط از تنخواه بلوک مجاز است.', 403 );
			}
			// Negative balances are deliberately allowed for this petty cash fund.
			$entry = ideal_entry(
				array_replace(
					$p,
					array(
						'type' => 'expense',
						'fund' => $id,
					)
				),
				$building,
				$history,
				$actor
			);
		} elseif ( 'block_topup_request' === $op ) {
			$entry['amount'] = $amount;
			$entry['title']  = sanitize_text_field( $p['title'] ?? '' );
		} else {
			return ideal_fail( 'عملیات بلوک نامعتبر است.', 403 );
		}
	}
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	$entry['block_id']     = $id;
	$entry['block_action'] = $op;
	return $entry;
}
