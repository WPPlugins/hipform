<?php
/**
 * Elementor widget: "HIPAA Form". Loaded only when Elementor registers its widgets.
 *
 * @package hipform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Places a hipaaform.ai form, picked by name when the plugin is connected.
 */
class Hipaaform_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'hipaaform_form';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'HIPAA Form', 'hipform' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	/**
	 * Widget categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Search keywords.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'form', 'hipaa', 'patient', 'intake', 'contact', 'hipaaform' );
	}

	/**
	 * Settings shown in the panel.
	 */
	protected function register_controls() {
		$this->start_controls_section( 'form_section', array( 'label' => __( 'Form', 'hipform' ) ) );
		$choices = hipaaform_form_choices();
		if ( $choices ) {
			$this->add_control(
				'form',
				array(
					'label'   => __( 'Form', 'hipform' ),
					'type'    => \Elementor\Controls_Manager::SELECT,
					'options' => array( '' => __( 'Enter an ID below', 'hipform' ) ) + $choices,
					'default' => '',
				)
			);
		}
		$this->add_control(
			'form_id',
			array(
				'label'       => __( 'Form ID or link', 'hipform' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => 'k7m2xq9pd4tw',
				'description' => $choices
					? __( 'Used when no form is chosen above.', 'hipform' )
					: __( 'From the Share tab of your form in hipaaform.ai. Connect the plugin under Settings → hipaaform.ai to choose by name.', 'hipform' ),
				'condition'   => $choices ? array( 'form' => '' ) : array(),
			)
		);
		$this->add_control(
			'title',
			array(
				'label'   => __( 'Accessible name', 'hipform' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Secure form', 'hipform' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The form on the page, or a still preview while editing.
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$chosen   = isset( $settings['form'] ) ? (string) $settings['form'] : '';
		$typed    = isset( $settings['form_id'] ) ? (string) $settings['form_id'] : '';
		// A form chosen from the list wins while the list is there. Once the site is disconnected the list is gone (and
		// an ID can be typed instead), so a choice left over from before must not override what was typed.
		$id       = '' !== $chosen && ( '' === $typed || hipaaform_connection() ) ? $chosen : $typed;
		$title    = ! empty( $settings['title'] ) ? $settings['title'] : __( 'Secure form', 'hipform' );
		$editing  = \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode();
		$html     = $editing ? hipaaform_static_preview( $id, $title ) : hipaaform_render(
			array(
				'id'    => $id,
				'title' => $title,
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}
}
