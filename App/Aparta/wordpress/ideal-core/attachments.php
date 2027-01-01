<?php
/**
 * Apartano attachments module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/tenancies.php';

/**
 * Return the private image table name.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_attachment_table() {
	global $wpdb;
	return $wpdb->prefix . 'ideal_private_images';
}

/**
 * Install the private attachment schema.
 *
 * @return void
 */
function ideal_attachment_install() {
	if ( get_option( 'ideal_private_images_schema' ) === '1' ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = ideal_attachment_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE $table (
        building char(36) NOT NULL,
        id char(36) NOT NULL,
        image longtext NOT NULL,
        PRIMARY KEY  (building,id)
    ) ENGINE=InnoDB $charset;"
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect the live schema during plugin installation/upgrade before recording the schema version.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
		update_option( 'ideal_private_images_schema', '1', false );
	}
}

/**
 * Decode allowed raster images and re-encode bounded WebP without metadata.
 *
 * @param mixed $raw Encoded image input.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_attachment_webp( $raw ) {
	if ( ! is_string( $raw ) || strlen( $raw ) > 2800000 ) {
		return ideal_fail( 'حجم تصویر بیش از ۲ مگابایت است.', 413 );
	}
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode bounded binary raster input; never evaluate or execute it.
	$bytes = base64_decode( $raw, true );
	if ( false === $bytes || strlen( $bytes ) > 2097152 ) {
		return ideal_fail( 'تصویر نامعتبر است.' );
	}
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Handle only expected decoder warnings for untrusted image data; restore the previous handler in finally.
	set_error_handler(
		static function () {
			return true;
		},
		E_WARNING | E_NOTICE
	);
	try {
		$info = getimagesizefromstring( $bytes );
	} finally {
		restore_error_handler();
	}
	if ( ! $info || ! in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) || $info[0] < 1 || $info[1] < 1 || $info[0] > 5000 || $info[1] > 5000 || $info[0] * $info[1] > 12000000 ) {
		return ideal_fail( 'فقط تصویر JPEG، PNG یا WebP با ابعاد مجاز پذیرفته می‌شود.' );
	}
	if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagewebp' ) || ! function_exists( 'imagescale' ) ) {
		return ideal_fail( 'تبدیل WebP در سرور فعال نیست.', 503 );
	}
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Handle only expected decoder warnings for untrusted image data; restore the previous handler in finally.
	set_error_handler(
		static function () {
			return true;
		},
		E_WARNING | E_NOTICE
	);
	try {
		$image = imagecreatefromstring( $bytes );
	} finally {
		restore_error_handler();
	}
	if ( ! $image ) {
		return ideal_fail( 'خواندن تصویر ناموفق بود.' );
	}
	try {
		$scale = min( 1, 1600 / max( $info[0], $info[1] ) );
		if ( $scale < 1 ) {
			$scaled = imagescale( $image, max( 1, (int) round( $info[0] * $scale ) ), max( 1, (int) round( $info[1] * $scale ) ) );
			if ( ! $scaled ) {
				return ideal_fail( 'تغییر اندازه تصویر ناموفق بود.' );
			}
			imagedestroy( $image );
			$image = $scaled;
		}
		if ( ! imageistruecolor( $image ) ) {
			imagepalettetotruecolor( $image );
		}
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		ob_start();
		try {
			$ok   = imagewebp( $image, null, 80 );
			$webp = ob_get_contents();
		} finally {
			ob_end_clean();}
		if ( ! $ok || ! is_string( $webp ) || strlen( $webp ) > 2097152 || substr( $webp, 0, 4 ) !== 'RIFF' || substr( $webp, 8, 4 ) !== 'WEBP' ) {
			return ideal_fail( 'تبدیل تصویر ناموفق بود.' );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Store verified WebP binary as a private image payload.
		return base64_encode( $webp );
	} finally {
		imagedestroy( $image );}
}

/**
 * Authorize access to a private attachment.
 *
 * @param array $source Source ledger record.
 * @param array $roles Authorized unit roles.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 * @param array $building Building snapshot.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_attachment_allowed( $source, $roles, $actor, $manager, $building = array() ) {
	if ( ! in_array( $source['type'] ?? '', array( 'repair', 'receipt_submit', 'expense', 'purchase_doc', 'advance_deposit' ), true ) || empty( $source['has_image'] ) ) {
		return false;
	}
	if ( $manager ) {
		return true;
	}
	if ( in_array( $source['type'], array( 'expense', 'purchase_doc', 'advance_deposit' ), true ) ) {
		return false;
	}
	if ( ( $source['actor'] ?? null ) !== $actor ) {
		return false;
	}
	$unit_roles = $roles[ $source['unit'] ?? '' ] ?? array();
	return 'repair' === $source['type'] ? ! empty( $unit_roles ) : ideal_tenancy_owns( $building, $source, $actor, $roles );
}

/**
 * Project payment declarations and their review status.
 *
 * @param array $history Building ledger events in sequence.
 * @param array $roles Authorized unit roles.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 * @param array $building Building snapshot.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_receipt_view( $history, $roles, $actor, $manager, $building = array() ) {
	$items = array();
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'receipt_submit' && ideal_attachment_allowed( $e, $roles, $actor, $manager, $building ) ) {
			$items[ $e['id'] ] = array_intersect_key( $e, array_flip( array( 'id', 'target', 'unit', 'role', 'amount', 'reference', 'at', 'has_image' ) ) ) + array( 'status' => 'pending' );
		}
		if ( in_array( $e['type'] ?? '', array( 'receipt_reject', 'payment' ), true ) && isset( $e['receipt_id'], $items[ $e['receipt_id'] ] ) ) {
			$items[ $e['receipt_id'] ]['status'] = 'payment' === $e['type'] ? 'approved' : 'rejected';
			if ( 'payment' === $e['type'] ) {
				$items[ $e['receipt_id'] ]['payment'] = $e['id'];
			}
		}
	}
	$reversed = array();
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'financial_reverse' && 'payment' === $e['source_type'] ) {
			$reversed[ $e['reverses'] ] = true;
		}
	}
	foreach ( $items as &$item ) {
		if ( isset( $item['payment'], $reversed[ $item['payment'] ] ) ) {
			$item['status'] = 'reversed';
		}
	}
	unset( $item );
	return array_values( $items );
}

/**
 * Validate a payment declaration or its review.
 *
 * @param array $p Validated operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 * @param array $roles Authorized unit roles.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_receipt_entry( $p, $building, $history, $actor, $manager, $roles ) {
	$type   = $p['type'] ?? '';
	$by_id  = array_column( $history, null, 'id' );
	$target = $p['target'] ?? '';
	if ( 'receipt_submit' === $type ) {
		$invoice = $by_id[ $target ] ?? array();
		if ( ( $invoice['type'] ?? '' ) !== 'invoice' || ( ! $manager && ! ideal_tenancy_owns( $building, $invoice, $actor, $roles ) ) ) {
			return ideal_fail( 'دسترسی به صورتحساب ندارید.', 403 );
		}
		$amount    = $p['amount'] ?? null;
		$reference = strtr(
			sanitize_text_field( $p['reference'] ?? '' ),
			array_combine(
				preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ),
				str_split( '01234567890123456789' )
			)
		);
		if ( ! is_int( $amount ) || $amount < 1 || $amount > ideal_notice_debt( $history, $invoice ) || '' === $reference || empty( $p['image'] ) ) {
			return ideal_fail( 'مبلغ، شماره رهگیری یا تصویر معتبر لازم است.' );
		}
		foreach ( $history as $e ) {
			if ( in_array( $e['type'] ?? '', array( 'receipt_submit', 'payment' ), true ) && ( $e['reference'] ?? '' ) === $reference ) {
				return ideal_fail( 'شماره رهگیری قبلاً ثبت شده است.', 409 );
			}
		}
		return array(
			'id'        => $p['id'],
			'type'      => $type,
			'target'    => $target,
			'unit'      => $invoice['unit'],
			'role'      => $invoice['role'],
			'tenancy'   => $invoice['tenancy'] ?? '',
			'amount'    => $amount,
			'reference' => $reference,
			'has_image' => true,
			'actor'     => $actor,
			'at'        => gmdate( 'c' ),
			'number'    => count( $history ) + 1,
		);
	}
	if ( ! $manager ) {
		return ideal_fail( 'فقط مدیر می‌تواند رسید را بررسی کند.', 403 );
	}
	$receipt = $by_id[ $target ] ?? array();
	if ( ( $receipt['type'] ?? '' ) !== 'receipt_submit' ) {
		return ideal_fail( 'رسید پیدا نشد.', 404 );
	}
	foreach ( $history as $e ) {
		if ( ( $e['receipt_id'] ?? '' ) === $target ) {
			return ideal_fail( 'رسید قبلاً بررسی شده است.', 409 );
		}
	}
	if ( 'receipt_reject' === $type ) {
		return array(
			'id'         => $p['id'],
			'type'       => $type,
			'receipt_id' => $target,
			'actor'      => $actor,
			'at'         => gmdate( 'c' ),
			'number'     => count( $history ) + 1,
		);
	}
	if ( 'receipt_approve' !== $type ) {
		return ideal_fail( 'عملیات نامعتبر است.' );
	}
	// Exclude only the receipt's own reserved reference from the existing payment validation.
	$filtered = array_values(
		array_filter(
			$history,
			static function ( $e ) use ( $target ) {
				return $e['id'] !== $target;
			}
		)
	);
	$entry    = ideal_entry(
		array(
			'id'        => $p['id'],
			'type'      => 'payment',
			'target'    => $receipt['target'],
			'amount'    => $receipt['amount'],
			'reference' => $receipt['reference'],
			'method'    => 'bank',
			'fund'      => $p['fund'] ?? 'default',
		),
		$building,
		$filtered,
		$actor
	);
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	$entry['number']     = count( $history ) + 1;
	$entry['receipt_id'] = $target;
	return $entry;
}
