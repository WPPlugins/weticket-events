<?php
/**
 * Front-end output: the [weticket_events] shortcode and event details on
 * single event pages.
 *
 * @package WeTicket_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders events on the site.
 */
class WTEV_Display {

	/**
	 * Hooks into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'weticket_events', array( __CLASS__, 'shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'single_details' ) );
	}

	/**
	 * Registers the stylesheet. It is only loaded on pages that show events.
	 */
	public static function register_assets() {
		wp_register_style( 'weticket-events', WTEV_URL . 'assets/weticket-events.css', array(), WTEV_VERSION );
	}

	/**
	 * Renders the [weticket_events] shortcode.
	 *
	 * Attributes:
	 * - limit:     number of events (default 12, -1 for all)
	 * - label:     only events with this label (slug or name, comma separated)
	 * - columns:   1 to 4 (default 3)
	 * - show_past: "yes" to include events that have ended (default "no")
	 * - order:     "asc" (soonest first, default) or "desc"
	 * - button:    button text (default "Tickets")
	 * - excerpt:   "no" to hide the short description
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit'     => 12,
				'label'     => '',
				'columns'   => 3,
				'show_past' => 'no',
				'order'     => 'asc',
				'button'    => __( 'Tickets', 'weticket-events' ),
				'excerpt'   => 'yes',
			),
			$atts,
			'weticket_events'
		);

		$args = array(
			'post_type'           => WTEV_POST_TYPE,
			'post_status'         => 'publish',
			'posts_per_page'      => max( -1, (int) $atts['limit'] ),
			'meta_key'            => 'wtev_start', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'             => 'meta_value',
			'order'               => 'desc' === strtolower( $atts['order'] ) ? 'DESC' : 'ASC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);

		if ( 'yes' !== strtolower( $atts['show_past'] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => 'wtev_end',
					'value'   => gmdate( 'Y-m-d H:i:s' ),
					'compare' => '>=',
				),
				array(
					'relation' => 'AND',
					array(
						'key'   => 'wtev_end',
						'value' => '',
					),
					array(
						'key'     => 'wtev_start',
						'value'   => gmdate( 'Y-m-d H:i:s' ),
						'compare' => '>=',
					),
				),
			);
		}

		if ( '' !== trim( $atts['label'] ) ) {
			$labels = array_filter( array_map( 'trim', explode( ',', $atts['label'] ) ) );
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args['tax_query'] = array(
				'relation' => 'OR',
				array(
					'taxonomy' => WTEV_TAXONOMY,
					'field'    => 'slug',
					'terms'    => array_map( 'sanitize_title', $labels ),
				),
				array(
					'taxonomy' => WTEV_TAXONOMY,
					'field'    => 'name',
					'terms'    => $labels,
				),
			);
		}

		/**
		 * Filters the query arguments of the [weticket_events] shortcode.
		 *
		 * @param array $args Query arguments.
		 * @param array $atts Shortcode attributes.
		 */
		$query = new WP_Query( apply_filters( 'wtev_shortcode_query_args', $args, $atts ) );

		wp_enqueue_style( 'weticket-events' );

		if ( ! $query->have_posts() ) {
			return '<p class="wtev-empty">' . esc_html__( 'There are no upcoming events at the moment.', 'weticket-events' ) . '</p>';
		}

		$columns = min( 4, max( 1, (int) $atts['columns'] ) );

		$html = '<div class="wtev-events wtev-columns-' . esc_attr( (string) $columns ) . '">';
		foreach ( $query->posts as $post ) {
			$html .= self::render_card( wtev_get_event( $post ), $atts );
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Renders one event card.
	 *
	 * @param array|null $event Event data.
	 * @param array      $atts  Shortcode attributes.
	 * @return string
	 */
	private static function render_card( $event, array $atts ) {
		if ( ! $event ) {
			return '';
		}

		$link     = wtev_get_event_link( $event );
		$external = $link === $event['tickets_url'];
		$target   = $external ? ' target="_blank" rel="noopener"' : '';

		$image = get_the_post_thumbnail( $event['id'], 'medium_large', array( 'class' => 'wtev-image' ) );
		if ( '' === $image && '' !== $event['image_url'] ) {
			$image = '<img class="wtev-image" src="' . esc_url( $event['image_url'] ) . '" alt="" loading="lazy">';
		}

		ob_start();
		?>
		<article class="wtev-event">
			<?php if ( $image ) : ?>
				<a class="wtev-image-link" href="<?php echo esc_url( $link ); ?>"<?php echo $target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?> tabindex="-1" aria-hidden="true"><?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values. ?></a>
			<?php endif; ?>
			<div class="wtev-body">
				<p class="wtev-date"><?php echo esc_html( wtev_format_event_date( $event ) ); ?></p>
				<h3 class="wtev-title"><a href="<?php echo esc_url( $link ); ?>"<?php echo $target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>><?php echo esc_html( $event['title'] ); ?></a></h3>
				<?php if ( '' !== $event['location'] ) : ?>
					<p class="wtev-location"><?php echo esc_html( $event['location'] ); ?></p>
				<?php endif; ?>
				<?php if ( 'no' !== strtolower( $atts['excerpt'] ) && '' !== $event['short_description'] ) : ?>
					<p class="wtev-excerpt"><?php echo esc_html( $event['short_description'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $event['tickets_url'] ) : ?>
					<a class="wtev-button" href="<?php echo esc_url( $event['tickets_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $atts['button'] ); ?></a>
				<?php endif; ?>
			</div>
		</article>
		<?php
		/**
		 * Filters the HTML of one event card.
		 *
		 * @param string $html  Card HTML.
		 * @param array  $event Event data.
		 * @param array  $atts  Shortcode attributes.
		 */
		return (string) apply_filters( 'wtev_event_card_html', (string) ob_get_clean(), $event, $atts );
	}

	/**
	 * Adds the date, location and ticket button above the text of a single
	 * event page, unless turned off in the settings.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function single_details( $content ) {
		if ( ! is_singular( WTEV_POST_TYPE ) || ! in_the_loop() || ! is_main_query() || ! wtev_get_setting( 'show_details' ) ) {
			return $content;
		}

		$event = wtev_get_event();
		if ( ! $event ) {
			return $content;
		}

		wp_enqueue_style( 'weticket-events' );

		$details  = '<div class="wtev-details">';
		$details .= '<p class="wtev-date">' . esc_html( wtev_format_event_date( $event ) ) . '</p>';
		if ( '' !== $event['location'] ) {
			$details .= '<p class="wtev-location">' . esc_html( $event['location'] ) . '</p>';
		}
		if ( '' !== $event['tickets_url'] ) {
			$details .= '<a class="wtev-button" href="' . esc_url( $event['tickets_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Tickets', 'weticket-events' ) . '</a>';
		}
		$details .= '</div>';

		return $details . $content;
	}
}
