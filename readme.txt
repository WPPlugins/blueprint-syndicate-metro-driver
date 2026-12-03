=== Metro Driver - Delivery Driver & Dispatch Manager ===
Contributors: coellojoseph
Tags: delivery drivers, local delivery, delivery tracking, order tracking, woocommerce
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Delivery drivers for WooCommerce: assign orders, mark out for delivery and delivered, and give customers an order tracking page.

== Description ==

Metro Driver runs your own delivery drivers from WooCommerce. Dispatch assigns orders to a driver, the driver marks them out for delivery and delivered (or not delivered, with a reason) from a web page on any phone, and the customer follows the order on a tracking page.

It is for stores that deliver with their own people: grocers, restaurants, florists, bakeries, pharmacies and any shop doing local delivery in its own area. It does not book couriers and it does not print carrier labels.

= What it does =

* As many drivers and orders as you have, with no limits and no account to create
* Assign an order to a driver from the order screen, or several at once from the orders list
* Three order statuses added to WooCommerce: Driver assigned, Out for delivery and Failed delivery
* Driver web page that works in any phone browser: the driver's orders, the address, the amount to collect, a button that opens Google Maps or Waze, and call or text the customer
* Delivered or not delivered with a reason from your own list (up to 5 reasons) and a note, saved in the order notes
* Customer tracking page with the delivery steps, how many stops come first, the driver's first name and an approximate driver position, never the exact spot
* Emails to the customer when the order is out for delivery and when the driver sets off, and an email to the store when a delivery fails. They are standard WooCommerce emails you can edit under WooCommerce > Settings > Emails
* Your store name, logo and colours on the driver and tracking pages
* Driver page in English, Spanish, Chinese, Hindi, Arabic and Russian
* Moves your data over from Local Delivery Drivers for WooCommerce
* Works with High-Performance Order Storage

= How it works =

1. Create each driver as a WordPress user and add them on Delivery Drivers > Metro Driver settings > Drivers list.
2. An order comes in. Pick the driver in the Driver box on the order screen and save.
3. The driver signs in on the driver page, taps Out for delivery, then Delivered or Not delivered at the door.
4. The customer gets an email with a link to the tracking page.

= Need more? =

Metro Driver Pro is a separate add-on that runs next to this plugin and uses the same data. It adds:

* Phone app for drivers (iPhone and Android) with live GPS
* Route planning and delivery time estimates
* Time clock, schedule and payroll
* Cash turn-in and cash count
* Customer text messages through your own SMS account
* Owner AI tools

This plugin contains no locked Pro code, no licence check and no usage limits: everything in it works on its own. Pro is a separate add-on. Pro costs $29 a month, $249 a year, $599 for 3 years or $999 lifetime, per store. [See Metro Driver Pro](https://blueprintsyndicate.com/agent/metro-driver-pro/?utm_source=wordpress.org&utm_medium=plugin-listing&utm_campaign=metro-driver-free)

== Installation ==

1. Install and activate WooCommerce.
2. Upload the `blueprint-syndicate-metro-driver` folder to `/wp-content/plugins/`, or install it from Plugins > Add New Plugin.
3. Activate Metro Driver. It creates a Driver portal page and an Order tracking page.
4. Create each driver under Users, then add them on Delivery Drivers > Metro Driver settings > Drivers list.
5. Optional: add your own Google Maps keys on Delivery Drivers > Metro Driver settings > Google API keys for the maps.

== Frequently Asked Questions ==

= How many drivers and orders can I have? =

As many as you need. Metro Driver has no limit on drivers or orders and needs no account or key. Switching a driver off keeps the driver's user account and delivery history.

= Do drivers need to install an app? =

No. In the free version drivers sign in on the driver web page in their phone browser. The phone app is part of Metro Driver Pro.

= How does a driver get an order? =

Dispatch picks the driver in the Driver box on the order screen, or uses the Assign to bulk action on the orders list. The order moves to the Driver assigned status and shows on that driver's page.

= What does the customer see? =

An email with a link to the tracking page. The page shows the delivery steps from Order received to Delivered, how many stops the driver has before theirs, and the driver's first name. While the order is out, it shows an approximate driver position, never the exact spot.

= Can I change the reasons for a delivery that did not happen? =

Yes. Delivery Drivers > Metro Driver settings > Drivers has a list of up to 5 reasons. It starts with No answer, Wrong address and Customer refused. The reason and the driver's note go into the order notes.

= Does it need a Google Maps key? =

Only for maps. Assigning, the driver page, the tracking steps and the emails work without one. Each store uses its own key, so Google bills you directly and nothing goes through us.

= Does it plan routes or show delivery times? =

Route planning and delivery time estimates are in Metro Driver Pro.

= What happens to my data if I switch between free and Pro, or delete the plugin? =

Nothing is deleted. Metro Driver Pro is an add-on: turning it off or letting its licence end switches the Pro features off and this plugin keeps working. Data only Pro uses is kept and comes back when Pro is active again. Deleting the plugin keeps your delivery records unless you tick the delete option on Delivery Drivers > Metro Driver settings > Modules first.

== Screenshots ==

1. Assign an order to a driver in the Driver box on the WooCommerce order screen.
2. Drivers list: add a user as a driver or switch one off.
3. The driver web page on a phone: the orders that are out for delivery, with the amount to collect.
4. The driver marks an order not delivered, picks a reason and adds a note.
5. The customer tracking page: delivery steps, stops before yours and the driver's first name.
6. General settings: order statuses, page addresses, dispatch phone and your colours.

== External services ==

Metro Driver contacts no outside service until you add your own keys.

= Google Maps Platform =

Used only when you save your own Google keys on Delivery Drivers > Metro Driver settings > Google API keys.

* Geocoding API (maps.googleapis.com): the store's server sends the delivery address of an order to get its map position, and a rounded driver position to get an area name for the tracking page. The Test key button sends your store address once to check the key.
* Maps JavaScript API (maps.googleapis.com): loaded in the browser of the driver or the customer to draw the map. Google receives the browser key, the visitor's IP address and the map position shown.

[Google Maps Platform terms](https://cloud.google.com/maps-platform/terms), [Google privacy policy](https://policies.google.com/privacy).

= Navigation links =

The driver page has a button that opens Google Maps (google.com/maps) or Waze (waze.com) with the delivery address. Nothing is sent until the driver taps it. [Waze terms](https://www.waze.com/legal/tos), [Waze privacy policy](https://www.waze.com/legal/privacy).

== Privacy ==

* The driver web page asks the driver's browser for its location while the driver has orders assigned or out for delivery. Positions are stored on your own site and deleted after 30 days by default (you can change the number of days).
* Customers only ever see a rounded, approximate driver position.
* The tracking page loads no analytics or advertising scripts.
* Driver location data is covered by the WordPress personal data export and erase tools.
* Nothing is sent to the plugin author.

== Source code ==

Every file in this plugin is the human-readable source. The JavaScript in public/js and the CSS in public/css are hand-written and loaded as they are: there is no build step, no bundler and no minified or compiled file. There are no third-party libraries.

== Changelog ==

= 1.1.7 =
* New name: Metro Driver - Delivery Driver & Dispatch Manager. Nothing else changes: same slug, settings and data.

= 1.1.6 =
* The driver page's reset password form now checks a new password the same way the WordPress reset form does: dispatch logins need a strong password there too, and password rules from other plugins apply.

= 1.1.5 =
* Without WooCommerce the delivery features stay off: the tracking page, the driver page and the delivery REST routes answer "Metro Driver needs WooCommerce" instead of failing.
* Rolling back a data migration only undoes what the migration wrote. Settings the site already had are never deleted, and settings the migration overwrote get their old value back.
* The key test and page transition scripts are written out in readable form.

= 1.1.4 =
* Name is now Blueprint Syndicate Metro Driver.
* The driver page script and the Google key test script are loaded as files instead of inline script tags.
* Nonce values are sanitized before they are checked.

= 1.1.3 =
* New Get Pro tab: what Metro Driver Pro adds, the four plans with buttons that go straight to checkout, and how to install Pro after buying.
* Get Pro link on the Plugins screen; the "With Pro" lines and the settings box open the Get Pro tab.

= 1.1.2 =
* Dispatch alerts no longer show inside the plugin details popup.

= 1.1.1 =
* A deleted or trashed order no longer stays in a driver's order counts.

= 1.1.0 =
* No limits: any number of drivers and orders.
* Add-on hooks so Metro Driver Pro runs as a separate add-on next to this plugin.

= 1.0.0 =
* First public release.
