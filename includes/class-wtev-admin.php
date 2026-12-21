<?php
/**
 * Settings page and manual sync.
 *
 * @package WeTicket_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class WTEV_Admin {

	const PAGE = 'weticket-events';

	/**
	 * Hooks into WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_wtev_sync_now', array( __CLASS__, 'handle_sync_now' ) );
		add_action( 'update_option_wtev_settings', array( __CLASS__, 'settings_saved' ), 10, 2 );
		add_action( 'add_option_wtev_settings', array( __CLASS__, 'settings_added' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( WTEV_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds Settings > WeTicket Events.
	 */
	public static function add_page() {
		add_options_page(
			__( 'WeTicket Events', 'weticket-events' ),
			__( 'WeTicket Events', 'weticket-events' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'weticket-events' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Registers the setting and its fields.
	 */
	public static function register_settings() {
		register_setting(
			'wtev_settings_group',
			'wtev_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);

		add_settings_section( 'wtev_main', '', '__return_false', self::PAGE );

		add_settings_field( 'wtev_feed_url', __( 'Feed URL', 'weticket-events' ), array( __CLASS__, 'field_feed_url' ), self::PAGE, 'wtev_main', array( 'label_for' => 'wtev_feed_url' ) );
		add_settings_field( 'wtev_link_target', __( 'Event links go to', 'weticket-events' ), array( __CLASS__, 'field_link_target' ), self::PAGE, 'wtev_main' );
		add_settings_field( 'wtev_interval', __( 'Sync', 'weticket-events' ), array( __CLASS__, 'field_interval' ), self::PAGE, 'wtev_main', array( 'label_for' => 'wtev_interval' ) );
		add_settings_field( 'wtev_show_details', __( 'Event pages', 'weticket-events' ), array( __CLASS__, 'field_show_details' ), self::PAGE, 'wtev_main' );
	}

	/**
	 * Cleans the submitted settings.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = wtev_get_settings();
		$clean   = array();

		$raw_url = isset( $input['feed_url'] ) ? sanitize_text_field( wp_unslash( $input['feed_url'] ) ) : '';
		$url     = wtev_normalise_feed_url( $raw_url );
		if ( '' !== $raw_url && '' === $url ) {
			add_settings_error(
				'wtev_settings',
				'wtev_invalid_url',
				__( 'That is not a WeTicket feed URL. Copy it from WeTicket under Organisation > Settings > Integrations. It looks like https://api.weticket.io/storefront/organizations/…/events.xml', 'weticket-events' )
			);
			$url = $current['feed_url'];
		}
		$clean['feed_url'] = $url;

		$clean['link_target'] = ( isset( $input['link_target'] ) && 'page' === $input['link_target'] ) ? 'page' : 'tickets';

		$intervals         = array( 'hourly', 'twicedaily', 'daily' );
		$clean['interval'] = ( isset( $input['interval'] ) && in_array( $input['interval'], $intervals, true ) ) ? $input['interval'] : 'hourly';

		$clean['show_details'] = ! empty( $input['show_details'] );

		return $clean;
	}

	/**
	 * Reschedules and syncs right after the settings were saved for the first time.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 */
	public static function settings_added( $option, $value ) {
		self::settings_saved( array(), $value );
	}

	/**
	 * Reschedules and, when the feed changed, syncs right away.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $value     New value.
	 */
	public static function settings_saved( $old_value, $value ) {
		$old_value = is_array( $old_value ) ? $old_value : array();
		$value     = is_array( $value ) ? $value : array();

		WTEV_Sync::schedule();

		$old_url = isset( $old_value['feed_url'] ) ? $old_value['feed_url'] : '';
		$new_url = isset( $value['feed_url'] ) ? $value['feed_url'] : '';
		if ( '' !== $new_url && $old_url !== $new_url ) {
			WTEV_Sync::run();
		}

		// Single event URLs depend on the post type, which may be new.
		flush_rewrite_rules();
	}

	/**
	 * Feed URL field.
	 */
	public static function field_feed_url() {
		$value = wtev_get_setting( 'feed_url' );
		?>
		<input type="url" class="large-text code" id="wtev_feed_url" name="wtev_settings[feed_url]" value="<?php echo esc_attr( $value ); ?>" placeholder="https://api.weticket.io/storefront/organizations/…/events.xml">
		<p class="description"><?php esc_html_e( 'In WeTicket, go to Organisation > Settings > Integrations and copy the feed URL.', 'weticket-events' ); ?></p>
		<?php
	}

	/**
	 * Link target field.
	 */
	public static function field_link_target() {
		$value = wtev_get_setting( 'link_target' );
		?>
		<fieldset>
			<label><input type="radio" name="wtev_settings[link_target]" value="tickets" <?php checked( 'tickets', $value ); ?>> <?php esc_html_e( 'The ticket shop on WeTicket', 'weticket-events' ); ?></label><br>
			<label><input type="radio" name="wtev_settings[link_target]" value="page" <?php checked( 'page', $value ); ?>> <?php esc_html_e( 'The event page on this site', 'weticket-events' ); ?></label>
		</fieldset>
		<?php
	}

	/**
	 * Sync interval field.
	 */
	public static function field_interval() {
		$value   = wtev_get_setting( 'interval' );
		$options = array(
			'hourly'     => __( 'Every hour', 'weticket-events' ),
			'twicedaily' => __( 'Twice a day', 'weticket-events' ),
			'daily'      => __( 'Once a day', 'weticket-events' ),
		);
		?>
		<select id="wtev_interval" name="wtev_settings[interval]">
			<?php foreach ( $options as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Event details field.
	 */
	public static function field_show_details() {
		?>
		<label><input type="checkbox" name="wtev_settings[show_details]" value="1" <?php checked( (bool) wtev_get_setting( 'show_details' ) ); ?>> <?php esc_html_e( 'Show date, location and a ticket button above the text', 'weticket-events' ); ?></label>
		<?php
	}

	/**
	 * Renders the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$status = WTEV_Sync::get_status();
		$next   = wp_next_scheduled( WTEV_CRON_HOOK );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WeTicket Events', 'weticket-events' ); ?></h1>
			<p><?php esc_html_e( 'Your WeTicket events appear on this site as Events and stay up to date automatically. Show them with the [weticket_events] shortcode, or build your own layout with the Events post type.', 'weticket-events' ); ?></p>

			<?php self::render_sync_notice(); ?>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'wtev_settings_group' );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>

			<h2><?php esc_html_e( 'Status', 'weticket-events' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Last sync', 'weticket-events' ); ?></th>
					<td>
						<?php
						if ( empty( $status['time'] ) ) {
							esc_html_e( 'Not yet', 'weticket-events' );
						} else {
							echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $status['time'] ) );
							echo '<br>';
							echo esc_html( self::describe_result( $status ) );
						}
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Next sync', 'weticket-events' ); ?></th>
					<td><?php echo $next ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) ) : esc_html__( 'Not scheduled', 'weticket-events' ); ?></td>
				</tr>
			</table>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="wtev_sync_now">
				<?php wp_nonce_field( 'wtev_sync_now' ); ?>
				<?php submit_button( __( 'Sync now', 'weticket-events' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Showing events', 'weticket-events' ); ?></h2>
			<p><?php esc_html_e( 'Add the shortcode to any page, post or page builder:', 'weticket-events' ); ?></p>
			<p><code>[weticket_events]</code></p>
			<p><?php esc_html_e( 'Options:', 'weticket-events' ); ?></p>
			<ul class="ul-disc">
				<li><code>limit="6"</code> <?php esc_html_e( 'number of events (default 12, -1 for all)', 'weticket-events' ); ?></li>
				<li><code>columns="2"</code> <?php esc_html_e( '1 to 4 columns (default 3)', 'weticket-events' ); ?></li>
				<li><code>label="jazz"</code> <?php esc_html_e( 'only events with this label; separate several with commas', 'weticket-events' ); ?></li>
				<li><code>button="Buy tickets"</code> <?php esc_html_e( 'text on the ticket button', 'weticket-events' ); ?></li>
				<li><code>excerpt="no"</code> <?php esc_html_e( 'hide the short description', 'weticket-events' ); ?></li>
				<li><code>show_past="yes"</code> <?php esc_html_e( 'include events that have ended', 'weticket-events' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Shows the result of a manual sync, after the redirect.
	 */
	private static function render_sync_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $_GET['wtev_synced'] ) ) {
			return;
		}

		$status = WTEV_Sync::get_status();
		$class  = empty( $status['error'] ) ? 'notice-success' : 'notice-error';
		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( self::describe_result( $status ) )
		);
	}

	/**
	 * Describes a sync result in one sentence.
	 *
	 * @param array $status Sync result.
	 * @return string
	 */
	private static function describe_result( array $status ) {
		if ( ! empty( $status['error'] ) ) {
			return $status['error'];
		}

		return sprintf(
			/* translators: 1: events in the feed, 2: new events, 3: updated events, 4: events set to draft, 5: images downloaded. */
			__( '%1$d events in the feed: %2$d new, %3$d updated, %4$d set to draft, %5$d images downloaded.', 'weticket-events' ),
			isset( $status['found'] ) ? (int) $status['found'] : 0,
			isset( $status['created'] ) ? (int) $status['created'] : 0,
			isset( $status['updated'] ) ? (int) $status['updated'] : 0,
			isset( $status['unpublished'] ) ? (int) $status['unpublished'] : 0,
			isset( $status['images'] ) ? (int) $status['images'] : 0
		);
	}

	/**
	 * Handles the Sync now button.
	 */
	public static function handle_sync_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'weticket-events' ) );
		}
		check_admin_referer( 'wtev_sync_now' );

		WTEV_Sync::run();

		wp_safe_redirect( add_query_arg( 'wtev_synced', '1', admin_url( 'options-general.php?page=' . self::PAGE ) ) );
		exit;
	}
}
