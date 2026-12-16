<?php
/**
 * Isolated SecurityTestError fixture.
 *
 * @package Apartano
 */

/**
 * Test-only error response for this standalone contract.
 */
class SecurityTestError {
	/**
	 * Fixture response status.
	 *
	 * @var int
	 */
	public $status;
	/**
	 * Initialize the fixture object.
	 *
	 * @param mixed $s Fixture error status.
	 */
	public function __construct( $s ) {
		$this->status = $s;}
}
