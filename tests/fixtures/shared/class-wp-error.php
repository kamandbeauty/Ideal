<?php
/**
 * WordPress-compatible error double for isolated CLI contracts.
 *
 * @package Apartano
 */

/**
 * Minimal REST error metadata used by the manager, privacy and recurring fixtures.
 */
class WP_Error {

	/**
	 * Error identifier.
	 *
	 * @var string
	 */
	public $code;

	/**
	 * Error message.
	 *
	 * @var string
	 */
	public $message;

	/**
	 * Error metadata.
	 *
	 * @var array
	 */
	public $data;

	/**
	 * Construct a synthetic error response.
	 *
	 * @param string $code    Error identifier.
	 * @param string $message Error message.
	 * @param array  $data    Error metadata.
	 */
	public function __construct( $code, $message, $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * Retrieve the error identifier.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Retrieve the error message.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}

	/**
	 * Read metadata for the matching error.
	 *
	 * @param string $code Optional identifier.
	 * @return array|null
	 */
	public function get_error_data( $code = '' ) {
		return '' === $code || $this->code === $code ? $this->data : null;
	}
}
