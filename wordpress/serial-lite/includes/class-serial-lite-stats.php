<?php
/**
 * Opt-in anonymous playback statistics.
 *
 * @package SerialLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Aggregate anonymous playback reports. No public read endpoint. */
final class Serial_Lite_Stats {
	const VERSION = '1';
	/**
	 * Return the site-specific statistics table name.
	 *
	 * @return string
	 */
	public static function table(): string {
		/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
		global $wpdb;
		return $wpdb->prefix . 'sl_play_sessions';}
	/**
	 * Register statistics hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'install' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_post_sl_stats_settings', array( self::class, 'settings' ) );
		add_action( 'sl_stats_cleanup', array( self::class, 'cleanup' ) );
	}
	/**
	 * Install the statistics schema and cleanup schedule.
	 *
	 * @return void
	 */
	public static function install(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( self::VERSION !== get_option( 'sl_stats_schema' ) ) {
			/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
			global $wpdb;
			$t       = self::table();
			$charset = $wpdb->get_charset_collate();
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta(
				"CREATE TABLE $t (
    session_id char(36) NOT NULL,
    app_id bigint unsigned NOT NULL,
    episode_id bigint unsigned NOT NULL,
    day date NOT NULL,
    started bigint unsigned NOT NULL,
    last_seq int NOT NULL DEFAULT -1,
    watch_ms bigint unsigned NOT NULL DEFAULT 0,
    errors int unsigned NOT NULL DEFAULT 0,
    fallbacks int unsigned NOT NULL DEFAULT 0,
    completed tinyint unsigned NOT NULL DEFAULT 0,
    PRIMARY KEY  (session_id),
    KEY app_day (app_id,day),
    KEY episode_day (episode_id,day)
   ) $charset;"
			);
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) === $t ) {
				update_option( 'sl_stats_schema', self::VERSION, false );
			}
		}
		if ( ! wp_next_scheduled( 'sl_stats_cleanup' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'sl_stats_cleanup' );
		}
	}
	/**
	 * Delete expired anonymous reports.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
		global $wpdb;
		$t = self::table();
		if ( self::VERSION === get_option( 'sl_stats_schema' ) ) {
			$wpdb->query( (string) $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $t, gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS ) ) );
		}}
	/**
	 * Register the opt-in anonymous reporting route.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			'serial-lite/v1',
			'/apps/(?P<slug>[a-zA-Z0-9_-]+)/stats',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'receive' ),
			)
		);}
	/**
	 * Create a REST error response.
	 *
	 * @param string $code code.
	 * @param int    $status status.
	 * @return WP_Error
	 */
	public static function error( string $code, int $status ): WP_Error {
		return new WP_Error( $code, $code, array( 'status' => $status ) );}
	/**
	 * Validate and record a bounded playback report.
	 *
	 * @param WP_REST_Request $r r.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function receive( WP_REST_Request $r ) {
		if ( ! get_option( 'sl_stats_enabled', false ) || self::VERSION !== get_option( 'sl_stats_schema' ) ) {
			return self::error( 'stats_disabled', 404 );
		}
		if ( strlen( $r->get_body() ?? '' ) > 2048 ) {
			return self::error( 'payload_too_large', 413 );
		}
		$j = $r->get_json_params();
		if ( ! is_array( $j ) ) {
			return self::error( 'invalid_payload', 400 );
		}
		$session = $j['session'] ?? '';
		if ( ! is_string( $session ) || ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $session ) ) {
			return self::error( 'invalid_session', 400 );
		}
		foreach ( array(
			'episode'   => array( 1, PHP_INT_MAX ),
			'seq'       => array( 0, 2400 ),
			'watch_ms'  => array( 0, 60000 ),
			'errors'    => array( 0, 10 ),
			'fallbacks' => array( 0, 10 ),
		) as $k => $bounds ) {
			if ( ! isset( $j[ $k ] ) || ! is_int( $j[ $k ] ) || $j[ $k ] < $bounds[0] || $j[ $k ] > $bounds[1] ) {
				return self::error( 'invalid_' . $k, 400 );
			}
		}
		if ( ! isset( $j['completed'] ) || ! is_bool( $j['completed'] ) ) {
			return self::error( 'invalid_completed', 400 );
		}
		// Best-effort abuse throttling; reverse proxy/WAF limits are recommended for production.
		$addr = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		if ( ! filter_var( $addr, FILTER_VALIDATE_IP ) ) {
			$addr = 'unknown';
		}$bucket  = 'sl_stats_rl_' . substr( hash_hmac( 'sha256', $addr . '|' . floor( time() / 60 ), wp_salt( 'nonce' ) ), 0, 32 );
		$previous = get_transient( $bucket );
		$n        = is_numeric( $previous ) ? (int) $previous : 0;
		if ( $n >= 180 ) {
			return self::error( 'rate_limited', 429 );
		}set_transient( $bucket, $n + 1, 90 );
		$slug = $r->get_param( 'slug' );
		if ( ! is_string( $slug ) ) {
			return self::error( 'episode_not_found', 404 );
		}
		$app = get_page_by_path( sanitize_title( $slug ), OBJECT, Serial_Lite::APP );
		$ep  = get_post( $j['episode'] );
		if ( ! $app || 'publish' !== $app->post_status || ! $ep || Serial_Lite::EP !== $ep->post_type || 'publish' !== $ep->post_status || (int) Serial_Lite::meta( $ep->ID, 'app' ) !== (int) $app->ID ) {
			return self::error( 'episode_not_found', 404 );
		}
		/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
		global $wpdb;
		$t   = self::table();
		$now = time();
		if ( 0 === $j['seq'] ) {
			if ( 0 !== $j['watch_ms'] || 0 !== $j['errors'] || 0 !== $j['fallbacks'] || $j['completed'] ) {
				return self::error( 'invalid_start', 400 );
			}
			$ok = $wpdb->query( (string) $wpdb->prepare( 'INSERT IGNORE INTO %i (session_id,app_id,episode_id,day,started,last_seq) VALUES (%s,%d,%d,%s,%d,0)', $t, $session, $app->ID, $ep->ID, gmdate( 'Y-m-d', $now ), $now ) );
		} else {
			// Atomic deduplication and monotonic sequence. Lost reports are intentionally not replayed.
			$ok = $wpdb->query( (string) $wpdb->prepare( 'UPDATE %i SET last_seq=%d,watch_ms=watch_ms+%d,errors=LEAST(errors+%d,100),fallbacks=LEAST(fallbacks+%d,100),completed=%d WHERE session_id=%s AND app_id=%d AND episode_id=%d AND last_seq < %d AND completed=0 AND started >= %d AND watch_ms+%d <= (%d-started+30)*1000', $t, $j['seq'], $j['watch_ms'], $j['errors'], $j['fallbacks'], $j['completed'] ? 1 : 0, $session, $app->ID, $ep->ID, $j['seq'], $now - 8 * HOUR_IN_SECONDS, $j['watch_ms'], $now ) );
		}
		if ( false === $ok ) {
			return self::error( 'database_error', 503 );
		}
		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
	/**
	 * Register the statistics administration page.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_submenu_page( 'sl-dashboard', 'آمار تماشا', 'آمار تماشا', 'manage_options', 'sl-stats', array( self::class, 'page' ) );}
	/**
	 * Persist authorized reporting preferences.
	 *
	 * @return void
	 */
	public static function settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}check_admin_referer( 'sl_stats_settings' );
		update_option( 'sl_stats_enabled', isset( $_POST['enabled'] ) ? 1 : 0, false );
		wp_safe_redirect( admin_url( 'admin.php?page=sl-stats' ) );
		exit;}
	/**
	 * Render administrator-only aggregated statistics.
	 *
	 * @return void
	 */
	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
		global $wpdb;
		$t    = self::table();
		$days = 7;
		$app  = 0;
		if ( isset( $_GET['sl_stats_nonce'] ) && is_string( $_GET['sl_stats_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['sl_stats_nonce'] ) ), 'sl_view_stats' ) ) {
			$days = isset( $_GET['days'] ) && is_string( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 7;
			$app  = isset( $_GET['app'] ) && is_string( $_GET['app'] ) ? absint( wp_unslash( $_GET['app'] ) ) : 0;
		}
		if ( ! in_array( $days, array( 1, 7, 30, 90 ), true ) ) {
			$days = 7;
		}
		if ( $app > 0 && Serial_Lite::APP !== get_post_type( $app ) ) {
			$app = 0;
		}
		$from = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		echo '<div class="wrap" dir="rtl"><h1>آمار تماشای سریال‌ها</h1><p>گزارش فقط برای مدیر سایت است. شمارش تلاش برای پخش و زمان گزارش‌شده توسط اپ؛ اعداد تقریبی و قابل دستکاری توسط کلاینت هستند. بدون حساب کاربری یا شناسه دستگاه؛ نگهداری ۹۰ روزه.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sl_stats_settings">';
		wp_nonce_field( 'sl_stats_settings' );
		echo '<label><input type="checkbox" name="enabled" ' . checked( get_option( 'sl_stats_enabled', false ), true, false ) . '> فعال کردن ارسال آمار ناشناس</label> <button class="button">ذخیره</button></form>';
		if ( self::VERSION !== get_option( 'sl_stats_schema' ) ) {
			echo '<p>جدول آمار آماده نیست.</p></div>';
			return;}
		echo '<form method="get" style="margin:15px 0"><input type="hidden" name="page" value="sl-stats">';
		wp_nonce_field( 'sl_view_stats', 'sl_stats_nonce', false );
		echo '<select name="app"><option value="0">همه سریال‌ها</option>';
		foreach ( get_posts(
			array(
				'post_type'   => Serial_Lite::APP,
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		) as $a ) {
			echo '<option value="' . esc_attr( $a->ID ) . '" ' . selected( $app, $a->ID, false ) . '>' . esc_html( $a->post_title ) . '</option>';
		}echo '</select> <select name="days">';
		foreach ( array( 1, 7, 30, 90 ) as $n ) {
			echo '<option value="' . esc_attr( $n ) . '" ' . selected( $days, $n, false ) . '>' . esc_html( $n ) . ' روز</option>';
		}echo '</select> <button class="button">نمایش</button></form>';
		$summary_key = 'sl_stats_summary_' . md5( $from . '|' . $app );
		$summary     = wp_using_ext_object_cache() ? wp_cache_get( $summary_key, 'serial_lite_stats' ) : get_transient( $summary_key );
		if ( ! is_array( $summary ) ) {
			$summary = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) attempts, COALESCE(SUM(completed),0) completed, COALESCE(SUM(watch_ms),0) watch_ms, COALESCE(SUM(errors),0) errors, COALESCE(SUM(fallbacks),0) fallbacks FROM %i WHERE day >= %s AND (%d = 0 OR app_id = %d)', $t, $from, $app, $app ), ARRAY_A );
			if ( is_array( $summary ) && '' === $wpdb->last_error ) {
				$summary = self::numeric_row( $summary );
				if ( wp_using_ext_object_cache() ) {
					wp_cache_set( $summary_key, $summary, 'serial_lite_stats', 30 );
				} else {
					set_transient( $summary_key, $summary, 30 );
				}
			}
		}
		if ( ! is_array( $summary ) ) {
			echo '<p>خطا در خواندن آمار.</p></div>';
			return;}
		$summary = self::numeric_row( $summary );
		echo '<p><strong>' . esc_html( 'دفعات شروع: ' . $summary['attempts'] . ' | پایان: ' . $summary['completed'] . ' | مجموع دقیقه: ' . round( $summary['watch_ms'] / 60000, 1 ) . ' | خطا: ' . $summary['errors'] . ' | لینک جایگزین: ' . $summary['fallbacks'] ) . '</strong></p>';
		$rows_key = 'sl_stats_rows_' . md5( $from . '|' . $app );
		$rows     = wp_using_ext_object_cache() ? wp_cache_get( $rows_key, 'serial_lite_stats' ) : get_transient( $rows_key );
		if ( ! is_array( $rows ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT app_id, episode_id, COUNT(*) attempts, SUM(completed) completed, SUM(watch_ms) watch_ms, SUM(errors) errors, SUM(fallbacks) fallbacks FROM %i WHERE day >= %s AND (%d = 0 OR app_id = %d) GROUP BY app_id, episode_id ORDER BY attempts DESC, episode_id ASC LIMIT 200', $t, $from, $app, $app ), ARRAY_A );
			if ( is_array( $rows ) && '' === $wpdb->last_error ) {
				if ( wp_using_ext_object_cache() ) {
					wp_cache_set( $rows_key, $rows, 'serial_lite_stats', 30 );
				} else {
					set_transient( $rows_key, $rows, 30 );
				}
			}
		}
		$rows = is_array( $rows ) ? $rows : array();
		echo '<h2>قسمت‌ها (۲۰۰ نتیجه اول)</h2><table class="widefat striped"><thead><tr><th>سریال / فصل / قسمت</th><th>شروع</th><th>پایان</th><th>دقیقه تماشا</th><th>میانگین دقیقه</th><th>خطا</th><th>جایگزین</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$r  = self::numeric_row( $r );
			$id = $r['episode_id'];
			echo '<tr><td>' . esc_html( get_the_title( (int) $r['app_id'] ) . ' / ' . Serial_Lite::meta( $id, 'season', 1 ) . ' / ' . Serial_Lite::meta( $id, 'number', 1 ) ) . '</td>';
			foreach ( array( $r['attempts'], $r['completed'], round( $r['watch_ms'] / 60000, 1 ), round( $r['watch_ms'] / 60000 / max( 1, $r['attempts'] ), 1 ), $r['errors'], $r['fallbacks'] ) as $v ) {
				echo '<td>' . esc_html( $v ) . '</td>';
			}echo '</tr>';}
		if ( ! $rows ) {
			echo '<tr><td colspan="7">هنوز آماری ثبت نشده است.</td></tr>';
		}echo '</tbody></table></div>';
	}
	/**
	 * Normalize numeric database results before displaying them.
	 *
	 * @param array<mixed> $row Aggregate query row.
	 * @return array{app_id:int,episode_id:int,attempts:int,completed:int,watch_ms:int,errors:int,fallbacks:int}
	 */
	private static function numeric_row( array $row ): array {
		$int = static function ( string $key ) use ( $row ): int {
			$value = $row[ $key ] ?? 0;
			return is_numeric( $value ) ? (int) $value : 0;
		};
		return array(
			'app_id'     => $int( 'app_id' ),
			'episode_id' => $int( 'episode_id' ),
			'attempts'   => $int( 'attempts' ),
			'completed'  => $int( 'completed' ),
			'watch_ms'   => $int( 'watch_ms' ),
			'errors'     => $int( 'errors' ),
			'fallbacks'  => $int( 'fallbacks' ),
		);
	}
}
