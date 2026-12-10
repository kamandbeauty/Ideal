<?php
/**
 * Input validation for structured, percent-encoded form payloads.
 *
 * @package SerialLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reject invalid UTF-8, control bytes and oversized form strings.
 *
 * This is a transport-level validator, not an HTML or URL sanitizer.
 * Callers must still validate each URL, numeric value, identifier and text
 * field with its appropriate sanitizer before persistence or output.
 *
 * @param string $value Unslashed form payload.
 * @return string|null Valid original string, or null for malformed input.
 */
function serial_lite_validate_payload( string $value ): ?string {
	if ( strlen( $value ) > 262144 || 1 !== preg_match( '//u', $value ) || 0 !== preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value ) ) {
		return null;
	}
	return $value;
}
