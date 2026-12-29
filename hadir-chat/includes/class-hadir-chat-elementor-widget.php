<?php
/**
 * The launcher as an Elementor widget (loaded only when Elementor is).
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elementor widget: «حاضر شات» launcher.
 */
class Hadir_Chat_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'hadir_chat_launcher';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Hadir Chat launcher', 'hadir-chat' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-comments';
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
	 * The label control.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Hadir Chat launcher', 'hadir-chat' ) ) );
		$this->add_control(
			'label',
			array(
				'label'   => __( 'Button text', 'hadir-chat' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The button.
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		echo Hadir_Chat_Launcher::render( isset( $settings['label'] ) ? sanitize_text_field( $settings['label'] ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
	}
}
