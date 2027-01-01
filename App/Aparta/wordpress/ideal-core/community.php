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
		add_submenu_page( 'ideal-core', 'پشتیبان‌گیری', 'پشتیبان‌گیری', 'manage_options', 'ideal-backup', 'ideal_backup_page' );
		add_submenu_page( 'ideal-core', 'کاربران ساختمان‌ها', 'کاربران و نقش‌ها', 'manage_options', 'ideal-directory', 'ideal_directory_page' );
	},
	20
);

/**
 * Manage the external backup runner without exposing files or credentials.
 */
function ideal_backup_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$choices = array(
		'off'    => 'خاموش',
		'daily'  => 'روزانه',
		'weekly' => 'هفتگی',
	);
	$limits  = array( 3, 7, 14, 30 );
	$notice  = '';
	if ( isset( $_POST['ideal_backup_save'] ) ) {
		check_admin_referer( 'ideal_backup_policy' );
		$frequency = isset( $_POST['frequency'] ) && is_string( $_POST['frequency'] ) ? sanitize_key( wp_unslash( $_POST['frequency'] ) ) : '';
		$count     = isset( $_POST['keep'] ) && is_string( $_POST['keep'] ) ? sanitize_text_field( wp_unslash( $_POST['keep'] ) ) : '';
		if ( isset( $choices[ $frequency ] ) && in_array( (int) $count, $limits, true ) && (string) (int) $count === $count ) {
			$next = array(
				'frequency' => $frequency,
				'keep'      => (int) $count,
			);
			add_option( 'ideal_backup_status', array( 'heartbeat' => 0 ), '', false );
			update_option( 'ideal_backup_policy', $next, false );
			$notice = get_option( 'ideal_backup_policy' ) === $next ? 'تنظیمات ذخیره شد.' : 'ذخیره تنظیمات انجام نشد.';
		} else {
			$notice = 'دوره یا تعداد نسخه‌ها معتبر نیست.';
		}
	}
	$policy = get_option( 'ideal_backup_policy', array() );
	$status = get_option( 'ideal_backup_status', array() );
	$period = $policy['frequency'] ?? 'off';
	$last   = (int) ( $status['success'] ?? 0 );
	$seen   = (int) ( $status['heartbeat'] ?? 0 );
	$labels = array(
		'running' => 'در حال تهیه نسخه',
		'ok'      => 'فایل پشتیبان بررسی شد',
		'warning' => 'نسخه ساخته شد، وضعیت نگهداری را بررسی کنید',
		'error'   => 'تهیه نسخه ناموفق بود',
	);
	echo '<div class="wrap" dir="rtl"><h1>پشتیبان‌گیری پایگاه داده</h1>';
	if ( $notice ) {
		echo '<p role="status">' . esc_html( $notice ) . '</p>';
	}
	echo '<p>اجرای خودکار به نصب برنامه پشتیبان‌گیری و اجرای ساعتی آن در سرور نیاز دارد. فایل‌های سایت و تنظیمات محرمانه وردپرس باید جداگانه نگهداری شوند.</p>';
	if ( ! $seen || time() - $seen > 2 * HOUR_IN_SECONDS ) {
		echo '<p role="alert">در دو ساعت اخیر ارتباطی از برنامه پشتیبان‌گیری ثبت نشده است.</p>';
	}
	echo '<p>آخرین وضعیت اجرا · ' . esc_html( $labels[ $status['result'] ?? '' ] ?? 'هنوز اجرا نشده' ) . '</p>';
	$mirror = array(
		'verified' => 'نسخه رمزگذاری‌شده در مقصد دوم نوشته و بررسی شد.',
		'error'    => 'انتقال نسخه رمزگذاری‌شده ناموفق بود. نسخه‌های محلی حفظ شدند. تلاش بعدی پس از ۲۴ ساعت انجام می‌شود.',
		'pending'  => 'تهیه نسخه رمزگذاری‌شده در جریان است.',
		'off'      => 'مقصد دوم در اجرای اخیر فعال نبوده است.',
	);
	if ( isset( $mirror[ $status['mirror'] ?? '' ] ) ) {
		echo '<p>' . esc_html( $mirror[ $status['mirror'] ] ) . '</p>';
	}
	echo '<p>آخرین نسخه موفق به وقت تهران · ' . esc_html( $last ? ideal_membership_date_label( $last, true ) : 'ثبت نشده' ) . '</p>';
	if ( $last ) {
		echo '<p>حجم فایل · ' . esc_html( size_format( (int) ( $status['size'] ?? 0 ), 1 ) ) . '</p>';
	}
	if ( 'off' !== $period ) {
		$due = $last + ( 'daily' === $period ? DAY_IN_SECONDS : WEEK_IN_SECONDS );
		if ( 'error' === ( $status['mirror'] ?? '' ) ) {
			$due = max( $due, (int) ( $status['attempt'] ?? 0 ) + DAY_IN_SECONDS );
		}
		echo '<p>موعد بعدی · ' . esc_html( $due > time() ? ideal_membership_date_label( $due, true ) : 'در انتظار اجرای برنامه سرور' ) . '</p>';
	}
	echo '<form method="post">';
	wp_nonce_field( 'ideal_backup_policy' );
	echo '<label>دوره پشتیبان‌گیری <select name="frequency">';
	foreach ( $choices as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '" ' . selected( $period, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label> <label>تعداد نسخه‌های قابل نگهداری <select name="keep">';
	foreach ( $limits as $limit ) {
		echo '<option value="' . (int) $limit . '" ' . selected( $policy['keep'] ?? 7, $limit, false ) . '>' . (int) $limit . '</option>';
	}
	echo '</select></label><p>بعد از بررسی موفق فایل جدید، نسخه‌های قدیمی‌تر از تعداد انتخابی حذف می‌شوند. خاموش کردن زمان‌بندی فایل‌ها را حذف نمی‌کند.</p>';
	submit_button( 'ذخیره تنظیمات', 'primary', 'ideal_backup_save' );
	echo '</form></div>';
}

/**
 * List registered app accounts independently of their building assignments.
 *
 * @param int $page Current page.
 */
function ideal_directory_accounts( $page ) {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$prefix = 'ideal_account_';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read a bounded page of current registration keys only.
	$keys = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 51 OFFSET %d",
			$wpdb->esc_like( $prefix ) . '%',
			( $page - 1 ) * 50
		)
	);
	$url  = admin_url( 'admin.php?page=ideal-directory' );
	echo '<div class="wrap" dir="rtl"><h1>حساب‌های ثبت‌شده آپارتانو</h1>';
	echo '<a class="button" href="' . esc_url( $url ) . '">نقش‌ها به تفکیک ساختمان</a>';
	echo '<p>این فهرست شامل حساب‌های بدون نقش هم می‌شود. ثبت حساب به‌تنهایی دسترسی به ساختمان نمی‌دهد.</p>';
	if ( $wpdb->last_error ) {
		echo '<p>خواندن حساب‌ها ممکن نشد.</p></div>';
		return;
	}
	if ( ! $keys ) {
		echo '<p>حسابی در این صفحه نیست.</p>';
	}
	$keys_page = array_slice( $keys, 0, 50 );
	if ( function_exists( 'wp_prime_option_caches' ) ) {
		wp_prime_option_caches( $keys_page );
	}
	echo '<div style="overflow:auto" tabindex="0" role="region" aria-label="حساب‌ها"><table class="widefat striped" style="min-width:300px;overflow-wrap:anywhere"><thead><tr><th>نام</th><th>موبایل</th></tr></thead><tbody>';
	foreach ( $keys_page as $key ) {
		$phone   = ideal_phone( substr( $key, strlen( $prefix ) ) );
		$account = get_option( $key );
		if ( $phone && is_array( $account ) && is_string( $account['name'] ?? null ) ) {
			ideal_directory_row( array( $account['name'], $phone ) );
		}
	}
	echo '</tbody></table></div>';
	$url = add_query_arg( 'view', 'accounts', $url );
	if ( $page > 1 ) {
		echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1, $url ) ) . '">صفحه قبل</a> ';
	}
	if ( count( $keys ) > 50 ) {
		echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1, $url ) ) . '">صفحه بعد</a>';
	}
	echo '</div>';
}

/**
 * Render only known action labels, validated dates and building-specific actor aliases.
 *
 * @param array  $entry Stored event or private acknowledgment.
 * @param string $id    Building ID.
 * @param bool   $ack   Whether the actor is already a receipt key.
 */
function ideal_activity_row( $entry, $id, $ack ) {
	$labels = array(
		'units_bulk'           => 'ثبت گروهی واحدها',
		'poll_create'          => 'ایجاد نظرسنجی',
		'poll_vote'            => 'ثبت رأی',
		'poll_publish'         => 'انتشار نظرسنجی',
		'charge_issue'         => 'صدور شارژ',
		'collected_payment'    => 'دریافت وجه',
		'settlement'           => 'تسویه',
		'receipt_batch_issue'  => 'دریافت گروهی',
		'recurring_save'       => 'تنظیم سند دوره‌ای',
		'recurring_run'        => 'صدور سند دوره‌ای',
		'recurring_stop'       => 'توقف سند دوره‌ای',
		'invoice_adjust'       => 'اصلاح صورتحساب',
		'installment_save'     => 'تقسیط',
		'advance_deposit'      => 'ثبت پیش‌دریافت',
		'advance_apply'        => 'اعمال پیش‌دریافت',
		'repair_assign'        => 'ارجاع تعمیر',
		'staff_done'           => 'پایان کار',
		'guard_arrival'        => 'ثبت ورود',
		'notice_preference'    => 'تنظیم اعلان',
		'reminder_settings'    => 'تنظیم یادآوری خودکار',
		'debt_reminder'        => 'یادآوری بدهی',
		'message_send'         => 'ارسال پیام',
		'space_save'           => 'تنظیم مشاعات',
		'space_book'           => 'رزرو',
		'space_approve'        => 'تأیید رزرو',
		'space_reject'         => 'رد رزرو',
		'space_cancel'         => 'لغو رزرو',
		'budget_save'          => 'ثبت بودجه',
		'purchase_doc'         => 'سند خرید',
		'sale_doc'             => 'سند فروش',
		'equipment_create'     => 'ثبت تجهیزات',
		'equipment_service'    => 'سرویس تجهیزات',
		'meter_create'         => 'ثبت کنتور',
		'meter_read'           => 'قرائت کنتور',
		'meter_replace'        => 'تعویض کنتور',
		'rental_asset'         => 'ثبت دارایی اجاره‌ای',
		'rental_request'       => 'درخواست اجاره',
		'rental_approve'       => 'تأیید اجاره',
		'rental_reject'        => 'رد اجاره',
		'unit_payout'          => 'پرداخت به واحد',
		'announcement'         => 'اطلاعیه',
		'block_register'       => 'ثبت بلوک',
		'block_assign'         => 'تغییر مدیر بلوک',
		'block_payment'        => 'دریافت شارژ بلوک',
		'block_topup_request'  => 'درخواست تنخواه بلوک',
		'manager_grant'        => 'اعطای دسترسی مدیر همکار',
		'manager_revoke'       => 'لغو دسترسی مدیر همکار',
		'building_create'      => 'ایجاد ساختمان',
		'building_save'        => 'ویرایش ساختمان',
		'floor_save'           => 'تنظیم طبقه',
		'unit_save'            => 'تنظیم واحد',
		'unit_import'          => 'ورود گروهی واحدها',
		'membership'           => 'تغییر دسترسی',
		'tenancy_change'       => 'تغییر سکونت',
		'fund_create'          => 'ایجاد صندوق',
		'fund_transfer'        => 'انتقال بین صندوق‌ها',
		'fund_reconcile'       => 'تطبیق صندوق',
		'print_profile_save'   => 'تنظیم چاپ',
		'charge_settings_save' => 'تنظیم شارژ',
		'invoice'              => 'صدور صورتحساب',
		'receipt'              => 'ثبت دریافت',
		'receipt_submit'       => 'اعلام پرداخت',
		'receipt_approve'      => 'تأیید پرداخت',
		'receipt_reject'       => 'رد پرداخت',
		'check_create'         => 'ثبت چک',
		'check_clear'          => 'وصول چک',
		'check_return'         => 'برگشت چک',
		'block_expense'        => 'هزینه بلوک',
		'block_receipt'        => 'دریافت بلوک',
		'block_topup'          => 'شارژ تنخواه',
		'expense'              => 'هزینه',
		'income'               => 'درآمد',
		'payment'              => 'دریافت از واحد',
		'financial_reverse'    => 'سند معکوس مالی',
		'done'                 => 'پایان تعمیر',
		'reversal'             => 'سند معکوس',
		'repair'               => 'درخواست تعمیر',
		'notice'               => 'اطلاعیه',
		'rule'                 => 'قانون',
		'poll'                 => 'نظرسنجی',
		'vote'                 => 'رأی',
		'message'              => 'پیام',
		'message_read'         => 'مشاهده پیام',
		'notice_read'          => 'مشاهده اطلاعیه',
	);
	$type   = is_string( $entry['type'] ?? null ) ? $entry['type'] : '';
	$actor  = $entry['actor'] ?? null;
	$alias  = 'نامشخص';
	if ( ! $ack && is_string( $entry['block_action'] ?? null ) && str_starts_with( $entry['block_action'], 'block_' ) ) {
		$type = $entry['block_action'];
	}
	if ( ! $ack && ( is_int( $actor ) || ( is_string( $actor ) && ctype_digit( $actor ) ) ) ) {
		$actor = 'wp:' . $actor;
	}
	if ( is_string( $actor ) && '' !== $actor ) {
		$key   = $ack ? $actor : wp_hash( 'apartano-structure-actor:' . $actor );
		$alias = substr( wp_hash( 'apartano-audit:' . $id . ':' . $key ), 0, 12 );
	}
	$raw  = $entry['at'] ?? '';
	$time = is_string( $raw ) && preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:Z|[+-]\d\d:\d\d)$/D', $raw ) ? strtotime( $raw ) : false;
	$ref  = $entry['id'] ?? '';
	ideal_directory_row(
		array(
			$time ? ideal_membership_date_label( $time, true ) : 'زمان ثبت نشده',
			$labels[ $type ] ?? 'سایر عملیات',
			$alias,
			is_string( $ref ) && wp_is_uuid( $ref ) ? $ref : '—',
		)
	);
}

/**
 * Render one page of evicted acknowledgments without reading signatures.
 *
 * @param string $id     Authorized building.
 * @param int    $before Exclusive archive cursor.
 */
function ideal_directory_archive( $id, $before ) {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) || ! wp_is_uuid( $id ) ) {
		return;
	}
	$url = add_query_arg( 'activity', $id, admin_url( 'admin.php?page=ideal-directory' ) );
	echo '<h3>بایگانی تأییدیه‌ها</h3><a class="button" href="' . esc_url( $url ) . '">بازگشت به عملیات اخیر</a>';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seek on the building index, projecting only fields required by the admin history.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT seq,request_id AS id,operation AS type,recorded_at,actor_key FROM %i WHERE building=%s AND seq < %d ORDER BY seq DESC LIMIT 51', $wpdb->prefix . 'ideal_receipt_archive', $id, $before ? $before : PHP_INT_MAX ), ARRAY_A );
	if ( $wpdb->last_error ) {
		echo '<p>خواندن بایگانی ممکن نشد.</p>';
		return;
	}
	if ( ! $rows ) {
		echo '<p>تأییدیه قدیمی‌تری در بایگانی نیست.</p>';
		return;
	}
	echo '<div style="overflow:auto" tabindex="0" role="region" aria-label="بایگانی تأییدیه‌ها"><table class="widefat striped" style="min-width:610px;overflow-wrap:anywhere"><thead><tr><th>زمان تهران</th><th>عملیات</th><th>شناسه مستعار کاربر</th><th>شناسه سند</th></tr></thead><tbody>';
	foreach ( array_slice( $rows, 0, 50 ) as $row ) {
		$row['at']    = $row['recorded_at'];
		$row['actor'] = $row['actor_key'];
		ideal_activity_row( $row, $id, true );
	}
	echo '</tbody></table></div>';
	if ( count( $rows ) > 50 ) {
		echo '<a class="button" href="' . esc_url( add_query_arg( 'archive', $rows[49]['seq'], $url ) ) . '">تأییدیه‌های قدیمی‌تر</a>';
	}
}

/**
 * Read one building's recent acknowledgments and indexed event history.
 *
 * @param string   $id      Building ID.
 * @param int      $before  Exclusive event cursor, zero for newest.
 * @param int|null $archive Optional archive cursor.
 */
function ideal_directory_activity( $id, $before, $archive = null ) {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) || ! wp_is_uuid( $id ) ) {
		return;
	}
	[ $buildings, $events ] = ideal_tables();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current snapshot for the selected building only.
	$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s', $buildings, $id ) );

	$building = json_decode( $raw ?? '', true );
	$base     = admin_url( 'admin.php?page=ideal-directory' );
	$url      = add_query_arg( 'activity', $id, $base );
	echo '<div class="wrap" dir="rtl"><h1>تاریخچه عملیات ساختمان</h1><a class="button" href="' . esc_url( $base ) . '">بازگشت به فهرست</a>';
	if ( ! is_array( $building ) ) {
		echo '<p>ساختمان در دسترس نیست.</p></div>';
		return;
	}
	echo '<h2>' . esc_html( $building['name'] ?? '' ) . '</h2><p>شناسه کاربر فقط برای مقایسه در همین ساختمان است. یک عملیات ممکن است در هر دو جدول دیده شود.</p>';
	if ( null !== $archive ) {
		ideal_directory_archive( $id, $archive );
		echo '</div>';
		return;
	}
	echo '<a class="button" href="' . esc_url( add_query_arg( 'archive', 0, $url ) ) . '">بایگانی تأییدیه‌ها</a>';
	if ( ! $before && ! empty( $building['_structure_receipts'] ) ) {
		echo '<h3>تأییدیه‌های اخیر (حداکثر ۱۲۸ مورد)</h3><div style="overflow:auto" tabindex="0" role="region" aria-label="تأییدیه‌های اخیر"><table class="widefat striped" style="min-width:610px;overflow-wrap:anywhere"><thead><tr><th>زمان تهران</th><th>عملیات</th><th>شناسه مستعار کاربر</th><th>شناسه سند</th></tr></thead><tbody>';
		foreach ( array_reverse( $building['_structure_receipts'] ) as $receipt ) {
			ideal_activity_row( $receipt, $id, true );
		}
		echo '</tbody></table></div>';
	}
	if ( $before ) {
		echo '<a class="button" href="' . esc_url( $url ) . '">جدیدترین رویدادها</a>';
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Use the building_seq index and one lookahead event without loading the complete ledger.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT seq,payload FROM %i WHERE building=%s AND seq < %d ORDER BY seq DESC LIMIT 51', $events, $id, $before ? $before : PHP_INT_MAX ) );
	echo '<h3>دفتر رویدادها</h3>';
	if ( $wpdb->last_error ) {
		echo '<p>خواندن رویدادها ممکن نشد.</p>';
	} elseif ( ! $rows ) {
		echo '<p>رویدادی در این بخش ثبت نشده است.</p>';
	} else {
		echo '<div style="overflow:auto" tabindex="0" role="region" aria-label="دفتر رویدادها"><table class="widefat striped" style="min-width:610px;overflow-wrap:anywhere"><thead><tr><th>زمان تهران</th><th>عملیات</th><th>شناسه مستعار کاربر</th><th>شناسه سند</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, 50 ) as $row ) {
			ideal_activity_row( json_decode( $row->payload, true ) ?? array(), $id, false );
		}
		echo '</tbody></table></div>';
		if ( count( $rows ) > 50 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'before', $rows[49]->seq, $url ) ) . '">رویدادهای قدیمی‌تر</a>';
		}
	}
	echo '</div>';
}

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
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only building history.
	if ( isset( $_GET['activity'] ) && is_string( $_GET['activity'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Exclusive read cursor.
		$before = isset( $_GET['before'] ) && is_string( $_GET['before'] ) ? absint( wp_unslash( $_GET['before'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only archive cursor.
		$archive = isset( $_GET['archive'] ) && is_string( $_GET['archive'] ) ? absint( wp_unslash( $_GET['archive'] ) ) : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only building history.
		ideal_directory_activity( sanitize_text_field( wp_unslash( $_GET['activity'] ) ), $before, $archive );
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
	$page = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? min( 1000000, max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) ) : 1;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only account list.
	if ( isset( $_GET['view'] ) && 'accounts' === $_GET['view'] ) {
		ideal_directory_accounts( $page );
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read only the current administrator directory page and one lookahead row.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,snapshot FROM %i ORDER BY id LIMIT 11 OFFSET %d', $buildings, ( $page - 1 ) * 10 ) );
	echo '<div class="wrap" dir="rtl"><h1>کاربران و نقش‌های ساختمان</h1>';
	echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=ideal-directory&view=accounts' ) ) . '">همه حساب‌های ثبت‌شده</a>';
	if ( ! is_array( $rows ) ) {
		echo '<p>خواندن فهرست ممکن نشد.</p></div>';
		return;
	}
	if ( ! $rows ) {
		echo '<p>ساختمانی در این صفحه نیست.</p>';
	}
	foreach ( array_slice( $rows, 0, 10 ) as $row ) {
		$building = json_decode( $row->snapshot, true );
		if ( is_array( $building ) ) {
			$building['id'] = $row->id;
			ideal_directory_building( $building );
		}
	}
	$url = admin_url( 'admin.php?page=ideal-directory' );
	if ( $page > 1 ) {
		echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1, $url ) ) . '">صفحه قبل</a> ';
	}
	if ( count( $rows ) > 10 ) {
		echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1, $url ) ) . '">صفحه بعد</a>';
	}
	echo '</div>';
}

/**
 * Render escaped directory cells without exposing the source snapshot.
 *
 * @param array $cells Values to display.
 */
function ideal_directory_row( $cells ) {
	echo '<tr>';
	foreach ( $cells as $value ) {
		echo '<td>' . esc_html( (string) $value ) . '</td>';
	}
	echo '</tr>';
}

/**
 * Show assignments and recorded transfers for one building.
 *
 * @param array $building Building snapshot.
 */
function ideal_directory_building( $building ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$numbers = array_column( $building['units'] ?? array(), 'number', 'id' );
	$labels  = array(
		'owner'      => 'مالک',
		'resident'   => 'ساکن / مستأجر',
		'accountant' => 'حسابدار',
		'guard'      => 'نگهبان',
		'technician' => 'تعمیرکار',
	);
	echo '<h2>' . esc_html( ( $building['name'] ?? '' ) . ' · ' . substr( $building['id'], 0, 8 ) ) . '</h2>';
	echo '<a class="button" href="' . esc_url( add_query_arg( 'activity', $building['id'], admin_url( 'admin.php?page=ideal-directory' ) ) ) . '">تاریخچه عملیات</a>';
	$primary = ideal_phone( $building['app_manager'] ?? null );
	if ( ! $primary ) {
		echo '<p>مدیر اصلی تعیین نشده است.</p>';
	}
	echo '<div style="overflow:auto" tabindex="0" role="region" aria-label="نقش‌ها"><table class="widefat striped" style="min-width:510px;overflow-wrap:anywhere"><thead><tr><th>موبایل</th><th>محدوده</th><th>نقش</th><th>وضعیت</th></tr></thead><tbody>';
	foreach ( array_unique( array_merge( array( $primary ), $building['additional_managers'] ?? array() ) ) as $phone ) {
		if ( ideal_phone( $phone ) && ideal_is_building_manager( $building, $phone ) ) {
			ideal_directory_row( array( $phone, 'کل ساختمان', $phone === $primary ? 'مدیر اصلی' : 'مدیر همکار', 'فعال' ) );
		}
	}
	foreach ( $building['blocks'] ?? array() as $block ) {
		$phone = ideal_phone( $block['manager'] ?? null );
		if ( $phone && ideal_block_scope( $building, 'app:' . $phone ) === $block ) {
			ideal_directory_row( array( $phone, $block['name'], 'مدیر بلوک', 'فعال' ) );
		}
	}
	foreach ( $building['members'] ?? array() as $member => $units ) {
		if ( ! is_string( $member ) || ! str_starts_with( $member, 'app:' ) ) {
			continue;
		}
		$phone = ideal_phone( substr( $member, 4 ) );
		if ( ! $phone ) {
			continue;
		}
		foreach ( $units as $unit => $roles ) {
			foreach ( $roles as $role ) {
				$personal = in_array( $role, array( 'owner', 'resident' ), true );
				if ( ! isset( $labels[ $role ] ) || ( $personal ? ! isset( $numbers[ $unit ] ) : $unit !== $building['id'] ) ) {
					continue;
				}
				$invites = $building['invites'][ $member ][ $unit ] ?? array();
				$status  = 'فعال';
				if ( array_key_exists( $role, $invites ) ) {
					$status = ( $invites[ $role ]['expires'] ?? 0 ) > time() ? 'در انتظار پذیرش' : 'دعوت منقضی شده';
				}
				ideal_directory_row( array( $phone, $personal ? 'واحد ' . $numbers[ $unit ] : 'کل ساختمان', $labels[ $role ], $status ) );
			}
		}
	}
	echo '</tbody></table></div>';
	if ( ! empty( $building['manager_history'] ) ) {
		echo '<h3>سابقه تغییر مدیر اصلی</h3><div style="overflow:auto" tabindex="0" role="region" aria-label="تغییر مدیر"><table class="widefat striped" style="min-width:510px;overflow-wrap:anywhere"><thead><tr><th>زمان تهران</th><th>مدیر قبلی</th><th>مدیر جدید</th><th>شناسه مدیر وردپرس</th></tr></thead><tbody>';
		foreach ( array_reverse( $building['manager_history'] ) as $change ) {
			$at = strtotime( $change['at'] ?? '' );
			ideal_directory_row(
				array(
					$at ? ideal_membership_date_label( $at, true ) : '—',
					ideal_phone( $change['previous'] ?? null ),
					ideal_phone( $change['next'] ?? null ),
					absint( $change['actor'] ?? 0 ),
				)
			);
		}
		echo '</tbody></table></div>';
	}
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
