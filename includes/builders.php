<?php
/**
 * Page builders: an Elementor widget and a WPBakery element. Divi and other builders use the shortcode.
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forms for a builder's drop-down: ID => name, when the site is connected.
 *
 * @return array
 */
function hipaaform_form_choices() {
	// Builders register their controls on every page load, visitors' included. Only someone who can edit content (in
	// the editor or the admin) may wait on a call to hipaaform.ai; everyone else gets the cached list, or none.
	$editing = current_user_can( 'edit_posts' );
	if ( ! hipaaform_connection() ) {
		$forms = array();
	} elseif ( $editing ) {
		$forms = hipaaform_forms();
	} else {
		$forms = get_transient( 'hipaaform_forms' );
	}
	$out = array();
	if ( is_array( $forms ) ) {
		foreach ( $forms as $form ) {
			/* translators: %s: form name */
			$out[ $form['id'] ] = 'published' === $form['status'] ? $form['name'] : sprintf( __( '%s (draft)', 'hipform' ), $form['name'] );
		}
	}
	return $out;
}

/**
 * A still picture of the form for a builder's editing canvas, where scripts added during rendering do not run.
 *
 * @param string $id    Form ID.
 * @param string $title Accessible name.
 * @return string
 */
function hipaaform_static_preview( $id, $title ) {
	$id = hipaaform_sanitize_id( $id );
	if ( ! $id ) {
		return hipaaform_render( array( 'id' => '' ) );
	}
	return sprintf(
		'<div style="position:relative;border:1px solid #dcdcde;border-radius:8px;overflow:hidden"><iframe src="%1$s" title="%2$s" style="display:block;width:100%%;height:520px;border:0;pointer-events:none" loading="lazy" tabindex="-1"></iframe></div>',
		esc_url( hipaaform_host() . '/f/' . $id . '?hf_editor=1' ),
		esc_attr( $title )
	);
}

/**
 * Elementor: the "HIPAA Form" widget.
 *
 * @param \Elementor\Widgets_Manager $widgets_manager Elementor's widget registry.
 */
function hipaaform_register_elementor_widget( $widgets_manager ) {
	require_once HIPAAFORM_DIR . 'includes/class-hipaaform-elementor-widget.php';
	$widgets_manager->register( new Hipaaform_Elementor_Widget() );
}
add_action( 'elementor/widgets/register', 'hipaaform_register_elementor_widget' );

/**
 * WPBakery Page Builder: the "HIPAA Form" element, which writes the shortcode.
 */
function hipaaform_register_wpbakery() {
	if ( ! function_exists( 'vc_map' ) ) {
		return;
	}
	// WPBakery keys a drop-down by label, so two forms with the same name are told apart by their ID.
	$forms   = hipaaform_form_choices();
	$counts  = array_count_values( $forms );
	$choices = array( __( 'Choose a form', 'hipform' ) => '' );
	foreach ( $forms as $id => $name ) {
		$choices[ $counts[ $name ] > 1 ? $name . ' (' . $id . ')' : $name ] = $id;
	}
	// Not connected (or no forms yet): a text box for the form ID, since a list with nothing to choose is a dead end.
	$form_param = count( $forms )
		? array(
			'type'        => 'dropdown',
			'heading'     => __( 'Form', 'hipform' ),
			'param_name'  => 'id',
			'value'       => $choices,
		)
		: array(
			'type'        => 'textfield',
			'heading'     => __( 'Form ID', 'hipform' ),
			'param_name'  => 'id',
			'description' => __( 'From the Share tab of your form in hipaaform.ai. Or connect the plugin under Settings → hipaaform.ai to choose by name.', 'hipform' ),
		);
	vc_map(
		array(
			'name'        => __( 'HIPAA Form', 'hipform' ),
			'base'        => 'hipaaform',
			'icon'        => 'dashicons dashicons-shield',
			'category'    => __( 'Content', 'hipform' ),
			'description' => __( 'A secure form from hipaaform.ai', 'hipform' ),
			'params'      => array(
				$form_param,
				array(
					'type'       => 'textfield',
					'heading'    => __( 'Accessible name', 'hipform' ),
					'param_name' => 'title',
					'value'      => __( 'Secure form', 'hipform' ),
				),
			),
		)
	);
}
add_action( 'vc_before_init', 'hipaaform_register_wpbakery' );
