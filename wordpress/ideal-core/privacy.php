<?php
/**
 * Private intake for Apartano account privacy requests.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Record a privacy request for the signed-in app account.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response|WP_Error Request result.
 */
function ideal_app_privacy_request( $request ) {
	$session = ideal_app_session();
	$phone   = $session ? ideal_phone( $session['phone'] ) : '';
	if ( ! $phone ) {
		return ideal_fail( 'برای ثبت درخواست وارد حساب خود شوید.', 401 );
	}
	if ( array( 'kind' => 'erasure' ) !== $request->get_json_params() ) {
		return ideal_fail( 'درخواست نامعتبر است.', 400 );
	}
	$key = 'ideal_privacy_request_' . hash( 'sha256', $phone );
	$row = array(
		'phone'     => $phone,
		'requested' => time(),
		'status'    => 'pending',
	);
	if ( ! add_option( $key, $row, '', false ) ) {
		$prior = get_option( $key );
		if ( ! is_array( $prior ) || ( $prior['phone'] ?? '' ) !== $phone ) {
			return ideal_fail( 'ثبت درخواست ممکن نشد؛ دوباره تلاش کنید.', 503 );
		}
		if ( 'pending' !== ( $prior['status'] ?? '' ) && ! update_option( $key, $row, false ) && get_option( $key ) !== $row ) {
			return ideal_fail( 'ثبت درخواست ممکن نشد؛ دوباره تلاش کنید.', 503 );
		}
	}
	return rest_ensure_response( array( 'saved' => true ) );
}

add_action(
	'admin_menu',
	static function () {
		add_management_page( 'درخواست‌های حریم خصوصی آپارتانو', 'حریم خصوصی آپارتانو', 'manage_options', 'ideal-privacy-requests', 'ideal_privacy_admin_page' );
	}
);

/**
 * Read the page number for the read-only, capability-protected privacy queue.
 *
 * @return int Positive page number whose SQL offset fits in an integer.
 */
function ideal_privacy_page_number() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This GET value only selects a page; no state changes.
	$page = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
	return max( 1, min( intdiv( PHP_INT_MAX, 50 ), $page ) );
}

/** Render the privacy request queue. */
function ideal_privacy_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Access denied.' ) );
	}
	global $wpdb;
	$page = ideal_privacy_page_number();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- List the current private request keys from the options table with a prepared prefix query; stale results would omit requests.
	$keys = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 51 OFFSET %d",
			$wpdb->esc_like( 'ideal_privacy_request_' ) . '%',
			( $page - 1 ) * 50
		)
	);
	echo '<div class="wrap"><h1>درخواست‌های حریم خصوصی آپارتانو</h1><p>قبل از اقدام، مالکیت حساب و تکلیف سوابق مشترک ساختمان را بررسی کنید. تغییر وضعیت، هیچ داده‌ای را حذف نمی‌کند.</p>';
	echo '<table class="widefat"><thead><tr><th>حساب</th><th>زمان درخواست</th><th>وضعیت</th><th>اقدام</th></tr></thead><tbody>';
	foreach ( array_slice( $keys, 0, 50 ) as $key ) {
		$row = get_option( $key );
		if ( ! is_array( $row ) || empty( $row['phone'] ) ) {
			continue;
		}
		echo '<tr><td dir="ltr">' . esc_html( $row['phone'] ) . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $row['requested'] ) ) . '</td>';
		if ( 'pending' !== $row['status'] ) {
			echo '<td>بررسی شد</td><td>—</td></tr>';
			continue;
		}
		echo '<td>در انتظار بررسی</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ideal_review_privacy_' . $key );
		echo '<input type="hidden" name="action" value="ideal_review_privacy"><input type="hidden" name="request_key" value="' . esc_attr( $key ) . '">';
		echo '<button class="button" type="submit">علامت‌گذاری به‌عنوان بررسی‌شده</button></form></td></tr>';
	}
	echo '</tbody></table>';
	$base = admin_url( 'tools.php?page=ideal-privacy-requests' );
	if ( $page > 1 ) {
		echo '<p><a href="' . esc_url( add_query_arg( 'paged', $page - 1, $base ) ) . '">صفحهٔ قبلی</a></p>';
	}
	if ( count( $keys ) > 50 ) {
		echo '<p><a href="' . esc_url( add_query_arg( 'paged', $page + 1, $base ) ) . '">صفحهٔ بعد</a></p>';
	}
	echo '</div>';
}

add_action(
	'admin_post_ideal_review_privacy',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.' ) );
		}
		$key = isset( $_POST['request_key'] ) && is_string( $_POST['request_key'] ) ? sanitize_text_field( wp_unslash( $_POST['request_key'] ) ) : '';
		if ( ! preg_match( '/^ideal_privacy_request_[a-f0-9]{64}$/D', $key ) ) {
			wp_die( 'درخواست نامعتبر است.' );
		}
		check_admin_referer( 'ideal_review_privacy_' . $key );
		$row = get_option( $key );
		if ( is_array( $row ) && 'pending' === ( $row['status'] ?? '' ) ) {
			$row['status'] = 'reviewed';
			update_option( $key, $row, false );
		}
		wp_safe_redirect( admin_url( 'tools.php?page=ideal-privacy-requests' ) );
		exit;
	}
);
