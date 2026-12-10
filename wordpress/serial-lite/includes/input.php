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


/**
 * Parse a bounded CSV payload without touching the filesystem.
 *
 * Supports commas, doubled quotes, LF/CRLF and embedded line breaks in
 * quoted fields. Empty records and the optional season header are ignored.
 * Malformed quoted fields and oversized batches are rejected as a unit.
 *
 * @param string $csv CSV text.
 * @param int    $limit Maximum number of data rows.
 * @return list<list<string>>|null Parsed records, or null on invalid input.
 */
function serial_lite_parse_csv( string $csv, int $limit ): ?array {
	if ( $limit < 1 || null === serial_lite_validate_payload( $csv ) ) {
		return null;
	}
	$csv         = preg_replace( '/^\xEF\xBB\xBF/', '', $csv ) ?? $csv;
	$rows        = array();
	$row         = array();
	$field       = '';
	$quoted      = false;
	$after_quote = false;
	$header_seen = false;
	$length      = strlen( $csv );
	for ( $i = 0; $i < $length; ++$i ) {
		$char = $csv[ $i ];
		if ( $quoted ) {
			if ( '"' === $char ) {
				if ( $i + 1 < $length && '"' === $csv[ $i + 1 ] ) {
					$field .= '"';
					++$i;
				} else {
					$quoted      = false;
					$after_quote = true;
				}
			} else {
				$field .= $char;
			}
			continue;
		}
		if ( '"' === $char ) {
			if ( $after_quote || '' !== trim( $field ) ) {
				return null;
			}
			$field  = '';
			$quoted = true;
			continue;
		}
		if ( ',' === $char || "\r" === $char || "\n" === $char ) {
			$row[]       = $field;
			$field       = '';
			$after_quote = false;
			if ( ',' === $char ) {
				continue;
			}
			if ( "\r" === $char && $i + 1 < $length && "\n" === $csv[ $i + 1 ] ) {
				++$i;
			}
			if ( ! serial_lite_append_csv_row( $rows, $row, $header_seen, $limit ) ) {
				return null;
			}
			$row = array();
			continue;
		}
		if ( $after_quote ) {
			if ( ' ' !== $char && "\t" !== $char ) {
				return null;
			}
			continue;
		}
		$field .= $char;
	}
	if ( $quoted ) {
		return null;
	}
	$row[] = $field;
	if ( ! serial_lite_append_csv_row( $rows, $row, $header_seen, $limit ) ) {
		return null;
	}
	return $rows;
}

/**
 * Add a nonempty data record and enforce the batch limit.
 *
 * @param array $rows Collected data records.
 * @phpstan-param list<list<string>> $rows
 * @param array $row Parsed record.
 * @phpstan-param list<string> $row
 * @param bool  $header_seen Whether the optional header was consumed.
 * @param int   $limit Maximum data records.
 * @return bool
 */
function serial_lite_append_csv_row( array &$rows, array $row, bool &$header_seen, int $limit ): bool {
	if ( ! array_filter(
		$row,
		static function ( string $value ): bool {
			return '' !== trim( $value );
		}
	) ) {
		return true;
	}
	if ( ! $header_seen && ! $rows && 'season' === strtolower( trim( $row[0] ?? '' ) ) ) {
		$header_seen = true;
		return true;
	}
	if ( count( $rows ) >= $limit ) {
		return false;
	}
	$rows[] = $row;
	return true;
}
