<?php
/**
 * Gravity Forms field type "docaptcha".
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The field renders the widget and validates the token. It stores nothing in the entry.
 */
class DoCaptcha_GF_Field extends GF_Field {

	/**
	 * Field type.
	 *
	 * @var string
	 */
	public $type = 'docaptcha';

	/**
	 * Title in the editor.
	 *
	 * @return string
	 */
	public function get_form_editor_field_title() {
		return esc_attr__( 'doCaptcha', 'docaptcha' );
	}

	/**
	 * Button in the "Advanced Fields" group.
	 *
	 * @return array
	 */
	public function get_form_editor_button() {
		return array(
			'group' => 'advanced_fields',
			'text'  => $this->get_form_editor_field_title(),
		);
	}

	/**
	 * Description in the editor.
	 *
	 * @return string
	 */
	public function get_form_editor_field_description() {
		return esc_attr__( 'Bot check by doCaptcha. Keys and appearance are set under Settings > doCaptcha.', 'docaptcha' );
	}

	/**
	 * Editor settings.
	 *
	 * @return string[]
	 */
	public function get_form_editor_field_settings() {
		return array( 'label_setting', 'description_setting', 'css_class_setting', 'label_placement_setting' );
	}

	/**
	 * Nothing to store.
	 *
	 * @return bool
	 */
	public function is_value_submission_array() {
		return false;
	}

	/**
	 * Markup.
	 *
	 * @param array      $form  Form.
	 * @param string     $value Value.
	 * @param array|null $entry Entry.
	 * @return string
	 */
	public function get_field_input( $form, $value = '', $entry = null ) {
		unset( $form, $value, $entry );
		if ( $this->is_form_editor() || $this->is_entry_detail() ) {
			return '<div class="ginput_container docaptcha-gf-placeholder">' . esc_html__( 'The doCaptcha bot check is shown here on the live form.', 'docaptcha' ) . '</div>';
		}
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return '';
		}
		return '<div class="ginput_container ginput_container_docaptcha">' . DoCaptcha_Plugin::widget( 'gravityforms' ) . '</div>';
	}

	/**
	 * Validate. Gravity Forms calls this only for the page that contains the field.
	 *
	 * @param string|array $value Value.
	 * @param array        $form  Form.
	 */
	public function validate( $value, $form ) {
		unset( $value, $form );
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return;
		}
		$result = DoCaptcha_Plugin::verify( null, 'gravityforms' );
		if ( ! $result->success ) {
			$this->failed_validation  = true;
			$this->validation_message = DoCaptcha_Plugin::error_message( $result );
		}
	}

	/**
	 * Never keep the token in the entry.
	 *
	 * @param string $value      Value.
	 * @param array  $form       Form.
	 * @param string $input_name Input name.
	 * @param int    $lead_id    Entry id.
	 * @param array  $lead       Entry.
	 * @return string
	 */
	public function get_value_save_entry( $value, $form, $input_name, $lead_id, $lead ) {
		unset( $value, $form, $input_name, $lead_id, $lead );
		return '';
	}
}
