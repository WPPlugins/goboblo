=== Goboblo – Table Booking & Restaurant Reservations ===
Contributors: goboblo
Tags: table booking, restaurant reservations, reservation system, restaurant menu, football
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Table reservations on your own site for restaurants, cafés and sports bars. Show your menu and events too. Free up to 25 bookings a month per venue.

== Description ==

Goboblo is a table booking and reservation system for restaurants, cafés and bars. The plugin puts your Goboblo booking box on your WordPress site, so guests book a table online without leaving your page. You can also show your menu and your events, and the matches on your screens if you run a sports bar.

Booking is free up to 25 bookings a month per venue, with no card and no time limit. You need a Goboblo account: [Start free at goboblo.com](https://goboblo.com/).

= Table booking =

Guests choose a day, a time and how many people are coming, and book a table on your page.

* No double bookings: Goboblo stops one table from being booked twice for the same time.
* Guests change or cancel their booking themselves, through a link in their confirmation.
* Full? Guests join your waitlist, if it is open. You can have Goboblo email the next guest in line when someone cancels.
* Confirmations and reminders go out by email.
* To cut no-shows, ask for a card when guests book. Nothing is charged unless the party doesn't show up and didn't cancel. It needs your payouts connected in Goboblo.

= Menu and opening hours =

Show your menu from Goboblo with dishes, drinks and prices, and your opening hours, address and phone number. A Book a table button works on any page.

= Events =

Your events from Goboblo with dates, prices, how many seats are left and a Book button. Show them as posters, a list or a calendar. Each event gets its own page that guests can share.

= Matches for sports bars =

Football and any other sport you show, with teams, kickoff, TV channel, screens and a button to book a table for the match. Show the next match big with a countdown, or your matches and events day by day in a calendar.

= Ready pages =

On the **Goboblo** page in WordPress, click **Make this page** for "Book a table", "Menu", "Matches and events" or "Sports bar page". You get a draft to check before you publish.

= Free to start =

The free plan includes the floor plan, the waitlist, guest profiles, and guests changing or cancelling their own booking. Your guests can always book: the booking box is never switched off. Need more than 25 bookings a month? There is an unlimited plan. [See the prices](https://goboblo.com/en/pricing/).

= Good to know =

* Change your menu, hours, events or matches in Goboblo and your site changes too.
* The booking box looks the way you set it up in Goboblo. The other boxes use your site's own fonts and colors, or the colors of your booking box.
* No ads and no upgrade messages in your WordPress admin.
* Already have Goboblo's code on your site? Keep it. Installing the plugin changes nothing on your pages.

== Installation ==

1. Install and activate the plugin, then open **Goboblo** in the WordPress admin menu.
2. In Goboblo, copy your "Website code" under Settings → "What do your booking box and widgets look like?" ("reservation box" in the USA) → Share. Paste it under **Paste your venue key** and click **Add venue**.
3. Click **Make this page** for "Book a table". Or add the **Goboblo booking** block to a page (`[goboblo]` in the classic editor).

== Frequently Asked Questions ==

= Is it free? =

Yes, up to 25 bookings a month per venue. Above that there is an unlimited plan.

= Do I need a Goboblo account? =

Yes. The plugin shows your Goboblo booking box, and your bookings are kept in your account. The account is free to start.

= Is there a fee per booking or per guest? =

No. Goboblo takes no commission on your own bookings. Some payments through Goboblo have a fee, for example for a paid event. The [prices page](https://goboblo.com/en/pricing/) lists them.

= Will an update delete my bookings? =

No. Bookings and guest details are kept in your Goboblo account, not in WordPress. Updating or removing the plugin never touches them.

= Can guests change or cancel their booking? =

Yes. The link in their confirmation lets them change the time or the number of guests, or cancel. You choose how close to the visit they can do it.

= Does it work with Elementor and the block editor? =

Yes. Every box in the plugin is a block, an Elementor widget and a shortcode. The classic editor and Polylang work too.

= Can I list the matches we show on TV? =

Yes, with the match blocks. Your matches, with table booking for each one, are on the free plan too. On paid plans they come with Gameday, the plan for sports bars.

= Which languages does it speak? =

English, and the translations on translate.wordpress.org for the languages your site uses. A box uses the language you pick on the block. Without one it follows the page, then your booking box in Goboblo, then your venue. At venues in the USA, guests read "reservation" and "game" instead of "booking" and "match".

= Can I show more than one venue? =

Yes. Add each venue on the Goboblo settings page and pick the venue on each block.

= Does it work on a site in more than one language? =

With Polylang, yes. Make the events page in each language and link them as translations. We have not tested WPML.

= Where do the event pages come from? =

From Experiences in Goboblo. Each event gets its own page, for example /events/trivia-night-3f9a2c/. Works with AIOSEO, Yoast and Rank Math.

= Where do I get help? =

Questions about the plugin: ask in the [support forum](https://wordpress.org/support/plugin/goboblo/) on wordpress.org. Questions about your Goboblo account, bookings or invoices: [contact Goboblo](https://goboblo.com/en/contact/).

== Screenshots ==

1. Guests book a table on your own page, on a phone or a computer.
2. Paste your code from Goboblo and click Make this page. Your page is ready as a draft.
3. Your menu from Goboblo, with prices.
4. Your events from Goboblo with dates, prices and a Book button.
5. For sports bars: your matches and events day by day, with a button to book a table.
6. The ready sports bar page, with a big photo and the next match.
7. Add the booking box with a block. The editor shows the real booking box.
8. The same boxes as Elementor widgets.

== External services ==

This plugin connects your site to Goboblo (https://goboblo.com/), the booking service it is made for. You need a Goboblo account. Goboblo's terms of use: https://goboblo.com/en/terms/ and privacy policy: https://goboblo.com/en/privacy/

**api.goboblo.com: your venue's public details**

* What it is for: checking a venue key, and reading the public details the blocks show: the venue's name, language, address, phone number, opening hours and colors, its events (dates, prices, what is left), its matches (teams, kickoff, TV channel, screens, what is left), its menu (dishes, drinks and prices), and whether guests book or request a table.
* What is sent: the venue key; the event's address when one event is shown, the match's id when one match is shown, and the days of a match list; the plugin version and your site's address (in the request's User-Agent). Nothing about your visitors.
* When: when you add a venue or click "Update from Goboblo"; once a day, through WordPress' scheduled tasks, to see whether guests book or request a table; when a page with an events, match, menu or hours block, or an event page, is shown; when the block editor loads the patterns; and when you add the sports bar page to your Elementor templates. Other admin pages never ask. Your site keeps the answer for a short while (about a minute for events and matches, five minutes for the venue) and asks again in the background, so most page views send nothing. Nothing is sent before you add a venue.

**api.goboblo.com: event pictures**

* What it is for: the event's picture, or a poster in your venue's colors when the event has no picture.
* What is sent: your visitor's browser loads the picture from api.goboblo.com and sends the usual browser data (such as IP address and browser).
* When: each time a page with an events block or an event page is viewed.

**book.goboblo.com: the booking box**

* What it is for: the booking box itself, shown in a frame on pages where you add the block or shortcode, and the page a guest comes to when they press Book or "Book a table" on an events, match or table button block.
* What is sent: your visitor's browser loads the box from book.goboblo.com, which receives the usual browser data (such as IP address, browser and the page the box is on). When a guest books, the details they type (such as name, phone number, email, party size and time) go straight to Goboblo. The plugin never sees or stores them.
* When: each time a page with the booking box is viewed.

**Off unless a developer switches them on**

* book.goboblo.com/embed/v1.js: Goboblo's loader that opens Book in place on your page (filter `goboblo_embed_js`). Without it, Book is a normal link to book.goboblo.com.
* app.goboblo.com/connect/wordpress: a "Connect with Goboblo" button (filter `goboblo_connect_enabled`). Pressing it opens Goboblo with your site's address.

**Links only: nothing is loaded and nothing is sent unless someone clicks**

* goboblo.com: the small "Booking by Goboblo" line under the booking box and the events and match boxes. It is off until you switch it on in the Goboblo settings. The link carries `utm_source=wordpress`, so Goboblo can see that the visit came from the plugin.
* Google Maps (www.google.com/maps): the venue's address links to a map search. Google's terms: https://policies.google.com/terms and privacy policy: https://policies.google.com/privacy

== Licenses and source code ==

* The plugin's code is licensed under the GPLv2 or later.
* The photos in assets/lyktan/ are Goboblo's own, made for Goboblo's demo sites (the sports bar photos with an image generator), and are released with this plugin under the GPLv2 or later.
* The sports bar page uses the font Libre Caslon Display (Copyright 2012 The Libre Caslon Display Authors), licensed under the SIL Open Font License, Version 1.1. The license is in assets/lyktan/OFL-libre-caslon.txt.
* The block editor scripts in build/ are built from their source in blocks/, which comes with the plugin, with @wordpress/scripts 37: `wp-scripts build --webpack-src-dir=blocks --output-path=build`.

== Changelog ==

= 0.1.1 =
* Fixes from the plugin review: safer forms and output, and translations now come from translate.wordpress.org.

= 0.1.0 =
* First version.
