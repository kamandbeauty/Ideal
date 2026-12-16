<?php
/**
 * Isolated AttachmentTestError fixture.
 *
 * @package Apartano
 */

/**
 * Test-only error response for this standalone contract.
 */
class AttachmentTestError {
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
	 * @param mixed $s Fixture error status.
	 */
	public function __construct( $m, $s ) {
		$this->message = $m;
		$this->status  = $s;}
}
