<?php
/**
 * Gravity Forms: a "doCaptcha" field in the form editor (Advanced Fields).
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gravity Forms. Forms that contain the doCaptcha field are verified when the page that holds
 * the field is submitted.
 */
class DoCaptcha_Integration_GravityForms {

	/**
	 * Hooks.
	 */
	public static function boot() {
		if ( did_action( 'gform_loaded' ) ) {
			self::register_field();
		} else {
			add_action( 'gform_loaded', array( __CLASS__, 'register_field' ), 5 );
		}
	}

	/**
	 * Register the field type.
	 */
	public static function register_field() {
		if ( ! class_exists( 'GF_Field' ) || ! class_exists( 'GF_Fields' ) ) {
			return;
		}
		require_once __DIR__ . '/class-docaptcha-gf-field.php';
		GF_Fields::register( new DoCaptcha_GF_Field() );
	}
}
