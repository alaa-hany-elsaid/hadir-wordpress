<?php
/**
 * «حاضر AI» learns from this site: the published pages and posts of the post
 * types chosen in Hadir are sent to Hadir as text, with their link (which is
 * what an answer cites), and kept in step:
 *
 *   Published / updated   content.upsert, in the background (never during a save)
 *   Unpublished, trashed, deleted, made private, password-protected or
 *   noindex (Yoast, Rank Math, or the whole site discouraged from search)
 *                         content.delete
 *   Switched on, or the chosen types changed
 *                         a full sync, 20 pages per run, every 15 minutes
 *
 * Text only (the rendered content, FAQ blocks included), at most 60 000
 * characters a page. Nothing is sent while the switch is off in Hadir.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site pages for Hadir AI.
 */
final class Hadir_Chat_Knowledge {

	const PAGE_HOOK  = 'hadir_chat_knowledge_page';
	const BATCH_HOOK = 'hadir_chat_knowledge_batch';
	const STATE      = 'hadir_chat_knowledge_sync';
	const BATCH      = 20;
	const TEXT_MAX   = 60000;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'changed' ), 10, 3 );
		add_action( 'save_post', array( __CLASS__, 'saved' ), 20, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'removed' ) );
		add_action( self::PAGE_HOOK, array( __CLASS__, 'push' ) );
		add_action( self::BATCH_HOOK, array( __CLASS__, 'batch' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedule' ) );
		add_action( 'init', array( __CLASS__, 'maybe_full_sync' ), 30 );
	}

	/**
	 * Every fifteen minutes.
	 *
	 * @param array $schedules Cron schedules.
	 * @return array
	 */
	public static function schedule( $schedules ) {
		$schedules['hadir_chat_fifteen_minutes'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => 'Hadir Chat: every 15 minutes',
		);
		return $schedules;
	}

	/**
	 * Public post types, for the picker in Hadir.
	 *
	 * @return array [{name, label}]
	 */
	public static function available_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( in_array( $type->name, array( 'attachment', 'product' ), true ) ) {
				continue;
			}
			$types[] = array(
				'name'  => $type->name,
				'label' => $type->labels->name,
			);
		}
		return $types;
	}

	/**
	 * Whether Hadir wants pages of this type.
	 *
	 * @param string $post_type The post type.
	 * @return bool
	 */
	public static function wanted( $post_type ) {
		return Hadir_Chat_Config::on( 'knowledge', 'enabled' ) &&
			in_array( $post_type, (array) Hadir_Chat_Config::feature( 'knowledge', 'post_types' ), true );
	}

	/**
	 * A status change (publish, unpublish, trash).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       The post.
	 * @return void
	 */
	public static function changed( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && self::wanted( $post->post_type ) ) {
			self::later( $post->ID );
		}
	}

	/**
	 * A save of a published post.
	 *
	 * @param int     $post_id The post id.
	 * @param WP_Post $post    The post.
	 * @return void
	 */
	public static function saved( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! self::wanted( $post->post_type ) ) {
			return;
		}
		self::later( $post_id );
	}

	/**
	 * A post about to be deleted.
	 *
	 * @param int $post_id The post id.
	 * @return void
	 */
	public static function removed( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && self::wanted( $post->post_type ) ) {
			Hadir_Chat_Api::event(
				array(
					'type'    => 'content.delete',
					'post_id' => (int) $post_id,
				)
			);
		}
	}

	/**
	 * One push, in the background.
	 *
	 * @param int $post_id The post id.
	 * @return void
	 */
	private static function later( $post_id ) {
		if ( ! wp_next_scheduled( self::PAGE_HOOK, array( (int) $post_id ) ) ) {
			wp_schedule_single_event( time() + 10, self::PAGE_HOOK, array( (int) $post_id ) );
		}
	}

	/**
	 * Sends a page, or says it is gone.
	 *
	 * @param int $post_id The post id.
	 * @return void
	 */
	public static function push( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || ! self::wanted( $post->post_type ) ) {
			return;
		}
		if ( ! self::learnable( $post ) ) {
			Hadir_Chat_Api::event(
				array(
					'type'    => 'content.delete',
					'post_id' => (int) $post_id,
				)
			);
			return;
		}
		Hadir_Chat_Api::event(
			array(
				'type' => 'content.upsert',
				'page' => array(
					'post_id'   => (int) $post->ID,
					'post_type' => $post->post_type,
					'title'     => wp_strip_all_tags( get_the_title( $post ) ),
					'url'       => get_permalink( $post ),
					'text'      => self::text( $post ),
				),
			)
		);
	}

	/**
	 * Published, public, no password, indexable.
	 *
	 * @param WP_Post $post The post.
	 * @return bool
	 */
	public static function learnable( $post ) {
		if ( 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return false;
		}
		if ( '0' === (string) get_option( 'blog_public', '1' ) ) {
			return false;
		}
		if ( '1' === (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return false;
		}
		$rank_math = get_post_meta( $post->ID, 'rank_math_robots', true );
		return ! ( is_array( $rank_math ) && in_array( 'noindex', $rank_math, true ) );
	}

	/**
	 * The page as a visitor reads it, without markup.
	 *
	 * @param WP_Post $post The post.
	 * @return string
	 */
	public static function text( $post ) {
		$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter.
		$text    = wp_strip_all_tags( str_replace( array( '</p>', '<br>', '<br />', '</li>', '</h2>', '</h3>' ), "\n", (string) $content ) );
		$text    = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text    = preg_replace( "/\n{3,}/", "\n\n", (string) $text );
		return function_exists( 'mb_substr' ) ? mb_substr( trim( $text ), 0, self::TEXT_MAX ) : substr( trim( $text ), 0, self::TEXT_MAX );
	}

	/**
	 * A full sync when learning was switched on or the types changed.
	 *
	 * @return void
	 */
	public static function maybe_full_sync() {
		if ( ! Hadir_Chat_Api::connected() ) {
			return;
		}
		if ( ! Hadir_Chat_Config::on( 'knowledge', 'enabled' ) ) {
			// Switched off, Hadir forgets every learned page: the next switch-on must send them all again.
			self::reset();
			return;
		}
		$types   = (array) Hadir_Chat_Config::feature( 'knowledge', 'post_types' );
		$wanted  = md5( implode( ',', $types ) );
		$current = (array) get_option( self::STATE, array() );
		if ( isset( $current['types'] ) && $current['types'] === $wanted ) {
			return;
		}
		update_option(
			self::STATE,
			array(
				'types'  => $wanted,
				'offset' => 0,
			),
			false
		);
		if ( ! wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_event( time() + 30, 'hadir_chat_fifteen_minutes', self::BATCH_HOOK );
		}
	}

	/**
	 * Forgets the full sync's progress and stops its schedule, so the next
	 * switch-on (or a new connection) sends every page again.
	 *
	 * @return void
	 */
	public static function reset() {
		if ( false !== get_option( self::STATE, false ) ) {
			delete_option( self::STATE );
		}
		wp_clear_scheduled_hook( self::BATCH_HOOK );
	}

	/**
	 * One batch of the full sync; the schedule stops at the end.
	 *
	 * @return void
	 */
	public static function batch() {
		$state = (array) get_option( self::STATE, array() );
		$types = (array) Hadir_Chat_Config::feature( 'knowledge', 'post_types' );
		if ( ! Hadir_Chat_Config::on( 'knowledge', 'enabled' ) || empty( $types ) ) {
			wp_clear_scheduled_hook( self::BATCH_HOOK );
			return;
		}
		$offset = isset( $state['offset'] ) ? absint( $state['offset'] ) : 0;
		$ids    = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => self::BATCH,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			self::push( $id );
		}
		$state['offset'] = $offset + count( $ids );
		update_option( self::STATE, $state, false );
		if ( count( $ids ) < self::BATCH ) {
			wp_clear_scheduled_hook( self::BATCH_HOOK );
		}
	}
}
