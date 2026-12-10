<?php
/**
 * Administrative bulk content editing and link digest.
 *
 * @package SerialLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded, administrator-only bulk editing and broken-link notifications. */
final class Serial_Lite_Admin_Tools {
	const MAX_ROWS = 100;
	/**
	 * Register bulk management hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 30 );
		add_action( 'admin_post_sl_import', array( self::class, 'import' ) );
		add_action( 'admin_post_sl_replace_host', array( self::class, 'replace' ) );
		add_action( 'admin_post_sl_digest_settings', array( self::class, 'settings' ) );
		add_action( 'admin_init', array( self::class, 'schedule' ) );
		add_action( 'sl_broken_digest', array( self::class, 'digest' ) );
	}
	/**
	 * Register the bulk editing screen.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_submenu_page( 'sl-dashboard', 'ورود و اصلاح گروهی', 'ورود و اصلاح گروهی', 'manage_options', 'sl-bulk', array( self::class, 'page' ) );}
	/**
	 * Verify administrator capability and action nonce.
	 *
	 * @param string $action action.
	 * @return void
	 */
	public static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}check_admin_referer( $action );}
	/**
	 * Check that the application exists and can be edited.
	 *
	 * @param int $id id.
	 * @return bool
	 */
	public static function app( int $id ): bool {
		$p = get_post( $id );
		return $p && Serial_Lite::APP === $p->post_type && in_array( $p->post_status, array( 'publish', 'draft' ), true );}
	/**
	 * Read a scalar submitted value after the action guard.
	 *
	 * @param string $key Form field name.
	 * @param string $action Expected action nonce.
	 * @return string
	 */
	private static function posted( string $key, string $action ): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return '';
		}
		// CSV is validated field by field by import(); do not alter its quoting or signed URLs.
		$value = serial_lite_validate_payload( wp_unslash( $_POST[ $key ] ) );
		if ( null === $value ) {
			wp_die( 'Invalid form payload', '', array( 'response' => 400 ) );
		}
		return $value;
	}
	/**
	 * Render an application selector.
	 *
	 * @param string $name name.
	 * @param bool   $all all.
	 * @return void
	 */
	public static function apps( string $name, bool $all = false ): void {
		echo '<select name="' . esc_attr( $name ) . '" required><option value="">انتخاب سریال</option>';
		if ( $all ) {
			echo '<option value="0">همه سریال‌ها</option>';
		}
		foreach ( get_posts(
			array(
				'post_type'   => Serial_Lite::APP,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		) as $p ) {
			echo '<option value="' . esc_attr( $p->ID ) . '">' . esc_html( $p->post_title ) . '</option>';
		}
		echo '</select>';
	}
	/**
	 * Persist an operation result and redirect.
	 *
	 * @param array $messages Operation messages.
	 * @phpstan-param list<string> $messages
	 * @return never
	 */
	public static function done( array $messages ): void {
		set_transient( 'sl_bulk_result_' . get_current_user_id(), $messages, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=sl-bulk' ) );
		exit;}
	/**
	 * Render the administrative bulk editing screen.
	 *
	 * @return void
	 */
	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap" dir="rtl"><h1>ابزارهای مدیریت گروهی</h1>';
		$messages = get_transient( 'sl_bulk_result_' . get_current_user_id() );
		if ( is_array( $messages ) ) {
			delete_transient( 'sl_bulk_result_' . get_current_user_id() );
			echo '<div class="notice notice-info"><ul>';
			foreach ( $messages as $m ) {
				if ( is_string( $m ) ) {
					echo '<li>' . esc_html( $m ) . '</li>';
				}
			}echo '</ul></div>';}
		echo '<h2>افزودن قسمت‌ها با CSV</h2><p>حداکثر ۱۰۰ ردیف در هر عملیات؛ پیش‌فرض پیش‌نویس. تصویر، عنوان و لینک جایگزین اختیاری هستند. قسمت تکراری بر اساس فصل و شماره رد می‌شود.</p><pre dir="ltr">season,number,url,title,image,backup
1,1,https://example.com/episode1.mp4,,, 
1,2,https://example.com/episode2.mp4</pre>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sl_import">';
		wp_nonce_field( 'sl_import' );
		self::apps( 'app' );
		echo '<p><textarea name="csv" rows="10" class="large-text code" dir="ltr" required placeholder="season,number,url,title,image,backup"></textarea></p><p><label><input type="checkbox" name="publish"> انتشار فوری (بدون تیک، پیش‌نویس)</label></p><button class="button button-primary">افزودن قسمت‌ها</button></form>';
		echo '<hr><h2>جایگزینی دامنه لینک‌های پخش</h2><p>تنها نام میزبان دقیق در لینک اصلی، جایگزین و کیفیت‌ها تغییر می‌کند؛ مسیر، پارامترها و قطعه URL دست‌نخورده می‌مانند. لینک امضاشده ممکن است پس از تغییر دامنه نامعتبر شود. پیش‌نمایش اجباری است.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sl_replace_host">';
		wp_nonce_field( 'sl_replace_host' );
		self::apps( 'app', true );
		echo '<p><input class="regular-text" dir="ltr" name="old" placeholder="old.example.com" required> ← <input class="regular-text" dir="ltr" name="new" placeholder="new.example.com" required></p><button class="button">پیش‌نمایش تغییرات</button></form>';
		$preview = self::preview( 'sl_bulk_preview_' . get_current_user_id() );
		if ( null !== $preview ) {
			echo '<h3>پیش‌نمایش: ' . count( $preview['rows'] ) . ' قسمت</h3><table class="widefat striped"><thead><tr><th>قسمت / فیلد</th><th>قبل</th><th>بعد</th></tr></thead><tbody>';
			foreach ( $preview['rows'] as $row ) {
				foreach ( $row['changes'] as $k => $change ) {
							echo '<tr><td>' . esc_html( get_the_title( $row['id'] ) . ' / ' . $k ) . '</td><td dir="ltr" style="overflow-wrap:anywhere">' . esc_html( $change[0] ) . '</td><td dir="ltr" style="overflow-wrap:anywhere">' . esc_html( $change[1] ) . '</td></tr>';
				}
			}
			echo '</tbody></table><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sl_replace_host"><input type="hidden" name="confirm" value="' . esc_attr( $preview['token'] ) . '">';
			wp_nonce_field( 'sl_replace_host' );
			echo '<p><button class="button button-primary">تأیید و اعمال همین پیش‌نمایش</button></p></form>';
		}
		echo '<hr><h2>اعلان خرابی لینک‌ها</h2><p>گزارش روزانه به ایمیل مدیر؛ تنها در صورت تغییر فهرست خرابی‌ها. آدرس ویدیو در ایمیل ارسال نمی‌شود.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sl_digest_settings">';
		wp_nonce_field( 'sl_digest_settings' );
		echo '<label><input type="checkbox" name="enabled" ' . checked( get_option( 'sl_digest_enabled', false ), true, false ) . '> فعال کردن اعلان ایمیلی</label> <button class="button">ذخیره</button></form></div>';
	}
	/**
	 * Clear obsolete link health metadata.
	 *
	 * @param int $id id.
	 * @return void
	 */
	public static function invalidate( int $id ): void {
		if ( $id < 1 ) {
			return;
		}
		foreach ( array( 'status', 'backup_status', 'checked', 'quality_status', 'health', 'any_status' ) as $k ) {
			delete_post_meta( $id, '_sl_' . $k );
		}}
	/**
	 * Acquire the bulk processing lock.
	 *
	 * @return bool
	 */
	public static function lock(): bool {
		if ( add_option( 'sl_bulk_lock', time(), '', false ) ) {
			return true;
		}if ( time() - Serial_Lite::option_int( 'sl_bulk_lock' ) > 900 ) {
			delete_option( 'sl_bulk_lock' );
		}return false;}
	/**
	 * Import a bounded CSV batch.
	 *
	 * @return void
	 */
	public static function import(): void {
		self::guard( 'sl_import' );
		check_admin_referer( 'sl_import' );
		$app_raw = self::posted( 'app', 'sl_import' );
		if ( ! preg_match( '/^[1-9][0-9]*$/D', $app_raw ) ) {
			self::done( array( 'شناسه سریال نامعتبر است.' ) );
		}
		$app = absint( $app_raw );
		$csv     = self::posted( 'csv', 'sl_import' );
		$publish = '' !== self::posted( 'publish', 'sl_import' );
		if ( ! self::app( $app ) || '' === $csv || strlen( $csv ) > 262144 ) {
			self::done( array( 'ورودی یا سریال نامعتبر است.' ) );
		}
		$csv = preg_replace( '/^\xEF\xBB\xBF/', '', $csv ) ?? $csv;
		$fp  = fopen( 'php://temp', 'w+' );
		if ( false === $fp ) {
			self::done( array( 'امکان آماده‌سازی CSV وجود ندارد.' ) );
		}if ( fwrite( $fp, $csv ) !== strlen( $csv ) || ! rewind( $fp ) ) {
			fclose( $fp );
			self::done( array( 'خواندن CSV ناموفق بود.' ) );
		}$rows = array();
		while ( true ) {
			$row = fgetcsv( $fp, 0, ',', '"', '' );
			if ( false === $row || null === $row ) {
				break;
			}
			if ( array( null ) === $row || ! array_filter(
				$row,
				function ( ?string $v ): bool {
					return '' !== trim( (string) $v );
				}
			) ) {
				continue;
			}if ( ! $rows && 'season' === strtolower( trim( (string) $row[0] ) ) ) {
				continue;
			}$rows[] = $row;
			if ( count( $rows ) > self::MAX_ROWS ) {
				break;
			}
		}fclose( $fp );
		if ( ! $rows || count( $rows ) > self::MAX_ROWS ) {
			self::done( array( 'بین ۱ تا ۱۰۰ ردیف وارد کنید.' ) );
		}
		if ( ! self::lock() ) {
			self::done( array( 'عملیات گروهی دیگری در جریان است.' ) );
		}
		$created  = 0;
		$messages = array();
		try {
			foreach ( $rows as $i => $row ) {
					$row = array_pad(
						array_map(
							static function ( ?string $value ): string {
								return (string) $value;
							},
							$row
						),
						6,
						''
					);
				$n       = $i + 1;
				if ( 6 !== count( $row ) || ! preg_match( '/^[1-9][0-9]{0,5}$/D', trim( $row[0] ) ) || ! preg_match( '/^[1-9][0-9]{0,5}$/D', trim( $row[1] ) ) ) {
					$messages[] = "ردیف $n: شماره فصل یا قسمت نامعتبر.";
					continue;}
					$season = (int) $row[0];
				$number     = (int) $row[1];
				$url        = Serial_Lite::url( $row[2] );
				$image      = '' === trim( $row[4] ) ? '' : Serial_Lite::url( $row[4] );
				$backup     = '' === trim( $row[5] ) ? '' : Serial_Lite::url( $row[5] );
				if ( ! $url || ( '' !== trim( $row[4] ) && ! $image ) || ( '' !== trim( $row[5] ) && ! $backup ) ) {
					$messages[] = "ردیف $n: لینک نامعتبر.";
					continue;}
				$found = get_posts(
					array(
						'post_type'   => Serial_Lite::EP,
						'post_status' => array( 'publish', 'draft', 'future', 'pending', 'private' ),
						'numberposts' => 1,
						'fields'      => 'ids',
						'meta_query'  => array(
							array(
								'key'   => '_sl_app',
								'value' => $app,
							),
							array(
								'key'   => '_sl_season',
								'value' => $season,
							),
							array(
								'key'   => '_sl_number',
								'value' => $number,
							),
						),
					)
				);
				if ( $found ) {
					$messages[] = "ردیف $n: قسمت تکراری؛ رد شد.";
					continue;}
					$title = sanitize_text_field( $row[3] );
				if ( '' === $title ) {
					$title = 'قسمت ' . $number;
				}
				$id = wp_insert_post(
					array(
						'post_type'   => Serial_Lite::EP,
						'post_title'  => $title,
						'post_status' => 'draft',
						'meta_input'  => array(
							'_sl_app'    => $app,
							'_sl_season' => $season,
							'_sl_number' => $number,
							'_sl_url'    => $url,
							'_sl_image'  => $image,
							'_sl_backup' => $backup,
						),
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					$messages[] = "ردیف $n: ثبت ناموفق.";
					continue;}
					++$created;
				if ( $publish ) {
					$p = wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => 'publish',
						),
						true
					);
					if ( is_wp_error( $p ) ) {
						$messages[] = "ردیف $n: قسمت ثبت شد اما پیش‌نویس ماند.";
					}
				}
			}
		} finally {
			delete_option( 'sl_bulk_lock' );}
		array_unshift( $messages, 'تعداد قسمت‌های ثبت‌شده: ' . $created );
		self::done( $messages );
	}
	/**
	 * Validate a domain name.
	 *
	 * @param string $s s.
	 * @return bool
	 */
	public static function valid_host( string $s ): bool {
		return strlen( $s ) <= 253 && preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/Di', $s );}
	/**
	 * Replace only an exact URL hostname.
	 *
	 * @param string $url url.
	 * @param string $old old.
	 * @param string $replacement new.
	 * @return string
	 */
	public static function host_replace( string $url, string $old, string $replacement ): string {
		$p = wp_parse_url( $url );
		if ( ! is_array( $p ) || 'https' !== strtolower( $p['scheme'] ?? '' ) || strtolower( $p['host'] ?? '' ) !== $old || isset( $p['user'] ) || isset( $p['pass'] ) ) {
			return $url;
		}
		return preg_replace( '~^https://' . preg_quote( $old, '~' ) . '(?=[:/?#]|$)~i', 'https://' . $replacement, $url, 1 ) ?? $url;
	}
	/**
	 * Preview or apply an authorized hostname replacement.
	 *
	 * @return void
	 */
	public static function replace(): void {
		self::guard( 'sl_replace_host' );
		$key = 'sl_bulk_preview_' . get_current_user_id();
		if ( '' !== self::posted( 'confirm', 'sl_replace_host' ) ) {
			$preview = self::preview( $key );
			if ( null === $preview || ! hash_equals( $preview['token'], self::posted( 'confirm', 'sl_replace_host' ) ) ) {
				self::done( array( 'پیش‌نمایش منقضی یا نامعتبر است.' ) );
			}
			if ( ! self::lock() ) {
				self::done( array( 'عملیات گروهی دیگری در جریان است.' ) );
			}
			$changed = 0;
			$skipped = 0;
			delete_transient( $key );
			try {
				foreach ( $preview['rows'] as $row ) {
							$id = (int) $row['id'];
					if ( Serial_Lite::EP !== get_post_type( $id ) ) {
						++$skipped;
						continue;
					}$valid = true;
					foreach ( $row['changes'] as $k => $pair ) {
						if ( ! in_array( $k, array( 'url', 'backup', 'qualities' ), true ) || Serial_Lite::meta( $id, $k ) !== $pair[0] ) {
								$valid = false;
								break;
						}if ( 'qualities' === $k ) {
							foreach ( Serial_Lite::quality_no_dns( $pair[1] ) as $u ) {
								if ( ! Serial_Lite::url( $u ) ) {
									$valid = false;
									break 2;
								}
							}
						} elseif ( ! Serial_Lite::url( $pair[1] ) ) {
							$valid = false;
							break;}
					}
					if ( ! $valid ) {
						++$skipped;
						continue;}
					self::invalidate( $id );
					$ok = true;
					foreach ( $row['changes'] as $k => $pair ) {
						if ( ! update_post_meta( $id, '_sl_' . $k, $pair[1], $pair[0] ) ) {
							$ok = false;
						}
					}self::invalidate( $id );
					if ( $ok ) {
						++$changed;
					} else {
						++$skipped;
					}
				}
			} finally {
				delete_option( 'sl_bulk_lock' );}
			self::done( array( 'قسمت‌های اصلاح‌شده: ' . $changed, 'موارد ردشده یا نیازمند بازبینی (از جمله تغییر همزمان): ' . $skipped ) );
		}
		delete_transient( $key );
		$raw = self::posted( 'app', 'sl_replace_host' );
		$app = absint( $raw );
		$old = strtolower( trim( self::posted( 'old', 'sl_replace_host' ) ) );
		$new = strtolower( trim( self::posted( 'new', 'sl_replace_host' ) ) );
		if ( ! preg_match( '/^(0|[1-9][0-9]*)$/D', $raw ) || ( $app && ! self::app( $app ) ) || ! self::valid_host( $old ) || ! self::valid_host( $new ) || $old === $new ) {
			self::done( array( 'دامنه یا سریال نامعتبر است.' ) );
		}
		$args = array(
			'post_type'   => Serial_Lite::EP,
			'post_status' => array( 'publish', 'draft', 'future', 'pending', 'private' ),
			'numberposts' => -1,
			'fields'      => 'ids',
			'orderby'     => 'ID',
			'order'       => 'ASC',
		);
		if ( $app ) {
			$args['meta_query'] = array(
				array(
					'key'   => '_sl_app',
					'value' => $app,
				),
			);
		}
		$rows = array();
		foreach ( get_posts( $args ) as $id ) {
			$changes = array();
			foreach ( array( 'url', 'backup', 'qualities' ) as $k ) {
				$before    = (string) Serial_Lite::meta( $id, $k );
					$after = $before;
				if ( 'qualities' === $k ) {
					$lines = array();
					foreach ( Serial_Lite::quality_no_dns( $before ) as $q => $u ) {
						$lines[] = $q . '|' . self::host_replace( $u, $old, $new );
					}$candidate = implode( "\n", $lines );
					if ( false !== stripos( $before, 'https://' . $old ) ) {
						$after = $candidate;
					}
				} else {
					$after = self::host_replace( $before, $old, $new );
				}if ( $after !== $before ) {
					$changes[ $k ] = array( $before, $after );
				}
			}if ( $changes ) {
				$rows[] = array(
					'id'      => $id,
					'changes' => $changes,
				);
			}if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}
		}
		if ( ! $rows ) {
			self::done( array( 'هیچ لینک مطابق پیدا نشد.' ) );
		}
		set_transient(
			$key,
			array(
				'token' => wp_generate_password( 32, false, false ),
				'rows'  => $rows,
			),
			600
		);
		self::done( array( 'پیش‌نمایش آماده است؛ حداکثر ۱۰۰ قسمت در هر مرحله. پس از تأیید برای موارد باقی‌مانده تکرار کنید.' ) );
	}
	/**
	 * Save notification preferences.
	 *
	 * @return void
	 */
	public static function settings(): void {
		self::guard( 'sl_digest_settings' );
		check_admin_referer( 'sl_digest_settings' );
		update_option( 'sl_digest_enabled', '' !== self::posted( 'enabled', 'sl_digest_settings' ) ? 1 : 0, false );
		self::done( array( 'تنظیم اعلان ذخیره شد.' ) );}
	/**
	 * Schedule the daily digest.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( current_user_can( 'manage_options' ) && ! wp_next_scheduled( 'sl_broken_digest' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'sl_broken_digest' );
		}}
	/**
	 * Send a digest when the broken-link set changes.
	 *
	 * @return void
	 */
	public static function digest(): void {
		if ( ! get_option( 'sl_digest_enabled', false ) ) {
			return;
		}
		$ids          = get_posts(
			array(
				'post_type'   => Serial_Lite::EP,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => '_sl_any_status',
				'meta_value'  => 'bad',
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		$fingerprints = array();
		$lines        = array();
		foreach ( $ids as $id ) {
			foreach ( Serial_Lite::broken_rows( $id ) as $r ) {
				$fingerprints[] = $id . '|' . $r['key'] . '|' . hash( 'sha256', $r['url'] ) . '|' . $r['health']['code'];
				if ( count( $lines ) < 50 ) {
					$lines[] = wp_strip_all_tags( get_the_title( (int) Serial_Lite::meta( $id, 'app' ) ) ) . ' / فصل ' . Serial_Lite::meta( $id, 'season', 1 ) . ' / قسمت ' . Serial_Lite::meta( $id, 'number', 1 ) . ' / ' . Serial_Lite::label( $r['key'] ) . ' / HTTP ' . $r['health']['code'];
				}
			}
		}
		$hash = hash( 'sha256', implode( "\n", $fingerprints ) );
		if ( get_option( 'sl_digest_last', '' ) === $hash ) {
			return;
		}
		if ( ! $fingerprints ) {
			update_option( 'sl_digest_last', $hash, false );
			return;}
		$to = get_option( 'admin_email' );
		if ( ! is_string( $to ) || ! is_email( $to ) ) {
			return;
		}$body = 'تعداد لینک‌های خراب: ' . count( $fingerprints ) . "\n" . implode( "\n", $lines ) . "\n\n" . admin_url( 'admin.php?page=sl-health&status=bad' );
		if ( wp_mail( $to, 'Serial Lite: گزارش لینک‌های خراب', $body ) ) {
			update_option( 'sl_digest_last', $hash, false );
		}
	}
	/**
	 * Validate the server-side replacement preview before rendering or applying it.
	 *
	 * @param string $key Transient name.
	 * @return array{token:string,rows:list<array{id:int,changes:array<string,array{string,string}>}>}|null
	 */
	private static function preview( string $key ): ?array {
		$value = get_transient( $key );
		if ( ! is_array( $value ) || ! isset( $value['token'], $value['rows'] ) || ! is_string( $value['token'] ) || ! is_array( $value['rows'] ) || count( $value['rows'] ) > self::MAX_ROWS ) {
			return null;
		}
		$rows = array();
		foreach ( $value['rows'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['id'], $row['changes'] ) || ! is_int( $row['id'] ) || $row['id'] < 1 || ! is_array( $row['changes'] ) ) {
				return null;
			}
			$changes = array();
			foreach ( $row['changes'] as $field => $pair ) {
				if ( ! is_string( $field ) || ! in_array( $field, array( 'url', 'backup', 'qualities' ), true ) || ! is_array( $pair ) || ! isset( $pair[0], $pair[1] ) || ! is_string( $pair[0] ) || ! is_string( $pair[1] ) ) {
					return null;
				}
				$changes[ $field ] = array( $pair[0], $pair[1] );
			}
			$rows[] = array(
				'id'      => $row['id'],
				'changes' => $changes,
			);
		}
		return array(
			'token' => $value['token'],
			'rows'  => $rows,
		);
	}
}
