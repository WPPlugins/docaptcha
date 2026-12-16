<?php
/**
 * Settings storage and sanitizing.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All settings live in one option, docaptcha_settings.
 */
class DoCaptcha_Settings {

	const OPTION = 'docaptcha_settings';

	/**
	 * Integration keys with their host plugin.
	 *
	 * @return array<string,string> key => group
	 */
	public static function integration_keys() {
		return array(
			'wp_login'        => 'core',
			'wp_register'     => 'core',
			'wp_lostpassword' => 'core',
			'wp_comments'     => 'core',
			'cf7'             => 'cf7',
			'wpforms'         => 'wpforms',
			'gravityforms'    => 'gravityforms',
			'wc_checkout'     => 'woocommerce',
			'wc_login'        => 'woocommerce',
			'wc_register'     => 'woocommerce',
			'elementor'       => 'elementor',
		);
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		$integrations = array();
		foreach ( array_keys( self::integration_keys() ) as $key ) {
			$integrations[ $key ] = true;
		}
		return array(
			'site_key'       => '',
			'secret_key'     => '',
			'language'       => 'auto',
			'theme'          => '',
			'size'           => '',
			'align'          => 'left',
			'integrations'   => $integrations,
			'fail_mode'      => 'closed',
			'timeout'        => 5,
			'skip_logged_in' => false,
		);
	}

	/**
	 * Current settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$defaults               = self::defaults();
		$merged                 = array_merge( $defaults, $stored );
		$merged['integrations'] = array_merge(
			$defaults['integrations'],
			isset( $stored['integrations'] ) && is_array( $stored['integrations'] ) ? $stored['integrations'] : array()
		);
		return $merged;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Both keys present.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		$all = self::all();
		return '' !== $all['site_key'] && '' !== $all['secret_key'];
	}

	/**
	 * Integration switched on in the settings.
	 *
	 * @param string $key Integration key.
	 * @return bool
	 */
	public static function integration_enabled( $key ) {
		$all = self::all();
		return ! empty( $all['integrations'][ $key ] );
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$current = self::all();
		$input   = is_array( $input ) ? $input : array();
		$out     = self::defaults();

		$out['site_key'] = isset( $input['site_key'] ) ? self::clean_key( $input['site_key'] ) : $current['site_key'];

		// The secret is never printed back into the form: an empty field keeps the stored value,
		// the "remove" checkbox clears it.
		$secret = isset( $input['secret_key'] ) ? self::clean_key( $input['secret_key'] ) : '';
		if ( ! empty( $input['secret_key_clear'] ) ) {
			$out['secret_key'] = '';
		} elseif ( '' !== $secret ) {
			$out['secret_key'] = $secret;
		} else {
			$out['secret_key'] = $current['secret_key'];
		}

		$out['language'] = self::pick( $input, 'language', array( 'auto', 'en', 'de', 'fr' ), 'auto' );
		$out['theme']    = self::pick( $input, 'theme', array( '', 'light', 'dark', 'auto' ), '' );
		$out['size']     = self::pick( $input, 'size', array( '', 'normal', 'compact' ), '' );
		$out['align']    = self::pick( $input, 'align', array( 'left', 'center', 'right' ), 'left' );

		$integrations = isset( $input['integrations'] ) && is_array( $input['integrations'] ) ? $input['integrations'] : array();
		foreach ( array_keys( self::integration_keys() ) as $key ) {
			$out['integrations'][ $key ] = ! empty( $integrations[ $key ] );
		}

		$out['fail_mode']      = self::pick( $input, 'fail_mode', array( 'closed', 'open' ), 'closed' );
		$out['timeout']        = isset( $input['timeout'] ) ? max( 1, min( 15, absint( $input['timeout'] ) ) ) : 5;
		$out['skip_logged_in'] = ! empty( $input['skip_logged_in'] );

		return $out;
	}

	/**
	 * Keys contain letters, digits, underscore and dash only.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function clean_key( $value ) {
		$value = sanitize_text_field( wp_unslash( (string) $value ) );
		return substr( preg_replace( '/[^A-Za-z0-9_-]/', '', $value ), 0, 200 );
	}

	/**
	 * Pick a value from a whitelist.
	 *
	 * @param array  $input    Input.
	 * @param string $key      Key.
	 * @param array  $allowed  Allowed values.
	 * @param string $fallback Default.
	 * @return string
	 */
	private static function pick( array $input, $key, array $allowed, $fallback ) {
		if ( ! isset( $input[ $key ] ) ) {
			return $fallback;
		}
		$value = sanitize_key( wp_unslash( (string) $input[ $key ] ) );
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}
}
