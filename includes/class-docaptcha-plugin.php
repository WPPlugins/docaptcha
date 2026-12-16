<?php
/**
 * Core: widget markup, assets, verification of the current request, integration loader.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin core.
 */
class DoCaptcha_Plugin {

	const WIDGET_SRC = 'https://widget.docaptcha.com/v1/widget.min.js';

	/** POST field the widget token arrives in. */
	const TOKEN_FIELD = 'docaptcha-token';

	/**
	 * Per-request cache of verification results, keyed by token, so two hooks in the
	 * same request (for example WooCommerce firing a core filter) never spend the
	 * single-use token twice.
	 *
	 * @var array<string,DoCaptcha_Verify_Result>
	 */
	private static $results = array();

	/**
	 * Hook everything up.
	 */
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'register_assets' ), 1 );

		if ( is_admin() ) {
			DoCaptcha_Admin::boot();
		}

		if ( ! DoCaptcha_Settings::is_configured() ) {
			// Without keys nothing is protected and nothing is blocked: a half-configured
			// plugin must never lock the owner out of wp-login.php.
			return;
		}

		self::load_integrations();
	}

	/**
	 * Load each integration only when its host plugin is active and it is switched on.
	 */
	private static function load_integrations() {
		$dir = DOCAPTCHA_DIR . 'includes/integrations/';

		require_once $dir . 'class-docaptcha-integration-wordpress.php';
		DoCaptcha_Integration_WordPress::boot();

		// Host plugins load before plugins_loaded finishes; their classes and constants are known here.
		if ( DoCaptcha_Settings::integration_enabled( 'cf7' ) && defined( 'WPCF7_VERSION' ) ) {
			require_once $dir . 'class-docaptcha-integration-cf7.php';
			DoCaptcha_Integration_CF7::boot();
		}
		if ( DoCaptcha_Settings::integration_enabled( 'wpforms' ) && ( defined( 'WPFORMS_VERSION' ) || function_exists( 'wpforms' ) ) ) {
			require_once $dir . 'class-docaptcha-integration-wpforms.php';
			DoCaptcha_Integration_WPForms::boot();
		}
		if ( DoCaptcha_Settings::integration_enabled( 'gravityforms' ) && class_exists( 'GFForms' ) ) {
			require_once $dir . 'class-docaptcha-integration-gravityforms.php';
			DoCaptcha_Integration_GravityForms::boot();
		}
		if ( class_exists( 'WooCommerce' ) ) {
			require_once $dir . 'class-docaptcha-integration-woocommerce.php';
			DoCaptcha_Integration_WooCommerce::boot();
		}
		if ( DoCaptcha_Settings::integration_enabled( 'elementor' ) && defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			require_once $dir . 'class-docaptcha-integration-elementor.php';
			DoCaptcha_Integration_Elementor::boot();
		}
	}

	/**
	 * Register the widget script (our CDN) and the small init script.
	 */
	public static function register_assets() {
		if ( wp_script_is( 'docaptcha-widget', 'registered' ) ) {
			return;
		}
		// The CDN path is versioned (/v1/); a ?ver= query string would only bypass its cache.
		// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_register_script(
			'docaptcha-widget',
			self::WIDGET_SRC,
			array(),
			null,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// phpcs:enable WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_register_script(
			'docaptcha-init',
			DOCAPTCHA_URL . 'assets/js/docaptcha-init.js',
			array( 'docaptcha-widget' ),
			DOCAPTCHA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_style( 'docaptcha', DOCAPTCHA_URL . 'assets/css/docaptcha.css', array(), DOCAPTCHA_VERSION );
	}

	/**
	 * Enqueue the assets (called from widget()).
	 */
	public static function enqueue() {
		self::register_assets();
		wp_enqueue_script( 'docaptcha-widget' );
		wp_enqueue_script( 'docaptcha-init' );
		wp_enqueue_style( 'docaptcha' );
	}

	/**
	 * Widget language: explicit setting, else the language of the current request.
	 *
	 * @return string en, de or fr
	 */
	public static function language() {
		$setting = DoCaptcha_Settings::get( 'language' );
		if ( in_array( $setting, array( 'en', 'de', 'fr' ), true ) ) {
			return $setting;
		}
		$locale  = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$primary = strtolower( substr( (string) $locale, 0, 2 ) );
		return in_array( $primary, array( 'en', 'de', 'fr' ), true ) ? $primary : 'en';
	}

	/**
	 * Visitors who never see the widget: logged-in users when the setting says so.
	 *
	 * @return bool
	 */
	public static function skip_for_current_user() {
		return DoCaptcha_Settings::get( 'skip_logged_in' ) && is_user_logged_in();
	}

	/**
	 * Widget markup. Our init script mounts the widget into [data-docaptcha-mount] and writes
	 * the token into the hidden input next to it, so the token travels with any form post,
	 * also AJAX posts that serialize the form.
	 *
	 * @param string $context Where the widget sits (login, comments, cf7 ...), for styling and filters.
	 * @return string HTML
	 */
	public static function widget( $context ) {
		$settings = DoCaptcha_Settings::all();
		if ( '' === $settings['site_key'] ) {
			return '';
		}
		self::enqueue();

		$attrs = array(
			'data-docaptcha-mount' => '',
			'data-sitekey'         => $settings['site_key'],
			'data-lang'            => self::language(),
			'data-align'           => $settings['align'],
		);
		if ( '' !== $settings['theme'] ) {
			$attrs['data-theme'] = $settings['theme'];
		}
		if ( '' !== $settings['size'] ) {
			$attrs['data-size'] = $settings['size'];
		}
		/**
		 * Filter the data attributes of the widget mount point.
		 *
		 * @param array  $attrs   Attributes.
		 * @param string $context Integration context.
		 */
		$attrs = apply_filters( 'docaptcha_widget_attributes', $attrs, $context );

		$attr_html = '';
		foreach ( $attrs as $name => $value ) {
			$attr_html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}

		return '<div class="docaptcha-wp docaptcha-wp--' . esc_attr( sanitize_html_class( $context ) ) . '">'
			. '<div' . $attr_html . '></div>'
			. '<input type="hidden" name="' . esc_attr( self::TOKEN_FIELD ) . '" value="" data-docaptcha-token="" />'
			. '<noscript><p class="docaptcha-wp__noscript">' . esc_html__( 'Please enable JavaScript to pass the bot check.', 'docaptcha' ) . '</p></noscript>'
			. '</div>';
	}

	/**
	 * Token from the current POST request.
	 *
	 * @return string
	 */
	public static function posted_token() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the token is itself the anti-bot proof; the host form keeps its own nonce handling.
		if ( ! isset( $_POST[ self::TOKEN_FIELD ] ) || ! is_string( $_POST[ self::TOKEN_FIELD ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
		return sanitize_text_field( wp_unslash( $_POST[ self::TOKEN_FIELD ] ) );
	}

	/**
	 * Verifier configured from the settings.
	 *
	 * @return DoCaptcha_Verifier
	 */
	public static function verifier() {
		$settings = DoCaptcha_Settings::all();
		/**
		 * Filter the siteverify endpoint (for example https://api.docaptcha.dev/api/v1/siteverify for staging keys).
		 *
		 * @param string $endpoint URL.
		 */
		$endpoint = apply_filters( 'docaptcha_siteverify_url', DoCaptcha_Verifier::DEFAULT_ENDPOINT );
		return new DoCaptcha_Verifier( $settings['secret_key'], 'open' === $settings['fail_mode'], (int) $settings['timeout'], $endpoint );
	}

	/**
	 * Verify a token, at most once per request.
	 *
	 * @param string $token   Token, null for the posted one.
	 * @param string $context Integration context.
	 * @return DoCaptcha_Verify_Result
	 */
	public static function verify( $token = null, $context = '' ) {
		if ( null === $token ) {
			$token = self::posted_token();
		}
		$cache_key = (string) $token;
		if ( '' !== $cache_key && isset( self::$results[ $cache_key ] ) ) {
			return self::$results[ $cache_key ];
		}
		$result = self::verifier()->verify( $token );
		if ( '' !== $cache_key ) {
			self::$results[ $cache_key ] = $result;
		}
		if ( in_array( DoCaptcha_Verifier::ERR_UNREACHABLE, $result->error_codes, true ) ) {
			set_transient( 'docaptcha_last_api_error', time(), WEEK_IN_SECONDS );
		}
		/**
		 * Fires after every verification.
		 *
		 * @param DoCaptcha_Verify_Result $result  Result.
		 * @param string                  $context Integration context.
		 */
		do_action( 'docaptcha_verified', $result, $context );
		return $result;
	}

	/**
	 * Message for a failed verification.
	 *
	 * @param DoCaptcha_Verify_Result $result Result.
	 * @return string
	 */
	public static function error_message( $result = null ) {
		if ( $result && in_array( DoCaptcha_Verifier::ERR_UNREACHABLE, $result->error_codes, true ) ) {
			return __( 'The bot check could not be completed right now. Please try again in a moment.', 'docaptcha' );
		}
		if ( $result && in_array( DoCaptcha_Verifier::ERR_MISSING_TOKEN, $result->error_codes, true ) ) {
			return __( 'Please complete the bot check before submitting.', 'docaptcha' );
		}
		return __( 'The bot check failed. Please try again.', 'docaptcha' );
	}
}
