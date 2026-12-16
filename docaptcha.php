<?php
/**
 * Plugin Name:       doCaptcha
 * Plugin URI:        https://docaptcha.com/
 * Description:       Privacy-friendly bot protection from Germany for logins, registrations, comments, contact forms and WooCommerce. No image puzzles, no tracking cookies.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Applox GmbH
 * Author URI:        https://applox.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       docaptcha
 * Domain Path:       /languages
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DOCAPTCHA_VERSION', '0.1.0' );
define( 'DOCAPTCHA_FILE', __FILE__ );
define( 'DOCAPTCHA_DIR', plugin_dir_path( __FILE__ ) );
define( 'DOCAPTCHA_URL', plugin_dir_url( __FILE__ ) );

require_once DOCAPTCHA_DIR . 'includes/class-docaptcha-verify-result.php';
require_once DOCAPTCHA_DIR . 'includes/class-docaptcha-verifier.php';
require_once DOCAPTCHA_DIR . 'includes/class-docaptcha-settings.php';
require_once DOCAPTCHA_DIR . 'includes/class-docaptcha-plugin.php';
require_once DOCAPTCHA_DIR . 'includes/class-docaptcha-admin.php';

add_action( 'plugins_loaded', array( 'DoCaptcha_Plugin', 'boot' ) );
