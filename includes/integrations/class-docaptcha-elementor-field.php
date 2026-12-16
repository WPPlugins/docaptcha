<?php
/**
 * Elementor Pro form field "docaptcha".
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the widget inside an Elementor Pro form and verifies it on submit.
 */
class DoCaptcha_Elementor_Field extends \ElementorPro\Modules\Forms\Fields\Field_Base {

	/**
	 * Field type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'docaptcha';
	}

	/**
	 * Name in the field type list.
	 *
	 * @return string
	 */
	public function get_name() {
		return esc_html__( 'doCaptcha', 'docaptcha' );
	}

	/**
	 * Markup.
	 *
	 * @param array  $item       Field settings.
	 * @param int    $item_index Index.
	 * @param object $form       Form widget.
	 */
	public function render( $item, $item_index, $form ) {
		unset( $item, $item_index, $form );
		if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			echo '<div class="docaptcha-elementor-placeholder">' . esc_html__( 'The doCaptcha bot check is shown here on the live page.', 'docaptcha' ) . '</div>';
			return;
		}
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return;
		}
		echo DoCaptcha_Plugin::widget( 'elementor' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in widget().
	}

	/**
	 * Verify on submit.
	 *
	 * @param array  $field        Field.
	 * @param object $record       Form record.
	 * @param object $ajax_handler Ajax handler.
	 */
	public function validation( $field, $record, $ajax_handler ) {
		unset( $record );
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return;
		}
		$result = DoCaptcha_Plugin::verify( null, 'elementor' );
		if ( ! $result->success ) {
			$ajax_handler->add_error( $field['id'], DoCaptcha_Plugin::error_message( $result ) );
		}
	}
}
