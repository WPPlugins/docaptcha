<?php
/**
 * WordPress core forms: login, registration, lost password, comments.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core forms.
 */
class DoCaptcha_Integration_WordPress {

	/**
	 * Hooks.
	 */
	public static function boot() {
		if ( DoCaptcha_Settings::integration_enabled( 'wp_login' ) ) {
			add_action( 'login_form', array( __CLASS__, 'print_login' ) );
			// After wp_authenticate_username_password (20) and wp_authenticate_email_password (20).
			add_filter( 'authenticate', array( __CLASS__, 'check_login' ), 30, 3 );
		}
		if ( DoCaptcha_Settings::integration_enabled( 'wp_register' ) ) {
			add_action( 'register_form', array( __CLASS__, 'print_register' ) );
			add_filter( 'registration_errors', array( __CLASS__, 'check_register' ), 10, 3 );
		}
		if ( DoCaptcha_Settings::integration_enabled( 'wp_lostpassword' ) ) {
			add_action( 'lostpassword_form', array( __CLASS__, 'print_lostpassword' ) );
			// WooCommerce's "lost password" form ends in the same retrieve_password() call.
			add_action( 'woocommerce_lostpassword_form', array( __CLASS__, 'print_lostpassword' ) );
			add_action( 'lostpassword_post', array( __CLASS__, 'check_lostpassword' ), 10, 1 );
		}
		if ( DoCaptcha_Settings::integration_enabled( 'wp_comments' ) ) {
			add_filter( 'comment_form_submit_field', array( __CLASS__, 'comment_field' ), 10, 1 );
			add_filter( 'preprocess_comment', array( __CLASS__, 'check_comment' ), 1, 1 );
		}
	}

	/**
	 * Login form.
	 */
	public static function print_login() {
		echo DoCaptcha_Plugin::widget( 'login' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in DoCaptcha_Plugin::widget().
	}

	/**
	 * Registration form.
	 */
	public static function print_register() {
		echo DoCaptcha_Plugin::widget( 'register' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in widget().
	}

	/**
	 * Lost password form.
	 */
	public static function print_lostpassword() {
		echo DoCaptcha_Plugin::widget( 'lostpassword' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in widget().
	}

	/**
	 * True for an interactive login through wp-login.php. XML-RPC, REST application passwords,
	 * WP-CLI and other plugins' login forms (WooCommerce has its own switch) are not affected.
	 *
	 * @return bool
	 */
	private static function is_wp_login_post() {
		if ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- wp-login.php has no nonce on login; we only read whether a login was posted.
		if ( ! isset( $_POST['log'] ) ) {
			return false;
		}
		return isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'];
	}

	/**
	 * Login check.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public static function check_login( $user, $username, $password ) {
		unset( $username, $password );
		if ( ! self::is_wp_login_post() ) {
			return $user;
		}
		$result = DoCaptcha_Plugin::verify( null, 'login' );
		if ( ! $result->success ) {
			return new WP_Error( 'docaptcha_failed', '<strong>' . esc_html__( 'Error:', 'docaptcha' ) . '</strong> ' . esc_html( DoCaptcha_Plugin::error_message( $result ) ) );
		}
		return $user;
	}

	/**
	 * Registration check.
	 *
	 * @param WP_Error $errors Errors.
	 * @param string   $login  Login.
	 * @param string   $email  Email.
	 * @return WP_Error
	 */
	public static function check_register( $errors, $login, $email ) {
		unset( $login, $email );
		$result = DoCaptcha_Plugin::verify( null, 'register' );
		if ( ! $result->success ) {
			$errors->add( 'docaptcha_failed', esc_html( DoCaptcha_Plugin::error_message( $result ) ) );
		}
		return $errors;
	}

	/**
	 * Lost password check.
	 *
	 * @param WP_Error $errors Errors.
	 */
	public static function check_lostpassword( $errors ) {
		// Only interactive requests: an admin sending a reset link from wp-admin is not a bot.
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		$result = DoCaptcha_Plugin::verify( null, 'lostpassword' );
		if ( ! $result->success && $errors instanceof WP_Error ) {
			$errors->add( 'docaptcha_failed', esc_html( DoCaptcha_Plugin::error_message( $result ) ) );
		}
	}

	/**
	 * Put the widget above the comment submit button.
	 *
	 * @param string $submit_field Submit field markup.
	 * @return string
	 */
	public static function comment_field( $submit_field ) {
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return $submit_field;
		}
		return DoCaptcha_Plugin::widget( 'comments' ) . $submit_field;
	}

	/**
	 * Comment check. Pingbacks and trackbacks have no widget and are left to WordPress.
	 *
	 * @param array $commentdata Comment data.
	 * @return array
	 */
	public static function check_comment( $commentdata ) {
		$type = isset( $commentdata['comment_type'] ) ? $commentdata['comment_type'] : '';
		if ( in_array( $type, array( 'pingback', 'trackback' ), true ) ) {
			return $commentdata;
		}
		// Replies written in wp-admin and REST/XML-RPC comments come from authenticated contexts.
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return $commentdata;
		}
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return $commentdata;
		}
		$result = DoCaptcha_Plugin::verify( null, 'comments' );
		if ( ! $result->success ) {
			wp_die(
				esc_html( DoCaptcha_Plugin::error_message( $result ) ),
				esc_html__( 'Comment not posted', 'docaptcha' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}
		return $commentdata;
	}
}
