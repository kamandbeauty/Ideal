<?php
/** Short-lived, per-form order submission claims. No personal data in the claims. */
if (!defined('ABSPATH')) { exit; }

function srm_order_attempt($restaurant) {
    $payload = time().'.'.wp_generate_uuid4();
    return $payload.'.'.hash_hmac('sha256', $restaurant.':'.$payload, wp_salt('nonce'));
}

function srm_order_attempt_key($restaurant, $token, $now) {
    if (!preg_match('/\A([0-9]{10})\.([0-9a-f-]{36})\.([0-9a-f]{64})\z/', $token, $parts)) { return ''; }
    $issued = (int)$parts[1];
    if ($issued > $now + 60 || $issued <= $now - DAY_IN_SECONDS) { return ''; }
    $expected = hash_hmac('sha256', $restaurant.':'.$parts[1].'.'.$parts[2], wp_salt('nonce'));
    return hash_equals($expected, $parts[3]) ? 'srm_attempt_'.hash('sha256', $token) : '';
}

function srm_claim_order_attempt($key, $now) {
    global $wpdb;
    // The unique option_name index arbitrates simultaneous requests. Do not
    // use a read-then-write check or an add_option upsert for this claim.
    $inserted = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
        $key, (string)$now
    ));
    if ($inserted !== 1) { return $inserted === 0 ? 'duplicate' : 'error'; }

    // Reclaim a bounded number of expired claims, beyond the form lifetime.
    $expired = $wpdb->get_col($wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %s LIMIT 25",
        $wpdb->esc_like('srm_attempt_').'%', (string)($now - 2*DAY_IN_SECONDS)
    ));
    foreach ($expired as $old) { $wpdb->delete($wpdb->options, array('option_name'=>$old), array('%s')); }
    return 'claimed';
}

function srm_release_order_attempt($key) {
    global $wpdb;
    $wpdb->delete($wpdb->options, array('option_name'=>$key), array('%s'));
}
