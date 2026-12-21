<?php
/**
 * Fetches and parses a WeTicket events feed.
 *
 * @package WeTicket_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads a WeTicket RSS feed and returns its events as plain arrays.
 */
class WTEV_Feed {

	const NS_EVENT    = 'http://purl.org/rss/1.0/modules/event/';
	const NS_CONTENT  = 'http://purl.org/rss/1.0/modules/content/';
	const NS_MEDIA    = 'http://search.yahoo.com/mrss/';
	const NS_WETICKET = 'https://weticket.com/rss';

	/**
	 * Downloads and parses the feed.
	 *
	 * @param string $url Feed URL.
	 * @return array|WP_Error List of events, or an error.
	 */
	public static function fetch( $url ) {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'user-agent' => 'WeTicket Events for WordPress/' . WTEV_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'wtev_request_failed',
				/* translators: %s: error message. */
				sprintf( __( 'Could not reach WeTicket: %s', 'weticket-events' ), $response->get_error_message() )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			return new WP_Error( 'wtev_not_found', __( 'WeTicket could not find this feed. Check the feed URL under Settings > WeTicket Events.', 'weticket-events' ) );
		}
		if ( 200 !== $code ) {
			return new WP_Error(
				'wtev_bad_status',
				/* translators: %d: HTTP status code. */
				sprintf( __( 'WeTicket answered with status %d. The next sync will try again.', 'weticket-events' ), $code )
			);
		}

		return self::parse( wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Parses feed XML into a list of events.
	 *
	 * @param string $xml Raw feed body.
	 * @return array|WP_Error
	 */
	public static function parse( $xml ) {
		$xml = self::prepare_xml( (string) $xml );
		if ( '' === $xml ) {
			return new WP_Error( 'wtev_empty', __( 'The feed was empty.', 'weticket-events' ) );
		}

		$previous = libxml_use_internal_errors( true );
		$doc      = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( false === $doc || ! isset( $doc->channel ) ) {
			return new WP_Error( 'wtev_invalid', __( 'The feed could not be read. Check that the URL points to a WeTicket events feed.', 'weticket-events' ) );
		}

		$events = array();
		foreach ( $doc->channel->item as $item ) {
			$event = self::parse_item( $item );
			if ( $event ) {
				$events[] = $event;
			}
		}

		return $events;
	}

	/**
	 * Makes the feed safe for the XML parser.
	 *
	 * The WeTicket feed is sent as UTF-8 but declares encoding="utf-16" in
	 * its XML prolog, which libxml refuses. The declaration is corrected when
	 * the body is valid UTF-8.
	 *
	 * @param string $xml Raw feed body.
	 * @return string
	 */
	private static function prepare_xml( $xml ) {
		// Strip a UTF-8 byte order mark.
		if ( 0 === strpos( $xml, "\xEF\xBB\xBF" ) ) {
			$xml = substr( $xml, 3 );
		}

		$xml = ltrim( $xml );

		if ( function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $xml, 'UTF-8' ) : (bool) preg_match( '//u', $xml ) ) {
			$xml = preg_replace( '/^(<\?xml[^>]*?encoding=["\'])[^"\']+(["\'])/i', '${1}UTF-8${2}', $xml, 1 );
		}

		return (string) $xml;
	}

	/**
	 * Converts one feed item to an event array.
	 *
	 * @param SimpleXMLElement $item Feed item.
	 * @return array|null Event, or null when the item has no ID or title.
	 */
	private static function parse_item( SimpleXMLElement $item ) {
		$ev       = $item->children( self::NS_EVENT );
		$content  = $item->children( self::NS_CONTENT );
		$weticket = $item->children( self::NS_WETICKET );
		$media    = $item->children( self::NS_MEDIA );

		$guid  = trim( (string) $item->guid );
		$link  = esc_url_raw( trim( (string) $item->link ) );
		$title = trim( (string) $item->title );

		if ( '' === $guid ) {
			$guid = $link;
		}
		if ( '' === $guid || '' === $title ) {
			return null;
		}

		$image = '';
		if ( isset( $item->enclosure ) ) {
			$image = (string) $item->enclosure->attributes()->url;
		}
		if ( '' === $image && isset( $media->content ) ) {
			$image = (string) $media->content->attributes()->url;
		}

		$html = trim( (string) $content->encoded );
		if ( '' === $html ) {
			$html = wpautop( esc_html( trim( (string) $item->description ) ) );
		}

		$event = array(
			'guid'              => sanitize_text_field( $guid ),
			'title'             => sanitize_text_field( $title ),
			'tickets_url'       => $link,
			'start'             => wtev_normalise_date( (string) $ev->startdate ),
			'end'               => wtev_normalise_date( (string) $ev->enddate ),
			'location'          => sanitize_text_field( (string) $ev->location ),
			'organiser'         => sanitize_text_field( (string) $ev->organizer ),
			'short_description' => sanitize_textarea_field( (string) $weticket->shortDescription ),
			'content'           => wp_kses_post( $html ),
			'image_url'         => esc_url_raw( $image ),
			'slug'              => sanitize_title( basename( (string) wp_parse_url( $link, PHP_URL_PATH ) ) ),
		);

		/**
		 * Filters an event read from the feed, before it is saved.
		 *
		 * Return null to skip the event.
		 *
		 * @param array|null       $event Event data.
		 * @param SimpleXMLElement $item  Raw feed item.
		 */
		return apply_filters( 'wtev_feed_event', $event, $item );
	}
}
