<?php
/**
 * The plugin inside WordPress: the ping route only accepts Hadir's signed,
 * fresh ping; an unconnected site shows nothing; the admin page's actions need
 * the capability. Hadir itself is never called (pre_http_request).
 *
 * @package HadirChat
 */

/**
 * Hadir Chat tests.
 */
class Test_Hadir_Chat extends WP_UnitTestCase {

	const TOKEN = 'fake-site-token-for-tests';

	/**
	 * Hadir answers 403 plan_unavailable for the config when true.
	 *
	 * @var bool
	 */
	private $plan_locked = false;

	/**
	 * Extra keys merged into the signed config (e.g. `locked`).
	 *
	 * @var array
	 */
	private $extra_config = array();

	/**
	 * Requests made to Hadir: [ url, args ].
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Extra keys in the exchange's answer (e.g. `channel_error`).
	 *
	 * @var array
	 */
	private $exchange_extra = array();

	/**
	 * A connected site, and no real HTTP.
	 */
	public function set_up() {
		parent::set_up();
		update_option( Hadir_Chat_Api::OPTION_TOKEN, self::TOKEN );
		add_filter( 'pre_http_request', array( $this, 'fake_hadir' ), 10, 3 );
		do_action( 'rest_api_init' );
	}

	/**
	 * Hadir's config endpoint, signed; everything else 404.
	 *
	 * @param false|array $pre  Short-circuit.
	 * @param array       $args Request arguments.
	 * @param string      $url  URL.
	 * @return array
	 */
	public function fake_hadir( $pre, $args, $url ) {
		if ( false !== $pre ) {
			return $pre;
		}
		$this->requests[] = array( $url, $args );
		if ( $this->plan_locked && false !== strpos( $url, '/api/wordpress/v1/' ) ) {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array(
						'error'   => 'plan_unavailable',
						'message' => array(
							'ar' => 'متاحة في باقات انطلاقة ونمو وأعمال',
							'en' => 'Available on the Start, Growth and Business plans',
						),
					)
				),
				'response' => array(
					'code'    => 403,
					'message' => 'Forbidden',
				),
			);
		}
		if ( false !== strpos( $url, '/api/wordpress/v1/exchange' ) ) {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array_merge(
						array(
							'ok'           => true,
							'site_token'   => self::TOKEN,
							'account_name' => 'متجر',
							'account_id'   => 3,
							'site_id'      => 9,
						),
						$this->exchange_extra
					)
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		}
		if ( false !== strpos( $url, '/api/wordpress/v1/config' ) ) {
			$body = wp_json_encode(
				array(
					'ttl'             => 300,
					'excluded_pages'  => array( '/checkout' ),
					'widget'          => array( 'enabled' => false ),
					'otp'             => array(
						'enabled'          => true,
						'login'            => true,
						'two_factor_roles' => array(),
					),
					'woocommerce'     => array( 'connected' => false ),
				) + $this->extra_config
			);
			return array(
				'headers'  => array( 'x-hadir-signature' => Hadir_Chat_Signature::sign( $body, self::TOKEN ) ),
				'body'     => $body,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		}
		return array(
			'headers'  => array(),
			'body'     => '{}',
			'response' => array(
				'code'    => 404,
				'message' => 'Not Found',
			),
		);
	}

	/**
	 * A signed configuration is read; its switches are obeyed.
	 */
	public function test_signed_config_is_read() {
		Hadir_Chat_Config::flush();
		$this->assertTrue( Hadir_Chat_Otp::on( 'login' ) );
		$this->assertFalse( Hadir_Chat_Otp::on( '2fa' ) );
		$this->assertFalse( Hadir_Chat_Config::on( 'widget', 'enabled' ) );
	}

	/**
	 * A feature Hadir lists in `locked` never runs, whatever its switch says,
	 * and the settings page shows it greyed with the upgrade line.
	 */
	public function test_locked_otp_never_runs_and_shows_locked() {
		$this->extra_config = array(
			'locked'        => array( 'otp', 'ai_knowledge', 'not_a_feature' ),
			'upgrade_label' => array(
				'ar' => 'متاح من باقة انطلاقة',
				'en' => 'Available from the Start plan',
			),
		);
		Hadir_Chat_Config::flush();
		$this->assertFalse( Hadir_Chat_Otp::on( 'login' ) );
		$this->assertFalse( Hadir_Chat_Config::on( 'otp', 'enabled' ) );
		$this->assertSame( array( 'otp', 'ai_knowledge' ), Hadir_Chat_Config::locked_in( Hadir_Chat_Config::get() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Hadir_Chat_Admin::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'hadir-chat-locked', $html );
		$this->assertStringContainsString( 'Available from the Start plan', $html );
		$this->assertStringNotContainsString( 'hadir-chat-template', $html );
	}

	/**
	 * No `locked` (an older Hadir) or a wrong type: the page renders as before.
	 */
	public function test_odd_locked_is_ignored() {
		foreach ( array( array(), array( 'locked' => 'otp' ), array( 'locked' => array( 7 ) ) ) as $extra ) {
			$this->extra_config = $extra;
			Hadir_Chat_Config::flush();
			$this->assertTrue( Hadir_Chat_Otp::on( 'login' ) );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			ob_start();
			Hadir_Chat_Admin::render();
			$html = ob_get_clean();
			$this->assertStringNotContainsString( 'hadir-chat-locked', $html );
		}
	}

	/**
	 * Without a connection nothing is switched on.
	 */
	public function test_unconnected_site_does_nothing() {
		delete_option( Hadir_Chat_Api::OPTION_TOKEN );
		Hadir_Chat_Config::flush();
		$this->assertSame( array(), Hadir_Chat_Config::get() );
	}

	/**
	 * The ping drops the cache only with a valid, fresh signature.
	 */
	public function test_ping_needs_a_fresh_signature() {
		set_transient( Hadir_Chat_Config::TRANSIENT, array( 'cached' => true ), 300 );

		$forged = new WP_REST_Request( 'POST', '/hadir-chat/v1/ping' );
		$forged->set_body( wp_json_encode( array( 'ts' => time() ) ) );
		$forged->set_header( 'X-Hadir-Signature', 'forged' );
		$this->assertSame( 401, rest_get_server()->dispatch( $forged )->get_status() );
		$this->assertNotFalse( get_transient( Hadir_Chat_Config::TRANSIENT ) );

		$old_body = wp_json_encode( array( 'ts' => time() - 3600 ) );
		$old      = new WP_REST_Request( 'POST', '/hadir-chat/v1/ping' );
		$old->set_body( $old_body );
		$old->set_header( 'X-Hadir-Signature', Hadir_Chat_Signature::sign( $old_body, self::TOKEN ) );
		$this->assertSame( 401, rest_get_server()->dispatch( $old )->get_status() );

		$body = wp_json_encode( array( 'ts' => time() ) );
		$ping = new WP_REST_Request( 'POST', '/hadir-chat/v1/ping' );
		$ping->set_body( $body );
		$ping->set_header( 'X-Hadir-Signature', Hadir_Chat_Signature::sign( $body, self::TOKEN ) );
		$this->assertSame( 200, rest_get_server()->dispatch( $ping )->get_status() );
		$this->assertFalse( get_transient( Hadir_Chat_Config::TRANSIENT ) );
	}

	/**
	 * An unsigned or forged OTP answer is a fallback, never a sign-in.
	 */
	public function test_unsigned_otp_answer_is_a_fallback() {
		$answer = Hadir_Chat_Api::otp( 'check', array( 'purpose' => 'login' ) );
		$this->assertFalse( $answer['ok'] );
		$this->assertTrue( $answer['fallback'] );
	}

	/**
	 * Only a VERIFIED phone (user meta) names a login.
	 */
	public function test_login_only_by_verified_phone() {
		$user = self::factory()->user->create();
		update_user_meta( $user, 'billing_phone', '0501234567' );
		$this->assertNull( Hadir_Chat_Otp::user_by_phone( '+966501234567' ) );
		update_user_meta( $user, Hadir_Chat_Otp::PHONE_META, '+966501234567' );
		$this->assertSame( $user, Hadir_Chat_Otp::user_by_phone( '+966501234567' )->ID );
	}

	/**
	 * The connect link names this site, its admin page and a state.
	 */
	public function test_connect_url() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$url = Hadir_Chat_Admin::connect_url();
		$this->assertStringStartsWith( HADIR_CHAT_BASE_URL . '/connect/wordpress?', $url );
		$this->assertStringContainsString( 'state=', $url );
		$this->assertStringContainsString( rawurlencode( home_url() ), $url );
	}

	/**
	 * Not on the plan: the connection stays, everything is off, the page
	 * says so; a later successful fetch lifts it.
	 */
	public function test_plan_unavailable_keeps_the_connection() {
		$this->plan_locked = true;
		Hadir_Chat_Config::flush();
		$this->assertSame( array(), Hadir_Chat_Config::get() );
		$this->assertSame( self::TOKEN, Hadir_Chat_Api::token() );
		$this->assertTrue( Hadir_Chat_Api::plan_locked() );
		$this->assertFalse( Hadir_Chat_Config::on( 'otp', 'enabled' ) );
		$this->assertFalse( Hadir_Chat_Otp::on( 'login' ) );

		$this->plan_locked = false;
		Hadir_Chat_Config::flush();
		$this->assertTrue( Hadir_Chat_Config::on( 'otp', 'enabled' ) );
		$this->assertFalse( Hadir_Chat_Api::plan_locked() );
	}

	/**
	 * A plan refusal on any other endpoint keeps the token and has the
	 * configuration asked again.
	 */
	public function test_plan_unavailable_on_events_keeps_the_token() {
		set_transient( Hadir_Chat_Config::TRANSIENT, array( 'cached' => true ), 300 );
		$this->plan_locked = true;
		$result            = Hadir_Chat_Api::event( array( 'type' => 'form' ) );
		$this->assertWPError( $result );
		$this->assertSame( 'hadir_chat_plan_unavailable', $result->get_error_code() );
		$this->assertSame( self::TOKEN, Hadir_Chat_Api::token() );
		$this->assertFalse( get_transient( Hadir_Chat_Config::TRANSIENT ) );
	}

	/**
	 * The plan message follows the admin's language.
	 */
	public function test_plan_notice_language() {
		update_option( Hadir_Chat_Api::OPTION_PLAN, Hadir_Chat_Api::PLAN_DEFAULT );
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		update_user_meta( $user, 'locale', 'ar' );
		$this->assertSame( Hadir_Chat_Api::PLAN_DEFAULT['ar'], Hadir_Chat_Api::plan_notice() );
		update_user_meta( $user, 'locale', 'en_US' );
		$this->assertSame( Hadir_Chat_Api::PLAN_DEFAULT['en'], Hadir_Chat_Api::plan_notice() );
	}

	/**
	 * WooCommerce switched off or on is reported at once, with its new state;
	 * the connection is untouched.
	 */
	public function test_woocommerce_toggle_is_reported() {
		Hadir_Chat_WooCommerce::plugin_deactivated( 'woocommerce/woocommerce.php' );
		$heartbeat = $this->last_request( '/api/wordpress/v1/heartbeat' );
		$this->assertNotNull( $heartbeat );
		$body = json_decode( $heartbeat[1]['body'], true );
		$this->assertFalse( $body['woocommerce_active'] );
		$this->assertSame( array(), $body['gateways'] );
		$this->assertFalse( $heartbeat[1]['blocking'] );

		$this->requests = array();
		Hadir_Chat_WooCommerce::plugin_activated( 'woocommerce/woocommerce.php' );
		$body = json_decode( $this->last_request( '/api/wordpress/v1/heartbeat' )[1]['body'], true );
		$this->assertTrue( $body['woocommerce_active'] );
		$this->assertSame( self::TOKEN, Hadir_Chat_Api::token() );

		$this->requests = array();
		Hadir_Chat_WooCommerce::plugin_activated( 'akismet/akismet.php' );
		$this->assertNull( $this->last_request( '/api/wordpress/v1/heartbeat' ) );
	}

	/**
	 * Without WooCommerce its hooks are not added.
	 */
	public function test_no_woocommerce_hooks_without_woocommerce() {
		if ( class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is loaded.' );
		}
		Hadir_Chat_WooCommerce::init();
		$this->assertFalse( has_action( 'woocommerce_checkout_order_processed', array( 'Hadir_Chat_WooCommerce', 'order_placed' ) ) );
		$this->assertFalse( has_action( 'wp_ajax_nopriv_hadir_chat_cart', array( 'Hadir_Chat_WooCommerce', 'hadir_chat_cart' ) ) );
	}

	/**
	 * The update entry comes from the published file, and only a package with
	 * the published SHA-256 is handed to WordPress.
	 */
	public function test_updater_entry_and_checksum() {
		if ( ! class_exists( 'Hadir_Chat_Updater' ) ) {
			$this->markTestSkipped( 'WordPress.org build: no updater.' );
		}
		$zip = wp_tempnam( 'hadir-chat-test' );
		file_put_contents( $zip, 'zip bytes' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$release = array(
			'name'         => 'Hadir Chat',
			'slug'         => 'hadir-chat',
			'version'      => '9.9.9',
			'download_url' => 'https://ota.hadir.chat/wordpress/hadir-chat-9.9.9.zip',
			'sha256'       => hash_file( 'sha256', $zip ),
			'requires'     => '6.0',
			'requires_php' => '7.4',
			'tested'       => '6.7',
			'last_updated' => '2026-12-18',
			'homepage'     => 'https://hadir.chat',
			'sections'     => array( 'changelog' => 'Fixes.' ),
		);
		set_site_transient( Hadir_Chat_Updater::TRANSIENT, Hadir_Chat_Updater::validate( $release ), 300 );

		$entry = Hadir_Chat_Updater::update( false, array( 'Version' => '1.0.0' ), plugin_basename( HADIR_CHAT_FILE ), array() );
		$this->assertSame( '9.9.9', $entry['new_version'] );
		$this->assertSame( $release['download_url'], $entry['package'] );
		$this->assertFalse( Hadir_Chat_Updater::update( false, array( 'Version' => '1.0.0' ), 'other/other.php', array() ) );

		$details = Hadir_Chat_Updater::details( false, 'plugin_information', (object) array( 'slug' => 'hadir-chat' ) );
		$this->assertSame( '9.9.9', $details->version );
		$this->assertArrayHasKey( 'changelog', $details->sections );

		$this->assertSame( 'untouched', Hadir_Chat_Updater::pre_download( 'untouched', $release['download_url'] ) );
		$this->assertFalse( Hadir_Chat_Updater::pre_download( false, 'https://downloads.wordpress.org/plugin/x.zip' ) );

		$serve = static function ( $pre, $args ) use ( $zip ) {
			if ( ! empty( $args['filename'] ) ) {
				copy( $zip, $args['filename'] );
			}
			return array(
				'headers'  => array(),
				'body'     => '',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'filename' => isset( $args['filename'] ) ? $args['filename'] : null,
			);
		};
		add_filter( 'pre_http_request', $serve, 5, 2 );
		$file = Hadir_Chat_Updater::pre_download( false, $release['download_url'] );
		$this->assertIsString( $file );
		$this->assertSame( $release['sha256'], hash_file( 'sha256', $file ) );
		wp_delete_file( $file );

		$release['sha256'] = str_repeat( '0', 64 );
		set_site_transient( Hadir_Chat_Updater::TRANSIENT, Hadir_Chat_Updater::validate( $release ), 300 );
		$refused = Hadir_Chat_Updater::pre_download( false, $release['download_url'] );
		remove_filter( 'pre_http_request', $serve, 5 );
		$this->assertWPError( $refused );
		$this->assertSame( 'hadir_chat_checksum', $refused->get_error_code() );
		wp_delete_file( $zip );
	}

	/**
	 * The last request to a path, or null.
	 *
	 * @param string $path Path.
	 * @return array|null
	 */
	private function last_request( $path ) {
		foreach ( array_reverse( $this->requests ) as $request ) {
			if ( false !== strpos( $request[0], $path ) ) {
				return $request;
			}
		}
		return null;
	}
	/**
	 * The exchange sends the site's title and colour for a new chat channel,
	 * and keeps Hadir's reason when the chat could not go on (never silent).
	 */
	public function test_exchange_sends_appearance_and_keeps_the_channel_problem() {
		update_option( 'blogname', 'متجر &amp; الريحان' );
		$this->exchange_extra = array(
			'channel_error' => 'limit_reached',
			'upgrade_url'   => 'https://hadir.chat/app/billing',
		);
		$this->assertTrue( Hadir_Chat_Api::exchange( 'a-code' ) );
		$sent = json_decode( $this->requests[ count( $this->requests ) - 1 ][1]['body'], true );
		$this->assertSame( 'متجر & الريحان', $sent['appearance']['name'] );
		$this->assertArrayHasKey( 'color', $sent['appearance'] );

		$saved = Hadir_Chat_Api::channel_error();
		$this->assertSame( 'limit_reached', $saved['error'] );
		$problem = Hadir_Chat_Admin::channel_problem( $saved, 3 );
		$this->assertSame( 'https://hadir.chat/app/billing', $problem['url'] );
		$this->assertStringContainsString( '/app/accounts/3/settings/integrations/wordpress', $problem['alt'][1] );

		$this->exchange_extra = array( 'channel_error' => 'something_new' );
		Hadir_Chat_Api::exchange( 'another-code' );
		$this->assertSame( 'choose_channel', Hadir_Chat_Api::channel_error()['error'] );

		$this->exchange_extra = array();
		Hadir_Chat_Api::exchange( 'a-third-code' );
		$this->assertSame( '', Hadir_Chat_Api::channel_error()['error'] );
		$this->assertNull( Hadir_Chat_Admin::channel_problem( Hadir_Chat_Api::channel_error(), 3 ) );
	}

	/**
	 * The theme's colour only as #rrggbb.
	 */
	public function test_theme_colour_is_a_hex_or_nothing() {
		$this->assertSame( '#1a2b3c', Hadir_Chat_Api::first_hex( array( '', 'red', 'var(--x)', '#1A2B3C', '#ffffff' ) ) );
		$this->assertSame( '', Hadir_Chat_Api::first_hex( array( 'red', '#fff', null ) ) );
		set_theme_mod( 'primary_color', '#087D77' );
		$this->assertSame( '#087d77', Hadir_Chat_Api::theme_color() );
		remove_theme_mod( 'primary_color' );
	}

	/**
	 * Activation marks the next admin page to open the plugin's page.
	 */
	public function test_activation_opens_the_page_next() {
		delete_transient( Hadir_Chat_Admin::ACTIVATED );
		Hadir_Chat_Plugin::activate();
		$this->assertSame( 1, (int) get_transient( Hadir_Chat_Admin::ACTIVATED ) );
	}

	/**
	 * No cache plugin active: nothing is purged, nothing fails.
	 */
	public function test_no_cache_plugin_nothing_purged() {
		$this->assertSame( array(), Hadir_Chat_Config::purge_page_cache() );
	}

	/**
	 * Every plan is named in the plan sentence, Free included.
	 */
	public function test_plan_sentence_names_free() {
		$this->assertStringContainsString( 'المجانية', Hadir_Chat_Api::PLAN_DEFAULT['ar'] );
		$this->assertStringContainsString( 'Free', Hadir_Chat_Api::PLAN_DEFAULT['en'] );
	}
	/**
	 * Company facts: the site title, the time zone, a plugin's hours through the filter; sent once per change.
	 */
	public function test_company_facts_once_per_change() {
		update_option( 'blogname', 'متجر الريحان' );
		$hours = function ( $facts ) {
			$facts['hours'] = array(
				array(
					'day_of_week' => 0,
					'open'        => '09:00',
					'close'       => '17:00',
				),
				array( 'day_of_week' => 1 ),
			);
			$facts['phone'] = '+966500000000';
			return $facts;
		};
		add_filter( 'hadir_chat_company_facts', $hours );
		$facts = Hadir_Chat_Api::company_facts();
		$this->assertSame( 'متجر الريحان', $facts['name'] );
		$this->assertSame( '+966500000000', $facts['phone'] );
		$this->assertCount( 1, $facts['hours'] );
		$this->assertNotEmpty( $facts['time_zone'] );
		remove_filter( 'hadir_chat_company_facts', $hours );

		delete_option( Hadir_Chat_Api::OPTION_COMPANY );
		$this->assertFalse( Hadir_Chat_Api::push_company(), 'Hadir answers 404 (not live yet): nothing marked sent' );
		$this->assertSame( '', get_option( Hadir_Chat_Api::OPTION_COMPANY, '' ) );
	}

	/**
	 * Learning switched off in Hadir (which forgets every page), then on again:
	 * every page is sent again; a new connection too (S4, 2027-01-01).
	 */
	public function test_full_sync_runs_again_after_off_or_disconnect() {
		$this->extra_config = array(
			'knowledge' => array(
				'enabled'    => true,
				'post_types' => array( 'page' ),
			),
		);
		Hadir_Chat_Config::flush();
		Hadir_Chat_Knowledge::maybe_full_sync();
		$this->assertNotEmpty( get_option( Hadir_Chat_Knowledge::STATE ), 'switched on: a full sync starts' );

		$this->extra_config = array( 'knowledge' => array( 'enabled' => false ) );
		Hadir_Chat_Config::flush();
		Hadir_Chat_Knowledge::maybe_full_sync();
		$this->assertFalse( get_option( Hadir_Chat_Knowledge::STATE ), 'switched off: the progress is forgotten' );
		$this->assertFalse( wp_next_scheduled( Hadir_Chat_Knowledge::BATCH_HOOK ) );

		$this->extra_config = array(
			'knowledge' => array(
				'enabled'    => true,
				'post_types' => array( 'page' ),
			),
		);
		Hadir_Chat_Config::flush();
		Hadir_Chat_Knowledge::maybe_full_sync();
		$this->assertNotEmpty( get_option( Hadir_Chat_Knowledge::STATE ), 'on again: every page is sent again' );

		Hadir_Chat_Api::forget();
		$this->assertFalse( get_option( Hadir_Chat_Knowledge::STATE ), 'disconnected: a new connection syncs again' );
	}

	/**
	 * The page title reaches Hadir as plain text: WordPress's «&#8211;» and
	 * «&amp;» are characters again, never escaped twice (S4, 2027-01-02).
	 */
	public function test_page_title_is_plain_text() {
		$this->assertSame( 'متجر – عطور & بخور', Hadir_Chat_Frontend::plain( 'متجر &#8211; <b>عطور</b> &amp; بخور' ) );
		$this->assertSame( '', Hadir_Chat_Frontend::plain( null ) );
	}

	/**
	 * Signed-in store customers (owner, 2027-01-02; contract v6): the
	 * identity is signed on the server and read per request, never baked into
	 * the page, so a cached page carries no one's identity.
	 */
	public function test_signed_in_customer_identity_is_signed_and_never_in_the_page() {
		$customer = self::factory()->user->create(
			array(
				'role'       => 'customer',
				'user_email' => 'customer@example.com',
			)
		);
		$secret = 'identity-secret-test';

		$this->assertNull( Hadir_Chat_Frontend::user( $secret, true ), 'signed out: no identity' );

		wp_set_current_user( $customer );
		$signed = Hadir_Chat_Frontend::user( $secret, true );
		$expected = 'woocommerce:' . rawurlencode( strtolower( wp_parse_url( home_url(), PHP_URL_HOST ) ) ) . ':' . $customer;
		$this->assertSame( $expected, $signed['identifier'] );
		$this->assertSame( hash_hmac( 'sha256', $expected, $secret ), $signed['identifier_hash'] );
		$this->assertArrayNotHasKey( 'phone_number', $signed, 'no phone number (contract v6)' );
		$this->assertNull( Hadir_Chat_Frontend::user( '', true ), 'no secret: no identity' );
		$plain = Hadir_Chat_Frontend::user( $secret, false );
		$this->assertStringStartsWith( 'wp-', $plain['identifier'], 'a site without WooCommerce keeps today\'s identity' );

		// The page itself: the same script data for this customer as for anyone, no identity in it.
		$this->extra_config = array(
			'widget' => array(
				'enabled'         => true,
				'base_url'        => 'https://app.hadir.chat',
				'website_token'   => 'web-token-test',
				'identity_secret' => $secret,
			),
		);
		Hadir_Chat_Config::flush();
		wp_scripts()->remove( array( 'hadir-chat-widget', 'hadir-chat-sdk' ) );
		Hadir_Chat_Frontend::enqueue();
		$data = (string) wp_scripts()->get_data( 'hadir-chat-widget', 'data' );
		if ( '' !== $data ) {
			$this->assertStringNotContainsString( 'identifier_hash', $data );
			$this->assertStringNotContainsString( 'woocommerce:', $data );
			$this->assertStringNotContainsString( 'customer@example.com', $data );
			$this->assertStringContainsString( Hadir_Chat_Frontend::IDENTITY_ACTION, $data );
		}
		$this->assertStringNotContainsString( $secret, $data, 'the secret never reaches the page' );
		wp_set_current_user( 0 );
	}

	/**
	 * The script resets the chat identity when the visitor signed out or is
	 * someone else (checked in the shipped script: reset before setUser).
	 */
	public function test_widget_script_resets_identity_on_sign_out() {
		$script = (string) file_get_contents( HADIR_CHAT_DIR . 'assets/js/hadir-chat-widget.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( 'hadir.reset()', $script );
		$this->assertStringContainsString( "cache: 'no-store'", $script );
		$this->assertStringNotContainsString( 'phone_number', $script );
	}

	/**
	 * Contract v6.8: the same customer number on two stores is two customers,
	 * and each part of the identifier is percent-encoded on its own.
	 */
	public function test_same_customer_number_on_two_stores_never_matches() {
		$one   = Hadir_Chat_Frontend::store_identifier( 7 );
		$other = function () {
			return 'https://Second-Shop.example.com:8443/shop';
		};
		add_filter( 'home_url', $other );
		$two = Hadir_Chat_Frontend::store_identifier( 7 );
		remove_filter( 'home_url', $other );
		$this->assertNotSame( $one, $two );
		$this->assertSame( 'woocommerce:second-shop.example.com:7', $two, 'host only, lower-case, no port or path' );
		$this->assertNotSame( hash_hmac( 'sha256', $one, 's' ), hash_hmac( 'sha256', $two, 's' ) );
		$this->assertSame( 'a%3Ab', rawurlencode( 'a:b' ), 'a part can never add a separator' );
	}

	/**
	 * S4, 2027-01-02: the identity question comes through admin-ajax.php,
	 * where is_admin() is true, so its handlers must be registered on an
	 * admin request too (they were only registered on front-end pages, and
	 * a signed-in shopper was never recognised).
	 */
	public function test_identity_is_answered_on_an_admin_ajax_request() {
		remove_all_actions( 'wp_ajax_' . Hadir_Chat_Frontend::IDENTITY_ACTION );
		remove_all_actions( 'wp_ajax_nopriv_' . Hadir_Chat_Frontend::IDENTITY_ACTION );
		set_current_screen( 'dashboard' );
		$this->assertTrue( is_admin() );
		$boot  = new ReflectionMethod( 'Hadir_Chat_Plugin', '__construct' );
		$boot->setAccessible( true );
		$plugin = ( new ReflectionClass( 'Hadir_Chat_Plugin' ) )->newInstanceWithoutConstructor();
		$boot->invoke( $plugin );
		$this->assertNotFalse( has_action( 'wp_ajax_' . Hadir_Chat_Frontend::IDENTITY_ACTION, array( 'Hadir_Chat_Frontend', 'identity' ) ) );
		$this->assertNotFalse( has_action( 'wp_ajax_nopriv_' . Hadir_Chat_Frontend::IDENTITY_ACTION, array( 'Hadir_Chat_Frontend', 'identity' ) ) );
		set_current_screen( 'front' );
	}
}
