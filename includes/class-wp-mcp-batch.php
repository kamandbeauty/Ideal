<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded, resumable per-site batches; explicit user identity and item-level results. */
final class WP_MCP_Batch {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$id    = array(
			'type'    => 'integer',
			'minimum' => 1,
		);$key = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{32}$',
		);
		$out   = array(
			array( 'wp_get_batch', 'Read status of a batch submitted by this authenticated user.', self::schema( array( 'job_id' => $key ), array( 'job_id' ) ), true ),
			array( 'wp_pause_batch', 'Pause your batch between items without undoing completed work. Busy workers must finish their current bounded tick first.', self::schema( array( 'job_id' => $key ), array( 'job_id' ) ), false ),
			array( 'wp_resume_batch', 'Resume a paused or unscheduled batch only under its original still-valid OAuth authority. Never replay an uncertain item.', self::schema( array( 'job_id' => $key ), array( 'job_id' ) ), false ),
			array( 'wp_cancel_batch', 'Cancel pending items in your batch; completed items are not rolled back.', self::schema( array( 'job_id' => $key ), array( 'job_id' ) ), false ),
			array(
				'wp_queue_article_schedule',
				'Queue scheduling of up to 30 existing drafts, with explicit UTC dates.',
				self::schema(
					array(
						'items' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 30,
							'items'    => self::schema(
								array(
									'id'  => $id,
									'utc' => array(
										'type'    => 'string',
										'pattern' => '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$',
									),
								),
								array( 'id', 'utc' )
							),
						),
					),
					array( 'items' )
				),
				false,
			),
		);
		if ( function_exists( 'wc_get_product' ) ) {
			$out[] = array(
				'wc_queue_stock_batch',
				'Queue independent stock adjustments with explicit mode: relative_increase for live additions, absolute_quiesced only with host maintenance. Each item requires fresh expected quantity.',
				self::schema(
					array(
						'items' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 30,
							'items'    => self::schema(
								array(
									'id'                => $id,
									'expected_quantity' => array(
										'type'    => 'integer',
										'minimum' => 0,
										'maximum' => 1000000000,
									),
									'quantity'          => array(
										'type'    => 'integer',
										'minimum' => 0,
										'maximum' => 1000000000,
									),
									'mode'              => array(
										'type' => 'string',
										'enum' => array( 'relative_increase', 'absolute_quiesced' ),
									),
								),
								array( 'id', 'expected_quantity', 'quantity', 'mode' )
							),
						),
					),
					array( 'items' )
				),
				false,
			);
			$out[] = array(
				'wc_queue_price_batch',
				'Queue regular price updates for simple products or individual variations in store currency. Optionally set or clear an unscheduled sale price with its exact expected prior value. Scheduled sales are not changed. Each item verifies persisted prices.',
				self::schema(
					array(
						'items' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 30,
							'items'    => self::schema(
								array(
									'id'            => $id,
									'expected_regular_price' => array(
										'type'      => 'string',
										'maxLength' => 24,
									),
									'regular_price' => array(
										'type'    => 'string',
										'pattern' => '^[0-9]{1,14}(\.[0-9]{1,6})?$',
									),
									'expected_sale_price' => array( 'type' => 'string', 'maxLength' => 24 ),
									'sale_price' => array( 'type' => 'string', 'pattern' => '^(?:[0-9]{1,14}(\.[0-9]{1,6})?)?$' ),
								),
								array( 'id', 'expected_regular_price', 'regular_price' )
							),
						),
					),
					array( 'items' )
				),
				false,
			);
		}
		return $out;
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}
		return null;}
	public static function boot() {
		add_action( 'wp_mcp_batch_tick', array( __CLASS__, 'tick' ), 10, 1 );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );}
	const GENERATION = 'wp_mcp_batch_generation';
	public static function generation() {
		$g = WP_MCP_Lock::fresh_option( self::GENERATION, 'legacy' );
		if ( ! is_string( $g ) || ( $g !== 'legacy' && ! preg_match( '/^[a-f0-9]{32}$/D', $g ) ) ) {
			throw new Exception( 'Batch generation unavailable; inspect before retrying.' );
		}
		return $g;
	}
	public static function deactivate() {
		global $wpdb;
		// A normal deactivation invalidates the execution authority of old
		// queues without deleting their results or any recovery evidence.
		// Silent upgrader deactivations may skip this hook.
		$g  = bin2hex( random_bytes( 16 ) );
		$ok = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no') ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)", self::GENERATION, $g ) );
		wp_cache_delete( self::GENERATION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( $ok === false || self::generation() !== $g ) {
			throw new RuntimeException( 'Cannot safely invalidate old MCP queues; stop and drain workers on host.' );
		}
		$removed = wp_unschedule_hook( 'wp_mcp_batch_tick', true );
		if ( is_wp_error( $removed ) || $removed === false ) {
			error_log( 'WordPress MCP: old batch cron cleanup failed; generation invalidated.' );
		}
	}
	public static function stale_generation( $j, $generation ) {
		return ( $j['generation'] ?? 'legacy' ) !== $generation;
	}
	public static function display_state( $j, $generation ) {
		$state = $j['state'] ?? 'unknown';
		if ( in_array( $state, array( 'queued', 'running', 'paused' ), true ) && self::stale_generation( $j, $generation ) ) {
			return isset( $j['inflight'] ) ? 'needs_review' : 'security_stopped';
		}
		return $state;
	}
	private static function key( $id ) {
		return 'wp_mcp_job_' . $id;}
	private static function get( $id ) {
		return WP_MCP_Lock::fresh_option( self::key( $id ) );}
	private static function save( $j, &$stored ) {
		WP_MCP_Lock::transition( self::key( $j['id'] ), $stored, $j );
		$stored = $j;
	}
	private static function check( $j ) {
		if ( ! is_array( $j ) || $j['uid'] !== get_current_user_id() ) {
			throw new Exception( 'Job not found.' );
		}}
	private static function lock( $id ) {
		return WP_MCP_Lock::acquire( self::key( $id ) . '_lock' );}
	private static function unlock( $id ) {
		WP_MCP_Lock::release( self::key( $id ) . '_lock' );}
	private static function schedule( $id ) {
		return wp_schedule_single_event( time() + 5, 'wp_mcp_batch_tick', array( $id ), true );}
	public static function dispatch( $n, $a ) {
		if ( in_array( $n, array( 'wp_get_batch', 'wp_cancel_batch', 'wp_pause_batch', 'wp_resume_batch' ), true ) ) {
			$j = self::get( $a['job_id'] );
			self::check( $j );
			if ( $n === 'wp_get_batch' ) {
				return self::summary( $j );
			}
			if ( ! self::lock( $j['id'] ) ) {
				throw new Exception( 'Job busy; retry after current item.' );
			}
			try {
				$j = self::get( $a['job_id'] );
				self::check( $j );
				$stored = $j;
				if ( isset( $j['inflight'] ) ) {
					$j['state'] = 'needs_review';
					self::save( $j, $stored );
					wp_clear_scheduled_hook( 'wp_mcp_batch_tick', array( $j['id'] ) );
					return self::summary( $j );
				}
				if ( 'wp_resume_batch' === $n ) {
					$recoverable = 'failed' === $j['state'] && 'cron_schedule' === ( $j['failure_stage'] ?? null );
					if ( ! in_array( $j['state'], array( 'paused', 'queued', 'running' ), true ) && ! $recoverable ) {
						throw new Exception( 'Batch cannot be resumed safely.' );
					}
					if ( self::stale_generation( $j, self::generation() ) || $j['created'] < time() - DAY_IN_SECONDS || WP_MCP_Security_Policy::stopped() || ! WP_MCP_Security_Policy::allows( $j['uid'], $j['kind'] ) || ! WP_MCP_OAuth::job_active( $j['authority'] ?? null, $j['uid'], $j['kind'] ) ) {
						throw new Exception( 'Batch authority expired or revoked.' );
					}
					$j['state'] = 'queued';
					unset( $j['failure_stage'] );
					self::save( $j, $stored );
					if ( ! wp_next_scheduled( 'wp_mcp_batch_tick', array( $j['id'] ) ) ) {
						$ok = self::schedule( $j['id'] );
						if ( is_wp_error( $ok ) || ! $ok ) {
							$j['state'] = 'failed';
							$j['failure_stage'] = 'cron_schedule';
							self::save( $j, $stored );
						}
					}
				} elseif ( 'wp_pause_batch' === $n && in_array( $j['state'], array( 'queued', 'running' ), true ) ) {
					$j['state'] = 'paused';
					self::save( $j, $stored );
					wp_clear_scheduled_hook( 'wp_mcp_batch_tick', array( $j['id'] ) );
				} elseif ( 'wp_cancel_batch' === $n && in_array( $j['state'], array( 'queued', 'running', 'paused' ), true ) ) {
					$j['state'] = 'cancelled';
					self::save( $j, $stored );
					wp_clear_scheduled_hook( 'wp_mcp_batch_tick', array( $j['id'] ) );
				}
				return self::summary( $j );
			} finally {
				self::unlock( $a['job_id'] );
			}
		}
		if ( $n === 'wp_queue_article_schedule' ) {
			if ( ! current_user_can( 'publish_posts' ) ) {
				throw new Exception( 'Permission denied.' );
			}
		} elseif ( ! current_user_can( 'edit_products' ) ) {
			throw new Exception( 'Permission denied.' );
		}
		$seen = array();foreach ( $a['items'] as $i ) {
			if ( isset( $seen[ $i['id'] ] ) ) {
				throw new Exception( 'Duplicate item ID.' );
			}
			$seen[ $i['id'] ] = true;
			if ( ! current_user_can( 'edit_post', $i['id'] ) ) {
				throw new Exception( 'Permission denied for item.' );
			}
		}
		if ( $n === 'wc_queue_stock_batch' ) {
			foreach ( $a['items'] as $item ) {
				WP_MCP_Stock::validate( $item );
			}
		}
		if ( $n === 'wc_queue_price_batch' ) {
			foreach ( $a['items'] as $item ) {
				if ( array_key_exists( 'sale_price', $item ) !== array_key_exists( 'expected_sale_price', $item ) ) {
					throw new WP_MCP_Public_Error( 'Sale price changes require the exact expected previous sale price.' );
				}
				self::price_plan( $item );
			}
		}
		$authority = WordPress_MCP_Bridge::delegation();
		// Non-OAuth credentials cannot be safely revalidated in a cron request.
		// Require an explicit browser approval in a future independent pathway.
		if ( ! $authority || ! WP_MCP_OAuth::job_active( $authority, get_current_user_id(), $n ) ) {
			throw new Exception( 'Queued writes require an active OAuth write grant; use synchronous tools with Application Passwords.' );
		}
		$id = bin2hex( random_bytes( 16 ) );$j = array(
			'authority'  => $authority,
			'generation' => self::generation(),
			'id'         => $id,
			'uid'        => get_current_user_id(),
			'kind'       => $n,
			'state'      => 'queued',
			'created'    => time(),
			'items'      => $a['items'],
			'next'       => 0,
			'results'    => array(),
		);
		if ( ! add_option( self::key( $id ), $j, '', false ) ) {
			throw new Exception( 'Could not persist job.' );
		}
		$stored = $j;
		$ok     = self::schedule( $id );
		if ( is_wp_error( $ok ) || ! $ok ) {
			$j['state'] = 'failed';
			$j['failure_stage'] = 'cron_schedule';
			self::save( $j, $stored );
			return self::summary( $j );}
		return self::summary( $j );
	}
	public static function cleanup() {
		WP_MCP_Lock::maintenance(
			'batch_cleanup',
			function () {
				self::cleanup_locked();
			}
		);
	}
	private static function cleanup_locked() {
		global $wpdb;
		$cursor = max( 0, (int) WP_MCP_Lock::fresh_option( 'wp_mcp_batch_cleanup_cursor', 0 ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_name FROM {$wpdb->options} WHERE option_id>%d AND option_name LIKE %s ORDER BY option_id ASC LIMIT 500", $cursor, $wpdb->esc_like( 'wp_mcp_job_' ) . '%' ), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			return;
		}
		foreach ( $rows as $row ) {
			$cursor = (int) $row['option_id'];
			$name   = $row['option_name'];
			if ( ! preg_match( '/^wp_mcp_job_([a-f0-9]{32})$/D', $name, $m ) ) {
				continue;
			}
			$j = self::get( $m[1] );
			if ( ! is_array( $j ) || ( $j['created'] ?? 0 ) > time() - 7 * DAY_IN_SECONDS ) {
				continue;
			}
			// Do not automatically replay uncertain effects; retain in-flight
			// records for administrator reconciliation rather than deleting them.
			if ( isset( $j['inflight'] ) || $j['state'] === 'needs_review' ) {
				continue;
			}
			if ( ! self::lock( $m[1] ) ) {
				continue;
			}
			try {
				$j = self::get( $m[1] );
				if ( ! is_array( $j ) || ( $j['created'] ?? 0 ) > time() - 7 * DAY_IN_SECONDS || isset( $j['inflight'] ) || $j['state'] === 'needs_review' ) {
					continue;
				}
				// Preserve unfinished jobs as explicit expired records before
				// retention can remove them; never discard an uncertain item.
				if ( in_array( $j['state'], array( 'queued', 'running', 'paused' ), true ) ) {
					$stored                   = $j;
					$j['state']               = 'failed';
					$j['retention_marked_at'] = time();
					self::save( $j, $stored );
					wp_clear_scheduled_hook( 'wp_mcp_batch_tick', array( $m[1] ) );
					continue;
				}
				if ( max( (int) ( $j['retention_marked_at'] ?? 0 ), (int) ( $j['reconciled_at'] ?? 0 ) ) > time() - 7 * DAY_IN_SECONDS ) {
					continue;
				}
				if ( ! in_array( $j['state'], array( 'completed', 'cancelled', 'failed', 'revoked', 'security_stopped', 'reconciled' ), true ) ) {
					continue;
				}
				wp_clear_scheduled_hook( 'wp_mcp_batch_tick', array( $m[1] ) );
				delete_option( $name );
			} finally {
				self::unlock( $m[1] );}
		}
		update_option( 'wp_mcp_batch_cleanup_cursor', count( $rows ) < 500 ? 0 : $cursor, false );
	}
	private static function summary( $j ) {
		$results = $j['results'];
		foreach ( $results as &$r ) {
			if ( is_array( $r ) && isset( $r['error'] ) ) {
				$r['error'] = WP_MCP_Public_Error::text( $r['error'] );
			}
		}
		unset( $r );
		$state = self::display_state( $j, self::generation() );
		$stage = $state === 'security_stopped' && in_array( $j['state'], array( 'queued', 'running' ), true ) ? 'plugin_lifecycle' : ( $j['failure_stage'] ?? null );
		return array(
			'job_id'           => $j['id'],
			'state'            => $state,
			'total'            => count( $j['items'] ),
			'processed'        => $j['next'],
			'progress_percent' => round( 100 * $j['next'] / max( 1, count( $j['items'] ) ), 2 ),
			'pending_items'    => max( 0, count( $j['items'] ) - $j['next'] ),
			'uncertain_item'   => isset( $j['inflight'] ) ? $j['inflight'] : null,
			'failure_stage'    => $stage,
			'results'          => $results,
			'site'             => home_url( '/' ),
			'requires_wp_cron' => true,
			'scope'            => 'single_site',
		);
	}
	private static function process( $kind, $a ) {
		if ( $kind === 'wp_queue_article_schedule' ) {
			return WP_MCP_Editorial::dispatch( 'wp_schedule_post', $a );
		}
		return WP_MCP_Lock::product(
			$a['id'],
			function () use ( $kind, $a ) {
				return self::process_product( $kind, $a );
			}
		);
	}
	/**
	 * Validate current editable price fields before any write.
	 * The same preflight runs when enqueueing and under the family lock.
	 */
	private static function price_plan( $a ) {
		$p = wc_get_product( $a['id'] );
		if ( ! $p instanceof WC_Product || ! in_array( $p->get_type(), array( 'simple', 'variation' ), true ) || ! current_user_can( 'edit_post', $a['id'] ) || ( $p->get_parent_id() && ! current_user_can( 'edit_post', $p->get_parent_id() ) ) ) {
			throw new WP_MCP_Public_Error( 'Price target or permission unavailable.' );
		}
		$old_regular = (string) $p->get_regular_price( 'edit' );
		$old_sale = (string) $p->get_sale_price( 'edit' );
		if ( $old_regular !== $a['expected_regular_price'] || ( isset( $a['expected_sale_price'] ) && $old_sale !== $a['expected_sale_price'] ) ) {
			throw new WP_MCP_Public_Error( 'Price changed; read current price again.' );
		}
		$new = wc_format_decimal( $a['regular_price'], wc_get_price_decimals() );
		$sale = $old_sale;
		if ( array_key_exists( 'sale_price', $a ) ) {
			if ( ! array_key_exists( 'expected_sale_price', $a ) || $p->get_date_on_sale_from( 'edit' ) || $p->get_date_on_sale_to( 'edit' ) ) {
				throw new WP_MCP_Public_Error( 'Scheduled sale changes are not supported by this batch.' );
			}
			$sale = '' === $a['sale_price'] ? '' : wc_format_decimal( $a['sale_price'], wc_get_price_decimals() );
		}
		if ( '' === $new || ( '' !== $sale && (float) $sale >= (float) $new ) ) {
			throw new WP_MCP_Public_Error( 'Existing or requested sale must remain below regular price.' );
		}
		return array( 'product' => $p, 'regular' => $new, 'sale' => $sale, 'change_sale' => array_key_exists( 'sale_price', $a ) );
	}
	private static function process_product( $kind, $a ) {
		if ( ! function_exists( 'wc_get_product' ) || ! current_user_can( 'edit_products' ) || ! current_user_can( 'edit_post', $a['id'] ) ) {
			throw new Exception( 'Permission or WooCommerce unavailable.' );
		}
		$p = wc_get_product( $a['id'] );
		if ( ! $p || ! in_array( $p->get_type(), array( 'simple', 'variation' ), true ) ) {
			throw new Exception( 'Unsupported product.' );
		}
		if ( $p->get_parent_id() && ! current_user_can( 'edit_post', $p->get_parent_id() ) ) {
			throw new Exception( 'Parent permission denied.' );
		}
		if ( $kind === 'wc_queue_stock_batch' ) {
			return array_merge( array( 'id' => $p->get_id() ), WP_MCP_Stock::adjust( $p, $a ) );
		}
		if ( $kind === 'wc_queue_price_batch' ) {
			$plan = self::price_plan( $a );
			$p = $plan['product'];
			$p->set_regular_price( $plan['regular'] );
			if ( $plan['change_sale'] ) {
				$p->set_sale_price( $plan['sale'] );
			}
			$p->set_price( $p->is_on_sale( 'edit' ) ? $plan['sale'] : $plan['regular'] );
			if ( $p->save() !== $p->get_id() ) {
				throw new WP_MCP_Public_Error( 'Price write outcome uncertain; inspect before retrying.' );
			}
			clean_post_cache( $p->get_id() );
			$stored = wc_get_product( $p->get_id() );
			if ( ! $stored instanceof WC_Product || $stored->get_parent_id() !== $p->get_parent_id() || '' === $stored->get_regular_price( 'edit' ) || wc_format_decimal( $stored->get_regular_price( 'edit' ), wc_get_price_decimals() ) !== $plan['regular'] || ( '' === $plan['sale'] ? '' !== $stored->get_sale_price( 'edit' ) : ( '' === $stored->get_sale_price( 'edit' ) || wc_format_decimal( $stored->get_sale_price( 'edit' ), wc_get_price_decimals() ) !== wc_format_decimal( $plan['sale'], wc_get_price_decimals() ) ) ) ) {
				throw new WP_MCP_Public_Error( 'Price readback differs; inspect before retrying.' );
			}
			return array(
				'id' => $stored->get_id(),
				'regular_price' => $stored->get_regular_price( 'edit' ),
				'sale_price' => $stored->get_sale_price( 'edit' ),
				'price' => $stored->get_price( 'edit' ),
				'currency' => get_woocommerce_currency(),
				'price_fields_verified' => true,
			);
		}
		throw new Exception( 'Unknown batch type.' );
	}
	public static function tick( $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) || ! self::lock( $id ) ) {
			return;
		}
		$prior = get_current_user_id();
		try {
			$j = self::get( $id );
			if ( ! is_array( $j ) || ! in_array( $j['state'], array( 'queued', 'running' ), true ) ) {
				return;
			}
			$stored = $j;
			// An uncertain effect takes precedence over expiry, revocation and stop.
			if ( isset( $j['inflight'] ) ) {
				$j['state'] = 'needs_review';
				self::save( $j, $stored );
				return;}
			if ( self::stale_generation( $j, self::generation() ) ) {
				$j['state']         = 'security_stopped';
				$j['failure_stage'] = 'plugin_lifecycle';
				self::save( $j, $stored );
				return;}
			if ( ! get_user_by( 'id', $j['uid'] ) || $j['created'] < time() - 86400 ) {
				$j['state'] = 'failed';
				self::save( $j, $stored );
				return;}
			if ( WP_MCP_Security_Policy::stopped() || ! WP_MCP_Security_Policy::allows( $j['uid'], $j['kind'] ) ) {
				$j['state'] = 'security_stopped';
				self::save( $j, $stored );
				return;}
			if ( ! WP_MCP_OAuth::job_active( $j['authority'] ?? null, $j['uid'], $j['kind'] ) ) {
				$j['state'] = 'revoked';
				self::save( $j, $stored );
				return;}
			wp_set_current_user( $j['uid'] );
			$j['state'] = 'running';
			self::save( $j, $stored );
			$end = min( count( $j['items'] ), $j['next'] + 3 );
			while ( $j['next'] < $end ) {
				if ( self::stale_generation( $j, self::generation() ) ) {
					$j['state']         = 'security_stopped';
					$j['failure_stage'] = 'plugin_lifecycle';
					self::save( $j, $stored );
					return;}
				if ( WP_MCP_Security_Policy::stopped() || ! WP_MCP_Security_Policy::allows( $j['uid'], $j['kind'] ) ) {
					$j['state'] = 'security_stopped';
					self::save( $j, $stored );
					return;}
				if ( ! WP_MCP_OAuth::job_active( $j['authority'] ?? null, $j['uid'], $j['kind'] ) ) {
					$j['state'] = 'revoked';
					self::save( $j, $stored );
					return;}
				$a             = $j['items'][ $j['next'] ];
				$j['inflight'] = $j['next'];
				self::save( $j, $stored );
				try {
					$result = self::process( $j['kind'], $a );
					if ( ! empty( $result['needs_review'] ) ) {
						$j['results'][] = array(
							'id'        => $a['id'],
							'ok'        => false,
							'uncertain' => true,
							'result'    => $result,
						);
						$j['state']     = 'needs_review';
						self::save( $j, $stored );
						return;
					}
					$j['results'][] = array(
						'id'     => $a['id'],
						'ok'     => true,
						'result' => $result,
					);
				} catch ( WP_MCP_Stock_Preflight_Error $e ) {
					if ( $j['kind'] !== 'wc_queue_stock_batch' ) {
						throw $e;
					}
					// The stock helper raises this class only before invoking
					// the native mutation. No automatic replay or cursor advance.
					$j['results'][]     = array(
						'id'                => $a['id'],
						'ok'                => false,
						'write_not_started' => true,
						'error'             => WP_MCP_Public_Error::message( $e ),
					);
					$j['state']         = 'failed';
					$j['failure_stage'] = 'stock_preflight';
					unset( $j['inflight'] );
					self::save( $j, $stored );
					return;
				} catch ( Throwable $e ) {
					// Provider failures can occur after a mutation. Keep the durable
					// inflight marker and stop instead of reporting a definitive failure.
					$j['results'][] = array(
						'id'        => $a['id'],
						'ok'        => false,
						'uncertain' => true,
						'error'     => WP_MCP_Public_Error::message( $e ),
					);
					$j['state']     = 'needs_review';
					self::save( $j, $stored );
					return;
				}
				$j['next']++;
				unset( $j['inflight'] );
				self::save( $j, $stored );
			}
			if ( $j['next'] >= count( $j['items'] ) ) {
				$j['state'] = 'completed';
			} else {
				$ok = self::schedule( $id );
				if ( is_wp_error( $ok ) || ! $ok ) {
					$j['state'] = 'failed';
					$j['failure_stage'] = 'cron_schedule';
				}
			}
			self::save( $j, $stored );
		} finally {
			wp_set_current_user( $prior );
			self::unlock( $id );}
	}
}
