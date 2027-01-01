<?php
/**
 * Isolated FinanceTestError fixture.
 *
 * @package Apartano
 */

/**
 * Test-only error response for this standalone contract.
 */
class FinanceTestError {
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
	 * @param mixed $message Message associated with the operation.
	 * @param mixed $status  Response status.
	 */
	public function __construct( $message, $status ) {
		$this->message = $message;
		$this->status  = $status;}
}
