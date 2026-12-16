<?php
/**
 * Server-side token verification against the doCaptcha siteverify endpoint.
 *
 * This class has no hard dependency on WordPress functions: the HTTP call goes
 * through an injectable transport, so the decision logic can be unit tested
 * without a WordPress install. The default transport uses wp_remote_post().
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calls POST https://api.docaptcha.com/api/v1/siteverify with the secret key and the token.
 *
 * Decision rules:
 * - Missing or malformed token: rejected locally, no API call, never subject to fail-open.
 * - HTTP 200 with a JSON body: success only when the body says "success": true (strict boolean).
 * - Network error, timeout, non-200 status or a body that is not the siteverify JSON:
 *   the API is unreachable. Fail closed (default) rejects, fail open lets the submission pass
 *   and marks the result as degraded.
 */
class DoCaptcha_Verifier {

	const DEFAULT_ENDPOINT = 'https://api.docaptcha.com/api/v1/siteverify';

	/** Plugin error code: no token was submitted. Same spelling as siteverify. */
	const ERR_MISSING_TOKEN = 'missing-input-response';

	/** Plugin error code: no secret key configured. Same spelling as siteverify. */
	const ERR_MISSING_SECRET = 'missing-input-secret';

	/** Plugin error code: the API could not be reached or answered with something unusable. */
	const ERR_UNREACHABLE = 'api-unreachable';

	/** Tokens are opaque ids; anything longer than this is not one of ours. */
	const MAX_TOKEN_LENGTH = 2048;

	/**
	 * Secret key.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Let submissions pass when the API is unreachable.
	 *
	 * @var bool
	 */
	private $fail_open;

	/**
	 * Timeout in seconds.
	 *
	 * @var int
	 */
	private $timeout;

	/**
	 * Siteverify URL.
	 *
	 * @var string
	 */
	private $endpoint;

	/**
	 * Transport: callable( string $url, array $json_body, int $timeout ): array
	 * returning array( 'status' => int, 'body' => string ) or array( 'error' => string ).
	 *
	 * @var callable
	 */
	private $transport;

	/**
	 * Constructor.
	 *
	 * @param string        $secret    Secret key (sec_...).
	 * @param bool          $fail_open Let submissions pass when the API is unreachable.
	 * @param int           $timeout   Request timeout in seconds (1 to 30).
	 * @param string        $endpoint  Siteverify URL.
	 * @param callable|null $transport Transport, null for wp_remote_post().
	 */
	public function __construct( $secret, $fail_open = false, $timeout = 5, $endpoint = self::DEFAULT_ENDPOINT, $transport = null ) {
		$this->secret    = trim( (string) $secret );
		$this->fail_open = (bool) $fail_open;
		$this->timeout   = max( 1, min( 30, (int) $timeout ) );
		$this->endpoint  = $endpoint ? (string) $endpoint : self::DEFAULT_ENDPOINT;
		$this->transport = $transport ? $transport : array( __CLASS__, 'wp_transport' );
	}

	/**
	 * Verify a token.
	 *
	 * @param mixed $token The submitted token (untrusted).
	 * @return DoCaptcha_Verify_Result
	 */
	public function verify( $token ) {
		if ( ! is_string( $token ) ) {
			return new DoCaptcha_Verify_Result( false, array( self::ERR_MISSING_TOKEN ) );
		}
		$token = trim( $token );
		if ( '' === $token || strlen( $token ) > self::MAX_TOKEN_LENGTH || preg_match( '/[\x00-\x1F\x7F\s]/', $token ) ) {
			return new DoCaptcha_Verify_Result( false, array( self::ERR_MISSING_TOKEN ) );
		}
		if ( '' === $this->secret ) {
			return new DoCaptcha_Verify_Result( false, array( self::ERR_MISSING_SECRET ) );
		}

		$raw = call_user_func(
			$this->transport,
			$this->endpoint,
			array(
				'secret' => $this->secret,
				'token'  => $token,
			),
			$this->timeout
		);

		if ( ! is_array( $raw ) || isset( $raw['error'] ) || ! isset( $raw['status'] ) ) {
			return $this->unreachable();
		}
		if ( 200 !== (int) $raw['status'] ) {
			return $this->unreachable();
		}
		$data = json_decode( isset( $raw['body'] ) ? (string) $raw['body'] : '', true );
		if ( ! is_array( $data ) || ! array_key_exists( 'success', $data ) || ! is_bool( $data['success'] ) ) {
			return $this->unreachable();
		}

		if ( true === $data['success'] ) {
			return new DoCaptcha_Verify_Result( true, array(), false, $data );
		}

		$codes = array();
		foreach ( array( 'error_codes', 'error-codes' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				foreach ( $data[ $key ] as $code ) {
					if ( is_string( $code ) ) {
						$codes[] = $code;
					}
				}
			}
		}
		$codes = array_values( array_unique( $codes ) );
		if ( empty( $codes ) ) {
			$codes = array( 'verification-failed' );
		}
		return new DoCaptcha_Verify_Result( false, $codes, false, $data );
	}

	/**
	 * The API could not answer: apply the fail mode.
	 *
	 * @return DoCaptcha_Verify_Result
	 */
	private function unreachable() {
		if ( $this->fail_open ) {
			return new DoCaptcha_Verify_Result( true, array( self::ERR_UNREACHABLE ), true );
		}
		return new DoCaptcha_Verify_Result( false, array( self::ERR_UNREACHABLE ) );
	}

	/**
	 * Default transport over the WordPress HTTP API.
	 *
	 * @param string $url     Endpoint.
	 * @param array  $body    JSON body.
	 * @param int    $timeout Timeout in seconds.
	 * @return array
	 */
	public static function wp_transport( $url, array $body, $timeout ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'        => wp_json_encode( $body ),
				'data_format' => 'body',
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'error' => $response->get_error_message() );
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (string) wp_remote_retrieve_body( $response ),
		);
	}
}
