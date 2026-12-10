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
	const VERSION = '2';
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
	 * Return the daily archive table name.
	 *
	 * @return string
	 */
	private static function archive_table(): string {
		/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
		global $wpdb;
		return $wpdb->prefix . 'sl_play_daily';
	}

	/**
	 * Register statistics hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'maybe_upgrade' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_post_sl_stats_settings', array( self::class, 'settings' ) );
		add_action( 'sl_stats_cleanup', array( self::class, 'cleanup' ) );
	}
	/**
	 * Upgrade existing installations from an authorized administration request.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( current_user_can( 'manage_options' ) ) {
			self::install();
		}
	}

	/**
	 * Install the statistics schema and cleanup schedule.
	 *
	 * @return void
	 */
	public static function install(): void {
		if ( self::VERSION !== get_option( 'sl_stats_schema' ) ) {
			/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
			global $wpdb;
			$t       = self::table();
			$archive = self::archive_table();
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
   ) ENGINE=InnoDB $charset;"
			);
			dbDelta(
				"CREATE TABLE $archive (
					day date NOT NULL,
					app_id bigint unsigned NOT NULL,
					episode_id bigint unsigned NOT NULL,
					attempts bigint unsigned NOT NULL DEFAULT 0,
					completed bigint unsigned NOT NULL DEFAULT 0,
					watch_ms bigint unsigned NOT NULL DEFAULT 0,
					errors bigint unsigned NOT NULL DEFAULT 0,
					fallbacks bigint unsigned NOT NULL DEFAULT 0,
					PRIMARY KEY  (day,app_id,episode_id),
					KEY app_day (app_id,day),
					KEY episode_day (episode_id,day)
				) ENGINE=InnoDB $charset;"
			);
			if ( self::transactional_table( $t ) && self::transactional_table( $archive ) ) {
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
		if ( self::VERSION !== get_option( 'sl_stats_schema' ) ) {
			return;
		}
		$t = self::table();
		$a = self::archive_table();
		if ( ! self::transactional_table( $t ) || ! self::transactional_table( $a ) ) {
			return;
		}
		$cutoff = gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS );
		// Transfer at most seven expired days per run. Rows are immutable after eight hours.
		for ( $i = 0; $i < 7; ++$i ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Archive operations require direct, uncached access within the transaction.
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return;
			}
			$committed = false;
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Archive operations require direct, uncached access within the transaction.
				$day = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i WHERE day < %s', $t, $cutoff ) );
				if ( '' !== $wpdb->last_error ) {
					return;
				}
				if ( ! is_string( $day ) ) {
					break;
				}
				// Exact replacement is retry-safe; the archive and deletion commit together.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Archive operations require direct, uncached access within the transaction.
				$written = $wpdb->query( (string) $wpdb->prepare( 'INSERT INTO %i (day,app_id,episode_id,attempts,completed,watch_ms,errors,fallbacks) SELECT day,app_id,episode_id,COUNT(*),SUM(completed),SUM(watch_ms),SUM(errors),SUM(fallbacks) FROM %i WHERE day = %s GROUP BY day,app_id,episode_id ON DUPLICATE KEY UPDATE attempts=VALUES(attempts),completed=VALUES(completed),watch_ms=VALUES(watch_ms),errors=VALUES(errors),fallbacks=VALUES(fallbacks)', $a, $t, $day ) );
				if ( false === $written ) {
					return;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Archive operations require direct, uncached access within the transaction.
				$deleted = $wpdb->query( (string) $wpdb->prepare( 'DELETE FROM %i WHERE day = %s', $t, $day ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Archive operations require direct, uncached access within the transaction.
				if ( false === $deleted || false === $wpdb->query( 'COMMIT' ) ) {
					return;
				}
				$committed = true;
			} finally {
				if ( ! $committed ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Archive operations require direct, uncached access within the transaction.
					$wpdb->query( 'ROLLBACK' );
				}
			}
		}
		// Keep two years of anonymous aggregates; never remove unarchived sessions here.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Archive operations require direct, uncached access within the transaction.
		$wpdb->query( (string) $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $a, gmdate( 'Y-m-d', time() - 730 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Require a transactional storage engine before archive migration.
	 *
	 * @param string $table Site-specific table name.
	 * @return bool
	 */
	private static function transactional_table( string $table ): bool {
		/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check the live storage engine before starting an archive transaction.
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
		return is_string( $engine ) && 'innodb' === strtolower( $engine );
	}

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
		if ( ! get_option( 'sl_stats_enabled', false ) || ! in_array( get_option( 'sl_stats_schema' ), array( '1', self::VERSION ), true ) ) {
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
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Statistics ingestion requires an atomic write to the dedicated table.
			$ok = $wpdb->query( (string) $wpdb->prepare( 'INSERT IGNORE INTO %i (session_id,app_id,episode_id,day,started,last_seq) VALUES (%s,%d,%d,%s,%d,0)', $t, $session, $app->ID, $ep->ID, gmdate( 'Y-m-d', $now ), $now ) );
		} else {
			// Atomic deduplication and monotonic sequence. Lost reports are intentionally not replayed.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Statistics ingestion requires an atomic write to the dedicated table.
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
		$days    = 7;
		$app     = 0;
		$season  = 0;
		$episode = 0;
		if ( isset( $_GET['sl_stats_nonce'] ) && is_string( $_GET['sl_stats_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['sl_stats_nonce'] ) ), 'sl_view_stats' ) ) {
			$days    = isset( $_GET['days'] ) && is_string( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 7;
			$app     = isset( $_GET['app'] ) && is_string( $_GET['app'] ) ? absint( wp_unslash( $_GET['app'] ) ) : 0;
			$season  = isset( $_GET['season'] ) && is_string( $_GET['season'] ) ? absint( wp_unslash( $_GET['season'] ) ) : 0;
			$episode = isset( $_GET['episode'] ) && is_string( $_GET['episode'] ) ? absint( wp_unslash( $_GET['episode'] ) ) : 0;
		}
		if ( ! in_array( $days, array( 1, 7, 30, 90, 365 ), true ) ) {
			$days = 7;
		}
		if ( $app > 0 && Serial_Lite::APP !== get_post_type( $app ) ) {
			$app = 0;
		}
		$from = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		echo '<div class="wrap" dir="rtl"><h1>آمار تماشای سریال‌ها</h1><p>گزارش فقط برای مدیر سایت است. شمارش تلاش برای پخش و زمان گزارش‌شده توسط اپ؛ اعداد تقریبی و قابل دستکاری توسط کلاینت هستند. بدون حساب کاربری یا شناسه دستگاه؛ نشست‌ها ۹۰ روز و آمار روزانه بدون شناسه نشست تا ۷۳۰ روز نگهداری می‌شوند. تاریخ‌ها براساس UTC و بازه‌ها متحرک هستند.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sl_stats_settings">';
		wp_nonce_field( 'sl_stats_settings' );
		echo '<label><input type="checkbox" name="enabled" ' . checked( get_option( 'sl_stats_enabled', false ), true, false ) . '> فعال کردن ارسال آمار ناشناس</label> <button class="button">ذخیره</button></form>';
		if ( self::VERSION !== get_option( 'sl_stats_schema' ) ) {
			echo '<p>ارتقای جدول آمار آماده نیست؛ جداول باید از InnoDB پشتیبانی کنند. آمار قبلی حذف نشده است.</p></div>';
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
		foreach ( array(
			1   => 'روزانه',
			7   => 'هفتگی',
			30  => 'ماهانه',
			90  => 'سه‌ماهه',
			365 => 'سالانه',
		) as $n => $label ) {
			echo '<option value="' . esc_attr( $n ) . '" ' . selected( $days, $n, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label>فصل <input type="number" min="0" name="season" value="' . esc_attr( $season ) . '" style="width:80px"></label>';
		echo ' <label>شناسه قسمت <input type="number" min="0" name="episode" value="' . esc_attr( $episode ) . '" style="width:100px"></label> <button class="button">نمایش</button><p>صفر یعنی همه فصل‌ها یا قسمت‌ها. شناسه قسمت در جدول پایین نمایش داده می‌شود. فیلتر فصل بر اساس اطلاعات فعلی قسمت است.</p></form>';
		$report = self::report( $from, gmdate( 'Y-m-d' ), $app, $season, $episode, $days );
		if ( null === $report ) {
			echo '<p>خواندن آمار ناموفق بود یا حجم گزارش زیاد است؛ بازه یا فیلتر سریال را محدود کنید.</p></div>';
			return;
		}
		$summary = $report['summary'];
		$rows    = $report['rows'];
		echo '<p><strong>' . esc_html( 'دفعات شروع: ' . $summary['attempts'] . ' | پایان: ' . $summary['completed'] . ' | مجموع دقیقه: ' . round( $summary['watch_ms'] / 60000, 1 ) . ' | خطا: ' . $summary['errors'] . ' | لینک جایگزین: ' . $summary['fallbacks'] ) . '</strong></p>';
		self::trend( $report['trend'] );
		echo '<h2>قسمت‌ها (۲۰۰ نتیجه اول)</h2><table class="widefat striped"><thead><tr><th>سریال / فصل / قسمت</th><th>شروع</th><th>پایان</th><th>دقیقه تماشا</th><th>میانگین دقیقه</th><th>خطا</th><th>جایگزین</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$id = $r['episode_id'];
			echo '<tr><td>' . esc_html( get_the_title( (int) $r['app_id'] ) . ' / ' . Serial_Lite::meta( $id, 'season', 1 ) . ' / ' . Serial_Lite::meta( $id, 'number', 1 ) . ' (ID: ' . $id . ')' ) . '</td>';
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

	/**
	 * Read a consistent report from archived and live sessions.
	 *
	 * @param string $from Start date UTC.
	 * @param string $to End date UTC.
	 * @param int    $app Application filter.
	 * @param int    $season Current season filter.
	 * @param int    $episode Episode filter.
	 * @param int    $days Report length.
	 * @return array{summary:array{app_id:int,episode_id:int,attempts:int,completed:int,watch_ms:int,errors:int,fallbacks:int},rows:list<array{app_id:int,episode_id:int,attempts:int,completed:int,watch_ms:int,errors:int,fallbacks:int}>,trend:array<string,int>}|null
	 */
	private static function report( string $from, string $to, int $app, int $season, int $episode, int $days ): ?array {
		/**
		 * WordPress database connection.
		 *
		 * @var wpdb $wpdb
		 */
		global $wpdb;
		$key    = 'sl_stats_v2_' . md5( implode( '|', array( $from, $to, $app, $season, $episode, $days ) ) );
		$cached = get_transient( $key );
		// Read daily episode totals in one statement so archive transfers cannot double count.
		// Stream by date range and aggregate only the requested filters.
		$sql = $wpdb->prepare(
			'SELECT x.day,x.app_id,x.episode_id,SUM(x.attempts) attempts,SUM(x.completed) completed,SUM(x.watch_ms) watch_ms,SUM(x.errors) errors,SUM(x.fallbacks) fallbacks FROM (
				SELECT day,app_id,episode_id,COUNT(*) attempts,SUM(completed) completed,SUM(watch_ms) watch_ms,SUM(errors) errors,SUM(fallbacks) fallbacks FROM %i WHERE day BETWEEN %s AND %s AND (%d=0 OR app_id=%d) AND (%d=0 OR episode_id=%d) GROUP BY day,app_id,episode_id
				UNION ALL
				SELECT day,app_id,episode_id,attempts,completed,watch_ms,errors,fallbacks FROM %i WHERE day BETWEEN %s AND %s AND (%d=0 OR app_id=%d) AND (%d=0 OR episode_id=%d)
			) x WHERE (%d=0 OR EXISTS (SELECT 1 FROM %i pm WHERE pm.post_id=x.episode_id AND pm.meta_key=%s AND pm.meta_value=%s)) GROUP BY x.day,x.app_id,x.episode_id ORDER BY x.day ASC LIMIT 20001',
			self::table(),
			$from,
			$to,
			$app,
			$app,
			$episode,
			$episode,
			self::archive_table(),
			$from,
			$to,
			$app,
			$app,
			$episode,
			$episode,
			$season,
			$wpdb->postmeta,
			'_sl_season',
			(string) $season
		);
		if ( ! is_string( $sql ) ) {
			return null;
		}
		if ( is_array( $cached ) ) {
			$data = $cached;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The query is prepared above and report data is cached for modest result sets.
			$data = $wpdb->get_results( $sql, ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $data ) || count( $data ) > 20000 ) {
				return null;
			}
			// Cache only modest result sets; no session IDs enter this cache.
			if ( count( $data ) <= 1000 ) {
				set_transient( $key, $data, 30 );
			}
		}
		$summary    = self::numeric_row( array() );
		$by_episode = array();
		$trend      = array();
		$cursor     = new DateTimeImmutable( $from, new DateTimeZone( 'UTC' ) );
		$end        = new DateTimeImmutable( $to, new DateTimeZone( 'UTC' ) );
		while ( $cursor <= $end ) {
			$trend[ $cursor->format( $days > 90 ? 'Y-m' : 'Y-m-d' ) ] = 0;
			$cursor = $cursor->modify( '+1 day' );
		}
		foreach ( $data as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['day'] ) || ! is_string( $row['day'] ) ) {
				continue;
			}
			$r  = self::numeric_row( $row );
			$id = $r['app_id'] . ':' . $r['episode_id'];
			if ( ! isset( $by_episode[ $id ] ) ) {
				$by_episode[ $id ] = self::numeric_row(
					array(
						'app_id'     => $r['app_id'],
						'episode_id' => $r['episode_id'],
					)
				);
			}
			foreach ( array( 'attempts', 'completed', 'watch_ms', 'errors', 'fallbacks' ) as $field ) {
				$summary[ $field ]           += $r[ $field ];
				$by_episode[ $id ][ $field ] += $r[ $field ];
			}
			$bucket = $days > 90 ? substr( $row['day'], 0, 7 ) : $row['day'];
			if ( isset( $trend[ $bucket ] ) ) {
				$trend[ $bucket ] += $r['attempts'];
			}
		}
		$rows = array_values( $by_episode );
		usort(
			$rows,
			static function ( array $left, array $right ): int {
				return $right['attempts'] <=> $left['attempts'];
			}
		);
		return array(
			'summary' => $summary,
			'rows'    => array_slice( $rows, 0, 200 ),
			'trend'   => $trend,
		);
	}

	/**
	 * Render an accessible, dependency-free trend chart.
	 *
	 * @param array $trend Playback starts grouped by date.
	 * @phpstan-param array<string,int> $trend
	 * @return void
	 */
	private static function trend( array $trend ): void {
		$max = max( 1, ...array_values( $trend ) );
		echo '<h2>روند شروع تماشا</h2><table class="widefat striped"><thead><tr><th>بازه (UTC)</th><th>نمودار</th><th>دفعات شروع</th></tr></thead><tbody>';
		foreach ( $trend as $label => $count ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td><meter style="width:100%;max-width:400px" min="0" max="' . esc_attr( $max ) . '" value="' . esc_attr( $count ) . '">' . esc_html( $count ) . '</meter></td><td>' . esc_html( $count ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
