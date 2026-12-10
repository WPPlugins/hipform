<?php
/**
 * The "HIPAA Form" block. Plain JavaScript in blocks/form, so there is no build step.
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the block, and give its editor script what it needs to know.
 */
function hipaaform_register_block() {
	register_block_type(
		HIPAAFORM_DIR . 'blocks/form',
		array( 'render_callback' => 'hipaaform_render_block' )
	);
	$handle = generate_block_asset_handle( 'hipaaform/form', 'editorScript' );
	wp_add_inline_script(
		$handle,
		'window.hipaaformBlock = ' . wp_json_encode(
			array(
				'host' => hipaaform_host(),
			)
		) . ';',
		'before'
	);
	wp_set_script_translations( $handle, 'hipform' );
}
add_action( 'init', 'hipaaform_register_block' );

/**
 * The block on the page.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function hipaaform_render_block( $attributes ) {
	return hipaaform_render(
		array(
			'id'    => isset( $attributes['id'] ) ? $attributes['id'] : '',
			'title' => isset( $attributes['title'] ) && '' !== $attributes['title'] ? $attributes['title'] : __( 'Secure form', 'hipform' ),
		),
		get_block_wrapper_attributes( array( 'class' => 'hipaaform' ) )
	);
}
