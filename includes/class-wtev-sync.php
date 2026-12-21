<?php
/**
 * Keeps WordPress events in step with the WeTicket feed.
 *
 * @package WeTicket_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs the sync, on a schedule or on request.
 */
class WTEV_Sync {

	/**
	 * Hooks into WordPress.
	 */
	public static function init() {
		add_action( WTEV_CRON_HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Schedules the sync at the interval from the settings, replacing any
	 * earlier schedule.
	 */
	public static function schedule() {
		self::unschedule();

		$interval  = wtev_get_setting( 'interval' );
		$schedules = wp_get_schedules();
		if ( ! isset( $schedules[ $interval ] ) ) {
			$interval = 'hourly';
		}

		wp_schedule_event( time() + MINUTE_IN_SECONDS, $interval, WTEV_CRON_HOOK );
	}

	/**
	 * Removes the scheduled sync.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( WTEV_CRON_HOOK );
	}

	/**
	 * Returns the result of the last sync.
	 *
	 * @return array
	 */
	public static function get_status() {
		$status = get_option( 'wtev_status', array() );

		return is_array( $status ) ? $status : array();
	}

	/**
	 * Runs a sync.
	 *
	 * @return array Result: counts of what changed, or an error message.
	 */
	public static function run() {
		if ( get_transient( 'wtev_sync_lock' ) ) {
			return array( 'error' => __( 'A sync is already running. Try again in a few minutes.', 'weticket-events' ) );
		}
		set_transient( 'wtev_sync_lock', 1, 5 * MINUTE_IN_SECONDS );

		$result = self::sync();

		delete_transient( 'wtev_sync_lock' );

		$result['time'] = time();
		update_option( 'wtev_status', $result, false );

		/**
		 * Fires after a sync has run.
		 *
		 * @param array $result Result of the sync.
		 */
		do_action( 'wtev_after_sync', $result );

		return $result;
	}

	/**
	 * Does the actual work of a sync.
	 *
	 * @return array
	 */
	private static function sync() {
		$url = wtev_get_feed_url();
		if ( '' === $url ) {
			return array( 'error' => __( 'No feed URL yet. Add it under Settings > WeTicket Events.', 'weticket-events' ) );
		}

		$events = WTEV_Feed::fetch( $url );
		if ( is_wp_error( $events ) ) {
			// Leave existing events untouched when the feed can't be read.
			return array( 'error' => $events->get_error_message() );
		}

		$result = array(
			'found'       => count( $events ),
			'created'     => 0,
			'updated'     => 0,
			'unpublished' => 0,
			'images'      => 0,
			'error'       => '',
		);

		$existing = self::get_existing_events();
		$seen     = array();

		/**
		 * Filters how many cover images are downloaded per sync. The rest
		 * follow in the next sync, so a first sync of a large agenda can't
		 * time out.
		 *
		 * @param int $limit Maximum images per sync. Default 10.
		 */
		$image_budget = (int) apply_filters( 'wtev_images_per_sync', 10 );

		foreach ( $events as $event ) {
			if ( isset( $seen[ $event['guid'] ] ) ) {
				continue;
			}

			$post_id = isset( $existing[ $event['guid'] ] ) ? $existing[ $event['guid'] ] : 0;
			$saved   = self::save_event( $event, $post_id );
			if ( ! $saved ) {
				continue;
			}

			$seen[ $event['guid'] ] = $saved;
			if ( $post_id ) {
				$result['updated'] += self::$last_save_changed ? 1 : 0;
			} else {
				++$result['created'];
			}

			if ( $image_budget > 0 && self::maybe_import_image( $saved, $event ) ) {
				++$result['images'];
				--$image_budget;
			}
		}

		// Events that left the feed (ended, hidden or unpublished in WeTicket) go back to draft.
		foreach ( $existing as $guid => $post_id ) {
			if ( isset( $seen[ $guid ] ) || 'publish' !== get_post_status( $post_id ) ) {
				continue;
			}
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
			update_post_meta( $post_id, '_wtev_unpublished_by_sync', 1 );
			++$result['unpublished'];
		}

		return $result;
	}

	/**
	 * Whether the last call to save_event() changed anything.
	 *
	 * @var bool
	 */
	private static $last_save_changed = false;

	/**
	 * Returns existing events keyed by their WeTicket ID.
	 *
	 * @return array<string,int>
	 */
	private static function get_existing_events() {
		$ids = get_posts(
			array(
				'post_type'              => WTEV_POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		update_meta_cache( 'post', $ids );

		$map = array();
		foreach ( $ids as $id ) {
			$guid = (string) get_post_meta( $id, 'wtev_guid', true );
			if ( '' !== $guid && ! isset( $map[ $guid ] ) ) {
				$map[ $guid ] = (int) $id;
			}
		}

		return $map;
	}

	/**
	 * Creates or updates one event.
	 *
	 * Labels and the publish status chosen by the site owner are kept. Only
	 * events this plugin set to draft are published again.
	 *
	 * @param array $event   Event from the feed.
	 * @param int   $post_id Existing post ID, or 0.
	 * @return int Post ID, or 0 on failure.
	 */
	private static function save_event( array $event, $post_id ) {
		self::$last_save_changed = false;

		$hash = md5( (string) wp_json_encode( $event ) );

		$meta = array(
			'wtev_guid'              => $event['guid'],
			'wtev_start'             => $event['start'],
			'wtev_end'               => $event['end'],
			'wtev_location'          => $event['location'],
			'wtev_organiser'         => $event['organiser'],
			'wtev_short_description' => $event['short_description'],
			'wtev_tickets_url'       => $event['tickets_url'],
			'wtev_image_url'         => $event['image_url'],
			'_wtev_hash'             => $hash,
		);

		$postarr = array(
			'post_type'    => WTEV_POST_TYPE,
			'post_title'   => $event['title'],
			'post_content' => $event['content'],
			'post_excerpt' => $event['short_description'],
			'meta_input'   => $meta,
		);

		if ( $post_id ) {
			$republish = get_post_meta( $post_id, '_wtev_unpublished_by_sync', true ) && 'draft' === get_post_status( $post_id );

			if ( get_post_meta( $post_id, '_wtev_hash', true ) === $hash && ! $republish ) {
				return $post_id;
			}

			$postarr['ID'] = $post_id;
			if ( $republish ) {
				$postarr['post_status'] = 'publish';
				delete_post_meta( $post_id, '_wtev_unpublished_by_sync' );
			}

			$saved = wp_update_post( wp_slash( $postarr ), true );
		} else {
			$postarr['post_status'] = 'publish';
			$postarr['post_name']   = $event['slug'];

			$saved = wp_insert_post( wp_slash( $postarr ), true );
		}

		if ( is_wp_error( $saved ) || ! $saved ) {
			return 0;
		}

		self::$last_save_changed = true;

		return (int) $saved;
	}

	/**
	 * Downloads the cover image into the media library when it is new or
	 * has changed in WeTicket.
	 *
	 * @param int   $post_id Event post ID.
	 * @param array $event   Event from the feed.
	 * @return bool Whether an image was imported.
	 */
	private static function maybe_import_image( $post_id, array $event ) {
		$url = $event['image_url'];
		if ( '' === $url ) {
			return false;
		}

		$current_source = (string) get_post_meta( $post_id, '_wtev_thumbnail_source', true );
		if ( $current_source === $url && has_post_thumbnail( $post_id ) ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_sideload_image( $url, $post_id, $event['title'], 'id' );
		if ( is_wp_error( $attachment_id ) ) {
			return false;
		}

		$old_thumbnail = (int) get_post_thumbnail_id( $post_id );

		set_post_thumbnail( $post_id, $attachment_id );
		update_post_meta( $attachment_id, '_wtev_image_source', $url );
		update_post_meta( $post_id, '_wtev_thumbnail_source', $url );

		// Remove the previous cover only when this plugin added it.
		if ( $old_thumbnail && $old_thumbnail !== (int) $attachment_id && get_post_meta( $old_thumbnail, '_wtev_image_source', true ) ) {
			wp_delete_attachment( $old_thumbnail, true );
		}

		return true;
	}
}
