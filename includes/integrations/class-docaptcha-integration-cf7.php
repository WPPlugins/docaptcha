<?php
/**
 * Contact Form 7: form tag [docaptcha] plus validation.
 *
 * @package DoCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact Form 7.
 *
 * Forms that contain the [docaptcha] tag are verified. Forms without the tag are left alone,
 * so a site can protect only the forms it wants to.
 */
class DoCaptcha_Integration_CF7 {

	/** Name the validation error is attached to (the wrapper carries data-name with it). */
	const FIELD_NAME = 'docaptcha-token';

	/**
	 * Hooks.
	 */
	public static function boot() {
		add_action( 'wpcf7_init', array( __CLASS__, 'register_tag' ) );
		add_action( 'wpcf7_admin_init', array( __CLASS__, 'register_tag_generator' ), 60 );
		add_filter( 'wpcf7_validate', array( __CLASS__, 'validate' ), 20, 2 );
	}

	/**
	 * [docaptcha] form tag.
	 */
	public static function register_tag() {
		wpcf7_add_form_tag(
			'docaptcha',
			array( __CLASS__, 'render_tag' ),
			array(
				'display-block' => true,
				'singular'      => true,
			)
		);
	}

	/**
	 * Tag generator button in the form editor.
	 */
	public static function register_tag_generator() {
		if ( ! class_exists( 'WPCF7_TagGenerator' ) ) {
			return;
		}
		WPCF7_TagGenerator::get_instance()->add(
			'docaptcha',
			__( 'doCaptcha', 'docaptcha' ),
			array( __CLASS__, 'tag_generator_panel' ),
			array( 'version' => '2' )
		);
	}

	/**
	 * Minimal generator panel: the tag has no options.
	 *
	 * @param WPCF7_ContactForm $contact_form Form.
	 * @param array             $options      Options.
	 */
	public static function tag_generator_panel( $contact_form, $options = array() ) {
		unset( $contact_form, $options );
		echo '<header class="description-box"><h3>' . esc_html__( 'doCaptcha', 'docaptcha' ) . '</h3><p>'
			. esc_html__( 'Adds the doCaptcha bot check. Place it above the submit button. Keys and appearance are set under Settings > doCaptcha.', 'docaptcha' )
			. '</p></header>';
		echo '<footer class="insert-box"><div class="flex-container"><input type="text" class="code" readonly="readonly" onfocus="this.select()" data-tag-part="tag" value="[docaptcha]" />'
			. ' <button type="button" class="button button-primary" data-taggen="insert-tag">' . esc_html__( 'Insert Tag', 'docaptcha' ) . '</button></div></footer>';
	}

	/**
	 * Render the tag.
	 *
	 * @param WPCF7_FormTag $tag Tag.
	 * @return string
	 */
	public static function render_tag( $tag ) {
		unset( $tag );
		if ( DoCaptcha_Plugin::skip_for_current_user() ) {
			return '';
		}
		// CF7 shows validation tips inside the wrap whose data-name matches the invalid field.
		return '<span class="wpcf7-form-control-wrap" data-name="' . esc_attr( self::FIELD_NAME ) . '">'
			. DoCaptcha_Plugin::widget( 'cf7' )
			. '</span>';
	}

	/**
	 * Validate forms that contain the tag.
	 *
	 * @param WPCF7_Validation $result Validation result.
	 * @param WPCF7_FormTag[]  $tags   Tags of the form.
	 * @return WPCF7_Validation
	 */
	public static function validate( $result, $tags ) {
		$has_tag = false;
		foreach ( (array) $tags as $tag ) {
			if ( is_object( $tag ) && isset( $tag->basetype ) && 'docaptcha' === $tag->basetype ) {
				$has_tag = true;
				break;
			}
		}
		if ( ! $has_tag || DoCaptcha_Plugin::skip_for_current_user() ) {
			return $result;
		}
		$verify = DoCaptcha_Plugin::verify( null, 'cf7' );
		if ( ! $verify->success ) {
			$result->invalidate(
				array(
					'type' => 'docaptcha',
					'name' => self::FIELD_NAME,
				),
				DoCaptcha_Plugin::error_message( $verify )
			);
		}
		return $result;
	}
}
