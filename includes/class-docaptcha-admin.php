<?php
/**
 * Settings page under Settings > doCaptcha.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class DoCaptcha_Admin {

	const PAGE          = 'docaptcha';
	const PRICING_URL   = 'https://docaptcha.com/pricing';
	const SWITCH_URL    = 'https://docaptcha.com/switch/recaptcha';
	const DASHBOARD_URL = 'https://app.docaptcha.com/dashboard';

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_docaptcha_test', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DOCAPTCHA_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		add_options_page(
			__( 'doCaptcha', 'docaptcha' ),
			__( 'doCaptcha', 'docaptcha' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Settings link and upgrade link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'docaptcha' ) . '</a>'
		);
		$links[] = '<a href="' . esc_url( self::PRICING_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade', 'docaptcha' ) . '</a>';
		return $links;
	}

	/**
	 * Register the option (sanitized, nonce checked by options.php).
	 */
	public static function register() {
		register_setting(
			'docaptcha',
			DoCaptcha_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'DoCaptcha_Settings', 'sanitize' ),
				'default'           => DoCaptcha_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Admin notices: missing keys, recent API outage.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_ours = $screen && 'settings_page_' . self::PAGE === $screen->id;

		if ( ! DoCaptcha_Settings::is_configured() && ( $on_ours || ( $screen && 'plugins' === $screen->id ) ) ) {
			echo '<div class="notice notice-warning"><p>'
				. esc_html__( 'doCaptcha is not protecting anything yet: enter your site key and secret key.', 'docaptcha' )
				. ' <a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Open the settings', 'docaptcha' ) . '</a></p></div>';
		}

		if ( $on_ours ) {
			$last = get_transient( 'docaptcha_last_api_error' );
			if ( $last ) {
				echo '<div class="notice notice-error"><p>' . esc_html(
					sprintf(
						/* translators: %s: date and time */
						__( 'The doCaptcha API could not be reached during a verification on %s. Check the outgoing connection of this server to api.docaptcha.com.', 'docaptcha' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last )
					)
				) . '</p></div>';
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, the value is a fixed key looked up in a whitelist.
			$test     = isset( $_GET['docaptcha_test'] ) ? sanitize_key( wp_unslash( $_GET['docaptcha_test'] ) ) : '';
			$messages = array(
				'ok'          => array( 'success', __( 'Connection works: the API answered and accepted your secret key.', 'docaptcha' ) ),
				'bad_secret'  => array( 'error', __( 'The API answered, but it does not know this secret key (or the site is inactive). Copy the secret key again from the doCaptcha dashboard.', 'docaptcha' ) ),
				'unreachable' => array( 'error', __( 'The doCaptcha API could not be reached from this server. Check the firewall or ask your host to allow outgoing HTTPS to api.docaptcha.com.', 'docaptcha' ) ),
				'no_secret'   => array( 'warning', __( 'Save a secret key first.', 'docaptcha' ) ),
				'unexpected'  => array( 'warning', __( 'The API gave an unexpected answer. Please try again later.', 'docaptcha' ) ),
			);
			if ( isset( $messages[ $test ] ) ) {
				echo '<div class="notice notice-' . esc_attr( $messages[ $test ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $test ][1] ) . '</p></div>';
			}
		}
	}

	/**
	 * Test connection: one siteverify call with the stored secret and a dummy token.
	 * A reachable API with a valid secret answers "timeout-or-duplicate" for the dummy.
	 */
	public static function test_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'docaptcha' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'docaptcha_test' );

		$settings = DoCaptcha_Settings::all();
		$status   = 'no_secret';
		if ( '' !== $settings['secret_key'] ) {
			// Always fail closed here: the test must report an outage, not paper over it.
			$verifier = new DoCaptcha_Verifier( $settings['secret_key'], false, (int) $settings['timeout'], apply_filters( 'docaptcha_siteverify_url', DoCaptcha_Verifier::DEFAULT_ENDPOINT ) );
			$result   = $verifier->verify( 'docaptcha-connection-test' );
			$status   = self::classify_test( $result );
		}
		wp_safe_redirect( add_query_arg( 'docaptcha_test', $status, admin_url( 'options-general.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * Map a test result to a message key.
	 *
	 * @param DoCaptcha_Verify_Result $result Result.
	 * @return string
	 */
	public static function classify_test( $result ) {
		if ( in_array( DoCaptcha_Verifier::ERR_UNREACHABLE, $result->error_codes, true ) ) {
			return 'unreachable';
		}
		if ( in_array( 'invalid-input-secret', $result->error_codes, true ) ) {
			return 'bad_secret';
		}
		if ( in_array( 'timeout-or-duplicate', $result->error_codes, true ) ) {
			return 'ok';
		}
		return 'unexpected';
	}

	/**
	 * Host plugin active?
	 *
	 * @param string $group Group from DoCaptcha_Settings::integration_keys().
	 * @return bool
	 */
	private static function host_active( $group ) {
		switch ( $group ) {
			case 'core':
				return true;
			case 'cf7':
				return defined( 'WPCF7_VERSION' );
			case 'wpforms':
				return defined( 'WPFORMS_VERSION' ) || function_exists( 'wpforms' );
			case 'gravityforms':
				return class_exists( 'GFForms' );
			case 'woocommerce':
				return class_exists( 'WooCommerce' );
			case 'elementor':
				return defined( 'ELEMENTOR_PRO_VERSION' );
		}
		return false;
	}

	/**
	 * Settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = DoCaptcha_Settings::all();
		$name = DoCaptcha_Settings::OPTION;

		$labels = array(
			'wp_login'        => __( 'WordPress login', 'docaptcha' ),
			'wp_register'     => __( 'WordPress registration', 'docaptcha' ),
			'wp_lostpassword' => __( 'Lost password (WordPress and WooCommerce)', 'docaptcha' ),
			'wp_comments'     => __( 'Comments', 'docaptcha' ),
			'cf7'             => __( 'Contact Form 7 (forms with the [docaptcha] tag)', 'docaptcha' ),
			'wpforms'         => __( 'WPForms (all forms)', 'docaptcha' ),
			'gravityforms'    => __( 'Gravity Forms (forms with the doCaptcha field)', 'docaptcha' ),
			'wc_checkout'     => __( 'WooCommerce checkout', 'docaptcha' ),
			'wc_login'        => __( 'WooCommerce login', 'docaptcha' ),
			'wc_register'     => __( 'WooCommerce registration', 'docaptcha' ),
			'elementor'       => __( 'Elementor Pro forms (forms with the doCaptcha field)', 'docaptcha' ),
		);
		$groups = DoCaptcha_Settings::integration_keys();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'doCaptcha', 'docaptcha' ); ?></h1>
			<p>
				<?php esc_html_e( 'Bot protection without image puzzles, hosted in Germany.', 'docaptcha' ); ?>
				<a href="<?php echo esc_url( self::DASHBOARD_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get your keys in the doCaptcha dashboard', 'docaptcha' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( self::SWITCH_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Switch from reCAPTCHA', 'docaptcha' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( self::PRICING_URL ); ?>" target="_blank" rel="noopener noreferrer"><strong><?php esc_html_e( 'Upgrade your plan', 'docaptcha' ); ?></strong></a>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'docaptcha' ); ?>

				<h2><?php esc_html_e( 'Keys', 'docaptcha' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="docaptcha-site-key"><?php esc_html_e( 'Site key', 'docaptcha' ); ?></label></th>
						<td><input type="text" class="regular-text code" id="docaptcha-site-key" name="<?php echo esc_attr( $name ); ?>[site_key]" value="<?php echo esc_attr( $s['site_key'] ); ?>" autocomplete="off" spellcheck="false" />
						<p class="description"><?php esc_html_e( 'Public, starts with sk_live_ or sk_test_.', 'docaptcha' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="docaptcha-secret-key"><?php esc_html_e( 'Secret key', 'docaptcha' ); ?></label></th>
						<td><input type="password" class="regular-text code" id="docaptcha-secret-key" name="<?php echo esc_attr( $name ); ?>[secret_key]" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr( '' !== $s['secret_key'] ? __( 'Saved. Leave empty to keep it.', 'docaptcha' ) : 'sec_...' ); ?>" />
						<?php if ( '' !== $s['secret_key'] ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[secret_key_clear]" value="1" /> <?php esc_html_e( 'Remove the saved secret key', 'docaptcha' ); ?></label>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'Private. Only this server sends it to the doCaptcha API; it never appears in a page.', 'docaptcha' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Appearance', 'docaptcha' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::select_row(
						'language',
						__( 'Language', 'docaptcha' ),
						$s['language'],
						array(
							'auto' => __( 'Site language (English, German or French; else English)', 'docaptcha' ),
							'en'   => __( 'English', 'docaptcha' ),
							'de'   => __( 'German', 'docaptcha' ),
							'fr'   => __( 'French', 'docaptcha' ),
						)
					);
					self::select_row(
						'theme',
						__( 'Theme', 'docaptcha' ),
						$s['theme'],
						array(
							''      => __( 'As set in the doCaptcha dashboard', 'docaptcha' ),
							'light' => __( 'Light', 'docaptcha' ),
							'dark'  => __( 'Dark', 'docaptcha' ),
							'auto'  => __( 'Follow the visitor\'s system setting', 'docaptcha' ),
						)
					);
					self::select_row(
						'size',
						__( 'Size', 'docaptcha' ),
						$s['size'],
						array(
							''        => __( 'As set in the doCaptcha dashboard', 'docaptcha' ),
							'normal'  => __( 'Normal', 'docaptcha' ),
							'compact' => __( 'Compact', 'docaptcha' ),
						)
					);
					self::select_row(
						'align',
						__( 'Alignment', 'docaptcha' ),
						$s['align'],
						array(
							'left'   => __( 'Left', 'docaptcha' ),
							'center' => __( 'Center', 'docaptcha' ),
							'right'  => __( 'Right', 'docaptcha' ),
						)
					);
					?>
				</table>

				<h2><?php esc_html_e( 'Protected forms', 'docaptcha' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Integrations', 'docaptcha' ); ?></th>
						<td><fieldset>
						<?php foreach ( $labels as $key => $label ) : ?>
							<?php $active = self::host_active( $groups[ $key ] ); ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[integrations][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $s['integrations'][ $key ] ) ); ?> />
								<?php echo esc_html( $label ); ?>
								<?php if ( ! $active ) : ?>
									<em>(<?php esc_html_e( 'plugin not active', 'docaptcha' ); ?>)</em>
								<?php endif; ?>
							</label><br />
						<?php endforeach; ?>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Logged-in users', 'docaptcha' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[skip_logged_in]" value="1" <?php checked( $s['skip_logged_in'] ); ?> /> <?php esc_html_e( 'Do not show the check to logged-in users (comments, contact forms, checkout)', 'docaptcha' ); ?></label></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'When the doCaptcha API cannot be reached', 'docaptcha' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Behaviour', 'docaptcha' ); ?></th>
						<td><fieldset>
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[fail_mode]" value="closed" <?php checked( 'closed', $s['fail_mode'] ); ?> /> <?php esc_html_e( 'Block the submission (recommended)', 'docaptcha' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[fail_mode]" value="open" <?php checked( 'open', $s['fail_mode'] ); ?> /> <?php esc_html_e( 'Let the submission through', 'docaptcha' ); ?></label>
							<p class="description"><?php esc_html_e( 'Applies only when this server cannot reach the API (timeout, network error). A missing or invalid token is always rejected. Letting submissions through keeps forms working during an outage but leaves them unprotected for that time.', 'docaptcha' ); ?></p>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><label for="docaptcha-timeout"><?php esc_html_e( 'Timeout (seconds)', 'docaptcha' ); ?></label></th>
						<td><input type="number" min="1" max="15" step="1" class="small-text" id="docaptcha-timeout" name="<?php echo esc_attr( $name ); ?>[timeout]" value="<?php echo esc_attr( (string) $s['timeout'] ); ?>" /></td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Test the connection', 'docaptcha' ); ?></h2>
			<p><?php esc_html_e( 'Sends one verification request with your saved secret key and a dummy token to the doCaptcha API and reports whether the API is reachable and knows the key.', 'docaptcha' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="docaptcha_test" />
				<?php wp_nonce_field( 'docaptcha_test' ); ?>
				<?php submit_button( __( 'Test connection', 'docaptcha' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * One select row.
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param string $current Current value.
	 * @param array  $options Options.
	 */
	private static function select_row( $key, $label, $current, array $options ) {
		$id = 'docaptcha-' . $key;
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( DoCaptcha_Settings::OPTION . '[' . $key . ']' ) . '">';
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( (string) $current, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></td></tr>';
	}
}
