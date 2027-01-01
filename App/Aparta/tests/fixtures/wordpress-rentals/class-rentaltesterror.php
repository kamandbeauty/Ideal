<?php
/**
 * Isolated RentalTestError fixture.
 *
 * @package Apartano
 */

/**
 * Test-only error response for this standalone contract.
 */
class RentalTestError {
	/**
	 * Fixture response status.
	 *
	 * @var int
	 */
	public $status;
	/**
	 * Initialize the fixture object.
	 *
	 * @param mixed $status Response status.
	 */
	public function __construct( $status ) {
		$this->status = $status;}
}
