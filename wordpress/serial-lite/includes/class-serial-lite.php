<?php
/**
 * Catalog administration and link health monitoring.
 *
 * @package SerialLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog, link health monitoring and content administration.
 */
final class Serial_Lite {
	const APP           = 'sl_app';
	const EP            = 'sl_episode';
	const CRON          = 'sl_check_links';
	const CONTINUE_CRON = 'sl_check_links_continue';
	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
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
		add_action( self::CONTINUE_CRON, array( self::class, 'batch' ) );
		add_action( 'init', array( self::class, 'ensure_schedule' ) );
		add_filter(
			'cron_schedules',
			function ( array $s ): array {
				$s['sl_quarter_hour'] = array(
					'interval' => 15 * MINUTE_IN_SECONDS,
					'display'  => 'Serial Lite quarter hour',
				);
				return $s;
			}
		);
		add_action( 'admin_post_sl_check', array( self::class, 'manual' ) );
		add_action( 'admin_post_sl_queue', array( self::class, 'queue' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}
	/**
	 * Schedule periodic link checks.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::ensure_schedule();
		Serial_Lite_Stats::install();
	}

	/**
	 * Migrate the former one-minute recurring event to a discovery schedule.
	 *
	 * @return void
	 */
	public static function ensure_schedule(): void {
		if ( 'sl_quarter_hour' === wp_get_schedule( self::CRON ) ) {
			return;
		}
		if ( wp_next_scheduled( self::CRON ) ) {
			wp_clear_scheduled_hook( self::CRON );
		}
		$start = time();
		$start = $start - $start % MINUTE_IN_SECONDS + MINUTE_IN_SECONDS;
		wp_schedule_event( $start, 'sl_quarter_hour', self::CRON );
	}

	/**
	 * Continue checking only while pending work exists.
	 *
	 * @return void
	 */
	private static function schedule_more(): void {
		if ( ! wp_next_scheduled( self::CONTINUE_CRON ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CONTINUE_CRON );
		}
	}
	/**
	 * Remove scheduled events.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( self::CONTINUE_CRON );
		wp_clear_scheduled_hook( 'sl_stats_cleanup' );
		wp_clear_scheduled_hook( 'sl_broken_digest' );}
	/**
	 * Register private content types.
	 *
	 * @return void
	 */
	public static function types(): void {
		register_post_type( 'sl_app', self::post_type_args( 'اپلیکیشن‌ها', 'اپلیکیشن' ) );
		register_post_type( 'sl_episode', self::post_type_args( 'قسمت‌ها', 'قسمت' ) );
	}

	/**
	 * Build private administrator-only post type settings.
	 *
	 * @param string $plural Plural display label.
	 * @param string $singular Singular display label.
	 * @return array{labels:array<string,string>,public:bool,show_ui:bool,show_in_menu:string,supports:list<string>,capability_type:string,map_meta_cap:bool,capabilities:array<string,string>}
	 */
	private static function post_type_args( string $plural, string $singular ): array {
		return array(
			'labels'          => array(
				'name'          => $plural,
				'singular_name' => $singular,
				'add_new_item'  => 'افزودن ' . $singular,
				'edit_item'     => 'ویرایش ' . $singular,
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'sl-dashboard',
			'supports'        => array( 'title' ),
			'capability_type' => 'post',
			// Treat manage_options as a primitive capability for every operation.
			'map_meta_cap'    => false,
			'capabilities'    => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ), 'manage_options' ),
		);
	}

	/**
	 * Register management pages.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_menu_page( 'مدیریت سریال', 'اپ سریالی', 'manage_options', 'sl-dashboard', array( self::class, 'dashboard' ), 'dashicons-video-alt3', 26 );
		add_submenu_page( 'sl-dashboard', 'سلامت لینک‌ها', 'سلامت لینک‌ها', 'manage_options', 'sl-health', array( self::class, 'health' ) );}
	/**
	 * Read and normalize metadata according to its fallback type.
	 *
	 * @param int                                                                          $id Post ID.
	 * @param string                                                                       $key Metadata key.
	 * @param int|string|array<string, array{status:string,code:int,detail:string,at:int}> $fallback Fallback value.
	 * @return int|string|array<string, array{status:string,code:int,detail:string,at:int}>
	 * @phpstan-return ($fallback is int ? int : ($fallback is string ? string : array<string, array{status:string,code:int,detail:string,at:int}>))
	 */
	public static function meta( int $id, string $key, $fallback = '' ) {
		$v = get_post_meta( $id, '_sl_' . $key, true );
		if ( is_array( $fallback ) ) {
			if ( ! is_array( $v ) ) {
				return $fallback;
			}
			$out = array();
			foreach ( $v as $source => $row ) {
				if ( is_string( $source ) && is_array( $row ) && isset( $row['status'], $row['code'], $row['detail'], $row['at'] ) && is_string( $row['status'] ) && is_int( $row['code'] ) && is_string( $row['detail'] ) && is_int( $row['at'] ) ) {
					$out[ $source ] = array(
						'status' => $row['status'],
						'code'   => $row['code'],
						'detail' => $row['detail'],
						'at'     => $row['at'],
					);
				}
			}
			return $out;
		}
		if ( is_int( $fallback ) ) {
			return is_numeric( $v ) ? (int) $v : $fallback;
		}
		return is_string( $v ) && '' !== $v ? $v : ( is_int( $v ) ? (string) $v : $fallback );
	}
	/**
	 * Return editable field labels.
	 *
	 * @param string $type type.
	 * @return array<string, string>
	 */
	public static function fields( string $type ): array {
		return self::APP === $type ? array(
			'poster'                 => 'لینک پوستر',
			'splash_image'           => 'لینک تصویر اسپلش (اختیاری، HTTPS)',
			'description'            => 'توضیحات سریال',
			'accent'                 => 'رنگ اصلی (HEX)',
			'min_version'            => 'حداقل نسخه اپ (عدد)',
			'update_url'             => 'لینک به‌روزرسانی',
			'maintenance'            => 'تعمیرات (۱ یا ۰)',
			'ad_enabled'             => 'تبلیغات ادیوری فعال (۱ یا ۰)',
			'ad_adult'               => 'صرفاً مخاطب بزرگسال و مجاز (۱ یا ۰؛ پیش‌فرض خاموش)',
			'adivery_app_id'         => 'شناسه اپ در ادیوری',
			'adivery_banner_id'      => 'شناسه جایگاه بنر ادیوری',
			'adivery_banner_enabled' => 'بنر ادیوری فعال (۱ یا ۰)',
			'adivery_reward_id'      => 'شناسه تبلیغ جایزه‌دار قبل از پخش',
			'adivery_vast_pre_id'    => 'شناسه جایگاه VAST ادیوری قبل از پخش',
			'adivery_vast_mid_id'    => 'شناسه جایگاه VAST ادیوری میان‌پخش',
			'adivery_pre_id'         => 'شناسه جایگاه تمام‌صفحه ادیوری قبل از پخش',
			'adivery_pre_enabled'    => 'تبلیغ تمام‌صفحه قبل از پخش فعال (۱ یا ۰)',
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
			'qualities'   => 'کیفیت‌های دیگر: هر خط 720|https://... یا 1080hq|https://... یا bluray|https://...',
			'intro_start' => 'شروع تیتراژ (ثانیه)',
			'intro_end'   => 'پایان تیتراژ (ثانیه)',
		);}
	/**
	 * Register edit metaboxes.
	 *
	 * @return void
	 */
	public static function boxes(): void {
		foreach ( array( self::APP, self::EP ) as $t ) {
			add_meta_box( 'sl-fields', 'اطلاعات سریال و پخش', array( self::class, 'form' ), $t, 'normal', 'high' );
		}}
	/**
	 * Render the content editor.
	 *
	 * @param WP_Post $post post.
	 * @return void
	 */
	public static function form( WP_Post $post ): void {
		wp_nonce_field( 'sl_save', 'sl_nonce' );
		echo '<div dir="rtl">';
		foreach ( self::fields( $post->post_type ) as $k => $label ) {
			$v = self::meta( $post->ID, $k, in_array( $k, array( 'season', 'number' ), true ) ? '1' : '' );
			echo '<p><label for="sl_' . esc_attr( $k ) . '"><strong>' . esc_html( $label ) . '</strong></label><br>';
			if ( 'app' === $k ) {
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
		if ( self::EP === $post->post_type ) {
			echo '<p>وضعیت اصلی: ' . esc_html( self::meta( $post->ID, 'status', 'بررسی نشده' ) ) . ' | جایگزین: ' . esc_html( self::meta( $post->ID, 'backup_status', '—' ) ) . '</p>';
		}
	}
	/**
	 * Validate an HTTPS URL for server-side requests.
	 *
	 * @param string $raw raw.
	 * @return string
	 */
	public static function url( string $raw ): string {
		$u = esc_url_raw( trim( (string) $raw ), array( 'https' ) );
		return $u && 'https' === strtolower( (string) wp_parse_url( $u, PHP_URL_SCHEME ) ) && wp_http_validate_url( $u ) ? $u : '';}
	/**
	 * Parse and validate alternate quality URLs.
	 *
	 * @param string $raw raw.
	 * @return array<int|string, string>
	 */
	public static function quality( string $raw ): array {
		$out   = array();
		$lines = preg_split( '/\R/', $raw );
		foreach ( false === $lines ? array() : $lines as $line ) {
			$p = explode( '|', $line, 2 );
			if ( 2 === count( $p ) && preg_match( '/^(360|480|720|1080|1440|2160|1080hq|bluray)$/D', strtolower( trim( $p[0] ) ) ) ) {
				$u = self::url( $p[1] );
				if ( '' !== $u ) {
					$out[ strtolower( trim( $p[0] ) ) ] = $u;
				}
			}
		}return $out;}
	/**
	 * Validate and persist authorized editor submissions.
	 *
	 * @param int     $id id.
	 * @param WP_Post $post post.
	 * @return void
	 */
	public static function save( int $id, WP_Post $post ): void {
		if ( $id < 1 || ! in_array( $post->post_type, array( self::APP, self::EP ), true ) || ! isset( $_POST['sl_nonce'] ) || ! is_string( $_POST['sl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sl_nonce'] ) ), 'sl_save' ) || ! current_user_can( 'manage_options' ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}
		$old = array( self::meta( $id, 'url' ), self::meta( $id, 'backup' ), self::meta( $id, 'qualities' ) );
		foreach ( self::fields( $post->post_type ) as $k => $label ) {
			if ( ! isset( $_POST[ 'sl_' . $k ] ) || ! is_string( $_POST[ 'sl_' . $k ] ) ) {
				continue;
			}
			// Validate by field type below before persistence; preserving encoded media URLs is essential.
			$v = serial_lite_validate_payload( wp_unslash( $_POST[ 'sl_' . $k ] ) );
			if ( null === $v ) {
				continue;
			}
			if ( in_array( $k, array( 'poster', 'splash_image', 'url', 'backup', 'image', 'subtitle', 'update_url', 'ad_url', 'market_url' ), true ) ) {
				$v = self::url( $v );
			} elseif ( in_array( $k, array( 'app', 'season', 'number', 'intro_start', 'intro_end', 'min_version', 'maintenance', 'ad_enabled', 'ad_adult', 'adivery_banner_enabled', 'adivery_reward_enabled', 'adivery_pre_enabled', 'adivery_mid_enabled', 'adivery_mid_percent' ), true ) ) {
				$v = max( in_array( $k, array( 'season', 'number' ), true ) ? 1 : 0, absint( $v ) );
			} elseif ( in_array( $k, array( 'adivery_app_id', 'adivery_banner_id', 'adivery_reward_id', 'adivery_pre_id', 'adivery_mid_id', 'adivery_vast_pre_id', 'adivery_vast_mid_id' ), true ) ) {
				$v = self::adivery_id( $v );
			} elseif ( 'accent' === $k ) {
				$color = sanitize_hex_color( $v );
				$v     = $color ? $color : '#7957E8';
			} elseif ( 'qualities' === $k ) {
				$q = self::quality( $v );
				$v = implode(
					"\n",
					array_map(
						function ( $k, string $u ): string {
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
		if ( self::EP === $post->post_type ) {
			if ( ! self::meta( $id, 'url' ) || self::APP !== get_post_type( (int) self::meta( $id, 'app' ) ) ) {
				if ( 'publish' === $post->post_status ) {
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
			}if ( array( self::meta( $id, 'url' ), self::meta( $id, 'backup' ), self::meta( $id, 'qualities' ) ) !== $old ) {
				foreach ( array( 'status', 'backup_status', 'checked', 'quality_status', 'health', 'any_status' ) as $k ) {
						delete_post_meta( $id, '_sl_' . $k );
				}
			}
		}
	}
	/**
	 * Render a content validation notice.
	 *
	 * @return void
	 */
	public static function notice(): void {
		if ( get_transient( 'sl_invalid_' . get_current_user_id() ) ) {
			delete_transient( 'sl_invalid_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>قسمت بدون اپلیکیشن معتبر و لینک HTTPS قابل انتشار نیست؛ پیش‌نویس شد.</p></div>';}}
	/**
	 * Return episode list columns.
	 *
	 * @param array<string, string> $c Existing columns.
	 * @return array<string, string>
	 */
	public static function columns( array $c ): array {
		return array(
			'cb'        => $c['cb'],
			'title'     => 'عنوان',
			'sl_app'    => 'اپ / فصل / قسمت',
			'sl_url'    => 'لینک پخش',
			'sl_status' => 'سلامت',
			'date'      => 'تاریخ',
		);}
	/**
	 * Render an episode list column.
	 *
	 * @param string $c c.
	 * @param int    $id id.
	 * @return void
	 */
	public static function column( string $c, int $id ): void {
		if ( 'sl_app' === $c ) {
			echo esc_html( get_the_title( (int) self::meta( $id, 'app' ) ) . ' / ' . self::meta( $id, 'season', 1 ) . ' / ' . self::meta( $id, 'number', 1 ) );
		}if ( 'sl_url' === $c ) {
			echo '<code style="overflow-wrap:anywhere">' . esc_html( self::meta( $id, 'url' ) ) . '</code>';
		}if ( 'sl_status' === $c ) {
			echo esc_html( self::meta( $id, 'status', 'unchecked' ) ) . ' | ' . esc_html( self::meta( $id, 'backup_status', '—' ) ) . '<br>' . esc_html( self::meta( $id, 'checked' ) ? self::format_checked_date( self::meta( $id, 'checked', 0 ) ) : '—' );
			echo '<br><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sl_check&id=' . $id ), 'sl_check_' . $id ) ) . '">بررسی الآن</a>';}}
	/**
	 * Render the read-only status filter.
	 *
	 * @param string $type type.
	 * @return void
	 */
	public static function filters( string $type ): void {
		if ( self::EP !== $type ) {
			return;
		}$v = '';
		if ( isset( $_GET['sl_status_nonce'] ) && is_string( $_GET['sl_status_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['sl_status_nonce'] ) ), 'sl_filter_status' ) ) {
			$v = isset( $_GET['sl_status'] ) && is_string( $_GET['sl_status'] ) ? sanitize_key( wp_unslash( $_GET['sl_status'] ) ) : '';
		}
		wp_nonce_field( 'sl_filter_status', 'sl_status_nonce', false );
		echo '<select name="sl_status"><option value="">همه وضعیت‌ها</option>';
		foreach ( array(
			'bad'       => 'خراب',
			'suspect'   => 'مشکوک',
			'ok'        => 'سالم',
			'unchecked' => 'بررسی نشده',
		) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $v, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}echo '</select>';}
	/**
	 * Apply the status filter to the main admin query.
	 *
	 * @param WP_Query $q q.
	 * @return void
	 */
	public static function filter_query( WP_Query $q ): void {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! $q->is_main_query() || self::EP !== $q->get( 'post_type' ) ) {
			return;
		}
		if ( ! isset( $_GET['sl_status_nonce'] ) || ! is_string( $_GET['sl_status_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['sl_status_nonce'] ) ), 'sl_filter_status' ) ) {
			return;
		}
		if ( ! isset( $_GET['sl_status'] ) || ! is_string( $_GET['sl_status'] ) ) {
			return;
		}$v = sanitize_key( wp_unslash( $_GET['sl_status'] ) );
		if ( 'unchecked' === $v ) {
			$q->set(
				'meta_query',
				array(
					array(
						'key'     => '_sl_any_status',
						'compare' => 'NOT EXISTS',
					),
				)
			);
		} elseif ( in_array( $v, array( 'bad', 'suspect', 'ok' ), true ) ) {
			$q->set(
				'meta_query',
				array(
					array(
						'key'   => '_sl_any_status',
						'value' => $v,
					),
				)
			);
		}}
	/**
	 * Register the link health dashboard widget.
	 *
	 * @return void
	 */
	public static function dashboard_widget(): void {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'sl_broken_links', 'اپ سریالی: لینک‌های خراب', array( self::class, 'widget_content' ) );
		}}
	/**
	 * Render the dashboard widget.
	 *
	 * @return void
	 */
	public static function widget_content(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}self::broken_table( 5, true );}
	/**
	 * Count published episodes in a health state.
	 *
	 * @param string $status status.
	 * @return int
	 */
	public static function health_count( string $status ): int {
		$q = new WP_Query(
			array(
				'post_type'      => self::EP,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Existing post metadata stores the application and season relationships.
				'meta_query'     => array(
					'unchecked' === $status ? array(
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
	/**
	 * Collect failed URLs for an episode.
	 *
	 * @param int $id id.
	 * @return list<array{key:string,url:string,health:array{status:string,code:int,detail:string,at:int}}>
	 */
	public static function broken_rows( int $id ): array {
		$health = self::meta( $id, 'health', array() );
		$rows   = array();
		foreach ( self::sources( $id ) as $key => $url ) {
			$h = $health[ $key ] ?? array();
			if ( 'bad' === ( $h['status'] ?? '' ) ) {
				$rows[] = array(
					'key'    => $key,
					'url'    => $url,
					'health' => $h,
				);
			}
		}return $rows;}
	/**
	 * Render a bounded table of broken links.
	 *
	 * @param int  $limit limit.
	 * @param bool $compact compact.
	 * @return void
	 */
	public static function broken_table( int $limit = 10, bool $compact = false ): void {
		$q         = new WP_Query(
			array(
				'post_type'      => self::EP,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Existing post metadata stores the application and season relationships.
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
			foreach ( $q->posts ?? array() as $ep ) {
				if ( ! $ep instanceof WP_Post ) {
					continue;
				}
				$id = $ep->ID;
				foreach ( self::broken_rows( $id ) as $row ) {
					$h    = $row['health'];
					$when = self::format_checked_date( $h['at'] );
					echo '<tr><td>' . esc_html( get_the_title( (int) self::meta( $id, 'app' ) ) . ' / فصل ' . self::meta( $id, 'season', 1 ) . ' / قسمت ' . self::meta( $id, 'number', 1 ) ) . '</td><td><strong style="color:#b32d2e">' . esc_html( self::label( $row['key'] ) . ' | ' . ( $h['code'] ? $h['code'] : '—' ) ) . '</strong><br><span>' . esc_html( $h['detail'] ) . '</span><br><code dir="ltr" style="overflow-wrap:anywhere;white-space:normal">' . esc_html( $row['url'] ) . '</code>' . ( $compact ? '<br>' . esc_html( $when ) : '' ) . '</td>' . ( $compact ? '' : '<td>' . esc_html( $when ) . '</td>' ) . '<td><a href="' . esc_url( get_edit_post_link( $id ) ?? '' ) . '">اصلاح لینک</a><br><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sl_check&id=' . $id ), 'sl_check_' . $id ) ) . '">بررسی مجدد</a></td></tr>';}
			}
			echo '</tbody></table></div>';}
		echo '<p><a class="button" href="' . esc_url( self::health_url( '&status=bad' ) ) . '">همه لینک‌های خراب</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=sl-health' ) ) . '">سلامت لینک‌ها</a></p></div>';
	}
	/**
	 * Render the main administrative dashboard.
	 *
	 * @return void
	 */
	public static function dashboard(): void {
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
			echo '<p><a href="' . esc_url( self::health_url( '&status=' . $v ) ) . '">' . esc_html( $label ) . ' : ' . esc_html( self::health_count( $v ) ) . '</a></p>';
		}echo '<p>API: <code>' . esc_html( rest_url( 'serial-lite/v1/apps/' ) ) . '{slug}</code></p><p>بررسی خودکار: کشف کارهای عقب‌افتاده هر ۱۵ دقیقه؛ ادامه صف در صورت وجود کار، یک قسمت در هر نوبت؛ فاصله هدف بررسی هر قسمت ۶ ساعت.</p></div>';}
	/**
	 * Classify a bounded HTTP response.
	 *
	 * @param int    $code code.
	 * @param string $type type.
	 * @param string $body body.
	 * @param string $url url.
	 * @return string
	 */
	public static function classify( int $code, string $type, string $body, string $url ): string {
		if ( in_array( $code, array( 401, 403, 404, 410 ), true ) ) {
			return 'bad';
		}if ( 429 === $code || $code >= 500 || 0 === $code ) {
			return 'suspect';
		}if ( ! in_array( $code, array( 200, 206 ), true ) ) {
			return 'suspect';
		}if ( false !== stripos( $type, 'text/html' ) || preg_match( '/^\s*<(?:!doctype|html)/i', $body ) ) {
			return 'bad';
		}$hls = false !== stripos( $type, 'mpegurl' ) || preg_match( '/\.m3u8(?:\?|$)/i', $url ) || 0 === strpos( ltrim( $body ), '#EXTM3U' );
		if ( $hls ) {
			return 0 === strpos( ltrim( $body ), '#EXTM3U' ) ? 'ok' : 'bad';
		}if ( 0 === stripos( $type, 'video/' ) || false !== strpos( substr( $body, 0, 32 ), 'ftyp' ) || "\x1a\x45\xdf\xa3" === substr( $body, 0, 4 ) ) {
			return 'ok';
		}return 'suspect';}
	/**
	 * Probe a validated media URL.
	 *
	 * @param string $url url.
	 * @return array{status:string,code:int,detail:string,at:int}
	 */
	public static function probe( string $url ): array {
		$at     = time();
		$result = function ( string $status, int $code, string $detail ) use ( $at ): array {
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
		if ( ! is_wp_error( $r ) && 416 === (int) wp_remote_retrieve_response_code( $r ) ) {
			unset( $args['headers']['Range'] );
			$r = wp_safe_remote_get( $url, $args );}
		if ( is_wp_error( $r ) ) {
			return $result( 'suspect', 0, (string) $r->get_error_code() );
		}
		$code   = (int) wp_remote_retrieve_response_code( $r );
		$header = wp_remote_retrieve_header( $r, 'content-type' );
		$type   = is_string( $header ) ? $header : '';
		if ( is_array( $header ) ) {
			$type = implode( ', ', array_filter( $header, 'is_string' ) );
		}
		$body    = wp_remote_retrieve_body( $r );
		$status  = self::classify( $code, $type, $body, $url );
		$details = array(
			401 => 'نیازمند احراز هویت',
			403 => 'دسترسی ممنوع از سرور وردپرس',
			404 => 'فایل پیدا نشد',
			410 => 'فایل حذف شده',
			429 => 'محدودیت درخواست',
		);
		return $result( $status, $code, $details[ $code ] ?? ( 'ok' === $status ? 'پاسخ اولیه ویدیو معتبر است' : ( 'bad' === $status ? 'پاسخ ویدیویی نامعتبر' : 'پاسخ نامطمئن؛ نیازمند بررسی مجدد' ) ) );
	}
	/**
	 * Collect all playback source URLs.
	 *
	 * @param int $id id.
	 * @return array<string, string>
	 */
	public static function sources( int $id ): array {
		$out = array( 'main' => self::meta( $id, 'url' ) );
		$u   = self::meta( $id, 'backup' );
		if ( '' !== $u ) {
			$out['backup'] = $u;
		}foreach ( self::quality_no_dns( self::meta( $id, 'qualities' ) ) as $q => $u ) {
			$out[ 'q' . $q ] = $u;
		}return $out;}
	/**
	 * Return a source label.
	 *
	 * @param string $key key.
	 * @return string
	 */
	public static function label( string $key ): string {
		if ( 'q1080hq' === $key ) {
			return '1080p HQ';
		}
		if ( 'qbluray' === $key ) {
			return 'BluRay';
		}
		return 'main' === $key ? 'اصلی' : ( 'backup' === $key ? 'جایگزین' : substr( $key, 1 ) . 'p' );
	}
	/**
	 * Return a health status label.
	 *
	 * @param string $s s.
	 * @return string
	 */
	public static function status_label( string $s ): string {
		return array(
			'bad'       => 'خراب',
			'suspect'   => 'مشکوک',
			'ok'        => 'سالم',
			'unchecked' => 'بررسی نشده',
		)[ $s ] ?? 'بررسی نشده';}
	/**
	 * Check sources and persist results.
	 *
	 * @param int $id id.
	 * @return void
	 */
	public static function check( int $id ): void {
		$sources = self::sources( $id );
		$health  = array();
		foreach ( $sources as $key => $url ) {
			$health[ $key ] = self::probe( $url );
		}
		if ( self::sources( $id ) !== $sources ) {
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
	/**
	 * Process a bounded batch of due link checks.
	 *
	 * @return void
	 */
	public static function batch(): void {
		if ( ! add_option( 'sl_check_lock', time(), '', false ) ) {
			if ( time() - self::option_int( 'sl_check_lock' ) > 600 ) {
				delete_option( 'sl_check_lock' );
			}
			self::schedule_more();
			return;
		}
		try {
			$ids = get_posts(
				array(
					'post_type'   => self::EP,
					'post_status' => 'publish',
					'numberposts' => 2,
					'fields'      => 'ids',
					'orderby'     => 'ID',
					'order'       => 'ASC',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Existing post metadata stores the application and season relationships.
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
				break;
			}
			if ( count( $ids ) > 1 ) {
				self::schedule_more();
			}
		} finally {
			delete_option( 'sl_check_lock' );}}
	/**
	 * Handle an authorized single-episode check.
	 *
	 * @return void
	 */
	public static function manual(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}$id = isset( $_GET['id'] ) && is_string( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		check_admin_referer( 'sl_check_' . $id );
		if ( $id < 1 || self::EP !== get_post_type( $id ) ) {
			wp_die( 'Invalid episode' );
		}if ( ! add_option( 'sl_check_lock', time(), '', false ) ) {
			delete_post_meta( $id, '_sl_checked' );
			self::schedule_more();
		} else {
			try {
				self::check( $id );
			} finally {
				delete_option( 'sl_check_lock' );
			}
		}wp_safe_redirect( admin_url( 'admin.php?page=sl-health' ) );
		exit;}
	/**
	 * Queue authorized link checks.
	 *
	 * @return void
	 */
	public static function queue(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}check_admin_referer( 'sl_queue' );
		$raw = isset( $_POST['app'] ) && is_string( $_POST['app'] ) ? sanitize_text_field( wp_unslash( $_POST['app'] ) ) : '';
		if ( ! preg_match( '/^(0|[1-9][0-9]*)$/D', $raw ) ) {
			wp_die( 'Invalid app', '', array( 'response' => 400 ) );
		}$app = absint( $raw );
		if ( $app && self::APP !== get_post_type( $app ) ) {
			wp_die( 'Invalid app', '', array( 'response' => 400 ) );
		}$args = array(
			'post_type'   => self::EP,
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
		);
		if ( $app ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Existing post metadata stores the application and season relationships.
			$args['meta_query'] = array(
				array(
					'key'   => '_sl_app',
					'value' => $app,
				),
			);
		}foreach ( get_posts( $args ) as $id ) {
			if ( $id > 0 ) {
				delete_post_meta( $id, '_sl_checked' );
			}
		}
		self::schedule_more();
		wp_safe_redirect( self::health_url( '&queued=1' . ( $app ? '&app=' . $app : '' ) ) );
		exit;}
	/**
	 * Render the link health management screen.
	 *
	 * @return void
	 */
	public static function health(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$app    = 0;
		$status = '';
		$page   = 1;
		$queued = false;
		if ( isset( $_GET['sl_view_nonce'] ) && is_string( $_GET['sl_view_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['sl_view_nonce'] ) ), 'sl_view_health' ) ) {
			$app    = isset( $_GET['app'] ) && is_string( $_GET['app'] ) ? absint( wp_unslash( $_GET['app'] ) ) : 0;
			$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
			$page   = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
			$queued = isset( $_GET['queued'] );
		}
		$base = array(
			'post_type'      => self::EP,
			'post_status'    => 'publish',
			'posts_per_page' => 25,
			'paged'          => $page,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Existing post metadata stores the application and season relationships.
			'meta_query'     => array(),
		);
		if ( $app ) {
			$base['meta_query'][] = array(
				'key'   => '_sl_app',
				'value' => $app,
			);
		}
		echo '<div class="wrap" dir="rtl"><h1>سلامت لینک‌های پخش</h1><p>پایش فقط در وردپرس انجام می‌شود. بررسی اولیه فایل به معنی تضمین پخش کامل یا دسترسی از شبکه کاربران نیست.</p>';
		if ( $queued ) {
			echo '<div class="notice notice-success"><p>درخواست بررسی ثبت شد؛ پردازش به‌صورت نوبتی با WP-Cron انجام می‌شود.</p></div>';
		}
		echo '<p>';
		foreach ( array( 'bad', 'suspect', 'ok', 'unchecked' ) as $st ) {
			$args                   = $base;
			$args['posts_per_page'] = 1;
			$args['paged']          = 1;
			$args['fields']         = 'ids';
			$args['meta_query'][]   = 'unchecked' === $st ? array(
				'key'     => '_sl_any_status',
				'compare' => 'NOT EXISTS',
			) : array(
				'key'   => '_sl_any_status',
				'value' => $st,
			);
			$count                  = new WP_Query( $args );
			echo '<a class="button" style="margin:4px" href="' . esc_url( self::health_url( '&status=' . $st . '&app=' . $app ) ) . '">' . esc_html( self::status_label( $st ) ) . ' : ' . esc_html( $count->found_posts ) . '</a>';
		}echo '</p>';
		echo '<form method="get"><input type="hidden" name="page" value="sl-health">';
		wp_nonce_field( 'sl_view_health', 'sl_view_nonce', false );
		echo '<select name="app"><option value="0">تمام اپلیکیشن‌ها</option>';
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
			$base['meta_query'][] = 'unchecked' === $status ? array(
				'key'     => '_sl_any_status',
				'compare' => 'NOT EXISTS',
			) : array(
				'key'   => '_sl_any_status',
				'value' => $status,
			);
		}$q = new WP_Query( $base );
		echo '<table class="widefat striped"><thead><tr><th>سریال / قسمت</th><th>لینک و نوع</th><th>وضعیت</th><th>HTTP / علت</th><th>آخرین بررسی</th><th>عملیات</th></tr></thead><tbody>';
		foreach ( $q->posts ?? array() as $ep ) {
			if ( ! $ep instanceof WP_Post ) {
				continue;
			}
			$id     = $ep->ID;
			$health = self::meta( $id, 'health', array() );
			foreach ( self::sources( $id ) as $key => $url ) {
				$h      = $health[ $key ] ?? array();
					$st = $h['status'] ?? 'unchecked';
				if ( 'bad' === $status && 'bad' !== $st ) {
					continue;
				}$color = array(
					'bad'       => '#b32d2e',
					'suspect'   => '#996800',
					'ok'        => '#008a20',
					'unchecked' => '#646970',
				)[ $st ] ?? '#646970';
				echo '<tr><td>' . esc_html( get_the_title( (int) self::meta( $id, 'app' ) ) . ' / فصل ' . self::meta( $id, 'season', 1 ) . ' / قسمت ' . self::meta( $id, 'number', 1 ) ) . '</td><td>' . esc_html( self::label( $key ) ) . '<br><code dir="ltr" style="overflow-wrap:anywhere">' . esc_html( $url ) . '</code></td><td style="color:' . esc_attr( $color ) . '"><strong>' . esc_html( self::status_label( $st ) ) . '</strong></td><td>' . esc_html( ! empty( $h['code'] ) ? $h['code'] : '—' ) . '<br>' . esc_html( $h['detail'] ?? '—' ) . '</td><td>' . esc_html( isset( $h['at'] ) ? ( self::format_checked_date( $h['at'] ) ) : '—' ) . '</td><td><a href="' . esc_url( get_edit_post_link( $id ) ?? '' ) . '">اصلاح لینک</a> | <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sl_check&id=' . $id ), 'sl_check_' . $id ) ) . '">بررسی الآن</a></td></tr>';}
		}
		if ( ! $q->posts ) {
			echo '<tr><td colspan="6">موردی پیدا نشد.</td></tr>';
		}echo '</tbody></table>';
		echo wp_kses_post(
			( paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%', self::health_url( '&app=' . $app . '&status=' . $status ) ),
					'format'  => '',
					'current' => $page,
					'total'   => $q->max_num_pages,
				)
			) ?? '' )
		);
		echo '</div>';
	}
	/**
	 * Normalize an advertising placement identifier.
	 *
	 * @param string $raw raw.
	 * @return string
	 */
	public static function adivery_id( string $raw ): string {
		$s = strtolower( trim( (string) $raw ) );
		return preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $s ) ? $s : '';}
	/**
	 * Register the public catalog route.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			'serial-lite/v1',
			'/apps/(?P<slug>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'api' ),
			)
		);}
	/**
	 * Return the public catalog for a published application.
	 *
	 * @param WP_REST_Request $r r.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function api( WP_REST_Request $r ) {
		$slug = $r->get_param( 'slug' );
		if ( ! is_string( $slug ) ) {
			return new WP_Error( 'sl_not_found', 'App not found', array( 'status' => 404 ) );
		}
		$a = get_page_by_path( sanitize_title( $slug ), OBJECT, self::APP );
		if ( ! $a || 'publish' !== $a->post_status ) {
			return new WP_Error( 'sl_not_found', 'App not found', array( 'status' => 404 ) );
		}$id      = $a->ID;
		$items    = array();
		$episodes = get_posts(
			array(
				'post_type'   => self::EP,
				'post_status' => 'publish',
				'numberposts' => -1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Existing post metadata stores the application and season relationships.
				'meta_key'    => '_sl_app',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Existing post metadata stores the application and season relationships.
				'meta_value'  => (string) $id,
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
			function ( array $x, array $y ): int {
				return array( $x['season'], $x['number'], $x['id'] ) <=> array( $y['season'], $y['number'], $y['id'] );
			}
		);
		$data = array(
			'schema'        => 1,
			'promotion'     => array( 'enabled' => false ),
			'adivery'       => array(
				'enabled'        => (bool) self::meta( $id, 'ad_enabled', 0 ) && (bool) self::meta( $id, 'ad_adult', 0 ) && '' !== self::adivery_id( self::meta( $id, 'adivery_app_id' ) ),
				'adult_only'     => (bool) self::meta( $id, 'ad_adult', 0 ),
				'app_id'         => self::adivery_id( self::meta( $id, 'adivery_app_id' ) ),
				'banner_enabled' => (bool) self::meta( $id, 'adivery_banner_enabled', 0 ),
				'banner_id'      => self::adivery_id( self::meta( $id, 'adivery_banner_id' ) ),
				'reward_enabled' => (bool) self::meta( $id, 'adivery_reward_enabled', 0 ),
				'reward_id'      => self::adivery_id( self::meta( $id, 'adivery_reward_id' ) ),
				'pre_enabled'    => (bool) self::meta( $id, 'adivery_pre_enabled', 0 ),
				'vast_pre_id'    => self::adivery_id( self::meta( $id, 'adivery_vast_pre_id' ) ),
				'vast_mid_id'    => self::adivery_id( self::meta( $id, 'adivery_vast_mid_id' ) ),
				'pre_id'         => self::adivery_id( self::meta( $id, 'adivery_pre_id' ) ),
				'mid_enabled'    => (bool) self::meta( $id, 'adivery_mid_enabled', 0 ),
				'mid_id'         => self::adivery_id( self::meta( $id, 'adivery_mid_id' ) ),
				'mid_percent'    => max( 25, min( 75, (int) self::meta( $id, 'adivery_mid_percent', 50 ) ) ),
			),
			'market_url'    => self::meta( $id, 'market_url' ),
			'stats_enabled' => (bool) get_option( 'sl_stats_enabled', false ),
			'title'         => $a->post_title,
			'poster'        => self::meta( $id, 'poster' ),
			'splash_image'  => self::meta( $id, 'splash_image' ),
			'description'   => self::meta( $id, 'description' ),
			'accent'        => self::meta( $id, 'accent', '#7957E8' ),
			'min_version'   => (int) self::meta( $id, 'min_version', 0 ),
			'update_url'    => self::meta( $id, 'update_url' ),
			'maintenance'   => (bool) self::meta( $id, 'maintenance', 0 ),
			'episodes'      => $items,
		);
		$json = wp_json_encode( $data );
		if ( false === $json ) {
			return new WP_Error( 'sl_encoding_failed', 'Catalog encoding failed', array( 'status' => 500 ) );
		}
		$etag     = '"' . hash( 'sha256', $json ) . '"';
		$response = new WP_REST_Response( $r->get_header( 'if-none-match' ) === $etag ? null : $data, $r->get_header( 'if-none-match' ) === $etag ? 304 : 200 );
		$response->header( 'ETag', $etag );
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;}
	/**
	 * Parse stored quality URLs without network lookups.
	 *
	 * @param string $raw raw.
	 * @return array<int|string, string>
	 */
	public static function quality_no_dns( string $raw ): array {
		$out   = array();
		$lines = preg_split( '/\R/', $raw );
		foreach ( false === $lines ? array() : $lines as $line ) {
			$p = explode( '|', $line, 2 );
			if ( 2 === count( $p ) && preg_match( '/^(360|480|720|1080|1440|2160|1080hq|bluray)$/D', strtolower( trim( $p[0] ) ) ) && 'https' === wp_parse_url( $p[1], PHP_URL_SCHEME ) && filter_var( $p[1], FILTER_VALIDATE_URL ) ) {
				$out[ strtolower( trim( $p[0] ) ) ] = $p[1];
			}
		}return $out;}
	/**
	 * Read an integer option without assuming the stored type.
	 *
	 * @param string $key Option name.
	 * @return int
	 */
	public static function option_int( string $key ): int {
		$value = get_option( $key, 0 );
		return is_numeric( $value ) ? (int) $value : 0;
	}
	/**
	 * Format a recorded check timestamp with a safe fallback.
	 *
	 * @param int $timestamp Recorded Unix timestamp.
	 * @return string
	 */
	private static function format_checked_date( int $timestamp ): string {
		$date = wp_date( 'Y-m-d H:i', $timestamp );
		return false === $date || '' === $date ? '—' : $date;
	}
	/**
	 * Build a signed admin health view URL.
	 *
	 * @param string $suffix Internal filter query string.
	 * @return string
	 */
	private static function health_url( string $suffix = '' ): string {
		return add_query_arg( 'sl_view_nonce', wp_create_nonce( 'sl_view_health' ), admin_url( 'admin.php?page=sl-health' . $suffix ) );
	}
}
