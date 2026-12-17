<?php
/**
 * Manager-only bulk collection of existing charge invoices.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Normalize a bounded receipt import and prepare its append-only payments.
 *
 * Called only after the current building has been locked and authorization
 * checked. Preview is read-only; confirmation revalidates under the same lock.
 *
 * @param array $p Operation payload.
 * @param array $building Locked building snapshot.
 * @param array $history Current ordered ledger.
 * @param mixed $actor Authenticated actor.
 * @return mixed Quote, prepared entries or WP_Error.
 */
function ideal_receipt_batch_prepare( $p, $building, $history, $actor ) {
	$raw     = $p['rows'] ?? null;
	$fund    = $p['fund'] ?? '';
	$batch   = $p['id'];
	$is_post = 'receipt_batch_issue' === $p['type'];
	if ( ! is_array( $raw ) || ! $raw || count( $raw ) > 100 || ! is_string( $fund ) ) {
		return ideal_fail( 'یک تا ۱۰۰ ردیف دریافت و صندوق معتبر لازم است.' );
	}
	$rows       = array();
	$targets    = array();
	$references = array();
	$digits     = array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) );
	foreach ( array_values( $raw ) as $i => $row ) {
		if ( ! is_array( $row ) ) {
			return ideal_fail( 'ردیف ' . ( $i + 1 ) . ': اطلاعات نامعتبر است.' );
		}
		$target    = $row['target'] ?? null;
		$amount    = $row['amount'] ?? null;
		$method    = $row['method'] ?? null;
		$reference = $row['reference'] ?? null;
		$title     = $row['title'] ?? '';
		if ( ! is_string( $target ) || ! wp_is_uuid( $target ) || ! is_int( $amount ) || $amount < 1 || $amount > 1000000000000
			|| ! in_array( $method, array( 'cash', 'bank' ), true ) || ! is_string( $reference ) || strlen( $reference ) > 400 || ! is_string( $title ) || strlen( $title ) > 640 ) {
			return ideal_fail( 'ردیف ' . ( $i + 1 ) . ': شناسه صورتحساب، مبلغ، روش یا شرح نامعتبر است.' );
		}
		$reference = strtr( sanitize_text_field( $reference ), $digits );
		if ( '' === $reference || isset( $references[ $reference ] ) || isset( $targets[ $target ] ) ) {
			return ideal_fail( 'ردیف ' . ( $i + 1 ) . ': شناسه یکتای دریافت الزامی است و صورتحساب یا رهگیری نباید تکراری باشد.', 409 );
		}
		$targets[ $target ]       = true;
		$references[ $reference ] = true;
		$rows[]                   = array(
			'target'    => $target,
			'amount'    => $amount,
			'method'    => $method,
			'reference' => $reference,
			'title'     => sanitize_text_field( $title ),
		);
	}

	// A lost response can be retried with the exact same batch ID and rows.
	$previous = array_values( array_filter( $history, static fn( $e ) => ( $e['receipt_batch_id'] ?? '' ) === $batch ) );
	if ( $previous ) {
		$matches = $is_post && count( $previous ) === count( $rows );
		foreach ( $previous as $i => $event ) {
			if ( ! $matches || 'payment' !== $event['type'] || $fund !== ( $event['fund'] ?? '' ) ) {
				$matches = false;
				break;
			}
			foreach ( $rows[ $i ] as $key => $value ) {
				if ( ( $event[ $key ] ?? null ) !== $value ) {
					$matches = false;
					break 2;
				}
			}
		}
		if ( ! $matches ) {
			return ideal_fail( 'این شناسهٔ بسته قبلاً ثبت شده است؛ دفتر دریافت‌ها را بررسی کنید.', 409 );
		}
		return array(
			'replay' => true,
			'count'  => count( $previous ),
			'total'  => array_sum( array_column( $previous, 'amount' ) ),
		);
	}
	foreach ( $history as $event ) {
		if ( $batch === $event['id'] || $batch === ( $event['batch_id'] ?? '' ) ) {
			return ideal_fail( 'شناسه بسته تکراری است.', 409 );
		}
	}
	$funds = ideal_fund_state( $history );
	if ( is_wp_error( $funds ) ) {
		return $funds;
	}
	if ( ! isset( $funds[ $fund ] ) ) {
		return ideal_fail( 'صندوق معتبر نیست.' );
	}
	$invoices = array_column( $history, null, 'id' );
	$units    = array_column( $building['units'], null, 'id' );
	$floors   = array_column( $building['floors'] ?? array(), null, 'id' );
	$quote    = array();
	$entries  = array();
	$total    = 0;
	foreach ( $rows as $i => $row ) {
		$invoice = $invoices[ $row['target'] ] ?? array();
		if ( 'invoice' !== ( $invoice['type'] ?? '' ) || ! isset( $units[ $invoice['unit'] ] ) ) {
			return ideal_fail( 'ردیف ' . ( $i + 1 ) . ': صورتحساب در این ساختمان پیدا نشد.' );
		}
		$due   = ideal_invoice_balance( $history, $invoice )['due'];
		$entry = ideal_entry(
			$row + array(
				'id'   => 0 === $i ? $batch : wp_generate_uuid4(),
				'type' => 'payment',
				'fund' => $fund,
			),
			$building,
			$history,
			$actor
		);
		if ( is_wp_error( $entry ) ) {
			$status = $entry->get_error_data()['status'] ?? 400;
			return ideal_fail( 'ردیف ' . ( $i + 1 ) . ': ' . $entry->get_error_message(), $status );
		}
		// Cash batches also need a unique external receipt ID; manual cash
		// receipts still use their existing behavior outside this operation.
		$entry['reference']        = $row['reference'];
		$entry['receipt_batch_id'] = $batch;
		$entries[]                 = $entry;
		$history[]                 = $entry;
		$unit                      = $units[ $invoice['unit'] ];
		$quote[]                   = $row + array(
			'number'      => $invoice['number'],
			'unit'        => (string) $unit['number'],
			'block'       => (string) ( $unit['block'] ?? '' ),
			'floor'       => (string) ( $floors[ $unit['floor'] ?? '' ]['name'] ?? '' ),
			'role'        => $invoice['role'],
			'tenancy'     => $invoice['tenancy'] ?? '',
			'invoice'     => $invoice['title'],
			'due_before'  => $due,
			'due_after'   => $due - $row['amount'],
		);

		$total += $row['amount'];
	}
	// Bind the confirmation to the exact fund, rows, labels and current due.
	$token = hash( 'sha256', (string) wp_json_encode( array( $building['id'], $batch, $fund, $funds[ $fund ]['title'], $quote ) ) );
	if ( $is_post && ( $p['receipt_token'] ?? '' ) !== $token ) {
		return ideal_fail( 'مانده یا اطلاعات پیش‌نمایش تغییر کرده است؛ دوباره پیش‌نمایش بگیرید.', 409 );
	}
	return array(
		'replay'  => false,
		'entries' => $entries,
		'quote'   => array(
			'rows'      => $quote,
			'count'     => count( $quote ),
			'total'     => $total,
			'fund_name' => $funds[ $fund ]['title'],
			'token'     => $token,
		),
	);
}
