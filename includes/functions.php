<?php
/**
 * Helper functions.
 *
 * @package WeTicket_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the plugin settings merged with defaults.
 *
 * @return array{feed_url:string,link_target:string,interval:string,show_details:bool}
 */
function wtev_get_settings() {
	$defaults = array(
		'feed_url'     => '',
		'link_target'  => 'tickets',
		'interval'     => 'hourly',
		'show_details' => true,
	);
	$settings = get_option( 'wtev_settings', array() );

	return wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
}

/**
 * Returns a single setting.
 *
 * @param string $key Setting key.
 * @return mixed
 */
function wtev_get_setting( $key ) {
	$settings = wtev_get_settings();

	return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
}

/**
 * Turns what a user pastes (a feed URL or an organisation ID) into a valid
 * WeTicket feed URL.
 *
 * Accepted input:
 * - https://api.weticket.io/storefront/organizations/{uuid}/events.xml
 * - {uuid}
 *
 * @param string $input Raw input.
 * @return string Feed URL, or an empty string when the input is not valid.
 */
function wtev_normalise_feed_url( $input ) {
	$input = trim( (string) $input );
	if ( '' === $input ) {
		return '';
	}

	$uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';

	if ( preg_match( '#^' . $uuid . '$#', $input ) ) {
		$organisation_id = strtolower( $input );
	} elseif ( preg_match( '#^(?:https?://)?api\.weticket\.io/storefront/organizations/(' . $uuid . ')/events\.xml/?(?:\?.*)?$#i', $input, $matches ) ) {
		$organisation_id = strtolower( $matches[1] );
	} else {
		return '';
	}

	return 'https://api.weticket.io/storefront/organizations/' . $organisation_id . '/events.xml';
}

/**
 * Returns the URL the sync downloads, based on the saved setting.
 *
 * @return string Feed URL, or an empty string when none is set.
 */
function wtev_get_feed_url() {
	$url = wtev_normalise_feed_url( wtev_get_setting( 'feed_url' ) );
	if ( '' === $url ) {
		return '';
	}

	/**
	 * Filters the feed URL right before it is downloaded.
	 *
	 * @param string $url Feed URL.
	 */
	return (string) apply_filters( 'wtev_feed_url', $url );
}

/**
 * Converts a WeTicket feed date (e.g. 2026-12-17T19:00:00.0000000Z) to a UTC
 * date in the format WordPress itself uses (2026-12-17 19:00:00). It sorts
 * correctly as text and stays unchanged on MySQL and SQLite databases.
 *
 * @param string $value Date from the feed.
 * @return string UTC date, or an empty string.
 */
function wtev_normalise_date( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}

	// PHP handles at most 6 fractional digits; the feed uses 7.
	$value = preg_replace( '/\.\d+(?=Z|[+-]\d{2}:?\d{2}$)/', '', $value );

	try {
		$date = new DateTimeImmutable( $value, new DateTimeZone( 'UTC' ) );
	} catch ( Exception $e ) {
		return '';
	}

	return $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
}

/**
 * Converts a stored UTC date to a Unix timestamp.
 *
 * @param string $value Stored date (Y-m-d H:i:s, UTC).
 * @return int Timestamp, or 0.
 */
function wtev_date_to_timestamp( $value ) {
	if ( '' === (string) $value ) {
		return 0;
	}

	$timestamp = strtotime( $value . ' UTC' );

	return false === $timestamp ? 0 : (int) $timestamp;
}

/**
 * Returns all event data for a post.
 *
 * @param int|WP_Post|null $post Post ID or object. Defaults to the current post.
 * @return array|null Event data, or null when the post is not an event.
 */
function wtev_get_event( $post = null ) {
	$post = get_post( $post );
	if ( ! $post || WTEV_POST_TYPE !== $post->post_type ) {
		return null;
	}

	$start = (string) get_post_meta( $post->ID, 'wtev_start', true );
	$end   = (string) get_post_meta( $post->ID, 'wtev_end', true );

	return array(
		'id'                => $post->ID,
		'title'             => get_the_title( $post ),
		'start'             => $start,
		'end'               => $end,
		'start_timestamp'   => wtev_date_to_timestamp( $start ),
		'end_timestamp'     => wtev_date_to_timestamp( $end ),
		'location'          => (string) get_post_meta( $post->ID, 'wtev_location', true ),
		'organiser'         => (string) get_post_meta( $post->ID, 'wtev_organiser', true ),
		'short_description' => (string) get_post_meta( $post->ID, 'wtev_short_description', true ),
		'tickets_url'       => (string) get_post_meta( $post->ID, 'wtev_tickets_url', true ),
		'image_url'         => (string) get_post_meta( $post->ID, 'wtev_image_url', true ),
		'permalink'         => get_permalink( $post ),
	);
}

/**
 * Formats an event's start (and end, when on the same day) in the site's
 * time zone and date and time formats.
 *
 * @param array $event Event data from wtev_get_event().
 * @return string
 */
function wtev_format_event_date( $event ) {
	if ( empty( $event['start_timestamp'] ) ) {
		return '';
	}

	$date_format = get_option( 'date_format' );
	$time_format = get_option( 'time_format' );
	$output      = wp_date( $date_format . ' ' . $time_format, $event['start_timestamp'] );

	if ( ! empty( $event['end_timestamp'] ) && wp_date( 'Y-m-d', $event['start_timestamp'] ) === wp_date( 'Y-m-d', $event['end_timestamp'] ) ) {
		/* translators: 1: start date and time, 2: end time. */
		$output = sprintf( __( '%1$s – %2$s', 'weticket-events' ), $output, wp_date( $time_format, $event['end_timestamp'] ) );
	}

	/**
	 * Filters the formatted event date.
	 *
	 * @param string $output Formatted date.
	 * @param array  $event  Event data.
	 */
	return (string) apply_filters( 'wtev_event_date', $output, $event );
}

/**
 * Returns the URL an event should link to, based on the settings.
 *
 * @param array $event Event data from wtev_get_event().
 * @return string
 */
function wtev_get_event_link( $event ) {
	if ( 'page' === wtev_get_setting( 'link_target' ) || empty( $event['tickets_url'] ) ) {
		return $event['permalink'];
	}

	return $event['tickets_url'];
}
