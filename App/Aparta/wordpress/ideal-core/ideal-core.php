<?php
/**
 * Plugin Name: آپارتانو | مدیریت آپارتمان
 * Version: 0.17.0
 * Requires PHP: 8.0
 * Requires at least: 6.2
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/privacy.php';
require_once __DIR__ . '/plans.php';
require_once __DIR__ . '/community.php';
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/charges.php';
require_once __DIR__ . '/cash.php';
require_once __DIR__ . '/blocks.php';
require_once __DIR__ . '/rentals.php';
require_once __DIR__ . '/meters.php';
require_once __DIR__ . '/finance.php';
require_once __DIR__ . '/spaces.php';
require_once __DIR__ . '/messages.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/attachments.php';
require_once __DIR__ . '/staff.php';
require_once __DIR__ . '/adjustments.php';
require_once __DIR__ . '/batch-receipts.php';
require_once __DIR__ . '/reversals.php';
require_once __DIR__ . '/tenancies.php';
require_once __DIR__ . '/recurring.php';
add_action( 'init', 'ideal_attachment_install', 5 );
add_action( 'ideal_due_reminders_tick', 'ideal_due_reminders_tick' );
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'ideal_due_reminders_tick' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'ideal_due_reminders_tick' );
		}
	}
);
if ( function_exists( 'register_deactivation_hook' ) ) {
	register_deactivation_hook(
		__FILE__,
		static function () {
			wp_clear_scheduled_hook( 'ideal_due_reminders_tick' );
		}
	);
}

add_action( 'init', 'ideal_receipt_archive_install', 5 );

/**
 * Install outside workspace transactions so DDL cannot commit a partial mutation.
 */
function ideal_receipt_archive_install() {
	if ( '1' === get_option( 'ideal_receipt_archive_schema' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = $wpdb->prefix . 'ideal_receipt_archive';
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE $table (
        seq bigint unsigned NOT NULL AUTO_INCREMENT,
        building char(36) NOT NULL,
        request_id char(36) NOT NULL,
        operation varchar(64) NOT NULL,
        recorded_at varchar(40) NOT NULL,
        actor_key varchar(128) NOT NULL,
        signature varchar(128) NOT NULL,
        PRIMARY KEY  (seq),
        UNIQUE KEY once_only (building,request_id),
        KEY building_seq (building,seq)
    ) ENGINE=InnoDB $charset;"
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the transactional storage engine before marking the migration installed.
	$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
	if ( 'InnoDB' === $engine ) {
		update_option( 'ideal_receipt_archive_schema', '1', false );
	}
}

/**
 * Move the oldest private acknowledgments into the same transaction as the edit.
 *
 * @param string $id       Building ID.
 * @param array  $receipts Receipts exceeding the working window.
 * @throws RuntimeException When archival fails.
 */
function ideal_archive_receipts( $id, $receipts ) {
	global $wpdb;
	if ( '1' !== get_option( 'ideal_receipt_archive_schema' ) ) {
		throw new RuntimeException( 'Receipt archive unavailable.' );
	}
	foreach ( $receipts as $receipt ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Append only the metadata needed for history and replay within the building transaction.
		$result = $wpdb->insert(
			$wpdb->prefix . 'ideal_receipt_archive',
			array(
				'building'    => $id,
				'request_id'  => $receipt['id'],
				'operation'   => $receipt['type'],
				'recorded_at' => $receipt['at'] ?? '',
				'actor_key'   => $receipt['actor'],
				'signature'   => $receipt['signature'],
			)
		);
		if ( 1 !== $result ) {
			throw new RuntimeException( 'Receipt archival failed.' );
		}
	}
}

/**
 * Check a historical request under the existing building row lock.
 *
 * @param string $id      Building ID.
 * @param string $request Request ID.
 * @return array|null Private replay data or no match.
 * @throws RuntimeException When a replay cannot be ruled out.
 */
function ideal_archived_receipt( $id, $request ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check the unique request key on the same connection as the locked snapshot.
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT signature FROM %i WHERE building=%s AND request_id=%s', $wpdb->prefix . 'ideal_receipt_archive', $id, $request ), ARRAY_A );
	if ( $wpdb->last_error ) {
		throw new RuntimeException( 'Receipt lookup failed.' );
	}
	return $row;
}

/**
 * Return the building and event table names.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_tables() {
	global $wpdb;
	return array( $wpdb->prefix . 'ideal_buildings', $wpdb->prefix . 'ideal_events' );
}

register_activation_hook(
	__FILE__,
	function () {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		[$buildings,$events] = ideal_tables();
		$charset             = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $buildings (
        id char(36) NOT NULL,
        manager bigint unsigned NOT NULL,
        snapshot longtext NOT NULL,
        PRIMARY KEY  (id),
        KEY manager (manager)
    ) ENGINE=InnoDB $charset;"
		);
		dbDelta(
			"CREATE TABLE $events (
        seq bigint unsigned NOT NULL AUTO_INCREMENT,
        building char(36) NOT NULL,
        request_id char(36) NOT NULL,
        payload longtext NOT NULL,
        PRIMARY KEY  (seq),
        UNIQUE KEY once_only (building,request_id),
        KEY building_seq (building,seq)
    ) ENGINE=InnoDB $charset;"
		);
	}
);

// Upgrade existing installs; keep the migration separate from business transactions.
add_action(
	'admin_init',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || get_option( 'ideal_event_index_schema' ) === '1' ) {
			return;
		}
		global $wpdb;
		[, $events] = ideal_tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect the live schema during plugin installation/upgrade before recording the schema version.
		$existing = $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM %i WHERE Key_name='building_seq'", $events ) );
		if ( $wpdb->last_error ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Add the missing index to the plugin-owned events table during the guarded one-time schema upgrade.
		if ( ! $existing && $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD INDEX building_seq (building,seq)', $events ) ) === false ) {
			return;
		}
		update_option( 'ideal_event_index_schema', '1', false );
	}
);
add_action(
	'admin_menu',
	function () {
		add_menu_page(
			'Ideal',
			'مدیریت ساختمان',
			'manage_options',
			'ideal-core',
			function () {
				echo '<div class="wrap"><div id="ideal-app" dir="rtl"></div></div>';
			},
			'dashicons-building'
		);
	}
);
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'toplevel_page_ideal-core' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'ideal-core', plugins_url( 'ideal.css', __FILE__ ), array(), '0.17.0' );
		wp_enqueue_script( 'ideal-core', plugins_url( 'ideal.js', __FILE__ ), array(), '0.17.0', true );
		wp_localize_script(
			'ideal-core',
			'idealConfig',
			array(
				'url'     => rest_url( 'ideal/v1/workspace' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'manager' => true,
				'central' => true,
				'pricing' => ideal_public_membership_pricing(),
			)
		);
	}
);

/**
 * Save a bounded, actor-scoped acknowledgment in the same transaction as a supported mutation.
 * No contact details or form contents are stored in the acknowledgment.
 *
 * @param array  $building Building snapshot.
 * @param array  $payload  Validated request.
 * @param string $actor    Authenticated actor namespace.
 * @return array Updated snapshot.
 */
function ideal_record_structure_receipt( $building, $payload, $actor ) {
	$receipts = $building['_structure_receipts'] ?? array();

	$receipts[ $payload['id'] ] = array(
		'id'        => $payload['id'],
		'type'      => 'manager_access' === $payload['type'] ? ( $payload['grant'] ? 'manager_grant' : 'manager_revoke' ) : $payload['type'],
		'target'    => in_array( $payload['type'], array( 'building_save', 'floor_save', 'unit_save', 'receipt_approve', 'receipt_reject', 'check_create', 'check_clear', 'check_return', 'notice_read', 'message_read' ), true ) && ! empty( $payload['target'] ) ? $payload['target'] : $payload['id'],
		'at'        => gmdate( 'c' ),
		'actor'     => wp_hash( 'apartano-structure-actor:' . $actor ),
		'signature' => wp_hash( 'apartano-structure-request:' . $actor . ':' . wp_json_encode( $payload ) ),
	);

	if ( count( $receipts ) > 128 ) {
		ideal_archive_receipts( $building['id'], array_slice( $receipts, 0, -128, true ) );
	}
	$building['_structure_receipts'] = array_slice( $receipts, -128, null, true );
	return $building;
}

/**
 * Return only the current authenticated manager's own acknowledgments.
 *
 * @param array  $receipts Snapshot acknowledgments.
 * @param string $actor    Authenticated actor namespace.
 * @return array Public acknowledgment fields.
 */
function ideal_structure_receipt_view( $receipts, $actor ) {
	$actor_key = wp_hash( 'apartano-structure-actor:' . $actor );
	$result    = array();
	foreach ( $receipts as $receipt ) {
		if ( is_string( $receipt['actor'] ?? null ) && hash_equals( $actor_key, $receipt['actor'] ) ) {
			if ( in_array( $receipt['type'] ?? '', array( 'manager_grant', 'manager_revoke' ), true ) ) {
				$receipt['type'] = 'manager_access';
			}
			$result[] = array_intersect_key( $receipt, array_flip( array( 'id', 'type', 'target' ) ) );
		}
	}
	return $result;
}

/**
 * Construct a REST error with an HTTP status.
 *
 * @param string $message Error message.
 * @param int    $status HTTP status code.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_fail( $message, $status = 400 ) {
	return new WP_Error( 'ideal_error', $message, array( 'status' => $status ) );
}

/**
 * Resolve accepted unit-level roles for an actor.
 *
 * @param array  $building Building snapshot.
 * @param string $user Authenticated account identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_active_roles( $building, $user ) {
	$roles = $building['members'][ $user ] ?? array();
	foreach ( $roles as $unit => $unit_roles ) {
		$roles[ $unit ] = array_values( array_intersect( array( 'owner', 'resident' ), array_diff( $unit_roles, array_keys( $building['invites'][ $user ][ $unit ] ?? array() ) ) ) );
		if ( ! $roles[ $unit ] ) {
			unset( $roles[ $unit ] );
		}
	}
	return $roles;
}

/**
 * Check primary or additional manager access.
 *
 * @param array  $building Building snapshot.
 * @param string $phone Mobile number.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_is_building_manager( $building, $phone ) {
	return '' !== $phone && ( ( $building['app_manager'] ?? '' ) === $phone
		|| in_array( $phone, $building['additional_managers'] ?? array(), true ) );
}

/**
 * Return the actual accepted roles of an app account in a building.
 *
 * @param array  $building Building snapshot.
 * @param string $actor App account identifier.
 * @return array Available roles.
 */
function ideal_workspace_roles( $building, $actor ) {
	$roles = array();
	if ( str_starts_with( $actor, 'app:' ) && ideal_is_building_manager( $building, substr( $actor, 4 ) ) ) {
		$roles[] = 'manager';
	}
	foreach ( ideal_active_roles( $building, $actor ) as $unit_roles ) {
		$roles = array_merge( $roles, $unit_roles );
	}
	$roles = array_merge( $roles, ideal_staff_roles( $building, $actor ) );
	if ( ideal_block_scope( $building, $actor ) ) {
		$roles[] = 'block_manager';
	}
	return array_values( array_intersect( array( 'manager', 'owner', 'resident', 'accountant', 'guard', 'technician', 'block_manager' ), $roles ) );
}

/**
 * Narrow the account membership in a temporary authorization snapshot.
 *
 * Never persist this copy: the original snapshot retains every assignment.
 *
 * @param array  $building Building snapshot.
 * @param string $actor App account identifier.
 * @param string $role Selected role, or empty for the legacy workspace.
 * @return array Authorization context.
 */
function ideal_workspace_role_context( $building, $actor, $role ) {
	if ( '' === $role || 'manager' === $role ) {
		return $building;
	}
	foreach ( $building['members'][ $actor ] ?? array() as $unit => $unit_roles ) {
		$building['members'][ $actor ][ $unit ] = array_values( array_intersect( $unit_roles, array( $role ) ) );
	}
	return $building;
}

/**
 * Report a revoked or unassigned workspace view without selecting another role.
 *
 * @return WP_Error Role authorization error.
 */
function ideal_workspace_view_denied() {
	return new WP_Error( 'ideal_view_scope', 'دسترسی به نقش انتخاب‌شده یا ساختمان تغییر کرده است. دوباره انتخاب کنید.', array( 'status' => 403 ) );
}

/**
 * Build the authorized per-account workspace.
 *
 * @param string $user Authenticated account identifier.
 * @param string $view_building Optional selected building.
 * @param string $view_role Optional accepted role.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_member_workspace( $user, $view_building = '', $view_role = '' ) {
	global $wpdb;
	[$buildings, $events] = ideal_tables();
	$items                = array();
	// Load only the requested building on scoped reads; authorization is still
	// evaluated against the current snapshot below before exposing its data.
	if ( '' !== $view_building ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current membership from the plugin-owned table, not a cached authorization decision.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,snapshot FROM %i WHERE id=%s', $buildings, $view_building ) );
	} else {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current membership from the plugin-owned table for the building selector.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,snapshot FROM %i', $buildings ) );
	}
	foreach ( $rows as $row ) {
		if ( '' !== $view_building && $row->id !== $view_building ) {
			continue;
		}
		$snapshot = json_decode( $row->snapshot, true );
		if ( ! is_array( $snapshot ) || ! is_array( $snapshot['units'] ?? null ) ) {
			return ideal_fail( 'اطلاعات ساختمان نیاز به بررسی دارد.', 500 );
		}
		$view_roles = ideal_workspace_roles( $snapshot, $user );
		if ( '' !== $view_role && ! in_array( $view_role, $view_roles, true ) ) {
			return ideal_workspace_view_denied();
		}
		$structure_receipts = $snapshot['_structure_receipts'] ?? array();
		unset( $snapshot['_structure_receipts'] );
		$snapshot = ideal_workspace_role_context( $snapshot, $user, $view_role );
		$roles    = ideal_active_roles( $snapshot, $user );
		if ( in_array( 'manager', $view_roles, true ) && in_array( $view_role, array( '', 'manager' ), true ) ) {
			$message_building               = $snapshot;
			$snapshot['structure_receipts'] = ideal_structure_receipt_view( $structure_receipts, $user );
			$snapshot['can_assign_blocks']  = ( 'app:' . ( $snapshot['app_manager'] ?? '' ) === $user );
			unset( $snapshot['manager_history'], $snapshot['manager_revision'], $snapshot['invites'], $snapshot['members'], $snapshot['app_manager'], $snapshot['additional_managers'], $snapshot['settlement_iban'] );
			// Opaque, non-authentication namespace for personal browser-only preferences.
			$snapshot['check_reminder_key'] = wp_hash( 'apartano-check-reminder:app:' . $user . ':' . $row->id );

			$snapshot['canManage']  = true;
			$snapshot['view_roles'] = $view_roles;
			$snapshot['view_role']  = $view_role;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current ordered financial and access history from the plugin-owned events table; stale cached records can expose revoked access or incorrect balances.
			$snapshot['events'] = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $row->id ) ) );
			if ( is_wp_error( $snapshot['events'] ) ) {
				return $snapshot['events'];
			}
			if ( $wpdb->last_error ) {
				return ideal_fail( 'خواندن گردش ناموفق بود', 500 );
			}
			$snapshot['tenancy_periods'] = ideal_tenancy_view( $message_building, $user, true );
			unset( $snapshot['tenancies'] );
			$snapshot['staff']            = ideal_staff_view( $message_building, $snapshot['events'], $user, true );
			$snapshot['payment_receipts'] = ideal_receipt_view( $snapshot['events'], array(), $user, true );
			$snapshot['messages']         = ideal_message_view( $message_building, $snapshot['events'], $user, true );
			$snapshot['notifications']    = ideal_notice_view( $message_building, $snapshot['events'], $user, true );
			$snapshot['sms_outbox']       = ideal_notice_outbox( $snapshot['events'] );
			$snapshot['events']           = array_values(
				array_filter(
					$snapshot['events'],
					static function ( $entry ) {
						return ! in_array( $entry['type'], array( 'settlement', 'message_send', 'message_read', 'notice_read', 'notice_preference', 'debt_reminder' ), true );
					}
				)
			);
			foreach ( $snapshot['events'] as &$entry ) {
				unset( $entry['settlement_iban'] );
			}
			unset( $entry );
			$snapshot['plan'] = ideal_plan_summary( $snapshot );
			unset( $snapshot['sms_log'], $snapshot['membership_log'], $snapshot['membership_end'] );
			$snapshot['polls']    = ideal_poll_views( $snapshot['polls'] ?? array(), $roles );
			$snapshot['receipts'] = ideal_gateway_receipts( $snapshot, substr( $user, 4 ) );
			if ( 'manager' === $view_role ) {
				$snapshot['receipts'] = array_values(
					array_filter(
						$snapshot['receipts'],
						static function ( $receipt ) {
							return 'charge' !== ( $receipt['purpose'] ?? '' );
						}
					)
				);
			}
			unset( $snapshot['online_receipts'] );
			$items[] = $snapshot;
			continue;
		}
		$block = ideal_block_scope( $snapshot, $user );
		if ( $block && in_array( $view_role, array( '', 'block_manager' ), true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current scoped ledger.
			$history = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $row->id ) ) );
			if ( is_wp_error( $history ) || $wpdb->last_error ) {
				return ideal_fail( 'خواندن گردش ناموفق بود.', 500 );
			}
			$item = ideal_block_view( $snapshot, $history, $block, $view_roles, $view_role );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$items[] = $item;
			continue;
		}
		$staff_roles = ideal_staff_roles( $snapshot, $user );
		if ( ! $roles && ! $staff_roles ) {
			continue;
		}
		$units = array_values(
			array_filter(
				$snapshot['units'],
				static function ( $unit ) use ( $roles ) {
					return isset( $roles[ $unit['id'] ] );
				}
			)
		);
		$units = array_map(
			static function ( $unit ) use ( $roles ) {
				return array(
					'id'     => $unit['id'],
					'number' => $unit['number'] ?? '',
					'area'   => $unit['area'] ?? 0,
					'people' => array(),
					'roles'  => $roles[ $unit['id'] ],
				);
			},
			$units
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current ordered financial and access history from the plugin-owned events table; stale cached records can expose revoked access or incorrect balances.
		$history = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $row->id ) ) );
		if ( is_wp_error( $history ) ) {
			return $history;
		}
		if ( $wpdb->last_error ) {
			return ideal_fail( 'خواندن صورتحساب ناموفق بود', 500 );
		}
		$invoices = array();
		foreach ( $history as $entry ) {
			if ( ( $entry['type'] ?? '' ) === 'invoice' && ideal_tenancy_owns( $snapshot, $entry, $user, $roles ) ) {
				$invoices[ $entry['id'] ] = true;
			}
		}
		// Only the member who requested a repair can see its details and completion.
		$own_repairs = array();
		foreach ( $history as $entry ) {
			if ( ( $entry['type'] ?? '' ) === 'repair' && ( $entry['actor'] ?? null ) === $user && ! empty( $roles[ $entry['unit'] ?? '' ] ) ) {
				$own_repairs[ $entry['id'] ] = true;
			}
		}
		$visible = array();
		foreach ( $history as $entry ) {
			if ( in_array( $entry['type'] ?? '', array( 'announcement', 'rule' ), true ) || isset( $invoices[ $entry['id'] ] ) || ( in_array( $entry['type'] ?? '', array( 'payment', 'invoice_adjust', 'advance_apply', 'installment_save', 'financial_reverse' ), true ) && isset( $invoices[ $entry['target'] ?? '' ] ) )
				|| ( isset( $entry['payout_kind'] ) && in_array( $entry['type'], array( 'expense', 'financial_reverse' ), true ) && ideal_tenancy_owns( $snapshot, $entry, $user, $roles ) )
				|| ( ( ( $entry['type'] ?? '' ) === 'advance_deposit' || ( ( $entry['type'] ?? '' ) === 'financial_reverse' && 'advance_deposit' === $entry['source_type'] ) ) && ideal_tenancy_owns( $snapshot, $entry, $user, $roles ) )
				|| ( ( $entry['type'] ?? '' ) === 'repair' && isset( $own_repairs[ $entry['id'] ] ) )
				|| ( ( $entry['type'] ?? '' ) === 'done' && isset( $own_repairs[ $entry['target'] ?? '' ] ) ) ) {
				unset( $entry['actor'], $entry['settlement_iban'], $entry['receipt_batch_id'] );
				$visible[] = $entry;
			}
		}
		$rental_credits = array();
		foreach ( array( 'owner', 'resident' ) as $role ) {
			foreach ( ideal_rental_balances( $history, $role ) as $unit => $amount ) {
				if ( $amount > 0 && in_array( $role, $roles[ $unit ] ?? array(), true ) ) {
					$rental_credits[] = array(
						'unit'   => $unit,
						'role'   => $role,
						'amount' => $amount,
					);
				}
			}
		}
		$staff       = ideal_staff_view( $snapshot, $history, $user );
		$staff_units = $staff_roles ? array_map(
			static function ( $u ) {
				return array(
					'id'     => $u['id'],
					'number' => $u['number'] ?? '',
				);
			},
			$snapshot['units']
		) : array();
		$periods     = ideal_tenancy_view( $snapshot, $user, false );
		$receipts    = ideal_gateway_receipts( $snapshot, substr( $user, 4 ) );
		if ( '' !== $view_role ) {
			$periods  = array_values(
				array_filter(
					$periods,
					static function ( $period ) use ( $roles ) {
						return in_array( $period['role'], $roles[ $period['unit'] ] ?? array(), true );
					}
				)
			);
			$receipts = array_values(
				array_filter(
					$receipts,
					static function ( $receipt ) use ( $invoices ) {
						return 'charge' === ( $receipt['purpose'] ?? '' ) && isset( $invoices[ $receipt['target'] ?? '' ] );
					}
				)
			);
		}
		$staff_view = in_array( $view_role, array( 'accountant', 'guard', 'technician' ), true );
		$items[]    = array(
			'id'               => $row->id,
			'name'             => $snapshot['name'],
			'view_roles'       => $view_roles,
			'view_role'        => $view_role,
			'canManage'        => false,
			'plan'             => array( 'read_only' => ideal_plan_summary( $snapshot )['read_only'] ),
			'staff'            => $staff,
			'staff_units'      => $staff_units,
			'tenancy_periods'  => $periods,
			'units'            => $units,
			'events'           => $staff_view ? array() : $visible,
			'rentals'          => $staff_view ? array(
				'assets'   => array(),
				'requests' => array(),
			) : ideal_rental_view( $history, $roles, $user, $snapshot ),
			'spaces'           => $staff_view ? array(
				'spaces'   => array(),
				'bookings' => array(),
				'busy'     => array(),
			) : ideal_space_view( $history, $roles, $user, $snapshot ),
			'messages'         => $staff_view ? array() : ideal_message_view( $snapshot, $history, $user, false ),
			'notifications'    => $staff_view ? array() : ideal_notice_view( $snapshot, $history, $user, false ),
			'sms_consent'      => ! $staff_view && ideal_notice_sms_consent( $history, $user ),
			'payment_receipts' => ideal_receipt_view( $history, $roles, $user, false, $snapshot ),
			'rental_credits'   => $rental_credits,
			'print_profile'    => $staff_view ? array() : ( $snapshot['print_profile'] ?? array() ),
			'receipts'         => $receipts,
			'polls'            => $staff_view ? array() : ideal_poll_views( $snapshot['polls'] ?? array(), $roles ),
		);
	}
	if ( $wpdb->last_error ) {
		return ideal_fail( 'خواندن ساختمان‌ها ناموفق بود', 500 );
	}
	if ( '' !== $view_building && ! $items ) {
		return ideal_workspace_view_denied();
	}
	return rest_ensure_response( $items );
}

/**
 * Dispatch authenticated reads and transactional workspace mutations.
 *
 * @param WP_REST_Request $request REST request.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_workspace( $request ) {
	global $wpdb;
	[$buildings, $events] = ideal_tables();
	$admin                = $request->get_header( 'x-ideal-app' ) !== '1' && current_user_can( 'manage_options' );
	$session              = $admin ? null : ideal_app_session();
	$user                 = $admin ? get_current_user_id() : ( $session['phone'] ?? '' );
	if ( ! $admin && ! $session ) {
		return ideal_fail( 'ورود لازم است', 401 );
	}
	if ( ! $admin && $request->get_header( 'x-ideal-app' ) !== '1' ) {
		return ideal_fail( 'درخواست نامعتبر است.', 403 );
	}
	if ( $admin && $request->get_method() !== 'GET' && ! wp_verify_nonce( $request->get_header( 'x-wp-nonce' ), 'wp_rest' ) ) {
		return ideal_fail( 'نشست مدیریت منقضی شده است.', 403 );
	}
	if ( $request->get_method() === 'GET' ) {
		$query         = $request->get_query_params();
		$view_role     = $query['view_role'] ?? '';
		$view_building = $query['view_building'] ?? '';
		if ( '' !== $view_role || '' !== $view_building ) {
			if ( $admin || ! is_string( $view_building ) || ! wp_is_uuid( $view_building )
				|| ! in_array( $view_role, array( 'manager', 'owner', 'resident', 'accountant', 'guard', 'technician', 'block_manager' ), true ) ) {
				return ideal_fail( 'انتخاب نقش نامعتبر است.' );
			}
		}
		if ( ! $admin ) {
			return ideal_member_workspace( 'app:' . $user, $view_building, $view_role );
		}
		$items = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current building and role membership from the plugin-owned table before constructing the authorized workspace.
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $buildings ) ) as $row ) {
			$building = json_decode( $row->snapshot, true );
			if ( ! is_array( $building ) || ! is_array( $building['units'] ?? null ) ) {
				return ideal_fail( 'اطلاعات ساختمان نیاز به بررسی دارد.', 500 );
			}
			$message_building               = $building;
			$building['structure_receipts'] = ideal_structure_receipt_view( $building['_structure_receipts'] ?? array(), 'wp:' . $user );
			unset( $building['_structure_receipts'], $building['members'], $building['invites'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current ordered financial and access history from the plugin-owned events table; stale cached records can expose revoked access or incorrect balances.
			$building['events'] = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $row->id ) ) );
			if ( is_wp_error( $building['events'] ) ) {
				return $building['events'];
			}
			if ( $wpdb->last_error ) {
				return ideal_fail( 'خواندن گردش ناموفق بود', 500 );
			}
			$building['tenancy_periods'] = ideal_tenancy_view( $message_building, $user, true );
			unset( $building['tenancies'] );
			$building['staff']            = ideal_staff_view( $message_building, $building['events'], $user, true );
			$building['payment_receipts'] = ideal_receipt_view( $building['events'], array(), $user, true );
			$building['messages']         = ideal_message_view( $message_building, $building['events'], $user, true );
			$building['notifications']    = ideal_notice_view( $message_building, $building['events'], $user, true );
			$building['sms_outbox']       = ideal_notice_outbox( $building['events'] );
			$building['events']           = array_values(
				array_filter(
					$building['events'],
					static function ( $entry ) {
						return ! in_array( $entry['type'], array( 'message_send', 'message_read', 'notice_read', 'notice_preference', 'debt_reminder' ), true );
					}
				)
			);
			$building['plan']             = ideal_plan_summary( $building );
			unset( $building['sms_log'], $building['membership_log'], $building['membership_end'] );
			$building['polls']    = ideal_poll_views( $building['polls'] ?? array() );
			$building['receipts'] = ideal_gateway_receipts( $building );
			unset( $building['online_receipts'] );
			$building['check_reminder_key'] = wp_hash( 'apartano-check-reminder:wp:' . $user . ':' . $row->id );

			$items[] = $building;
		}
		if ( $wpdb->last_error ) {
			return ideal_fail( 'خواندن ساختمان‌ها ناموفق بود', 500 );
		}
		return rest_ensure_response( $items );
	}
	if ( ! $admin && ! ideal_app_request( $request ) ) {
		return ideal_fail( 'دسترسی ندارید', 403 );
	}
	if ( strlen( $request->get_body() ) > 3000000 ) {
		return ideal_fail( 'حجم درخواست بیش از حد مجاز است.', 413 );
	}
	$p     = $request->get_json_params();
	$valid = ideal_workspace_payload( $p );
	if ( is_wp_error( $valid ) ) {
		return $valid;
	}
	$view_role = $p['view_role'] ?? '';
	if ( '' !== $view_role && ( $admin || ! in_array( $view_role, array( 'manager', 'owner', 'resident', 'accountant', 'guard', 'technician', 'block_manager' ), true ) || in_array( $p['type'], array( 'building_create', 'import' ), true ) ) ) {
		return ideal_fail( 'انتخاب نقش نامعتبر است.' );
	}
	foreach ( array( 'title', 'type', 'reference', 'id', 'unit', 'building', 'target', 'method', 'role' ) as $key ) {
		if ( array_key_exists( $key, $p ) && ( ! is_string( $p[ $key ] ) || strlen( $p[ $key ] ) > 800 ) ) {
			return ideal_fail( 'مقدار نامعتبر' );
		}
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
	if ( $wpdb->query( 'START TRANSACTION' ) === false ) {
		return ideal_fail( 'خطای شروع تراکنش', 500 );
	}
	try {
		if ( ( $p['type'] ?? '' ) === 'building_create' ) {
			$id   = $p['id'] ?? '';
			$name = sanitize_text_field( $p['title'] ?? '' );
			if ( ! wp_is_uuid( $id ) || '' === $name ) {
				return ideal_fail( 'نام ساختمان را وارد کنید' );
			}
			$building = array(
				'id'     => $id,
				'name'   => $name,
				'floors' => array(),
				'units'  => array(),
			);
			if ( ! $admin ) {
				$building['app_manager'] = $user;
			}
			$building = ideal_record_structure_receipt( $building, $p, ( $admin ? 'wp:' : 'app:' ) . $user );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
			if ( ! $wpdb->insert(
				$buildings,
				array(
					'id'       => $id,
					'manager'  => $admin ? $user : 0,
					'snapshot' => wp_json_encode( $building ),
				)
			)
				|| $wpdb->query( 'COMMIT' ) === false ) {
				return ideal_fail( 'ثبت ساختمان ناموفق بود', 409 );
			}
			return array(
				'saved' => true,
				'id'    => $id,
			);
		}
		if ( ( $p['type'] ?? '' ) === 'import' ) {
			if ( ! $admin ) {
				return ideal_fail( 'دسترسی ندارید', 403 );
			}
			if ( ! file_exists( __DIR__ . '/fixture.php' ) ) {
				return ideal_fail( 'بسته انتقال موجود نیست' );
			}
			$rows = require __DIR__ . '/fixture.php';
			if ( ! is_array( $rows ) || count( $rows ) !== 2 ) {
				return ideal_fail( 'بسته ناقص است' );
			}
			$building_ids = array();
			foreach ( $rows as $b ) {
				if ( ! is_array( $b ) || ! is_string( $b['id'] ?? null ) || ! wp_is_uuid( $b['id'] )
					|| ! is_string( $b['name'] ?? null ) || trim( $b['name'] ) === ''
					|| ! is_array( $b['units'] ?? null ) || count( $b['units'] ) !== 5 ) {
					return ideal_fail( 'ساختمان نامعتبر' );
				}
				$building_key = strtolower( $b['id'] );
				if ( isset( $building_ids[ $building_key ] ) || ! empty( $b['events'] ) ) {
					return ideal_fail( 'شناسهٔ ساختمان تکراری است یا بسته شامل گردش مالی پشتیبانی‌نشده است.', 409 );
				}
				$building_ids[ $building_key ] = true;
				$unit_ids                      = array();
				foreach ( $b['units'] as $unit ) {
					$unit_id = is_array( $unit ) ? ( $unit['id'] ?? null ) : null;
					if ( ! is_string( $unit_id ) || ! wp_is_uuid( $unit_id ) || isset( $unit_ids[ strtolower( $unit_id ) ] ) ) {
						return ideal_fail( 'شناسهٔ واحد نامعتبر یا تکراری است.' );
					}
					$unit_ids[ strtolower( $unit_id ) ] = true;
				}
			}
			foreach ( $rows as $b ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
				if ( ! $wpdb->insert(
					$buildings,
					array(
						'id'       => $b['id'],
						'manager'  => $user,
						'snapshot' => wp_json_encode( $b ),
					)
				) ) {
					return ideal_fail( 'قبلاً انتقال انجام شده یا خطای ثبت رخ داده است', 409 );
				}
			}
		} else {
			if ( ! wp_is_uuid( $p['building'] ?? '' ) || ! wp_is_uuid( $p['id'] ?? '' ) ) {
				return ideal_fail( 'شناسه نامعتبر' );
			}
			$id = $p['building'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read and lock the current plugin-owned building row inside the transaction; caching would bypass the row lock.
			$snapshot = $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s FOR UPDATE', $buildings, $id ) );
			if ( ! $snapshot ) {
				return ideal_fail( 'دسترسی ندارید', 403 );
			}
			$building = json_decode( $snapshot, true );
			if ( ! is_array( $building ) || ! is_array( $building['units'] ?? null ) ) {
				return ideal_fail( 'اطلاعات ساختمان نیاز به بررسی دارد.', 500 );
			}
			if ( '' !== $view_role && ! in_array( $view_role, ideal_workspace_roles( $building, 'app:' . $user ), true ) ) {
				return ideal_workspace_view_denied();
			}
			// Use a narrowed copy only for authorization and event preparation; never persist it.
			$context = $admin ? $building : ideal_workspace_role_context( $building, 'app:' . $user, $view_role );
			$manager = $admin || ( in_array( $view_role, array( '', 'manager' ), true ) && ideal_is_building_manager( $building, $user ) );
			if ( str_starts_with( $p['type'], 'block_' ) ) {
				$actor = $admin ? $user : 'app:' . $user;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current ledger under building row lock.
				$history = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $id ) ) );
				if ( is_wp_error( $history ) || $wpdb->last_error ) {
					return ideal_fail( 'خواندن گردش ناموفق بود.', 500 );
				}
				if ( 'block_attachment_read' === $p['type'] ) {
					$scope  = ideal_block_scope( $building, $actor );
					$target = $p['target'] ?? '';
					foreach ( $history as $record ) {
						$record_block = $record['block_id'] ?? '';
						if ( 'block_manager' === $view_role && $scope && $record['id'] === $target && $scope['id'] === $record_block && ! empty( $record['has_image'] ) ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Authorized private attachment read.
							$image = $wpdb->get_var( $wpdb->prepare( 'SELECT image FROM %i WHERE building=%s AND id=%s', ideal_attachment_table(), $id, $record['id'] ) );
							if ( $image ) {
								return rest_ensure_response(
									array(
										'image' => $image,
										'mime'  => 'image/webp',
									)
								);
							}
						}
					}
					return ideal_fail( 'تصویر در دسترس نیست.', 404 );
				}
				if ( ! $admin && ideal_plan_summary( $building )['read_only'] ) {
					return ideal_fail( 'برای ثبت تغییرات، عضویت ساختمان را تمدید کنید.', 403 );
				}
				$current_manager = $building['app_manager'] ?? '';
				$primary         = $admin || ( $manager && $user === $current_manager );
				$entry           = ideal_block_command( $p, $building, $history, $actor, $manager, $primary, $view_role );
				if ( is_wp_error( $entry ) ) {
					return $entry;
				}
				if ( isset( $p['image'] ) ) {
					if ( 'block_expense' !== $p['type'] ) {
						return ideal_fail( 'پیوست نامعتبر است.' );
					}
					$webp = ideal_attachment_webp( $p['image'] );
					if ( is_wp_error( $webp ) ) {
						return $webp;
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Private attachment write within active transaction.
					if ( ! $wpdb->insert(
						ideal_attachment_table(),
						array(
							'building' => $id,
							'id'       => $p['id'],
							'image'    => $webp,
						)
					) ) {
						return ideal_fail( 'ذخیره تصویر ناموفق بود.', 500 );
					}
					$entry['has_image'] = true;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked snapshot.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false ) {
					return ideal_fail( 'ذخیره بلوک ناموفق بود.', 500 );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert ledger event within active transaction.
				if ( ! $wpdb->insert(
					$events,
					array(
						'building'   => $id,
						'request_id' => $p['id'],
						'payload'    => wp_json_encode( $entry ),
					)
				) || $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ثبت بلوک ناموفق یا تکراری بود.', 409 );
				}
				return array( 'saved' => true );
			}
			if ( 'block_manager' === $view_role ) {
				return ideal_workspace_view_denied();
			}
			if ( in_array( $p['type'] ?? '', array( 'poll_create', 'poll_vote', 'poll_publish' ), true ) ) {
				$can_manage = $manager;
				$roles      = $admin ? array() : ideal_active_roles( $context, 'app:' . $user );
				if ( ! $can_manage && ! $roles ) {
					return ideal_fail( 'دسترسی ندارید', 403 );
				}
				if ( ! $admin && $can_manage && 'poll_vote' !== $p['type'] && ideal_plan_summary( $building )['read_only'] ) {
					return ideal_fail( 'برای ثبت تغییرات، عضویت این ساختمان را تمدید کنید.', 403 );
				}
				$polls = ideal_poll_update( $building['polls'] ?? array(), $p, $can_manage, $roles );
				if ( is_wp_error( $polls ) ) {
					return $polls;
				}
				$building['polls'] = $polls;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) !== 1
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ثبت نظرخواهی ناموفق بود', 500 );
				}
				return array( 'saved' => true );
			}
			if ( ! $manager ) {
				$member_roles    = ideal_active_roles( $context, 'app:' . $user );
				$staff_roles     = ideal_staff_roles( $context, 'app:' . $user );
				$op              = $p['type'] ?? '';
				$staff_operation = ( 'staff_done' === $op && in_array( 'technician', $staff_roles, true ) ) || ( 'guard_arrival' === $op && in_array( 'guard', $staff_roles, true ) ) || ( 'attachment_read' === $op && in_array( 'technician', $staff_roles, true ) );
				// Staff operations still require the record-level checks after loading history.
				if ( ! $staff_operation ) {
					if ( in_array( $op, array( 'space_cancel', 'message_send', 'message_read', 'notice_read', 'notice_preference', 'receipt_submit', 'attachment_read' ), true ) ) {
						if ( ! $member_roles ) {
							return ideal_fail( 'دسترسی ندارید', 403 );
						}
					} elseif ( ! in_array( $op, array( 'repair', 'rental_request', 'space_book' ), true ) || empty( $member_roles[ $p['unit'] ?? '' ] ) ) {
						return ideal_fail( 'دسترسی ندارید', 403 );
					}
				}
			}
			// Personal payment claims remain available to authorized owners and residents.
			// The receipt handler still enforces invoice ownership and does not post money.
			$membership_exempt = 'attachment_read' === $p['type'] || ( ! $manager && 'receipt_submit' === $p['type'] );
			if ( ! $admin && ! $membership_exempt && ideal_plan_summary( $building )['read_only'] ) {
				return ideal_fail( 'برای ثبت تغییرات، عضویت این ساختمان را تمدید کنید.', 403 );
			}
			// Acknowledgments are readable only by the authenticated manager who wrote them.
			// Check the original actor and exact request under the building lock, before
			// validating mutable balances or settings that may have changed since that write.
			$structure_actor = ( $admin ? 'wp:' : 'app:' ) . $user;
			$receipted       = $manager && in_array(
				$p['type'],
				array( 'building_save', 'floor_save', 'unit_save', 'units_bulk', 'print_profile_save', 'charge_settings_save', 'reminder_settings', 'receipt_approve', 'receipt_reject', 'fund_reconcile', 'fund_create', 'fund_transfer', 'check_create', 'check_clear', 'check_return', 'notice_read', 'message_read', 'membership', 'tenancy_change' ),
				true
			);
			if ( $admin && 'manager_access' === $p['type'] ) {
				$receipted = true;
			}
			if ( $receipted ) {
				$previous_receipt = $building['_structure_receipts'][ $p['id'] ] ?? null;
				if ( null === $previous_receipt && count( $building['_structure_receipts'] ?? array() ) >= 128 ) {
					$previous_receipt = ideal_archived_receipt( $id, $p['id'] );
				}
				if ( null !== $previous_receipt ) {
					$signature = wp_hash( 'apartano-structure-request:' . $structure_actor . ':' . wp_json_encode( $p ) );
					if ( ! is_string( $previous_receipt['signature'] ?? null ) || ! hash_equals( $signature, $previous_receipt['signature'] ) ) {
						return ideal_fail( 'شناسه درخواست قبلاً با اطلاعات دیگری ثبت شده است.', 409 );
					}
					return array( 'saved' => true );
				}
			}
			if ( 'reminder_settings' === $p['type'] ) {
				if ( ! $manager || ! in_array( $p['days'] ?? null, array( '0', '7', '14', '30', 0, 7, 14, 30 ), true ) ) {
					return ideal_fail( 'تنظیم یادآوری نامعتبر است.', $manager ? 400 : 403 );
				}
				$building['reminder_days'] = (int) $p['days'];
				$building                  = ideal_record_structure_receipt( $building, $p, $structure_actor );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Save the authorized settings under the existing row lock.
				if ( false === $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) || false === $wpdb->query( 'COMMIT' ) ) {
					return ideal_fail( 'ذخیره تنظیم یادآوری ناموفق بود.', 500 );
				}
				return array( 'saved' => true );
			}
			if ( ( $p['type'] ?? '' ) === 'print_profile_save' ) {
				$profile = array();
				foreach ( array( 'issuer', 'address', 'registration', 'phone', 'footer' ) as $key ) {
					$raw = $p[ $key ] ?? '';
					if ( ! is_string( $raw ) || strlen( $raw ) > 2000 ) {
						return ideal_fail( 'اطلاعات چاپ نامعتبر است.' );
					}
					$profile[ $key ] = sanitize_text_field( $raw );
				}
				$building['print_profile'] = $profile;
				if ( $receipted ) {
					$building = ideal_record_structure_receipt( $building, $p, $structure_actor );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false || $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره تنظیمات چاپ ناموفق بود.', 500 );
				}
				return array( 'saved' => true );
			}
			if ( ( $p['type'] ?? '' ) === 'charge_settings_save' ) {
				$settings = ideal_charge_settings( $p );
				if ( is_wp_error( $settings ) ) {
					return $settings;
				}
				$building['charge_settings'] = $settings;
				if ( $receipted ) {
					$building = ideal_record_structure_receipt( $building, $p, $structure_actor );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist saved formula under the building lock.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره تنظیمات شارژ ناموفق بود.', 500 );
				}
				return array( 'saved' => true );
			}
			if ( in_array( $p['type'] ?? '', array( 'charge_preview', 'charge_issue' ), true ) ) {
				$settings = ideal_charge_settings( $building['charge_settings'] ?? array() );
				if ( is_wp_error( $settings ) ) {
					return ideal_fail( 'ابتدا روش محاسبه را در تنظیمات شارژ این ساختمان ذخیره کنید.', 409 );
				}
				if ( 'charge_issue' === $p['type'] && ideal_charge_settings( $p ) !== $settings ) {
					return ideal_fail( 'تنظیمات شارژ تغییر کرده است؛ پیش‌نمایش تازه بگیرید.', 409 );
				}
				$quote = ideal_charge_calculate( $building, $settings );
				if ( is_wp_error( $quote ) ) {
					return $quote;
				}
				$role       = $p['role'] ?? '';
				$period     = $p['rental_period'] ?? '';
				$rental     = null;
				$transition = $p['rental_transition_preview'] ?? false;
				if ( ! is_bool( $transition ) || ( $transition && ( 'charge_preview' !== $p['type'] || '' === $period ) ) ) {
					return ideal_fail( 'دورهٔ گذار فقط برای پیش‌نمایش ماه شمسی است.' );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current ordered financial and access history from the plugin-owned events table; stale cached records can expose revoked access or incorrect balances.
				$history = ideal_decode_history( $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $id ) ) );
				if ( is_wp_error( $history ) ) {
					return $history;
				}
				if ( $wpdb->last_error ) {
					return ideal_fail( 'خواندن گردش ناموفق بود.', 500 );
				}
				if ( '' !== $period ) {
					$rental = ideal_rental_quote( $building, $history, $period, $role, 'charge_preview' === $p['type'], $transition );
					if ( is_wp_error( $rental ) ) {
						return $rental;
					}
					$quote['rental'] = $rental;
				}
				if ( 'charge_preview' === $p['type'] ) {
					return $quote;
				}
				$rows = ideal_charge_confirm( $quote, $p['rows'] ?? null, null !== $rental );
				if ( is_wp_error( $rows ) ) {
					return $rows;
				}
				$title = sanitize_text_field( $p['title'] ?? '' );
				if ( '' === $title || ! in_array( $role, array( 'owner', 'resident' ), true ) ) {
					return ideal_fail( 'عنوان و حساب معتبر لازم است.' );
				}
				if ( null !== $rental ) {
					if ( ( $p['rental_token'] ?? null ) !== $rental['token'] ) {
						return ideal_fail( 'پیش‌نمایش اجاره تغییر کرده است؛ دوباره محاسبه کنید.', 409 );
					}
					$rows = ideal_rental_net( $rental, $rows );
					if ( is_wp_error( $rows ) ) {
						return $rows;
					}
				}
				foreach ( $history as $old ) {
					if ( ( $old['id'] ?? null ) === $p['id'] || ( $old['batch_id'] ?? null ) === $p['id'] ) {
						return ideal_fail( 'این دوره صدور قبلاً ثبت شده است.', 409 );
					}
				}
				$count = 0;
				foreach ( $rows as $row ) {
					if ( 0 === $row['amount'] ) {
						continue;
					}
					$invoice_id = null === $rental && 0 === $count ? $p['id'] : wp_generate_uuid4();
					$entry      = ideal_entry(
						array(
							'type'   => 'invoice',
							'id'     => $invoice_id,
							'title'  => $title,
							'role'   => $role,
							'unit'   => $row['unit'],
							'amount' => $row['amount'],
						),
						$building,
						$history,
						$admin ? $user : 'app:' . $user
					);
					if ( is_wp_error( $entry ) ) {
						return $entry;
					}
					$entry['batch_id']        = $p['id'];
					$entry['charge_snapshot'] = $quote['settings'] + array( 'calculated' => $row['calculated'] );
					if ( null !== $rental ) {
						$entry['rental_breakdown'] = array_intersect_key( $row, array_flip( array( 'base', 'debit', 'credit', 'prior_credit', 'carry' ) ) ) + array( 'period' => $period );
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
					if ( ! $wpdb->insert(
						$events,
						array(
							'building'   => $id,
							'request_id' => $invoice_id,
							'payload'    => wp_json_encode( $entry ),
						)
					) ) {
						return ideal_fail( 'صدور گروهی ناموفق بود؛ هیچ صورتحسابی ثبت نشد.', 409 );
					}
					$history[] = $entry;
					++$count;
				}
				if ( null !== $rental ) {
					$cycle = array(
						'id'     => $p['id'],
						'type'   => 'rental_cycle',
						'role'   => $role,
						'period' => $period,
						'rows'   => $rows,
						'number' => count( $history ) + 1,
						'at'     => gmdate( 'c' ),
						'actor'  => $admin ? $user : 'app:' . $user,
					);
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
					if ( ! $wpdb->insert(
						$events,
						array(
							'building'   => $id,
							'request_id' => $p['id'],
							'payload'    => wp_json_encode( $cycle ),
						)
					) ) {
						return ideal_fail( 'ثبت تعدیلات اجاره ناموفق بود.', 409 );
					}
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Commit the atomic group charge and rental offsets on the active database connection.
				if ( $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره شارژ ناموفق بود.', 500 );
				}
				return array(
					'saved' => true,
					'count' => $count,
				);
			}
			if ( ( $p['type'] ?? '' ) === 'building_save' ) {
				$name     = trim( sanitize_text_field( $p['title'] ?? '' ) );
				$previous = $p['previous_title'] ?? '';
				$current  = $building['name'] ?? '';
				$target   = $p['target'] ?? '';
				if ( '' === $name || strlen( $name ) > 640 || ! is_string( $previous ) || $id !== $target ) {
					return ideal_fail( 'نام یا شناسه ساختمان نامعتبر است.' );
				}
				// Reject stale edits; repeating an already applied rename is harmless.
				if ( $name !== $current && $previous !== $current ) {
					return ideal_fail( 'نام ساختمان تغییر کرده است. ابتدا اطلاعات را بازخوانی کنید.', 409 );
				}
				$building['name'] = $name;
				$building         = ideal_record_structure_receipt( $building, $p, $structure_actor );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره ساختمان ناموفق بود.', 500 );
				}
				return array( 'saved' => true );
			}
			if ( ( $p['type'] ?? '' ) === 'units_bulk' ) {
				$units = ideal_bulk_units( $building, $p['floor'] ?? null, $p['rows'] ?? null );
				if ( is_wp_error( $units ) ) {
					return $units;
				}
				$building['units'] = $units;
				$building          = ideal_record_structure_receipt( $building, $p, $structure_actor );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) !== 1
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ثبت گروهی ناموفق بود', 500 );
				}
				return array( 'saved' => true );
			}
			if ( in_array( $p['type'] ?? '', array( 'floor_save', 'unit_save' ), true ) ) {
				$name   = trim( sanitize_text_field( $p['title'] ?? '' ) );
				$target = $p['target'] ?? '';
				if ( '' === $name ) {
					return ideal_fail( 'عنوان لازم است' );
				}
				$is_floor = 'floor_save' === $p['type'];
				$key      = $is_floor ? 'floors' : 'units';
				$items    = $building[ $key ] ?? array();
				$entry_id = $target ? $target : $p['id'];
				$position = array_search( $entry_id, array_column( $items, 'id' ), true );
				if ( $target && false === $position ) {
					return ideal_fail( 'رکورد پیدا نشد', 404 );
				}
				$entry = false === $position ? array( 'id' => $entry_id ) : $items[ $position ];
				if ( $is_floor ) {
					$entry['name'] = $name;
				} else {
					$floor = $p['floor'] ?? '';
					$area  = filter_var(
						$p['area'] ?? null,
						FILTER_VALIDATE_INT,
						array(
							'options' => array(
								'min_range' => 1,
								'max_range' => 1000000,
							),
						)
					);
					if ( ! $area || ! in_array( $floor, array_column( $building['floors'] ?? array(), 'id' ), true ) ) {
						return ideal_fail( 'طبقه یا متراژ نامعتبر است' );
					}
					$number = ideal_unit_number( $name );
					if ( ! $number ) {
						return ideal_fail( 'شماره واحد باید عدد مثبت باشد.' );
					}
					$details = ideal_unit_details( $p );
					if ( is_wp_error( $details ) ) {
						return $details;
					}
					$block = $details['block'] ?? ( $entry['block'] ?? '' );
					foreach ( $items as $item ) {
						if ( $item['id'] !== $entry_id && ( $item['floor'] ?? '' ) === $floor && ( $item['block'] ?? '' ) === $block && ideal_unit_number( (string) $item['number'] ) === $number ) {
							return ideal_fail( 'شماره واحد در این طبقه و بلوک تکراری است', 409 );
						}
					}
					if ( false === $position && count( $items ) >= 500 ) {
						return ideal_fail( 'سقف ۵۰۰ واحد در ساختمان تکمیل است.' );
					}
					$entry           = false === $position ? array_replace( $entry, $details ) : ideal_unit_update_details( $entry, $details, gmdate( 'c' ) );
					$entry['number'] = $number;
					$entry['area']   = $area;
					$entry['floor']  = $floor;
					$entry['people'] = $entry['people'] ?? array();
				}
				if ( false === $position ) {
					$items[] = $entry;
				} else {
					$items[ $position ] = $entry;
				}
				$building[ $key ] = $items;
				$building         = ideal_record_structure_receipt( $building, $p, $structure_actor );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره ناموفق بود', 500 );
				}
				return array( 'saved' => true );
			}
			if ( ( $p['type'] ?? '' ) === 'settlement_account' ) {
				if ( ! $admin ) {
					return ideal_fail( 'دسترسی ندارید', 403 );
				}
				$iban = $p['iban'] ?? '';
				if ( ! ideal_valid_iban( $iban ) ) {
					return ideal_fail( 'شماره شبای معتبر وارد کنید' );
				}
				$building['settlement_iban'] = $iban;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره حساب ناموفق بود', 500 );
				}
				return array( 'saved' => true );
			}
			if ( in_array( $p['type'] ?? '', array( 'collected_payment', 'settlement' ), true ) && ! $admin ) {
				return ideal_fail( 'دسترسی ندارید', 403 );
			}
			if ( ( $p['type'] ?? '' ) === 'manager_access' ) {
				if ( ! $admin ) {
					return ideal_fail( 'دسترسی ندارید', 403 );
				}
				$phone   = ideal_phone( $p['member'] ?? null );
				$primary = ideal_phone( $building['app_manager'] ?? null );
				$grant   = $p['grant'] ?? null;
				if ( ! $phone || ! $primary || $phone === $primary || ! is_bool( $grant ) ) {
					return ideal_fail( 'مدیر اصلی باید تعیین شده باشد و دسترسی او از اینجا تغییر نمی‌کند.' );
				}
				$managers = array_values( array_diff( $building['additional_managers'] ?? array(), array( $phone ) ) );
				if ( $grant ) {
					if ( ! ideal_account_create( $phone, $p['name'] ?? null ) ) {
						return ideal_fail( 'شماره یا نام نامعتبر است' );
					}
					$managers[] = $phone;
				}
				$building['additional_managers'] = $managers;
				$building                        = ideal_record_structure_receipt( $building, $p, $structure_actor );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره دسترسی مدیر ناموفق بود', 500 );
				}
				return array( 'saved' => true );
			}
			if ( ( $p['type'] ?? '' ) === 'manager' ) {
				if ( ! $admin ) {
					return ideal_fail( 'دسترسی ندارید', 403 );
				}
				$phone    = ideal_phone( $p['member'] ?? null );
				$previous = $building['app_manager'] ?? '';
				if ( $previous && ( ( $p['expected_manager'] ?? null ) !== $previous
					|| ( $p['manager_revision'] ?? '' ) !== ( $building['manager_revision'] ?? '' )
					|| true !== ( $p['confirmed'] ?? false ) ) ) {
					return ideal_fail( 'مدیر فعلی را دوباره بررسی و انتقال را تأیید کنید.', 409 );
				}
				if ( $previous && $previous === $phone ) {
					return ideal_fail( 'این شماره مدیر اصلی است.' );
				}
				if ( ! $phone || ! ideal_account_create( $phone, $p['name'] ?? null ) ) {
					return ideal_fail( 'شماره یا نام نامعتبر است' );
				}
				$building['manager_history'][] = array(
					'previous' => $previous,
					'next'     => $phone,
					'at'       => gmdate( 'c' ),
					'actor'    => get_current_user_id(),
				);
				$building['manager_history']   = array_slice( $building['manager_history'], -50 );
				$building['manager_revision']  = wp_generate_uuid4();

				$building['app_manager']         = $phone;
				$building['additional_managers'] = array_values( array_diff( $building['additional_managers'] ?? array(), array( $phone, $previous ) ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره دسترسی ناموفق بود', 500 );
				}
				return array( 'saved' => true );
			}
			if ( ( $p['type'] ?? '' ) === 'membership' ) {
				$building   = json_decode( $snapshot, true );
				$phone      = ideal_phone( $p['member'] ?? null );
				$member     = 'app:' . $phone;
				$unit       = $p['unit'] ?? '';
				$role       = $p['role'] ?? '';
				$staff_role = in_array( $role, array( 'accountant', 'guard', 'technician' ), true );
				if ( ! $phone || ( $staff_role ? $unit !== $id : ( ! in_array( $unit, array_column( $building['units'], 'id' ), true ) || ! in_array( $role, array( 'owner', 'resident' ), true ) ) ) || ! is_bool( $p['grant'] ?? null ) ) {
					return ideal_fail( 'کاربر، واحد یا نقش نامعتبر است' );
				}
				if ( ! $staff_role && ideal_tenancy_managed( $building, $unit, $role ) ) {
					return ideal_fail( 'تغییر این حساب از بخش دوره‌های سکونت انجام می‌شود.', 409 );
				}
				$invite = '';
				unset( $building['invites'][ $member ][ $unit ][ $role ] );
				if ( $p['grant'] && ! get_option( 'ideal_account_' . $phone ) ) {
					$token = bin2hex( random_bytes( 32 ) );
					$building['invites'][ $member ][ $unit ][ $role ] = array(
						'hash'    => hash( 'sha256', $token ),
						'expires' => time() + 2 * DAY_IN_SECONDS,
					);
					$invite = home_url( '/?ideal_app=1' ) . '#invite=' . $id . '.' . $unit . '.' . $role . '.' . $token;
				}
				$roles = $building['members'][ $member ][ $unit ] ?? array();
				$roles = array_values( array_diff( $roles, array( $role ) ) );
				if ( $p['grant'] ) {
					$roles[] = $role;
				}
				if ( $roles ) {
					$building['members'][ $member ][ $unit ] = $roles;
				} else {
					unset( $building['members'][ $member ][ $unit ] );
				}
				if ( empty( $building['members'][ $member ] ) ) {
					unset( $building['members'][ $member ] );
				}
				$building = ideal_record_structure_receipt( $building, $p, $structure_actor );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) === false
					|| $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ذخیره دسترسی ناموفق بود', 500 );
				}
				return array(
					'saved'  => true,
					'invite' => $invite,
				);
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current ordered financial and access history from the plugin-owned events table; stale cached records can expose revoked access or incorrect balances.
			$history = $wpdb->get_col( $wpdb->prepare( 'SELECT payload FROM %i WHERE building=%s ORDER BY seq', $events, $id ) );
			if ( $wpdb->last_error ) {
				return ideal_fail( 'خطای خواندن', 500 );
			}
			$history = ideal_decode_history( $history );
			if ( is_wp_error( $history ) ) {
				return $history;
			}
			$actor = $admin ? $user : 'app:' . $user;
			if ( in_array( $p['type'], array( 'receipt_batch_preview', 'receipt_batch_issue' ), true ) ) {
				if ( ! $manager ) {
					return ideal_fail( 'دسترسی ندارید', 403 );
				}
				$prepared = ideal_receipt_batch_prepare( $p, $building, $history, $actor );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				if ( ! empty( $prepared['replay'] ) ) {
					return array(
						'saved' => true,
						'count' => $prepared['count'],
						'total' => $prepared['total'],
					);
				}
				if ( 'receipt_batch_preview' === $p['type'] ) {
					return $prepared['quote'];
				}
				foreach ( $prepared['entries'] as $document ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Append each validated payment within the existing locked building transaction.
					if ( ! $wpdb->insert(
						$events,
						array(
							'building'   => $id,
							'request_id' => $document['id'],
							'payload'    => wp_json_encode( $document ),
						)
					) ) {
						return ideal_fail( 'ثبت گروهی ناموفق بود؛ هیچ ردیفی ثبت نشد.', 409 );
					}
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Commit all receipt rows together on the live transaction connection.
				if ( false === $wpdb->query( 'COMMIT' ) ) {
					return ideal_fail( 'ثبت گروهی تأیید نشد.', 500 );
				}
				return array(
					'saved' => true,
					'count' => $prepared['quote']['count'],
					'total' => $prepared['quote']['total'],
				);
			}
			if ( ( $p['type'] ?? '' ) === 'tenancy_change' ) {
				$changed = ideal_tenancy_change( $p, $building, $history );
				if ( is_wp_error( $changed ) ) {
					return $changed;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the locked plugin-owned building snapshot in the active transaction, including the commit where present.
				if ( $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( ideal_record_structure_receipt( $changed['building'], $p, $structure_actor ) ) ), array( 'id' => $id ) ) === false || $wpdb->query( 'COMMIT' ) === false ) {
					return ideal_fail( 'ثبت دوره ناموفق بود.', 500 );
				}
				return array(
					'saved'  => true,
					'invite' => $changed['invite'],
				);
			}
			$roles = $manager ? array() : ideal_active_roles( $context, $actor );
			if ( 'attachment_read' === ( $p['type'] ?? '' ) ) {
				$source = null;
				foreach ( $history as $event ) {
					if ( ( $p['target'] ?? '' ) === $event['id'] ) {
						$source = $event;
						break;}
				}
				if ( ! $source || ( ! ideal_attachment_allowed( $source, $roles, $actor, $manager, $context ) && ! ( 'repair' === ( $source['type'] ?? '' ) && ! empty( $source['has_image'] ) && ideal_staff_can_repair( $context, $history, $actor, $source['id'] ) ) ) ) {
					return ideal_fail( 'تصویر در دسترس نیست.', 404 );
				}
				$table = ideal_attachment_table();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the private attachment by building and document after current authorization; never serve cached private image data.
				$image = $wpdb->get_var( $wpdb->prepare( 'SELECT image FROM %i WHERE building=%s AND id=%s', $table, $id, $source['id'] ) );
				if ( ! $image ) {
					return ideal_fail( 'تصویر در دسترس نیست.', 404 );
				}
				$response = rest_ensure_response(
					array(
						'image' => $image,
						'mime'  => 'image/webp',
					)
				);
				$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
				return $response;
			}
			if ( in_array( $p['type'] ?? '', array( 'recurring_save', 'recurring_run', 'recurring_stop' ), true ) ) {
				$prepared = ideal_recurring_prepare( $p, $building, $history, $actor );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				foreach ( $prepared['documents'] as $document ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
					if ( ! $wpdb->insert(
						$events,
						array(
							'building'   => $id,
							'request_id' => $document['id'],
							'payload'    => wp_json_encode( $document ),
						)
					) ) {
						return ideal_fail( 'صدور دوره ناموفق بود؛ هیچ سندی ثبت نشد.', 409 );
					}
				}
				$entry = $prepared['entry'];
			} elseif ( ( $p['type'] ?? '' ) === 'fund_reconcile' ) {
				$entry = ideal_reconciliation_entry( $p, $history, $actor );
			} elseif ( ( $p['type'] ?? '' ) === 'unit_payout' ) {
				$entry = ideal_unit_payout_entry( $p, $building, $history, $actor );
			} elseif ( ( $p['type'] ?? '' ) === 'financial_reverse' ) {
				$entry = ideal_reversal_entry( $p, $building, $history, $actor );
			} elseif ( in_array( $p['type'] ?? '', array( 'invoice_adjust', 'installment_save', 'advance_deposit', 'advance_apply' ), true ) ) {
				$entry = ideal_adjustment_entry( $p, $building, $history, $actor );
			} elseif ( in_array( $p['type'] ?? '', array( 'repair_assign', 'staff_done', 'guard_arrival' ), true ) ) {
				$entry = ideal_staff_entry( $p, $context, $history, $actor, $manager );
			} elseif ( in_array( $p['type'] ?? '', array( 'receipt_submit', 'receipt_approve', 'receipt_reject' ), true ) ) {
				$entry = ideal_receipt_entry( $p, $context, $history, $actor, $manager, $roles );
			} elseif ( in_array( $p['type'] ?? '', array( 'notice_read', 'notice_preference', 'debt_reminder' ), true ) ) {
				$entry = ideal_notice_entry( $p, $context, $history, $actor, $manager );
			} elseif ( in_array( $p['type'] ?? '', array( 'message_send', 'message_read' ), true ) ) {
				$entry = ideal_message_entry( $p, $context, $history, $actor, $manager );
			} elseif ( in_array( $p['type'] ?? '', array( 'space_save', 'space_book', 'space_approve', 'space_reject', 'space_cancel' ), true ) ) {
				$entry = ideal_space_entry( $p, $context, $history, $actor, $manager, $admin ? array() : ideal_active_roles( $context, 'app:' . $user ) );
				if ( ! is_wp_error( $entry ) && 'space_approve' === $p['type'] ) {
					$booking = ideal_space_state( $history )['bookings'][ $entry['target'] ];
					if ( $booking['fee'] > 0 ) {
						$invoice_id = wp_generate_uuid4();
						$invoice    = ideal_entry(
							array(
								'type'   => 'invoice',
								'id'     => $invoice_id,
								'title'  => 'رزرو ' . $booking['title'],
								'role'   => $booking['role'],
								'unit'   => $booking['unit'],
								'amount' => $booking['fee'],
							),
							$building,
							$history,
							$actor
						);
						if ( is_wp_error( $invoice ) ) {
							return $invoice;
						}
						$invoice['reservation_id'] = $booking['id'];
						$invoice['tenancy']        = $booking['tenancy'] ?? '';
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
						if ( ! $wpdb->insert(
							$events,
							array(
								'building'   => $id,
								'request_id' => $invoice_id,
								'payload'    => wp_json_encode( $invoice ),
							)
						) ) {
							return ideal_fail( 'صدور صورتحساب رزرو ناموفق بود.', 409 );
						}
						$entry['invoice'] = $invoice_id;
						++$entry['number'];
					}
				}
			} elseif ( in_array( $p['type'] ?? '', array( 'budget_save', 'purchase_doc', 'sale_doc' ), true ) ) {
				$entry = ideal_finance_entry( $p, $history, $actor );
			} elseif ( ( $p['type'] ?? '' ) === 'meter_bill' ) {
				$bill = ideal_meter_bill( $p, $building, $history, $actor );
				if ( is_wp_error( $bill ) ) {
					return $bill;
				}
				foreach ( $bill['rows'] as $row ) {
					if ( 0 === $row['amount'] ) {
						continue;
					}
					$invoice_id = wp_generate_uuid4();
					$entry      = ideal_entry(
						array(
							'type'   => 'invoice',
							'id'     => $invoice_id,
							'title'  => 'قبض ' . $bill['title'],
							'role'   => $bill['role'],
							'unit'   => $row['unit'],
							'amount' => $row['amount'],
						),
						$building,
						$history,
						$actor
					);
					if ( is_wp_error( $entry ) ) {
						return $entry;
					}
					$entry['meter_breakdown'] = array_intersect_key( $bill, array_flip( array( 'kind', 'scope', 'consumption', 'previous_on', 'on', 'billing_mode' ) ) );
					$entry['meter_bill_id']   = $bill['id'];
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
					if ( ! $wpdb->insert(
						$events,
						array(
							'building'   => $id,
							'request_id' => $invoice_id,
							'payload'    => wp_json_encode( $entry ),
						)
					) ) {
						return ideal_fail( 'ثبت قبض ناموفق بود؛ هیچ صورتحسابی ثبت نشد.', 409 );
					}
					$history[] = $entry;
				}
				$bill['number'] = count( $history ) + 1;
				$entry          = $bill;
			} elseif ( in_array( $p['type'] ?? '', array( 'equipment_create', 'equipment_service' ), true ) ) {
				if ( ! $manager ) {
					return ideal_fail( 'دسترسی ندارید', 403 );
				}
				$create = 'equipment_create' === $p['type'];
				$title  = sanitize_text_field( $p['title'] ?? '' );
				$next   = $p['next_service'] ?? '';
				if ( '' === $title || ! preg_match( $create ? '/^.{1,120}$/u' : '/^.{1,500}$/u', $title ) || ! is_string( $next ) || ! ideal_check_date( $next ) ) {
					return ideal_fail( 'عنوان یا موعد سرویس نامعتبر است.' );
				}
				$entry    = array(
					'id'           => $p['id'],
					'type'         => $p['type'],
					'actor'        => $actor,
					'at'           => gmdate( 'c' ),
					'number'       => count( $history ) + 1,
					'title'        => $title,
					'next_service' => $next,
				);
				$location = sanitize_text_field( $p['location'] ?? '' );
				$target   = $p['target'] ?? '';
				$found    = false;
				$last     = '';
				foreach ( $history as $past ) {
					if ( 'equipment_create' === $past['type'] ) {
						if ( $create && $title === $past['title'] && $location === $past['location'] ) {
							return ideal_fail( 'این تجهیز در همین محل ثبت شده است.' );
						}
						if ( $target === $past['id'] ) {
							$found = true;
						}
					} elseif ( 'equipment_service' === $past['type'] && $target === $past['target'] ) {
						$last = $past['on'];
					}
				}
				if ( $create ) {
					if ( '' === $location || ! preg_match( '/^.{1,120}$/u', $location ) ) {
						return ideal_fail( 'محل نصب نامعتبر است.' );
					}
					$entry['location'] = $location;
				} else {
					$on    = $p['on'] ?? '';
					$today = wp_date( 'Y-m-d', null, new DateTimeZone( 'Asia/Tehran' ) );
					if ( ! $found || ! is_string( $on ) || ! ideal_check_date( $on ) || $on < $last || $on > $today || $next <= $on ) {
						return ideal_fail( 'تجهیز یا تاریخ سرویس نامعتبر است. تاریخ انجام نباید قبل از آخرین سرویس یا بعد از امروز باشد.' );
					}
					$entry['target'] = $target;
					$entry['on']     = $on;
				}
			} elseif ( in_array( $p['type'] ?? '', array( 'meter_create', 'meter_read', 'meter_replace' ), true ) ) {
				$entry = ideal_meter_entry( $p, $building, $history, $actor );
			} elseif ( in_array( $p['type'] ?? '', array( 'rental_asset', 'rental_request', 'rental_approve', 'rental_reject' ), true ) ) {
				$entry = ideal_rental_entry( $p, $context, $history, $actor, $manager, $admin ? array() : ideal_active_roles( $context, 'app:' . $user ) );
			} elseif ( in_array( $p['type'] ?? '', array( 'fund_create', 'fund_transfer', 'check_create', 'check_clear', 'check_return' ), true ) ) {
				$entry = ideal_cash_entry( $p, $building, $history, $actor );
			} else {
				$entry = ideal_entry( $p, $building, $history, $actor );
			}
			if ( is_wp_error( $entry ) ) {
				return $entry;
			}
			if ( isset( $p['image'] ) ) {
				if ( ! in_array( $p['type'], array( 'repair', 'receipt_submit', 'expense', 'purchase_doc', 'advance_deposit', 'unit_payout' ), true )
					|| ( 'advance_deposit' === $p['type'] && ! isset( $entry['method'] ) ) ) {
					return ideal_fail( 'این عملیات پیوست نمی‌پذیرد.' );
				}
				$webp = ideal_attachment_webp( $p['image'] );
				if ( is_wp_error( $webp ) ) {
					return $webp;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Store the private attachment in the plugin-owned table within the same transaction as its document.
				if ( ! $wpdb->insert(
					ideal_attachment_table(),
					array(
						'building' => $id,
						'id'       => $p['id'],
						'image'    => $webp,
					)
				) ) {
					return ideal_fail( 'ذخیره خصوصی تصویر ناموفق بود.', 500 );
				}
				$entry['has_image'] = true;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into a plugin-owned table inside the active transaction; core post/option APIs cannot perform this write.
			if ( ! $wpdb->insert(
				$events,
				array(
					'building'   => $id,
					'request_id' => $p['id'],
					'payload'    => wp_json_encode( $entry ),
				)
			) ) {
				return ideal_fail( 'ثبت تکراری یا ناموفق', 409 );
			}
			if ( $receipted ) {
				$building = ideal_record_structure_receipt( $building, $p, $structure_actor );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist the receipt in the same locked transaction as its ledger event.
				if ( 1 !== $wpdb->update( $buildings, array( 'snapshot' => wp_json_encode( $building ) ), array( 'id' => $id ) ) ) {
					return ideal_fail( 'ثبت تأیید عملیات ناموفق بود.', 500 );
				}
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
		if ( $wpdb->query( 'COMMIT' ) === false ) {
			return ideal_fail( 'تراکنش ناموفق بود', 500 );
		}
		return array( 'saved' => true );
	} catch ( Throwable $e ) {
		return ideal_fail( 'خطای داخلی؛ عملیات ثبت نشد.', 500 );
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control must run on the live database connection.
		$wpdb->query( 'ROLLBACK' ); }
}

/**
 * Validate the Iranian IBAN format and checksum.
 *
 * @param mixed $iban IBAN to validate.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_valid_iban( $iban ) {
	if ( ! is_string( $iban ) || ! preg_match( '/^IR[0-9]{24}$/D', $iban ) ) {
		return false;
	}
	$digits    = substr( $iban, 4 ) . '1827' . substr( $iban, 2, 2 );
	$remainder = 0;
	foreach ( str_split( $digits ) as $digit ) {
		$remainder = ( $remainder * 10 + (int) $digit ) % 97;
	}
	return 1 === $remainder;
}

/**
 * Validate and construct a ledger event.
 *
 * @param array $p Validated operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_entry( $p, $building, $history, $actor = null ) {
	if ( in_array( $p['type'] ?? '', array( 'announcement', 'rule' ), true ) ) {
		return ideal_community_entry( $p, $actor ?? get_current_user_id() );
	}
	$type = $p['type'] ?? '';
	if ( 'settlement' === $type ) {
		$target    = $p['target'] ?? '';
		$reference = sanitize_text_field( $p['reference'] ?? '' );
		if ( ! $reference ) {
			return ideal_fail( 'رهگیری واریز لازم است' );
		}
		$payment = null;
		foreach ( $history as $row ) {
			if ( $row['id'] === $target && 'payment' === $row['type'] && ! empty( $row['settlement_iban'] ) ) {
				$payment = $row;
			}
			if ( 'settlement' === $row['type'] && $row['target'] === $target ) {
				return ideal_fail( 'این دریافت قبلاً تسویه شده است', 409 );
			}
		}
		if ( ! $payment ) {
			return ideal_fail( 'دریافت قابل تسویه یافت نشد', 404 );
		}
		return array(
			'id'              => $p['id'],
			'type'            => 'settlement',
			'target'          => $target,
			'reference'       => $reference,
			'amount'          => $payment['amount'],
			'settlement_iban' => $payment['settlement_iban'],
			'number'          => count( $history ) + 1,
			'at'              => gmdate( 'c' ),
			'actor'           => $actor,
		);
	}
	$collected = 'collected_payment' === $type;
	if ( $collected ) {
		if ( ! ideal_valid_iban( $building['settlement_iban'] ?? '' ) ) {
			return ideal_fail( 'ابتدا شبای مقصد را ثبت کنید' );
		}
		if ( ( $p['method'] ?? '' ) !== 'bank' ) {
			return ideal_fail( 'وصول به حساب اپ نیازمند رهگیری بانکی است' );
		}
		$type = 'payment';
	}
	$value = $p['amount'] ?? null;
	$label = sanitize_text_field( $p['title'] ?? '' );
	if ( ! in_array( $type, array( 'invoice', 'payment', 'expense', 'repair', 'done' ), true ) ) {
		return ideal_fail( 'نوع سند نامعتبر' );
	}
	if ( ! in_array( $type, array( 'repair', 'done' ), true ) && ( ! is_int( $value ) || $value < 1 || $value > 1000000000000 ) ) {
		return ideal_fail( 'مبلغ نامعتبر' );
	}
	$entry = array(
		'id'     => $p['id'],
		'type'   => $type,
		'number' => count( $history ) + 1,
		'at'     => gmdate( 'c' ),
		'actor'  => $actor ?? get_current_user_id(),
		'title'  => $label,
	);
	if ( in_array( $type, array( 'invoice', 'expense', 'repair' ), true ) && '' === $label ) {
		return ideal_fail( 'عنوان لازم است' );
	}
	if ( in_array( $type, array( 'invoice', 'repair' ), true ) ) {
		if ( ! in_array( $p['unit'] ?? '', array_column( $building['units'], 'id' ), true ) ) {
			return ideal_fail( 'واحد نامعتبر' );
		}
		$entry['unit'] = $p['unit'];
	}
	if ( 'repair' === $type ) {
		$body = $p['body'] ?? '';
		if ( ! is_string( $body ) || strlen( $body ) > 12000 ) {
			return ideal_fail( 'توضیحات درخواست نامعتبر است' );
		}
		$entry['body'] = sanitize_textarea_field( $body );
	}
	if ( 'invoice' === $type ) {
		if ( ! in_array( $p['role'] ?? '', array( 'owner', 'resident' ), true ) ) {
			return ideal_fail( 'حساب نامعتبر' );
		}
		$entry['role']    = $p['role'];
		$entry['tenancy'] = ideal_tenancy_id( $building, $entry['unit'], $entry['role'] );
		if ( ! $entry['tenancy'] && ideal_tenancy_managed( $building, $entry['unit'], $entry['role'] ) ) {
			return ideal_fail( 'برای حساب بدون دوره فعال نمی‌توان صورتحساب صادر کرد.', 409 );
		}
		$entry['print_profile']  = $building['print_profile'] ?? array();
		$entry['print_building'] = $building['name'] ?? '';
		// Copy document labels at issuance. Do not copy contact or occupancy data.
		foreach ( $building['units'] as $unit ) {
			if ( $unit['id'] !== $entry['unit'] ) {
				continue;
			}
			$entry['print_unit'] = array(
				'number' => (string) ( $unit['number'] ?? '' ),
				'block'  => (string) ( $unit['block'] ?? '' ),
				'floor'  => '',
			);
			foreach ( $building['floors'] ?? array() as $floor ) {
				if ( ( $unit['floor'] ?? '' ) === $floor['id'] ) {
					$entry['print_unit']['floor'] = (string) ( $floor['name'] ?? '' );
					break;
				}
			}
			break;
		}
	}
	if ( 'expense' === $type && '' !== ( $p['equipment_id'] ?? '' ) ) {
		$equipment_id = $p['equipment_id'];
		$found        = false;
		foreach ( $history as $past ) {
			if ( 'equipment_create' === $past['type'] && $past['id'] === $equipment_id ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return ideal_fail( 'تجهیز انتخاب‌شده در این ساختمان پیدا نشد.' );
		}
		$entry['equipment_id'] = $equipment_id;
	}
	if ( 'expense' === $type && isset( $p['category'] ) ) {
		if ( ! in_array( $p['category'], ideal_finance_categories(), true ) ) {
			return ideal_fail( 'دسته هزینه نامعتبر است.' );
		}
		$entry['category'] = $p['category'];
	}
	if ( in_array( $type, array( 'payment', 'expense' ), true ) && isset( $p['fund'] ) ) {
		$funds = ideal_fund_state( $history );
		if ( is_wp_error( $funds ) ) {
			return $funds;
		}
		if ( ! is_string( $p['fund'] ) || ! isset( $funds[ $p['fund'] ] ) ) {
			return ideal_fail( 'صندوق نامعتبر است.' );
		}
		$entry['fund'] = $p['fund'];
	}
	if ( 'payment' === $type || 'done' === $type ) {
		$target    = $p['target'] ?? '';
		$source    = null;
		$paid      = 0;
		$reference = strtr(
			sanitize_text_field( $p['reference'] ?? '' ),
			array_combine(
				preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ),
				str_split( '01234567890123456789' )
			)
		);
		foreach ( $history as $row ) {
			if ( $row['id'] === $target ) {
				$source = $row;
			}
			if ( ( $row['target'] ?? null ) === $target ) {
				if ( 'done' === $row['type'] ) {
					return ideal_fail( 'قبلاً انجام شده', 409 );
				}
				if ( 'payment' === $row['type'] ) {
					$paid += $row['amount'] ?? 0;
				}
			}
			if ( '' !== $reference && ( $row['reference'] ?? '' ) === $reference ) {
				return ideal_fail( 'رهگیری تکراری', 409 );
			}
		}
		if ( ! $source || ( 'done' === $type ? 'repair' : 'invoice' ) !== $source['type'] ) {
			return ideal_fail( 'سند مرتبط نامعتبر' );
		}
		$entry['target'] = $target;
		if ( 'payment' === $type ) {
			if ( $value > ideal_invoice_balance( $history, $source )['due'] ) {
				return ideal_fail( 'بیشتر از مانده فاکتور', 409 );
			}
			$method = $p['method'] ?? '';
			if ( ! in_array( $method, array( 'cash', 'bank' ), true ) || ( 'bank' === $method && '' === $reference ) ) {
				return ideal_fail( 'روش یا رهگیری نامعتبر' );
			}
			$entry['method']    = $method;
			$entry['reference'] = 'bank' === $method ? $reference : '';
		}
	}
	if ( $collected ) {
		$entry['settlement_iban'] = $building['settlement_iban'];
	}
	if ( in_array( $type, array( 'invoice', 'payment', 'expense' ), true ) ) {
		$entry['amount'] = $value;
	}
	return $entry;
}

add_filter(
	'rest_post_dispatch',
	static function ( $response, $server, $request ) {
		if ( str_starts_with( $request->get_route(), '/ideal/v1/' ) ) {
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		}
		return $response;
	},
	10,
	3
);

add_action(
	'rest_api_init',
	function () {
		foreach ( array( 'request_code', 'verify_code', 'signout', 'privacy_request' ) as $action ) {
			register_rest_route(
				'ideal/v1',
				'/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => 'ideal_app_' . $action,
					'permission_callback' => 'ideal_app_request',
				)
			);
		}
		register_rest_route(
			'ideal/v1',
			'/profile',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => 'ideal_app_profile',
				'permission_callback' => 'ideal_profile_request',
			)
		);
		register_rest_route(
			'ideal/v1',
			'/workspace',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => 'ideal_workspace',
				'permission_callback' => function () {
						return current_user_can( 'manage_options' ) || (bool) ideal_app_session();},
			)
		);
	}
);

// Serve the app on the WordPress origin. Never cache personalized HTML or nonces.
add_action(
	'init',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only route selector; no state mutation.
		if ( isset( $_GET['ideal_app'] ) && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}
);
add_action(
	'template_redirect',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only route selector; private data is authenticated separately.
		if ( '1' !== sanitize_text_field( wp_unslash( $_GET['ideal_app'] ?? '' ) ) ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: same-origin' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		$url     = home_url( '/?ideal_app=1' );
		$session = ideal_app_session();
		$config  = array(
			'manager'        => false,
			'siteHome'       => home_url( '/' ),
			'accountEntry'   => home_url( '/?ideal_app=1' ),
			'loginLogo'      => plugins_url( 'apartano-logo.svg', __FILE__ ),
			'requestCode'    => rest_url( 'ideal/v1/request_code' ),
			'verifyCode'     => rest_url( 'ideal/v1/verify_code' ),
			'signout'        => rest_url( 'ideal/v1/signout' ),
			'privacyPolicy'  => get_privacy_policy_url(),
			'privacyRequest' => $session ? rest_url( 'ideal/v1/privacy_request' ) : '',
			'pricing'        => ideal_public_membership_pricing(),
		);
		if ( $session ) {
			$config['url']        = rest_url( 'ideal/v1/workspace' );
			$config['profile']    = rest_url( 'ideal/v1/profile' );
			$config['name']       = $session['name'];
			$config['payUrl']     = rest_url( 'ideal/v1/payment_start' );
			$config['payService'] = (bool) ideal_gateway_pin( 'sms' );
			$config['payCharge']  = false; // Online charge collection is deferred to version two.
		}
		wp_enqueue_style( 'ideal-app-public', plugins_url( 'ideal.css', __FILE__ ), array(), '0.17.0' );
		wp_enqueue_script( 'ideal-app-public', plugins_url( 'ideal.js', __FILE__ ), array(), '0.17.0', true );
		wp_add_inline_script( 'ideal-app-public', 'window.idealConfig=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
		status_header( 200 );
		?><!doctype html><html lang="fa" dir="rtl"><head>
	<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#076649"><title>آپارتانو | مدیریت آپارتمان</title>
		<?php wp_print_styles( array( 'ideal-app-public' ) ); ?>
	</head><body class="ideal-shell"><main id="ideal-app"></main>
		<?php wp_print_scripts( array( 'ideal-app-public' ) ); ?>
	</body></html>
		<?php
		exit;
	},
	0
);
