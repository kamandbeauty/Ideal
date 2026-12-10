<?php
/**
 * Plugin Name: Serial Lite | مدیریت اپ سریالی
 * Description: پنل مرکزی سریال‌های تک‌عنوانی با لینک خارجی و پایش سلامت.
 * Version: 0.8.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class Serial_Lite {
	const APP  = 'sl_app';
	const EP   = 'sl_episode';
	const CRON = 'sl_check_links';
	static function boot() {
		add_action( 'wp_dashboard_setup', array( self::class, 'dashboard_widget' ) );
		add_action( 'init', array( self::class, 'types' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'add_meta_boxes', array( self::class, 'boxes' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
		add_filter( 'manage_' . self::EP . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . self::EP . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filters' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_query' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( self::CRON, array( self::class, 'batch' ) );
		add_filter(
			'cron_schedules',
			function ( $s ) {
				$s['sl_minute'] = array(
					'interval' => 60,
					'display'  => 'Serial Lite minute',
				);
				return $s;
			}
		);
		add_action( 'admin_post_sl_check', array( self::class, 'manual' ) );
		add_action( 'admin_post_sl_queue', array( self::class, 'queue' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}
	static function activate() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 60, 'sl_minute', self::CRON );
		}}
	static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( 'sl_stats_cleanup' );
		wp_clear_scheduled_hook( 'sl_broken_digest' );}
	static function types() {
		foreach ( array(
			self::APP => array( 'اپلیکیشن‌ها', 'اپلیکیشن' ),
			self::EP  => array( 'قسمت‌ها', 'قسمت' ),
		) as $type => $names ) {
			register_post_type(
				$type,
				array(
					'labels'          => array(
						'name'          => $names[0],
						'singular_name' => $names[1],
						'add_new_item'  => 'افزودن ' . $names[1],
						'edit_item'     => 'ویرایش ' . $names[1],
					),
					'public'          => false,
					'show_ui'         => true,
					'show_in_menu'    => 'sl-dashboard',
					'supports'        => array( 'title' ),
					'capability_type' => 'post',
					'map_meta_cap'    => true,
					'capabilities'    => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ), 'manage_options' ),
				)
			);
		}
	}
	static function menu() {
		add_menu_page( 'مدیریت سریال', 'اپ سریالی', 'manage_options', 'sl-dashboard', array( self::class, 'dashboard' ), 'dashicons-video-alt3', 26 );
		add_submenu_page( 'sl-dashboard', 'سلامت لینک‌ها', 'سلامت لینک‌ها', 'manage_options', 'sl-health', array( self::class, 'health' ) );}
	static function meta( $id, $key, $default = '' ) {
		$v = get_post_meta( $id, '_sl_' . $key, true );
		return $v === '' ? $default : $v; }
	static function fields( $type ) {
		return $type === self::APP ? array(
			'poster'                 => 'لینک پوستر',
			'description'            => 'توضیحات سریال',
			'accent'                 => 'رنگ اصلی (HEX)',
			'min_version'            => 'حداقل نسخه اپ (عدد)',
			'update_url'             => 'لینک به‌روزرسانی',
			'maintenance'            => 'تعمیرات (۱ یا ۰)',
			'ad_enabled'             => 'تبلیغات ادیوری فعال (۱ یا ۰)',
			'ad_adult'               => 'صرفاً مخاطب بزرگسال و مجاز (۱ یا ۰؛ پیش‌فرض خاموش)',
			'adivery_app_id'         => 'شناسه اپ در ادیوری',
			'adivery_reward_id'      => 'شناسه تبلیغ جایزه‌دار قبل از پخش',
			'adivery_mid_id'         => 'شناسه تبلیغ تمام‌صفحه میان‌پخش',
			'adivery_reward_enabled' => 'تبلیغ جایزه‌دار فعال (۱ یا ۰)',
			'adivery_mid_enabled'    => 'تبلیغ میان‌پخش فعال (۱ یا ۰)',
			'adivery_mid_percent'    => 'محل تبلیغ میان‌پخش (درصد، پیش‌فرض ۵۰)',
			'market_url'             => 'لینک صفحه اپ در بازار (HTTPS)',
		) : array(
			'app'         => 'اپلیکیشن',
			'season'      => 'فصل',
			'number'      => 'شماره قسمت',
			'url'         => 'لینک اصلی ویدیو (HTTPS)',
			'backup'      => 'لینک جایگزین',
			'image'       => 'تصویر اختیاری',
			'subtitle'    => 'زیرنویس خارجی VTT/SRT',
			'qualities'   => 'کیفیت‌های دیگر: هر خط 720|https://...',
			'intro_start' => 'شروع تیتراژ (ثانیه)',
			'intro_end'   => 'پایان تیتراژ (ثانیه)',
		);}
	static function boxes() {
		foreach ( array( self::APP, self::EP ) as $t ) {
			add_meta_box( 'sl-fields', 'اطلاعات سریال و پخش', array( self::class, 'form' ), $t, 'normal', 'high' );
		}}
	static function form( $post ) {
		wp_nonce_field( 'sl_save', 'sl_nonce' );
		echo '<div dir="rtl">';
		foreach ( self::fields( $post->post_type ) as $k => $label ) {
			$v = self::meta( $post->ID, $k, in_array( $k, array( 'season', 'number' ), true ) ? '1' : '' );
			echo '<p><label for="sl_' . esc_attr( $k ) . '"><strong>' . esc_html( $label ) . '</strong></label><br>';
			if ( $k === 'app' ) {
				echo '<select id="sl_app" name="sl_app" required><option value="">انتخاب اپلیکیشن</option>';
				foreach ( get_posts(
					array(
						'post_type'   => self::APP,
						'post_status' => array( 'publish', 'draft' ),
						'numberposts' => -1,
					)
				) as $a ) {
					echo '<option value="' . esc_attr( $a->ID ) . '" ' . selected( $v, $a->ID, false ) . '>' . esc_html( $a->post_title ) . '</option>';
				}echo '</select>';
			} elseif ( in_array( $k, array( 'description', 'qualities' ), true ) ) {
				echo '<textarea id="sl_' . esc_attr( $k ) . '" name="sl_' . esc_attr( $k ) . '" class="large-text" rows="3">' . esc_textarea( $v ) . '</textarea>';
			} else {
				echo '<input id="sl_' . esc_attr( $k ) . '" name="sl_' . esc_attr( $k ) . '" class="regular-text" value="' . esc_attr( $v ) . '" ' . ( in_array( $k, array( 'season', 'number', 'url' ), true ) ? 'required' : '' ) . ' >';
			}
				echo '</p>';}
		echo '</div>';
		if ( $post->post_type === self::EP ) {
			echo '<p>وضعیت اصلی: ' . esc_html( self::meta( $post->ID, 'status', 'بررسی نشده' ) ) . ' | جایگزین: ' . esc_html( self::meta( $post->ID, 'backup_status', '—' ) ) . '</p>';
		}
	}
	static function url( $raw ) {
		$u = esc_url_raw( trim( (string) $raw ), array( 'https' ) );
		return $u && strtolower( (string) wp_parse_url( $u, PHP_URL_SCHEME ) ) === 'https' && wp_http_validate_url( $u ) ? $u : '';}
	static function quality( $raw ) {
		$out = array();
		foreach ( preg_split( '/\R/', (string) $raw ) as $line ) {
			$p = explode( '|', $line, 2 );
			if ( count( $p ) === 2 && preg_match( '/^(360|480|720|1080|1440|2160)$/', trim( $p[0] ) ) && ( $u = self::url( $p[1] ) ) ) {
				$out[ trim( $p[0] ) ] = $u;
			}
		}return $out;}
	static function save( $id, $post ) {
		if ( ! in_array( $post->post_type, array( self::APP, self::EP ), true ) || ! isset( $_POST['sl_nonce'] ) || ! is_string( $_POST['sl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sl_nonce'] ) ), 'sl_save' ) || ! current_user_can( 'manage_options' ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}
		$old = array( self::meta( $id, 'url' ), self::meta( $id, 'backup' ), self::meta( $id, 'qualities' ) );
		foreach ( self::fields( $post->post_type ) as $k => $label ) {
			if ( ! isset( $_POST[ 'sl_' . $k ] ) || ! is_string( $_POST[ 'sl_' . $k ] ) ) {
				continue;
			}$v = wp_unslash( $_POST[ 'sl_' . $k ] );
			if ( in_array( $k, array( 'poster', 'url', 'backup', 'image', 'subtitle', 'update_url', 'ad_url', 'market_url' ), true ) ) {
				$v = self::url( $v );
			} elseif ( in_array( $k, array( 'app', 'season', 'number', 'intro_start', 'intro_end', 'min_version', 'maintenance', 'ad_enabled', 'ad_adult', 'adivery_reward_enabled', 'adivery_mid_enabled', 'adivery_mid_percent' ), true ) ) {
				$v = max( in_array( $k, array( 'season', 'number' ), true ) ? 1 : 0, absint( $v ) );
			} elseif ( in_array( $k, array( 'adivery_app_id', 'adivery_reward_id', 'adivery_mid_id' ), true ) ) {
				$v = self::adivery_id( $v );
			} elseif ( $k === 'accent' ) {
				$v = sanitize_hex_color( $v ) ?: '#7957E8';
			} elseif ( $k === 'qualities' ) {
				$q = self::quality( $v );
				$v = implode(
					"\n",
					array_map(
						function ( $k, $u ) {
							return $k . '|' . $u;
						},
						array_keys( $q ),
						$q
					)
				);
			} else {
				$v = sanitize_textarea_field( $v );
			}update_post_meta( $id, '_sl_' . $k, $v );
		}
		if ( $post->post_type === self::EP ) {
			if ( ! self::meta( $id, 'url' ) || get_post_type( (int) self::meta( $id, 'app' ) ) !== self::APP ) {
				if ( $post->post_status === 'publish' ) {
					remove_action( 'save_post', array( self::class, 'save' ), 10 );
						wp_update_post(
							array(
								'ID'          => $id,
								'post_status' => 'draft',
							)
						);
								add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
								set_transient( 'sl_invalid_' . get_current_user_id(), 1, 60 );
				}
			}if ( $old !== array( self::meta( $id, 'url' ), self::meta( $id, 'backup' ), self::meta( $id, 'qualities' ) ) ) {
				foreach ( array( 'status', 'backup_status', 'checked', 'quality_status', 'health', 'any_status' ) as $k ) {
						delete_post_meta( $id, '_sl_' . $k );
				}
			}
		}
	}
	static function notice() {
		if ( get_transient( 'sl_invalid_' . get_current_user_id() ) ) {
			delete_transient( 'sl_invalid_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>قسمت بدون اپلیکیشن معتبر و لینک HTTPS قابل انتشار نیست؛ پیش‌نویس شد.</p></div>';}}
	static function columns( $c ) {
		return array(
			'cb'        => $c['cb'],
			'title'     => 'عنوان',
			'sl_app'    => 'اپ / فصل / قسمت',
			'sl_url'    => 'لینک پخش',
			'sl_status' => 'سلامت',
			'date'      => 'تاریخ',
		);}
	static function column( $c, $id ) {
		if ( $c === 'sl_app' ) {
			echo esc_html( get_the_title( (int) self::meta( $id, 'app' ) ) . ' / ' . self::meta( $id, 'season', 1 ) . ' / ' . self::meta( $id, 'number', 1 ) );
		}if ( $c === 'sl_url' ) {
			echo '<code style="overflow-wrap:anywhere">' . esc_html( self::meta( $id, 'url' ) ) . '</code>';
		}if ( $c === 'sl_status' ) {
			echo esc_html( self::meta( $id, 'status', 'unchecked' ) ) . ' | ' . esc_html( self::meta( $id, 'backup_status', '—' ) ) . '<br>' . esc_html( self::meta( $id, 'checked' ) ? wp_date( 'Y-m-d H:i', (int) self::meta( $id, 'checked' ) ) : '—' );
			echo '<br><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sl_check&id=' . $id ), 'sl_check_' . $id ) ) . '">بررسی الآن</a>';}}
	static function filters( $type ) {
		if ( $type !== self::EP ) {
			return;
		}$v = isset( $_GET['sl_status'] ) && is_string( $_GET['sl_status'] ) ? sanitize_key( wp_unslash( $_GET['sl_status'] ) ) : '';
		echo '<select name="sl_status"><option value="">همه وضعیت‌ها</option>';
		foreach ( array(
			'bad'       => 'خراب',
			'suspect'   => 'مشکوک',
			'ok'        => 'سالم',
			'unchecked' => 'بررسی نشده',
		) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $v, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}echo '</select>';}
	static function filter_query( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || $q->get( 'post_type' ) !== self::EP || ! isset( $_GET['sl_status'] ) || ! is_string( $_GET['sl_status'] ) ) {
			return;
		}$v = sanitize_key( wp_unslash( $_GET['sl_status'] ) );
		if ( $v === 'unchecked' ) {
			$q->set(
				'meta_query',
				array(
					array(
						'key'     => '_sl_status',
						'compare' => 'NOT EXISTS',
					),
				)
			);
		} elseif ( in_array( $v, array( 'bad', 'suspect', 'ok' ), true ) ) {
			$q->set(
				'meta_query',
				array(
					array(
						'key'   => '_sl_status',
						'value' => $v,
					),
				)
			);
		}}
	static function dashboard_widget() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'sl_broken_links', 'اپ سریالی: لینک‌های خراب', array( self::class, 'widget_content' ) );
		}}
	static function widget_content() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}self::broken_table( 5, true );}
	static function health_count( $status ) {
		$q = new WP_Query(
			array(
				'post_type'      => self::EP,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					$status === 'unchecked' ? array(
						'key'     => '_sl_any_status',
						'compare' => 'NOT EXISTS',
					) : array(
						'key'   => '_sl_any_status',
						'value' => $status,
					),
				),
			)
		);
		return (int) $q->found_posts;}
	static function broken_rows( $id ) {
		$health = self::meta( $id, 'health', array() );
		$rows   = array();
		if ( ! is_array( $health ) ) {
			return $rows;
		}foreach ( self::sources( $id ) as $key => $url ) {
			$h = $health[ $key ] ?? array();
			if ( ( $h['status'] ?? '' ) === 'bad' ) {
				$rows[] = array(
					'key'    => $key,
					'url'    => $url,
					'health' => $h,
				);
			}
		}return $rows;}
	static function broken_table( $limit = 10, $compact = false ) {
		$q         = new WP_Query(
			array(
				'post_type'      => self::EP,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'meta_query'     => array(
					array(
						'key'   => '_sl_any_status',
						'value' => 'bad',
					),
				),
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$count     = (int) $q->found_posts;
		$unchecked = self::health_count( 'unchecked' );
		$suspect   = self::health_count( 'suspect' );
		echo '<div dir="rtl"><p><strong style="color:' . ( $count ? '#b32d2e' : '#008a20' ) . '">' . esc_html( $count ? 'قسمت‌های دارای لینک خراب: ' . $count : 'در آخرین بررسی‌ها لینک خرابی ثبت نشده است.' ) . '</strong> | ' . esc_html( 'مشکوک: ' . $suspect . ' | بررسی نشده: ' . $unchecked ) . '</p>';
		if ( $count ) {
			echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>سریال / قسمت</th><th>لینک خراب و علت</th>' . ( $compact ? '' : '<th>آخرین بررسی</th>' ) . '<th>عملیات</th></tr></thead><tbody>';
			foreach ( $q->posts as $ep ) {
				$id = $ep->ID;
				foreach ( self::broken_rows( $id ) as $row ) {
					$h    = $row['health'];
					$when = isset( $h['at'] ) ? wp_date( 'Y-m-d H:i', (int) $h['at'] ) : '—';
					echo '<tr><td>' . esc_html( get_the_title( (int) self::meta( $id, 'app' ) ) . ' / فصل ' . self::meta( $id, 'season', 1 ) . ' / قسمت ' . self::meta( $id, 'number', 1 ) ) . '</td><td><strong style="color:#b32d2e">' . esc_html( self::label( $row['key'] ) . ' | ' . ( ( $h['code'] ?? 0 ) ?: '—' ) ) . '</strong><br><span>' . esc_html( $h['detail'] ?? '—' ) . '</span><br><code dir="ltr" style="overflow-wrap:anywhere;white-space:normal">' . esc_html( $row['url'] ) . '</code>' . ( $compact ? '<br>' . esc_html( $when ) : '' ) . '</td>' . ( $compact ? '' : '<td>' . esc_html( $when ) . '</td>' ) . '<td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">اصلاح لینک</a><br><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sl_check&id=' . $id ), 'sl_check_' . $id ) ) . '">بررسی مجدد</a></td></tr>';}
			}
			echo '</tbody></table></div>';}
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=sl-health&status=bad' ) ) . '">همه لینک‌های خراب</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=sl-health' ) ) . '">سلامت لینک‌ها</a></p></div>';
	}
	static function dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}echo '<div class="wrap" dir="rtl"><h1>مدیریت اپلیکیشن‌های سریالی</h1><h2>لینک‌های خراب</h2>';
		self::broken_table( 10 );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sl_queue"><input type="hidden" name="app" value="0">';
		wp_nonce_field( 'sl_queue' );
		echo '<button class="button button-primary">صف بررسی همه لینک‌ها</button></form><hr><h2>مدیریت محتوا</h2><p>ویدیوها فقط از سرور خارجی پخش می‌شوند.</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=' . self::APP ) ) . '">افزودن اپ</a> <a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=' . self::EP ) ) . '">افزودن قسمت</a></p><h2>وضعیت قسمت‌ها</h2>';
		foreach ( array(
			'bad'       => 'دارای لینک خراب',
			'suspect'   => 'مشکوک',
			'ok'        => 'سالم',
			'unchecked' => 'بررسی نشده',
		) as $v => $label ) {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=sl-health&status=' . $v ) ) . '">' . esc_html( $label ) . ' : ' . esc_html( self::health_count( $v ) ) . '</a></p>';
		}echo '<p>API: <code>' . esc_html( rest_url( 'serial-lite/v1/apps/' ) ) . '{slug}</code></p><p>بررسی خودکار: هر دقیقه حداکثر یک قسمت عقب‌افتاده، فاصله بررسی هر قسمت ۶ ساعت.</p></div>';}
	static function classify( $code, $type, $body, $url ) {
		if ( in_array( $code, array( 401, 403, 404, 410 ), true ) ) {
			return 'bad';
		}if ( $code === 429 || $code >= 500 || $code === 0 ) {
			return 'suspect';
		}if ( ! in_array( $code, array( 200, 206 ), true ) ) {
			return 'suspect';
		}if ( stripos( $type, 'text/html' ) !== false || preg_match( '/^\s*<(?:!doctype|html)/i', $body ) ) {
			return 'bad';
		}$hls = stripos( $type, 'mpegurl' ) !== false || preg_match( '/\.m3u8(?:\?|$)/i', $url ) || strpos( ltrim( $body ), '#EXTM3U' ) === 0;
		if ( $hls ) {
			return strpos( ltrim( $body ), '#EXTM3U' ) === 0 ? 'ok' : 'bad';
		}if ( stripos( $type, 'video/' ) === 0 || strpos( substr( $body, 0, 32 ), 'ftyp' ) !== false || substr( $body, 0, 4 ) === "\x1a\x45\xdf\xa3" ) {
			return 'ok';
		}return 'suspect';}
	static function probe( $url ) {
		$at     = time();
		$result = function ( $status, $code, $detail ) use ( $at ) {
			return array(
				'status' => $status,
				'code'   => $code,
				'detail' => $detail,
				'at'     => $at,
			);
		};
		if ( ! self::url( $url ) ) {
			return $result( 'bad', 0, 'آدرس نامعتبر یا غیرمجاز' );
		}
		$args = array(
			'timeout'             => 5,
			'redirection'         => 2,
			'limit_response_size' => 4096,
			'headers'             => array(
				'Range'           => 'bytes=0-4095',
				'Accept-Encoding' => 'identity',
			),
		);
		$r    = wp_safe_remote_get( $url, $args );
		if ( ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) === 416 ) {
			unset( $args['headers']['Range'] );
			$r = wp_safe_remote_get( $url, $args );}
		if ( is_wp_error( $r ) ) {
			return $result( 'suspect', 0, $r->get_error_code() );
		}
		$code    = (int) wp_remote_retrieve_response_code( $r );
		$type    = (string) wp_remote_retrieve_header( $r, 'content-type' );
		$body    = wp_remote_retrieve_body( $r );
		$status  = self::classify( $code, $type, $body, $url );
		$details = array(
			401 => 'نیازمند احراز هویت',
			403 => 'دسترسی ممنوع از سرور وردپرس',
			404 => 'فایل پیدا نشد',
			410 => 'فایل حذف شده',
			429 => 'محدودیت درخواست',
		);
		return $result( $status, $code, $details[ $code ] ?? ( $status === 'ok' ? 'پاسخ اولیه ویدیو معتبر است' : ( $status === 'bad' ? 'پاسخ ویدیویی نامعتبر' : 'پاسخ نامطمئن؛ نیازمند بررسی مجدد' ) ) );
	}
	static function sources( $id ) {
		$out = array( 'main' => self::meta( $id, 'url' ) );
		if ( $u = self::meta( $id, 'backup' ) ) {
			$out['backup'] = $u;
		}foreach ( self::quality_no_dns( self::meta( $id, 'qualities' ) ) as $q => $u ) {
			$out[ 'q' . $q ] = $u;
		}return $out;}
	static function label( $key ) {
		return $key === 'main' ? 'اصلی' : ( $key === 'backup' ? 'جایگزین' : substr( $key, 1 ) . 'p' );}
	static function status_label( $s ) {
		return array(
			'bad'       => 'خراب',
			'suspect'   => 'مشکوک',
			'ok'        => 'سالم',
			'unchecked' => 'بررسی نشده',
		)[ $s ] ?? 'بررسی نشده';}
	static function check( $id ) {
		$sources = self::sources( $id );
		$health  = array();
		foreach ( $sources as $key => $url ) {
			$health[ $key ] = self::probe( $url );
		}
		if ( $sources !== self::sources( $id ) ) {
			return;
		}
		$statuses = array_column( $health, 'status' );
		$overall  = in_array( 'bad', $statuses, true ) ? 'bad' : ( in_array( 'suspect', $statuses, true ) ? 'suspect' : 'ok' );
		update_post_meta( $id, '_sl_health', $health );
		update_post_meta( $id, '_sl_status', $health['main']['status'] );
		update_post_meta( $id, '_sl_backup_status', $health['backup']['status'] ?? '' );
		update_post_meta( $id, '_sl_any_status', $overall );
		update_post_meta( $id, '_sl_checked', time() );
	}
	static function batch() {
		if ( ! add_option( 'sl_check_lock', time(), '', false ) ) {
			if ( time() - (int) get_option( 'sl_check_lock' ) > 600 ) {
				delete_option( 'sl_check_lock' );
			}return;
		}try {
			$ids = get_posts(
				array(
					'post_type'   => self::EP,
					'post_status' => 'publish',
					'numberposts' => 1,
					'fields'      => 'ids',
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'meta_query'  => array(
						'relation' => 'OR',
						array(
							'key'     => '_sl_checked',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_sl_checked',
							'value'   => time() - 21600,
							'compare' => '<',
							'type'    => 'NUMERIC',
						),
					),
				)
			);
			foreach ( $ids as $id ) {
				self::check( $id );
			}
		} finally {
			delete_option( 'sl_check_lock' );}}
	static function manual() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}$id = isset( $_GET['id'] ) && is_string( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		check_admin_referer( 'sl_check_' . $id );
		if ( get_post_type( $id ) !== self::EP ) {
			wp_die( 'Invalid episode' );
		}if ( ! add_option( 'sl_check_lock', time(), '', false ) ) {
			delete_post_meta( $id, '_sl_checked' );
		} else {
			try {
				self::check( $id );
			} finally {
				delete_option( 'sl_check_lock' );
			}
		}wp_safe_redirect( admin_url( 'admin.php?page=sl-health' ) );
		exit;}
	static function queue() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}check_admin_referer( 'sl_queue' );
		$raw = isset( $_POST['app'] ) && is_string( $_POST['app'] ) ? wp_unslash( $_POST['app'] ) : '';
		if ( ! preg_match( '/^(0|[1-9][0-9]*)$/D', $raw ) ) {
			wp_die( 'Invalid app', '', array( 'response' => 400 ) );
		}$app = absint( $raw );
		if ( $app && get_post_type( $app ) !== self::APP ) {
			wp_die( 'Invalid app', '', array( 'response' => 400 ) );
		}$args = array(
			'post_type'   => self::EP,
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
		);
		if ( $app ) {
			$args['meta_query'] = array(
				array(
					'key'   => '_sl_app',
					'value' => $app,
				),
			);
		}foreach ( get_posts( $args ) as $id ) {
			delete_post_meta( $id, '_sl_checked' );
		}wp_safe_redirect( admin_url( 'admin.php?page=sl-health&queued=1' . ( $app ? '&app=' . $app : '' ) ) );
		exit;}
	static function health() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$app    = isset( $_GET['app'] ) && is_string( $_GET['app'] ) ? absint( wp_unslash( $_GET['app'] ) ) : 0;
		$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$page   = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$base   = array(
			'post_type'      => self::EP,
			'post_status'    => 'publish',
			'posts_per_page' => 25,
			'paged'          => $page,
			'meta_query'     => array(),
		);
		if ( $app ) {
			$base['meta_query'][] = array(
				'key'   => '_sl_app',
				'value' => $app,
			);
		}
		echo '<div class="wrap" dir="rtl"><h1>سلامت لینک‌های پخش</h1><p>پایش فقط در وردپرس انجام می‌شود. بررسی اولیه فایل به معنی تضمین پخش کامل یا دسترسی از شبکه کاربران نیست.</p>';
		if ( isset( $_GET['queued'] ) ) {
			echo '<div class="notice notice-success"><p>درخواست بررسی ثبت شد؛ پردازش به‌صورت نوبتی با WP-Cron انجام می‌شود.</p></div>';
		}
		echo '<p>';
		foreach ( array( 'bad', 'suspect', 'ok', 'unchecked' ) as $st ) {
			$args                   = $base;
			$args['posts_per_page'] = 1;
			$args['paged']          = 1;
			$args['fields']         = 'ids';
			$args['meta_query'][]   = $st === 'unchecked' ? array(
				'key'     => '_sl_any_status',
				'compare' => 'NOT EXISTS',
			) : array(
				'key'   => '_sl_any_status',
				'value' => $st,
			);
			$count                  = new WP_Query( $args );
			echo '<a class="button" style="margin:4px" href="' . esc_url( admin_url( 'admin.php?page=sl-health&status=' . $st . '&app=' . $app ) ) . '">' . esc_html( self::status_label( $st ) ) . ' : ' . esc_html( $count->found_posts ) . '</a>';
		}echo '</p>';
		echo '<form method="get"><input type="hidden" name="page" value="sl-health"><select name="app"><option value="0">تمام اپلیکیشن‌ها</option>';
		foreach ( get_posts(
			array(
				'post_type'   => self::APP,
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		) as $a ) {
			echo '<option value="' . esc_attr( $a->ID ) . '" ' . selected( $app, $a->ID, false ) . '>' . esc_html( $a->post_title ) . '</option>';
		}echo '</select> <select name="status"><option value="">همه وضعیت‌ها</option>';
		foreach ( array( 'bad', 'suspect', 'ok', 'unchecked' ) as $st ) {
			echo '<option value="' . esc_attr( $st ) . '" ' . selected( $status, $st, false ) . '>' . esc_html( self::status_label( $st ) ) . '</option>';
		}echo '</select> <button class="button">فیلتر</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:12px 0"><input type="hidden" name="action" value="sl_queue"><input type="hidden" name="app" value="' . esc_attr( $app ) . '">';
		wp_nonce_field( 'sl_queue' );
		echo '<button class="button button-primary">صف بررسی ' . ( $app ? 'این سریال' : 'همه سریال‌ها' ) . '</button></form>';
		if ( in_array( $status, array( 'bad', 'suspect', 'ok', 'unchecked' ), true ) ) {
			$base['meta_query'][] = $status === 'unchecked' ? array(
				'key'     => '_sl_any_status',
				'compare' => 'NOT EXISTS',
			) : array(
				'key'   => '_sl_any_status',
				'value' => $status,
			);
		}$q = new WP_Query( $base );
		echo '<table class="widefat striped"><thead><tr><th>سریال / قسمت</th><th>لینک و نوع</th><th>وضعیت</th><th>HTTP / علت</th><th>آخرین بررسی</th><th>عملیات</th></tr></thead><tbody>';
		foreach ( $q->posts as $ep ) {
			$id     = $ep->ID;
			$health = self::meta( $id, 'health', array() );
			foreach ( self::sources( $id ) as $key => $url ) {
				$h      = is_array( $health ) ? ( $health[ $key ] ?? array() ) : array();
					$st = $h['status'] ?? 'unchecked';
				if ( $status === 'bad' && $st !== 'bad' ) {
					continue;
				}$color = array(
					'bad'       => '#b32d2e',
					'suspect'   => '#996800',
					'ok'        => '#008a20',
					'unchecked' => '#646970',
				)[ $st ] ?? '#646970';
				echo '<tr><td>' . esc_html( get_the_title( (int) self::meta( $id, 'app' ) ) . ' / فصل ' . self::meta( $id, 'season', 1 ) . ' / قسمت ' . self::meta( $id, 'number', 1 ) ) . '</td><td>' . esc_html( self::label( $key ) ) . '<br><code dir="ltr" style="overflow-wrap:anywhere">' . esc_html( $url ) . '</code></td><td style="color:' . esc_attr( $color ) . '"><strong>' . esc_html( self::status_label( $st ) ) . '</strong></td><td>' . esc_html( ( $h['code'] ?? 0 ) ?: '—' ) . '<br>' . esc_html( $h['detail'] ?? '—' ) . '</td><td>' . esc_html( isset( $h['at'] ) ? wp_date( 'Y-m-d H:i', $h['at'] ) : '—' ) . '</td><td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">اصلاح لینک</a> | <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sl_check&id=' . $id ), 'sl_check_' . $id ) ) . '">بررسی الآن</a></td></tr>';}
		}
		if ( ! $q->posts ) {
			echo '<tr><td colspan="6">موردی پیدا نشد.</td></tr>';
		}echo '</tbody></table>';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $page,
					'total'   => $q->max_num_pages,
				)
			)
		);
		echo '</div>';
	}
	static function adivery_id( $raw ) {
		$s = strtolower( trim( (string) $raw ) );
		return preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $s ) ? $s : '';}
	static function routes() {
		register_rest_route(
			'serial-lite/v1',
			'/apps/(?P<slug>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'api' ),
			)
		);}
	static function api( $r ) {
		$a = get_page_by_path( sanitize_title( $r['slug'] ), OBJECT, self::APP );
		if ( ! $a || $a->post_status !== 'publish' ) {
			return new WP_Error( 'sl_not_found', 'App not found', array( 'status' => 404 ) );
		}$id      = $a->ID;
		$items    = array();
		$episodes = get_posts(
			array(
				'post_type'   => self::EP,
				'post_status' => 'publish',
				'numberposts' => -1,
				'meta_key'    => '_sl_app',
				'meta_value'  => $id,
			)
		);
		foreach ( $episodes as $e ) {
			$i = $e->ID;
			$u = self::meta( $i, 'url' );
			if ( ! $u ) {
				continue;
			}$items[] = array(
				'id'          => $i,
				'title'       => $e->post_title,
				'season'      => (int) self::meta( $i, 'season', 1 ),
				'number'      => (int) self::meta( $i, 'number', 1 ),
				'url'         => $u,
				'backup'      => self::meta( $i, 'backup' ),
				'image'       => self::meta( $i, 'image' ),
				'subtitle'    => self::meta( $i, 'subtitle' ),
				'qualities'   => (object) self::quality_no_dns( self::meta( $i, 'qualities' ) ),
				'intro_start' => (int) self::meta( $i, 'intro_start', 0 ),
				'intro_end'   => (int) self::meta( $i, 'intro_end', 0 ),
			);
		}usort(
			$items,
			function ( $x, $y ) {
				return array( $x['season'], $x['number'], $x['id'] ) <=> array( $y['season'], $y['number'], $y['id'] );
			}
		);
		$data     = array(
			'schema'        => 1,
			'promotion'     => array( 'enabled' => false ),
			'adivery'       => array(
				'enabled'        => (bool) self::meta( $id, 'ad_enabled', 0 ) && (bool) self::meta( $id, 'ad_adult', 0 ) && self::adivery_id( self::meta( $id, 'adivery_app_id' ) ) !== '',
				'adult_only'     => (bool) self::meta( $id, 'ad_adult', 0 ),
				'app_id'         => self::adivery_id( self::meta( $id, 'adivery_app_id' ) ),
				'reward_enabled' => (bool) self::meta( $id, 'adivery_reward_enabled', 0 ),
				'reward_id'      => self::adivery_id( self::meta( $id, 'adivery_reward_id' ) ),
				'mid_enabled'    => (bool) self::meta( $id, 'adivery_mid_enabled', 0 ),
				'mid_id'         => self::adivery_id( self::meta( $id, 'adivery_mid_id' ) ),
				'mid_percent'    => max( 25, min( 75, (int) self::meta( $id, 'adivery_mid_percent', 50 ) ) ),
			),
			'market_url'    => self::meta( $id, 'market_url' ),
			'stats_enabled' => (bool) get_option( 'sl_stats_enabled', false ),
			'title'         => $a->post_title,
			'poster'        => self::meta( $id, 'poster' ),
			'description'   => self::meta( $id, 'description' ),
			'accent'        => self::meta( $id, 'accent', '#7957E8' ),
			'min_version'   => (int) self::meta( $id, 'min_version', 0 ),
			'update_url'    => self::meta( $id, 'update_url' ),
			'maintenance'   => (bool) self::meta( $id, 'maintenance', 0 ),
			'episodes'      => $items,
		);
		$etag     = '"' . hash( 'sha256', wp_json_encode( $data ) ) . '"';
		$response = new WP_REST_Response( $r->get_header( 'if-none-match' ) === $etag ? null : $data, $r->get_header( 'if-none-match' ) === $etag ? 304 : 200 );
		$response->header( 'ETag', $etag );
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;}
	static function quality_no_dns( $raw ) {
		$out = array();
		foreach ( preg_split( '/\R/', (string) $raw ) as $line ) {
			$p = explode( '|', $line, 2 );
			if ( count( $p ) === 2 ) {
				$out[ $p[0] ] = $p[1];
			}
		}return $out;}
}
require_once __DIR__ . '/includes/stats.php';
require_once __DIR__ . '/includes/admin-tools.php';
Serial_Lite_Admin_Tools::boot();
Serial_Lite_Stats::boot();
Serial_Lite::boot();
register_activation_hook( __FILE__, array( Serial_Lite::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Serial_Lite::class, 'deactivate' ) );
