<?php
/**
 * WPForms: widget above the submit button of every form, verified on submit.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPForms (Lite and Pro).
 */
class DoCaptcha_Integration_WPForms {

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'wpforms_display_submit_before', array( __CLASS__, 'render' ), 20, 1 );
		add_action( 'wpforms_process', array( __CLASS__, 'validate' ), 5, 3 );
	}

	/**
	 * Whether a form is protected. Filterable per form.
	 *
	 * @param array $form_data Form data.
	 * @return bool
	 */
	private static function protects( $form_data ) {
		/**
		 * Filter whether doCaptcha protects a WPForms form.
		 *
		 * @param bool  $protect   Default true.
		 * @param array $form_data Form data.
		 */
		return (bool) apply_filters( 'docaptcha_wpforms_protect', ! DoCaptcha_Plugin::skip_for_current_user(), $form_data );
	}

	/**
	 * Widget before the submit button.
	 *
	 * @param array $form_data Form data.
	 */
	public static function render( $form_data ) {
		if ( ! self::protects( $form_data ) ) {
			return;
		}
		echo DoCaptcha_Plugin::widget( 'wpforms' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in widget().
	}

	/**
	 * Validate on submit.
	 *
	 * @param array $fields    Fields.
	 * @param array $entry     Entry.
	 * @param array $form_data Form data.
	 */
	public static function validate( $fields, $entry, $form_data ) {
		unset( $fields, $entry );
		if ( ! self::protects( $form_data ) || ! function_exists( 'wpforms' ) ) {
			return;
		}
		$result = DoCaptcha_Plugin::verify( null, 'wpforms' );
		if ( ! $result->success ) {
			$form_id = isset( $form_data['id'] ) ? absint( $form_data['id'] ) : 0;
			$wpforms = wpforms();
			$process = method_exists( $wpforms, 'get' ) ? $wpforms->get( 'process' ) : ( isset( $wpforms->process ) ? $wpforms->process : null );
			if ( $process ) {
				$process->errors[ $form_id ]['header'] = DoCaptcha_Plugin::error_message( $result );
			}
		}
	}
}
