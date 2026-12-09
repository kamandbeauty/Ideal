<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Private, read-only browser security overview; no remote export or secrets. */
final class WP_MCP_Security_Dashboard {
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );}
	public static function menu() {
		add_options_page( 'MCP Security Report', 'MCP گزارش امنیتی', 'manage_options', 'wp-mcp-security-dashboard', array( __CLASS__, 'page' ) );}
	private static function query( $name, $default = '' ) {
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? wp_unslash( $_GET[ $name ] ) : $default;
	}
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		nocache_headers();
		$days = (int) self::query( 'days', '7' );
		if ( ! in_array( $days, array( 1, 7, 30, 90 ), true ) ) {
			$days = 7;
		}
		$before  = absint( self::query( 'before', '0' ) );
		$uid     = absint( self::query( 'uid', '0' ) );
		$outcome = self::query( 'outcome', 'all' );
		if ( ! in_array( $outcome, array( 'all', 'success', 'failure', 'invalid' ), true ) ) {
			$outcome = 'all';
		}
		$tool = self::query( 'tool' );
		if ( ! preg_match( '/^[a-zA-Z0-9_]{0,96}$/D', $tool ) ) {
			$tool = '';
		}
		echo '<div class="wrap" dir="rtl"><h1>داشبورد امنیتی MCP</h1><p>وضعیت توقف: <strong>' . esc_html( WP_MCP_Security_Policy::stopped() ? 'متوقف' : 'فعال' ) . '</strong> | تأیید دومرحله‌ای عملیات حساس: <strong>' . esc_html( WP_MCP_Step_Up::enabled() ? 'الزامی' : 'اختیاری / غیرفعال' ) . '</strong></p>';
		echo '<p>این گزارش فقط رویدادهای ثبت‌شده در افزونه را نشان می‌دهد، نه همه تلاش‌های ورود و حملات سایت. امضای معتبر نبود حذف رکورد را اثبات نمی‌کند.</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'options-general.php' ) ) . '"><input type="hidden" name="page" value="wp-mcp-security-dashboard"><label>بازه <select name="days">';
		foreach ( array( 1, 7, 30, 90 ) as $n ) {
			echo '<option value="' . esc_attr( $n ) . '" ' . selected( $days, $n, false ) . '>' . esc_html( $n . ' روز' ) . '</option>';
		}
		echo '</select></label> <label>شناسه کاربر <input type="number" min="0" name="uid" value="' . esc_attr( $uid ) . '"></label> <label>ابزار <input name="tool" maxlength="96" value="' . esc_attr( $tool ) . '"></label> <label>نتیجه <select name="outcome">';
		foreach ( array(
			'all'     => 'همه',
			'success' => 'موفق',
			'failure' => 'ناموفق',
			'invalid' => 'امضای نامعتبر',
		) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $outcome, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <button class="button">فیلتر</button></form>';
		try {
			$report = WP_MCP_Audit_Log::dashboard_page( $before, $days, $uid, $outcome, $tool );} catch ( Throwable $e ) {
			echo '<p>گزارش در دسترس نیست؛ وضعیت دیتابیس را بررسی کنید.</p></div>';
			return;}
			$c = $report['counts'];
			echo '<h2>خلاصه همین صفحه (حداکثر ۲۰۰ رکورد بررسی‌شده)</h2><p>بررسی‌شده: ' . esc_html( $c['scanned'] ) . ' | موفق در بازه: ' . esc_html( $c['success'] ) . ' | ناموفق در بازه: ' . esc_html( $c['failure'] ) . ' | امضای نامعتبر: ' . esc_html( $c['invalid'] ) . '</p>';
			if ( $c['invalid'] ) {
				echo '<div class="notice notice-error inline"><p>هشدار: امضای یک یا چند رکورد قابل تأیید نیست. تغییر کلیدهای وردپرس یا تغییر داده را بررسی کنید. رکوردها را حذف نکنید.</p></div>';
			}
			echo '<p>فیلترها روی این صفحه اعمال می‌شوند؛ صفحه خالی به معنی نبود رویداد در کل بازه نیست. زمان‌ها UTC هستند.</p><table class="widefat striped"><thead><tr><th>شناسه</th><th>زمان UTC</th><th>کاربر</th><th>ابزار</th><th>نتیجه</th><th>امضا</th></tr></thead><tbody>';
			foreach ( $report['events'] as $r ) {
				echo '<tr><td>' . esc_html( $r['id'] ) . '</td><td dir="ltr">' . esc_html( $r['time'] ) . '</td><td>' . esc_html( $r['user_id'] ) . '</td><td dir="ltr">' . esc_html( $r['tool'] ) . '</td><td>' . esc_html( ! $r['verified'] ? 'نامطمئن' : ( $r['success'] ? 'موفق' : 'ناموفق' ) ) . '</td><td>' . esc_html( $r['verified'] ? 'معتبر' : 'نامعتبر' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( ! $report['events'] ) {
				echo '<p>رکورد مطابق فیلتر در این صفحه نیست.</p>';
			}
			if ( $report['next'] ) {
				$url = add_query_arg(
					array(
						'page'    => 'wp-mcp-security-dashboard',
						'before'  => $report['next'],
						'days'    => $days,
						'uid'     => $uid,
						'tool'    => $tool,
						'outcome' => $outcome,
					),
					admin_url( 'options-general.php' )
				);
				echo '<p><a class="button" href="' . esc_url( $url ) . '">رکوردهای قدیمی‌تر</a></p>';
			}
			echo '<h2>بررسی تنظیمات محلی</h2>';
			try {
				$health = WP_MCP_Security_Review::dispatch( 'wp_security_review', array() );
				echo '<table class="widefat striped"><thead><tr><th>کنترل</th><th>وضعیت</th><th>توضیح</th></tr></thead><tbody>';
				foreach ( $health['checks'] as $check ) {
					echo '<tr><td>' . esc_html( $check['check'] ) . '</td><td>' . esc_html( $check['state'] ) . '</td><td>' . esc_html( $check['note'] ) . '</td></tr>';
				}
				echo '</tbody></table><p>' . esc_html( $health['limitations'] ) . '</p>';
			} catch ( Throwable $e ) {
				echo '<p>بررسی تنظیمات در دسترس نیست.</p>';}
			echo '</div>';
	}
}
