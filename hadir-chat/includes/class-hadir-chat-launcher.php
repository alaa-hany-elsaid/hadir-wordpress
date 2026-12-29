<?php
/**
 * A button inside a page that opens Hadir's chat window: the shortcode
 * [hadir_chat_launcher label="…"], the "Hadir Chat launcher" block and the
 * Elementor widget all render the same button. It does nothing until the chat
 * window is on for the site (then it opens it); with the chat off it is not
 * printed at all.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Launcher button.
 */
final class Hadir_Chat_Launcher {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'hadir_chat_launcher', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor' ) );
	}

	/**
	 * The button's HTML.
	 *
	 * @param string $label The button's text; the default when empty.
	 * @return string
	 */
	public static function render( $label = '' ) {
		if ( ! Hadir_Chat_Config::on( 'widget', 'enabled' ) ) {
			return '';
		}
		$label = '' !== trim( (string) $label ) ? $label : __( 'Chat with us', 'hadir-chat' );
		wp_enqueue_script( 'hadir-chat-launcher', HADIR_CHAT_URL . 'assets/js/hadir-chat-launcher.js', array(), HADIR_CHAT_VERSION, true );
		return sprintf(
			'<button type="button" class="hadir-chat-launcher wp-element-button" data-hadir-chat-open="1">%s</button>',
			esc_html( $label )
		);
	}

	/**
	 * [hadir_chat_launcher label="…"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'label' => '' ), (array) $atts, 'hadir_chat_launcher' );
		return self::render( sanitize_text_field( $atts['label'] ) );
	}

	/**
	 * The block: server-rendered, with a small editor script (no build step).
	 *
	 * @return void
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'hadir-chat-launcher-editor',
			HADIR_CHAT_URL . 'assets/blocks/launcher-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			HADIR_CHAT_VERSION,
			true
		);
		wp_set_script_translations( 'hadir-chat-launcher-editor', 'hadir-chat', HADIR_CHAT_DIR . 'languages' );
		register_block_type(
			'hadir-chat/launcher',
			array(
				'api_version'     => 2,
				'editor_script'   => 'hadir-chat-launcher-editor',
				'attributes'      => array(
					'label' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => static function ( $attributes ) {
					return self::render( isset( $attributes['label'] ) ? sanitize_text_field( $attributes['label'] ) : '' );
				},
			)
		);
	}

	/**
	 * The Elementor widget, only with Elementor.
	 *
	 * @param object $widgets_manager Elementor's widgets manager.
	 * @return void
	 */
	public static function register_elementor( $widgets_manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-elementor-widget.php';
		$widgets_manager->register( new Hadir_Chat_Elementor_Widget() );
	}
}
