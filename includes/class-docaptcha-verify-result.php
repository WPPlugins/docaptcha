<?php
/**
 * Result of one siteverify call.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Result of one verification.
 */
final class DoCaptcha_Verify_Result {

	/**
	 * True when the submission may pass.
	 *
	 * @var bool
	 */
	public $success;

	/**
	 * Error codes (siteverify codes plus the plugin's own, see DoCaptcha_Verifier).
	 *
	 * @var string[]
	 */
	public $error_codes;

	/**
	 * True when the API could not be asked and the fail-open setting let the submission pass.
	 *
	 * @var bool
	 */
	public $degraded;

	/**
	 * Raw decoded siteverify response, if any.
	 *
	 * @var array
	 */
	public $response;

	/**
	 * Constructor.
	 *
	 * @param bool     $success     Pass or not.
	 * @param string[] $error_codes Error codes.
	 * @param bool     $degraded    Passed only because of fail-open.
	 * @param array    $response    Decoded API response.
	 */
	public function __construct( $success, array $error_codes = array(), $degraded = false, array $response = array() ) {
		$this->success     = (bool) $success;
		$this->error_codes = array_values( $error_codes );
		$this->degraded    = (bool) $degraded;
		$this->response    = $response;
	}
}
