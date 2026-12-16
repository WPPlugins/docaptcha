<?php
/**
 * Elementor Pro forms: a "doCaptcha" field type.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor Pro (3.5 or newer for the field registrar).
 */
class DoCaptcha_Integration_Elementor {

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'elementor_pro/forms/fields/register', array( __CLASS__, 'register_field' ) );
	}

	/**
	 * Register the field.
	 *
	 * @param object $registrar Elementor Pro fields registrar.
	 */
	public static function register_field( $registrar ) {
		if ( ! class_exists( '\ElementorPro\Modules\Forms\Fields\Field_Base' ) ) {
			return;
		}
		require_once __DIR__ . '/class-docaptcha-elementor-field.php';
		$registrar->register( new DoCaptcha_Elementor_Field() );
	}
}
