<?php
/**
 * Isolated WP_REST_Response fixture.
 *
 * @package Apartano
 */

/**
 * Test-only REST response for this standalone contract.
 */
class WP_REST_Response {
	/**
	 * Stored response data.
	 *
	 * @var mixed
	 */
	private $data;
	/**
	 * Initialize the fixture object.
	 *
	 * @param mixed $data Stored response data.
	 */
	public function __construct( $data = null ) {
		$this->data = $data;
	}
	/**
	 * Return the stored response data.
	 *
	 * @return mixed Result of the fixture operation.
	 */
	public function get_data() {
		return $this->data;
	}
}
