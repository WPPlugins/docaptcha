<?php
/**
 * WooCommerce: checkout (classic and block checkout), My Account login and registration.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce.
 */
class DoCaptcha_Integration_WooCommerce {

	/**
	 * Hooks.
	 */
	public static function boot() {
		if ( DoCaptcha_Settings::integration_enabled( 'wc_checkout' ) ) {
			// Classic checkout: outside the order review fragment, which WooCommerce re-renders over AJAX.
			add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'render_checkout' ) );
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_checkout' ), 10, 2 );

			// Block checkout: the token travels as Store API extension data.
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_store_api_data' ) );
			add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'render_block_checkout' ), 10, 1 );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_block_checkout' ), 10, 2 );
		}
		if ( DoCaptcha_Settings::integration_enabled( 'wc_login' ) ) {
			add_action( 'woocommerce_login_form', array( __CLASS__, 'render_login' ) );
			add_filter( 'woocommerce_process_login_errors', array( __CLASS__, 'validate_login' ), 10, 1 );
		}
		if ( DoCaptcha_Settings::integration_enabled( 'wc_register' ) ) {
			add_action( 'woocommerce_register_form', array( __CLASS__, 'render_register' ) );
			// Only the My Account registration form; accounts created during checkout are covered by the checkout check.
			add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'validate_register' ), 10, 1 );
		}
	}

	/**
	 * Classic checkout widget.
	 */
	public static function render_checkout() {
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return;
		}
		echo DoCaptcha_Plugin::widget( 'wc_checkout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in widget().
	}

	/**
	 * Classic checkout validation.
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors.
	 */
	public static function validate_checkout( $data, $errors ) {
		unset( $data );
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return;
		}
		$result = DoCaptcha_Plugin::verify( null, 'wc_checkout' );
		if ( ! $result->success ) {
			$errors->add( 'docaptcha_failed', DoCaptcha_Plugin::error_message( $result ) );
		}
	}

	/**
	 * Declare docaptcha.token on the Store API checkout endpoint.
	 */
	public static function register_store_api_data() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
				'namespace'       => 'docaptcha',
				'schema_callback' => array( __CLASS__, 'store_api_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Store API schema.
	 *
	 * @return array
	 */
	public static function store_api_schema() {
		return array(
			'token' => array(
				'description' => __( 'doCaptcha token', 'docaptcha' ),
				'type'        => array( 'string', 'null' ),
				'context'     => array(),
				'arg_options' => array(
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		);
	}

	/**
	 * Block checkout: widget below the checkout block. The checkout itself is rendered by
	 * React, so the widget sits next to it and hands its token to the checkout store.
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public static function render_block_checkout( $content ) {
		if ( is_admin() || DoCaptcha_Plugin::skip_for_current_user() ) {
			return $content;
		}
		return $content . DoCaptcha_Plugin::widget( 'wc_checkout_block' );
	}

	/**
	 * Block checkout validation.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the check fails.
	 * @throws Exception When the check fails and the Store API exception class is missing.
	 */
	public static function validate_block_checkout( $order, $request ) {
		unset( $order );
		if ( ! is_object( $request ) || 'POST' !== $request->get_method() || DoCaptcha_Plugin::skip_for_current_user() ) {
			return;
		}
		$extensions = $request->get_param( 'extensions' );
		$token      = isset( $extensions['docaptcha']['token'] ) && is_string( $extensions['docaptcha']['token'] ) ? $extensions['docaptcha']['token'] : '';
		$result     = DoCaptcha_Plugin::verify( $token, 'wc_checkout_block' );
		if ( ! $result->success ) {
			$message = DoCaptcha_Plugin::error_message( $result );
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'docaptcha_failed', esc_html( $message ), 400 );
			}
			throw new Exception( esc_html( $message ) );
		}
	}

	/**
	 * Login widget (My Account and the checkout login form).
	 */
	public static function render_login() {
		echo DoCaptcha_Plugin::widget( 'wc_login' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in widget().
	}

	/**
	 * Login validation.
	 *
	 * @param WP_Error $errors Errors.
	 * @return WP_Error
	 */
	public static function validate_login( $errors ) {
		$result = DoCaptcha_Plugin::verify( null, 'wc_login' );
		if ( ! $result->success && $errors instanceof WP_Error ) {
			$errors->add( 'docaptcha_failed', DoCaptcha_Plugin::error_message( $result ) );
		}
		return $errors;
	}

	/**
	 * Registration widget.
	 */
	public static function render_register() {
		echo DoCaptcha_Plugin::widget( 'wc_register' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in widget().
	}

	/**
	 * Registration validation.
	 *
	 * @param WP_Error $errors Errors.
	 * @return WP_Error
	 */
	public static function validate_register( $errors ) {
		$result = DoCaptcha_Plugin::verify( null, 'wc_register' );
		if ( ! $result->success && $errors instanceof WP_Error ) {
			$errors->add( 'docaptcha_failed', DoCaptcha_Plugin::error_message( $result ) );
		}
		return $errors;
	}
}
