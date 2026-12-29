<?php
/**
 * Forms → Hadir: a submission of a form the account picked in Hadir opens a
 * conversation there, with the visitor as a contact.
 *
 *   Contact Form 7   wpcf7_mail_sent (a submission CF7 judged spam never gets here)
 *   WPForms          wpforms_process_complete (after its own spam checks)
 *   Elementor Pro    elementor_pro/forms/new_record (after its honeypot/captcha)
 *   Gravity Forms    gform_after_submission, unless the entry is marked spam
 *
 * Fields are mapped by type first (email, tel), then by name or label
 * (name/الاسم, phone/mobile/جوال, message/رسالة); everything else travels as
 * "label: value" lines. Each submission has a key (the form plugin's entry id,
 * or a random one made once for this request), so a retry is the same
 * submission in Hadir. Sent in the background (one cron event), so a slow
 * Hadir never slows the visitor's form.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Form plugins.
 */
final class Hadir_Chat_Forms {

	const CRON_HOOK = 'hadir_chat_send_form';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'cf7' ) );
		add_action( 'wpforms_process_complete', array( __CLASS__, 'wpforms' ), 10, 4 );
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor' ), 10, 2 );
		add_action( 'gform_after_submission', array( __CLASS__, 'gravity' ), 10, 2 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'deliver' ) );
	}

	/**
	 * The forms this site has, for the picker in Hadir.
	 *
	 * @return array [{key, title, plugin}]
	 */
	public static function available() {
		$forms = array();
		foreach ( array(
			'wpcf7_contact_form' => 'cf7',
			'wpforms'            => 'wpforms',
		) as $post_type => $plugin ) {
			if ( ! post_type_exists( $post_type ) ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'fields'         => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				$forms[] = array(
					'key'    => $plugin . ':' . $id,
					'title'  => get_the_title( $id ),
					'plugin' => $plugin,
				);
			}
		}
		if ( class_exists( 'GFAPI' ) ) {
			foreach ( (array) GFAPI::get_forms() as $form ) {
				$forms[] = array(
					'key'    => 'gravity:' . absint( $form['id'] ),
					'title'  => (string) $form['title'],
					'plugin' => 'gravity',
				);
			}
		}
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$forms[] = array(
				'key'    => 'elementor:*',
				'title'  => __( 'All Elementor forms', 'hadir-chat' ),
				'plugin' => 'elementor',
			);
		}
		return $forms;
	}

	/**
	 * Whether Hadir wants this form.
	 *
	 * @param string $key The form key.
	 * @return bool
	 */
	public static function chosen( $key ) {
		return in_array( $key, (array) Hadir_Chat_Config::feature( 'forms' ), true );
	}

	/**
	 * Contact Form 7.
	 *
	 * @param WPCF7_ContactForm $form The form.
	 * @return void
	 */
	public static function cf7( $form ) {
		$key = 'cf7:' . $form->id();
		if ( ! self::chosen( $key ) || ! class_exists( 'WPCF7_Submission' ) ) {
			return;
		}
		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission || 'spam' === $submission->get_status() ) {
			return;
		}
		$values = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( '' === (string) $tag->name ) {
				continue;
			}
			$values[] = array(
				'type'  => (string) $tag->basetype,
				'name'  => (string) $tag->name,
				'label' => (string) $tag->name,
				'value' => $submission->get_posted_data( $tag->name ),
			);
		}
		self::queue( $key, $form->title(), 'cf7-' . wp_generate_uuid4(), $values );
	}

	/**
	 * WPForms.
	 *
	 * @param array $fields    Its fields.
	 * @param array $entry     The entry.
	 * @param array $form_data The form.
	 * @param int   $entry_id  The entry id (0 when entries are not stored).
	 * @return void
	 */
	public static function wpforms( $fields, $entry, $form_data, $entry_id ) {
		$key = 'wpforms:' . absint( $form_data['id'] );
		if ( ! self::chosen( $key ) ) {
			return;
		}
		$values = array();
		foreach ( (array) $fields as $field ) {
			$values[] = array(
				'type'  => isset( $field['type'] ) ? (string) $field['type'] : '',
				'name'  => isset( $field['name'] ) ? (string) $field['name'] : '',
				'label' => isset( $field['name'] ) ? (string) $field['name'] : '',
				'value' => isset( $field['value'] ) ? $field['value'] : '',
			);
		}
		$title = isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : '';
		self::queue( $key, $title, $entry_id ? 'wpforms-' . absint( $entry_id ) : 'wpforms-' . wp_generate_uuid4(), $values );
	}

	/**
	 * Elementor Pro forms.
	 *
	 * @param object $record  ElementorPro\Modules\Forms\Classes\Form_Record.
	 * @param object $handler The AJAX handler.
	 * @return void
	 */
	public static function elementor( $record, $handler ) {
		unset( $handler );
		if ( ! self::chosen( 'elementor:*' ) ) {
			return;
		}
		$values = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $field ) {
			$values[] = array(
				'type'  => isset( $field['type'] ) ? (string) $field['type'] : '',
				'name'  => (string) $id,
				'label' => isset( $field['title'] ) ? (string) $field['title'] : (string) $id,
				'value' => isset( $field['value'] ) ? $field['value'] : '',
			);
		}
		self::queue( 'elementor:*', (string) $record->get_form_settings( 'form_name' ), 'elementor-' . wp_generate_uuid4(), $values );
	}

	/**
	 * Gravity Forms.
	 *
	 * @param array $entry The entry.
	 * @param array $form  The form.
	 * @return void
	 */
	public static function gravity( $entry, $form ) {
		$key = 'gravity:' . absint( $form['id'] );
		if ( ! self::chosen( $key ) || ( isset( $entry['status'] ) && 'spam' === $entry['status'] ) ) {
			return;
		}
		$values = array();
		foreach ( (array) $form['fields'] as $field ) {
			$id       = is_object( $field ) ? $field->id : 0;
			$values[] = array(
				'type'  => is_object( $field ) ? (string) $field->type : '',
				'name'  => is_object( $field ) ? (string) $field->label : '',
				'label' => is_object( $field ) ? (string) $field->label : '',
				'value' => function_exists( 'rgar' ) ? rgar( $entry, (string) $id ) : '',
			);
		}
		self::queue( $key, (string) $form['title'], 'gravity-' . absint( $entry['id'] ), $values );
	}

	/**
	 * Maps the values and schedules the delivery.
	 *
	 * @param string $key            The form key.
	 * @param string $title          The form's title.
	 * @param string $submission_key This submission's key.
	 * @param array  $values         [{type, name, label, value}].
	 * @return void
	 */
	public static function queue( $key, $title, $submission_key, $values ) {
		$form = array(
			'key'            => $key,
			'plugin'         => strtok( $key, ':' ),
			'title'          => wp_strip_all_tags( (string) $title ),
			'submission_key' => preg_replace( '/[^A-Za-z0-9:_-]/', '', $submission_key ),
			'spam'           => false,
			'country'        => Hadir_Chat_Otp::country(),
			'page_url'       => wp_get_referer() ? wp_get_referer() : home_url(),
			'fields'         => self::map( $values ),
		);
		wp_schedule_single_event( time(), self::CRON_HOOK, array( $form ) );
	}

	/**
	 * The background delivery.
	 *
	 * @param array $form The form event.
	 * @return void
	 */
	public static function deliver( $form ) {
		Hadir_Chat_Api::event(
			array(
				'type' => 'form.submitted',
				'form' => $form,
			)
		);
	}

	/**
	 * Name, email, phone, message, and the rest as "label: value".
	 *
	 * @param array $values [{type, name, label, value}].
	 * @return array
	 */
	public static function map( $values ) {
		$fields = array( 'extra' => array() );
		foreach ( (array) $values as $field ) {
			$value = $field['value'];
			$value = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
			$value = sanitize_textarea_field( $value );
			if ( '' === $value ) {
				continue;
			}
			$slot = self::slot( (string) $field['type'], strtolower( $field['name'] . ' ' . $field['label'] ) );
			if ( $slot && ! isset( $fields[ $slot ] ) ) {
				$fields[ $slot ] = $value;
			} else {
				$fields['extra'][ substr( wp_strip_all_tags( (string) $field['label'] ), 0, 100 ) ] = substr( $value, 0, 500 );
			}
		}
		return $fields;
	}

	/**
	 * Which of the four a field is, or null.
	 *
	 * @param string $type  The field's type.
	 * @param string $words Its name and label, lower-cased.
	 * @return string|null
	 */
	private static function slot( $type, $words ) {
		if ( 'email' === $type || false !== strpos( $words, 'email' ) || false !== strpos( $words, 'البريد' ) ) {
			return 'email';
		}
		if ( in_array( $type, array( 'tel', 'phone' ), true ) || preg_match( '/phone|mobile|whatsapp|جوال|هاتف|موبايل|واتساب/u', $words ) ) {
			return 'phone';
		}
		if ( in_array( $type, array( 'textarea' ), true ) || preg_match( '/message|comment|رسالة|ملاحظ/u', $words ) ) {
			return 'message';
		}
		if ( 'name' === $type || preg_match( '/name|الاسم|اسم/u', $words ) ) {
			return 'name';
		}
		return null;
	}
}
