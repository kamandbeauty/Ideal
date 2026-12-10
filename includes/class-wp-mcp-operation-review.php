<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Single-site review queue. Browser confirmation is separate from MCP calls. */
final class WP_MCP_Operation_Review {
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_operation_review', array( __CLASS__, 'review' ) );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );
	}
	private static function cap() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}}
	private static function key( $id ) {
		return 'wp_mcp_operation_' . $id;}
	private static function load( $id ) {
		self::cap();
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new Exception( 'Invalid proposal ID.' );
		}
		$r = WP_MCP_Lock::fresh_option( self::key( $id ) );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() ) {
			throw new Exception( 'Proposal unavailable.' );
		}
		return $r;
	}
	private static function execute( $kind, $args, $write, $proposal = null ) {
		switch ( $kind ) {
			case 'native_user_role':
				return WP_MCP_Integrations::review_native_user_role( $args, $write );
			case 'comment_moderation':
				return WP_MCP_Integrations::review_comment_moderation( $args, $write );
			case 'native_term_merge':
			case 'native_term_batch':
				return WP_MCP_Integrations::review_native_term_batch( $kind, $args, $write );
			case 'native_term_structure':
				return WP_MCP_Integrations::review_native_term_structure( $args, $write );
			case 'custom_content_status':
				return WP_MCP_Integrations::review_custom_status( $args, $write );
			case 'oauth_connection_revoke':
				return WP_MCP_OAuth::review_connection_revocation( $args, $write );
			case 'elementor_component_draft':
				return WP_MCP_Integrations::review_elementor_component_draft( $args, $write );
			case 'elementor_design_token':
				return WP_MCP_Integrations::review_elementor_design_token( $args, $write );
			case 'woodmart_html_block_draft':
				return WP_MCP_Integrations::review_woodmart_html_block( $args, $write );
			case 'woodmart_layout_draft':
			case 'woodmart_layout_conditions':
				return WP_MCP_Integrations::review_woodmart_layout( $kind, $args, $write );
			case 'woodmart_theme_setting':
				return WP_MCP_Integrations::review_woodmart_setting( $args, $write );
			case 'elementor_native_publish':
			case 'elementor_native_undo':
				return WP_MCP_Integrations::review_elementor_document_operation( $kind, $args, $write );
			case 'elementor_native_edit':
				return WP_MCP_Integrations::review_elementor_native_edit( $args, $write );
			case 'elementor_mcp_activation':
				return WP_MCP_Integrations::review_elementor_mcp_activation( $args, $write );
			case 'rest_write':
			case 'ability_write':
				return WP_MCP_Integrations::review_operation( $kind, $args, $write );
			case 'plugin_install':
			case 'plugin_update':
				return WP_MCP_Plugin_Packages::review_operation( $kind, $args, $write );
			case 'site_settings':
			case 'menu_layout':
			case 'menu_add':
			case 'menu_remove':
			case 'menu_rename':
			case 'menu_assignment':
			case 'cache_purge':
				return WP_MCP_Site_Settings::review_operation( $kind, $args, $write );
			case 'content_checkpoint_restore':
				return WP_MCP_Content_Recovery::review_operation( $kind, $args, $write );
			case 'content_group_restore':
				return WP_MCP_Content_Recovery::review_group( $args, $write, $proposal );
			case 'package_restore':
			case 'package_checkpoint_delete':
				return WP_MCP_Package_Recovery::review_operation( $kind, $args, $write );
			case 'theme_install':
			case 'theme_update':
			case 'theme_switch':
				return WP_MCP_Theme_Packages::review_operation( $kind, $args, $write );
			case 'elementor_global_styles':
				return WP_MCP_Elementor_Kit::review_operation( $kind, $args, $write );
			case 'internal_linking_replace':
				return WP_MCP_Internal_Linking::review_operation( $args, $write );
			case 'internal_linking_store':
				return WP_MCP_Stored_Links::review( $args, $write, $proposal );
			case 'widget_move':
				return WP_MCP_Widget_Layout::review_operation( $kind, $args, $write );
			default:
				throw new Exception( 'Unknown operation.' );
		}
	}
	public static function stage( $kind, $args ) {
		self::cap();
		$encoded = wp_json_encode( $args );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 65536 ) {
			throw new Exception( 'Proposal exceeds 64 KiB.' );
		}
		self::execute( $kind, $args, false );
		$id = bin2hex( random_bytes( 16 ) );$r = array(
			'id'      => $id,
			'uid'     => get_current_user_id(),
			'kind'    => $kind,
			'args'    => $args,
			'created' => time(),
			'expires' => time() + 1800,
			'state'   => 'pending',
		);
		if ( ! add_option( self::key( $id ), $r, '', false ) ) {
			throw new Exception( 'Cannot save proposal.' );
		}
		return self::summary( $r );
	}
	private static function summary( $r ) {
		$summary = array(
			'proposal_id' => $r['id'],
			'kind'        => $r['kind'],
			'state'       => $r['state'] === 'pending' && $r['expires'] < time() ? 'expired' : $r['state'],
			'review_url'  => admin_url( 'options-general.php?page=wp-mcp-operation-review&proposal_id=' . $r['id'] ),
			'result'      => $r['result'] ?? null,
		);
		if ( $r['kind'] === 'content_group_restore' ) {
			$summary['group_journal'] = WP_MCP_Content_Recovery::group_journal( $r['id'] );
		}
		if ( $r['kind'] === 'internal_linking_store' ) {
			$summary['stored_links_journal'] = WP_MCP_Stored_Links::journal( $r['id'] );
		}
		return $summary;
	}
	public static function definitions() {
		return array(
			array(
				'wp_get_operation_review',
				'Read the status of your single-site administrator-approved integration or package operation.',
				array(
					'type'                 => 'object',
					'properties'           => array(
						'proposal_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{32}$',
						),
					),
					'required'             => array( 'proposal_id' ),
					'additionalProperties' => false,
				),
				true,
			),
		);
	}
	public static function find( $n ) {
		return $n === 'wp_get_operation_review' ? self::definitions()[0] : null;}
	public static function dispatch( $n, $a ) {
		return self::summary( self::load( $a['proposal_id'] ) );}
	private static function decide( $id, $decision ) {
		self::load( $id );
		$lock = self::key( $id ) . '_lock';
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Proposal busy or already attempted.' );
		}
		try {
			$r      = self::load( $id );
			$before = $r;
			// An uncertain outcome is retained until its owner explicitly acknowledges
			// reconciliation. Never retry effects or delete an executing record here.
			if ( $decision === 'reconcile' ) {
				if ( $r['state'] !== 'needs_review' ) {
					throw new Exception( 'Only uncertain completed attempts can be reconciled.' );
				}
				$r['state']         = 'reconciled';
				$r['reconciled_at'] = time();
				unset( $r['args'], $r['result'] );
				WP_MCP_Lock::transition( self::key( $id ), $before, $r );
				WP_MCP_Admin_Tools::log( 'review_reconcile', true );
				return self::summary( $r );
			}
			if ( $r['state'] !== 'pending' || $r['expires'] < time() ) {
				throw new Exception( 'Proposal expired or handled.' );
			}
			if ( $decision === 'deny' ) {
				$r['state'] = 'denied';
				WP_MCP_Lock::transition( self::key( $id ), $before, $r );
				return self::summary( $r );}
			if ( $decision !== 'approve' ) {
				throw new Exception( 'Invalid decision.' );
			}
			// Persist executing before effects; never automatically replay.
			$r['state'] = 'executing';
			WP_MCP_Lock::transition( self::key( $id ), $before, $r );
			$executing = $r;
			try {
				$r['result'] = self::execute( $r['kind'], $r['args'], true, $r['id'] );
				$r['state']  = in_array( $r['kind'], array( 'content_group_restore', 'native_term_merge', 'native_term_batch' ), true ) && ! empty( $r['result']['needs_review'] ) ? 'needs_review' : 'applied';} catch ( Throwable $e ) {
				$r['state']  = 'needs_review';
				$r['result'] = array( 'error' => 'Operation failed or result uncertain. Inspect native WordPress state before any new request.' );}
				WP_MCP_Lock::transition( self::key( $id ), $executing, $r );
				WP_MCP_Admin_Tools::log( 'review_' . $r['kind'], $r['state'] === 'applied' );
				return self::summary( $r );
		} finally {
			WP_MCP_Lock::release( $lock );}
	}
	public static function menu() {
		add_options_page( 'MCP Operation Review', 'MCP بررسی عملیات', 'manage_options', 'wp-mcp-operation-review', array( __CLASS__, 'page' ) );}
	public static function page() {
		try {
			$r = self::load( isset( $_GET['proposal_id'] ) && is_string( $_GET['proposal_id'] ) ? wp_unslash( $_GET['proposal_id'] ) : '' );} catch ( Throwable $e ) {
			echo '<div class="wrap">Open the proposal review link.</div>';
			return;}
			$s = self::summary( $r );
			echo '<div class="wrap" dir="rtl"><h1>بررسی عملیات MCP همین سایت</h1><p>وضعیت: ' . esc_html( $s['state'] ) . '</p><p>عملیات زیر ممکن است سایت را تغییر دهد. قبل از تأیید، نسخه پشتیبان و اثر عملیات را بررسی کنید.</p><pre dir="ltr" style="white-space:pre-wrap">' . esc_html(
				wp_json_encode(
					array(
						'kind'      => $r['kind'],
						'arguments' => $r['args'] ?? array(),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
				)
			) . '</pre>';
		if ( ! empty( $s['group_journal'] ) ) {
			echo '<h2>ژورنال بازگردانی گروهی</h2><p>برای هر صفحه، شناسه نسخه بازگردانی و نسخه قبل از عملیات ثبت شده است. در صورت وضعیت نامطمئن، نتیجه واقعی را بررسی کنید؛ بازگردانی خودکار انجام نمی‌شود.</p><pre dir="ltr">' . esc_html( wp_json_encode( $s['group_journal'], JSON_PRETTY_PRINT ) ) . '</pre>';
		}
		if ( ! empty( $s['stored_links_journal'] ) ) {
			echo '<h2>گزارش ذخیره لینک‌ها</h2><pre dir="ltr">' . esc_html( wp_json_encode( $s['stored_links_journal'], JSON_PRETTY_PRINT ) ) . '</pre>';
		}
		if ( $s['state'] === 'pending' ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_operation_review"><input type="hidden" name="id" value="' . esc_attr( $r['id'] ) . '">';
			wp_nonce_field( 'wp_mcp_operation_' . $r['id'] );
			WP_MCP_Step_Up::field();
			echo '<button class="button button-primary" name="decision" value="approve">تأیید و اجرا</button> <button class="button" name="decision" value="deny">رد</button></form>';
		}
		if ( $s['state'] === 'needs_review' ) {
			echo '<p>Inspect native WordPress state and verify the outcome before acknowledging reconciliation. This does not retry or undo the operation.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_operation_review"><input type="hidden" name="id" value="' . esc_attr( $r['id'] ) . '">';
			wp_nonce_field( 'wp_mcp_operation_' . $r['id'] );
			WP_MCP_Step_Up::field();
			echo '<button class="button" name="decision" value="reconcile">تأیید بررسی نتیجه و بایگانی</button></form>';
		}
		echo '</div>';
	}
	public static function review() {
		try {
			self::cap();
			if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
				throw new Exception( 'POST required.' );
			}
			$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? wp_unslash( $_POST['id'] ) : '';
			if ( ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
				throw new Exception( 'Invalid proposal ID.' );
			}
			check_admin_referer( 'wp_mcp_operation_' . $id );
			$decision = isset( $_POST['decision'] ) && is_string( $_POST['decision'] ) ? wp_unslash( $_POST['decision'] ) : '';
			if ( ! in_array( $decision, array( 'approve', 'deny', 'reconcile' ), true ) ) {
				throw new Exception( 'Invalid decision.' );
			}
			// Check ownership and eligibility before consuming a one-time code.
			$r = self::load( $id );
			if ( 'reconcile' === $decision ? 'needs_review' !== $r['state'] : ( 'pending' !== $r['state'] || $r['expires'] < time() ) ) {
				throw new Exception( 'Proposal is not eligible for this decision.' );
			}
			if ( 'deny' !== $decision ) {
				WP_MCP_Step_Up::require_code();
			}
			self::decide( $id, $decision );
			wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-operation-review&proposal_id=' . $id ) );
			exit;} catch ( Throwable $e ) {
			wp_die( esc_html( WP_MCP_Public_Error::message( $e ) ), '', array( 'response' => 409 ) );}
	}
	public static function cleanup() {
		WP_MCP_Lock::maintenance(
			'operation_cleanup',
			function () {
				self::cleanup_locked();
			}
		);
	}
	private static function cleanup_locked() {
		global $wpdb;
		// Cursor by immutable option_id: retained uncertain records cannot starve
		// later expired records. Bounded work per maintenance invocation.
		$cursor = max( 0, (int) WP_MCP_Lock::fresh_option( 'wp_mcp_operation_cleanup_cursor', 0 ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_name FROM {$wpdb->options} WHERE option_id > %d AND option_name LIKE %s ORDER BY option_id ASC LIMIT 500", $cursor, $wpdb->esc_like( 'wp_mcp_operation_' ) . '%' ), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			return;
		}
		foreach ( $rows as $row ) {
			$cursor = (int) $row['option_id'];
			$k      = $row['option_name'];
			if ( ! preg_match( '/^wp_mcp_operation_[a-f0-9]{32}$/D', $k ) ) {
				continue;
			}
			$r = WP_MCP_Lock::fresh_option( $k );
			if ( ! is_array( $r ) || ! in_array( $r['state'] ?? '', array( 'applied', 'denied', 'pending', 'reconciled' ), true ) || max( (int) ( $r['expires'] ?? 0 ), (int) ( $r['reconciled_at'] ?? 0 ) ) >= time() - 7 * DAY_IN_SECONDS ) {
				continue;
			}
			$lock = $k . '_lock';
			if ( ! WP_MCP_Lock::acquire( $lock ) ) {
				continue;
			}
			try {
				$r = WP_MCP_Lock::fresh_option( $k );
				if ( is_array( $r ) && in_array( $r['state'] ?? '', array( 'applied', 'denied', 'pending', 'reconciled' ), true ) && max( (int) ( $r['expires'] ?? 0 ), (int) ( $r['reconciled_at'] ?? 0 ) ) < time() - 7 * DAY_IN_SECONDS ) {
					delete_option( $k );
				}
			} finally {
				WP_MCP_Lock::release( $lock );}
		}
		update_option( 'wp_mcp_operation_cleanup_cursor', count( $rows ) < 500 ? 0 : $cursor, false );
	}
}
