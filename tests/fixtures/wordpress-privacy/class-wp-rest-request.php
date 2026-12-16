<?php
/**
 * Isolated WP_REST_Request fixture.
 *
 * @package Apartano
 */

/**
 * Test-only REST request for this standalone contract.
 */
class WP_REST_Request {
	/**
	 * Synthetic request payload.
	 *
	 * @var array
	 */
	public $payload = array( 'kind' => 'erasure' );
	/**
	 * Return the synthetic request payload.
	 *
	 * @return array Result of the fixture operation.
	 */
	public function get_json_params() {
		return $this->payload; }
}
