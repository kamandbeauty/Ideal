<?php
/**
 * Isolated SpaceTestError fixture.
 *
 * @package Apartano
 */

/**
 * Test-only error response for this standalone contract.
 */
class SpaceTestError {
	/**
	 * Fixture error message.
	 *
	 * @var string
	 */
	public $message;
	/**
	 * Fixture response status.
	 *
	 * @var int
	 */
	public $status;
	/**
	 * Initialize the fixture object.
	 *
	 * @param mixed $m Fixture error message.
	 * @param mixed $space_input Fixture error status.
	 */
	public function __construct( $m, $space_input ) {
		$this->message = $m;
		$this->status  = $space_input;}
}
