=== WeTicket Events ===
Contributors: weticketapp
Tags: events, tickets, agenda, ticketing, event calendar
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your WeTicket events on your WordPress site. Paste your feed URL once and your agenda stays up to date automatically.

== Description ==

WeTicket Events brings the events from your WeTicket ticket shop to your WordPress site. You set it up once; after that, every event you publish or change in WeTicket appears on your site by itself.

**How it works**

1. In WeTicket, go to Organisation > Settings > Integrations and copy your feed URL.
2. In WordPress, go to Settings > WeTicket Events and paste it.
3. Add `[weticket_events]` to any page.

**What you get**

* An Events section in WordPress with all your upcoming WeTicket events: title, text, date and time, location, cover image and ticket link.
* Automatic sync every hour, twice a day or once a day, plus a Sync now button.
* Cover images are added to your media library, so they load from your own site.
* Events that are no longer in your WeTicket feed are set to draft, never deleted.
* Your own labels (for example a series or a genre) to group events. Labels stay in place when events sync.
* A ready-made agenda grid through the `[weticket_events]` shortcode. It works in the block editor, Elementor, Divi and other page builders.
* Full control for developers: Events are a normal post type with all event data in custom fields, so you can use them in an Elementor Loop Grid, a query block or your own templates.

**Shortcode options**

* `limit="6"`: number of events (default 12, -1 for all)
* `columns="2"`: 1 to 4 columns (default 3)
* `label="jazz"`: only events with this label; separate several with commas
* `button="Buy tickets"`: text on the ticket button
* `excerpt="no"`: hide the short description
* `show_past="yes"`: include events that have ended
* `order="desc"`: latest first

Example: `[weticket_events limit="4" columns="2" label="jazz"]`

**Custom fields**

Each event stores these fields, for use in page builders and templates:

* `wtev_start` and `wtev_end`: start and end in UTC, in the same format WordPress uses (for example 2026-12-17 19:00:00)
* `wtev_location`: venue and room
* `wtev_organiser`: organiser name
* `wtev_short_description`: short description
* `wtev_tickets_url`: link to the ticket shop
* `wtev_image_url`: cover image URL in WeTicket
* `wtev_guid`: WeTicket event ID

In PHP, `wtev_get_event( $post_id )` returns all of this as an array, including the start and end as timestamps.

**About WeTicket**

WeTicket is a ticketing platform for event organisers in Europe. You need a WeTicket account to use this plugin. Learn more at [weticket.com](https://www.weticket.com).

== External services ==

This plugin connects to WeTicket to read your public events.

* **WeTicket events feed** (api.weticket.io): on every sync, the plugin requests your organisation's public events feed from the URL you entered in the settings. The request sends no personal data; WeTicket receives your site's address in the user agent. This only happens after you have entered a feed URL.
* **WeTicket image storage** (weticket.ams3.digitaloceanspaces.com): cover images are downloaded from WeTicket's image storage into your media library when an event is new or its image has changed.

The service is provided by WeTicket B.V. [Terms of service](https://www.weticket.com/docs/terms), [privacy policy](https://www.weticket.com/docs/privacy).

== Installation ==

1. Install and activate the plugin through the Plugins screen in WordPress.
2. Go to Settings > WeTicket Events.
3. Paste the feed URL from WeTicket (Organisation > Settings > Integrations) and save. The first sync starts straight away.
4. Add `[weticket_events]` to the page where your agenda should appear.

== Frequently Asked Questions ==

= Where do I find my feed URL? =

In WeTicket, go to Organisation > Settings > Integrations and copy the feed URL. It looks like `https://api.weticket.io/storefront/organizations/…/events.xml`. Pasting only your organisation ID works too.

= Can I edit events in WordPress? =

Edit your events in WeTicket. The next sync copies the changes to WordPress and overwrites changes made to the event in WordPress. Labels and the publish status you set in WordPress stay as they are.

= What happens to past events? =

When an event leaves the WeTicket feed, the plugin sets it to draft. It is never deleted, so you can publish it again yourself if you want to keep it online.

= How do I hide one event from my site? =

Set it to draft in WordPress. The plugin leaves events you set to draft yourself alone.

= Can I use my own design? =

Yes. Use the Events post type in your page builder's loop or query, or filter the card HTML with `wtev_event_card_html`. The shortcode's styles follow your theme's fonts and colours; set `--wtev-button-background` and `--wtev-button-color` in your theme's CSS to change the button.

= Does sync rely on WP-Cron? =

Yes. On sites with very little traffic, WP-Cron may run late. Use Sync now, or set up a real cron job for WP-Cron.

== Changelog ==

= 1.0.0 =
* First release.
