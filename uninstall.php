<?php
/**
 * Remove the plugin's data on uninstall.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'docaptcha_settings' );
delete_transient( 'docaptcha_last_api_error' );
