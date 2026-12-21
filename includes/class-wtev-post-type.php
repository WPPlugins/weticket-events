<?php
/**
 * Event post type, label taxonomy and meta fields.
 *
 * @package WeTicket_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the event post type, its labels and its meta fields.
 */
class WTEV_Post_Type {

	/**
	 * Meta fields kept for each event. All are filled by the sync.
	 *
	 * @var string[]
	 */
	const META_KEYS = array(
		'wtev_guid',
		'wtev_start',
		'wtev_end',
		'wtev_location',
		'wtev_organiser',
		'wtev_short_description',
		'wtev_tickets_url',
		'wtev_image_url',
	);

	/**
	 * Hooks into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'manage_' . WTEV_POST_TYPE . '_posts_columns', array( __CLASS__, 'admin_columns' ) );
		add_action( 'manage_' . WTEV_POST_TYPE . '_posts_custom_column', array( __CLASS__, 'admin_column_content' ), 10, 2 );
		add_filter( 'manage_edit-' . WTEV_POST_TYPE . '_sortable_columns', array( __CLASS__, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'admin_sort' ) );
	}

	/**
	 * Registers the post type, taxonomy and meta.
	 */
	public static function register() {
		register_post_type(
			WTEV_POST_TYPE,
			array(
				'labels'       => array(
					'name'               => __( 'Events', 'weticket-events' ),
					'singular_name'      => __( 'Event', 'weticket-events' ),
					'menu_name'          => __( 'WeTicket Events', 'weticket-events' ),
					'all_items'          => __( 'All events', 'weticket-events' ),
					'edit_item'          => __( 'Edit event', 'weticket-events' ),
					'view_item'          => __( 'View event', 'weticket-events' ),
					'search_items'       => __( 'Search events', 'weticket-events' ),
					'not_found'          => __( 'No events found. Add your feed URL under Settings > WeTicket Events.', 'weticket-events' ),
					'not_found_in_trash' => __( 'No events found in Trash.', 'weticket-events' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => false,
				'menu_icon'    => 'dashicons-tickets-alt',
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
				/*
				 * Events come from WeTicket, so they can't be created by hand.
				 * Editing stays possible, but the next sync overwrites changes
				 * made to the event data.
				 */
				'capabilities' => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap' => true,
				'rewrite'      => array(
					/**
					 * Filters the URL base of single event pages.
					 *
					 * @param string $slug URL base. Default 'events'.
					 */
					'slug'       => apply_filters( 'wtev_rewrite_slug', 'events' ),
					'with_front' => false,
				),
			)
		);

		register_taxonomy(
			WTEV_TAXONOMY,
			WTEV_POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Labels', 'weticket-events' ),
					'singular_name' => __( 'Label', 'weticket-events' ),
					'add_new_item'  => __( 'Add new label', 'weticket-events' ),
					'search_items'  => __( 'Search labels', 'weticket-events' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'event-label' ),
			)
		);

		foreach ( self::META_KEYS as $key ) {
			register_post_meta(
				WTEV_POST_TYPE,
				$key,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => array( __CLASS__, 'can_edit_meta' ),
				)
			);
		}
	}

	/**
	 * Only users who can edit posts may change event meta through the REST API.
	 *
	 * @return bool
	 */
	public static function can_edit_meta() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Adds date and location columns to the events list.
	 *
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public static function admin_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				continue;
			}
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['wtev_start']    = __( 'Event date', 'weticket-events' );
				$new['wtev_location'] = __( 'Location', 'weticket-events' );
			}
		}

		return $new;
	}

	/**
	 * Prints the content of the custom columns.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function admin_column_content( $column, $post_id ) {
		$event = wtev_get_event( $post_id );
		if ( ! $event ) {
			return;
		}

		if ( 'wtev_start' === $column ) {
			echo esc_html( wtev_format_event_date( $event ) );
		} elseif ( 'wtev_location' === $column ) {
			echo esc_html( $event['location'] );
		}
	}

	/**
	 * Makes the event date column sortable.
	 *
	 * @param string[] $columns Sortable columns.
	 * @return string[]
	 */
	public static function sortable_columns( $columns ) {
		$columns['wtev_start'] = 'wtev_start';

		return $columns;
	}

	/**
	 * Sorts the admin list by event date, soonest first, by default.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function admin_sort( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || WTEV_POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		$orderby = $query->get( 'orderby' );
		if ( '' === $orderby || 'wtev_start' === $orderby ) {
			$query->set( 'meta_key', 'wtev_start' );
			$query->set( 'orderby', 'meta_value' );
			if ( '' === $query->get( 'order' ) ) {
				$query->set( 'order', 'ASC' );
			}
		}
	}
}
