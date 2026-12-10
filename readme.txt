=== iJewel3D ===
Contributors: ijewel3d
Tags: 3d, jewelry, product configurator, 3d viewer, woocommerce
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.3
WC requires at least: 10.0
WC tested up to: 11.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your jewelry in 3D on WooCommerce. Shoppers turn the ring, switch the metal, or design their own ring and buy it.

== Description ==

A photo shows a ring from one side. With iJewel3D, shoppers can turn it around, zoom in on the stone and see it in the metal they want, right on your product page.

They can also design their own ring, see the price change with each choice, and add it to the cart.

You set it up in WooCommerce. No code, and no changes to your theme.

[See the step-by-step guide, with a 2-minute video](https://ijewel3d.com/docs/share/stores/woocommerce-plugin.html)

= Show your products in 3D =

Open a product, choose its 3D design from your iJewel account, and save. A "3D" button appears on the product photo. When a shopper switches from yellow gold to rose gold, the ring in 3D turns rose gold too.

Have a lot of products? Select them in your product list, and the plugin suggests a matching design for each one it recognizes. You check the list and save.

= Sell rings your customers design themselves =

Build a ring configurator in iJewel, then add it to your store with one click. Shoppers choose options such as the setting, the stone and the metal, and watch the ring and its price change.

You set the prices in iJewel. The price always comes from iJewel, never from the shopper's browser.

Each order lists every choice the customer made, with a link that opens that exact ring in 3D. You know exactly what to make.

= Let shoppers try it on =

If a design has Try-On set up in iJewel, shoppers can use their camera to see the ring on their own hand.

= Fits the store you have =

* Works with block themes and classic themes.
* Works with both the block and the classic cart and checkout.
* On phones, the 3D of a product opens full screen.
* Works with WPML and Polylang if you sell in more than one language.
* Supports WooCommerce's High-Performance Order Storage (HPOS).

= What you need =

* A WooCommerce store on https.
* An iJewel account with your 3D designs in it. You can create one at [ijewel3d.com](https://ijewel3d.com) and see the plans on the [pricing page](https://ijewel3d.com/pricing/).

== External services ==

The 3D, the configurators and their prices come from [iJewel](https://ijewel3d.com), a service run by iJewel3D. The plugin connects to it at these moments:

* **When you sign in.** Your iJewel email and password are sent to iJewel (https://drive-weur-1.app.ijewel3d.com, or your company's own iJewel server). The password is not saved. Your browser stays signed in until you sign out. Your site's address is added to the domains in your iJewel account, so that prices work on your store.
* **When you manage products.** The plugin loads your iJewel folders, designs and configurators, and the details of the ones you use: name, picture, 3D file, materials and starting price.
* **When a shopper uses a ring configurator.** Your store reads the configurator from iJewel and sends the shopper's choices, such as the metal and the stone, to https://configurator.apps.ijewel.info to get the price. This happens with each choice and when the ring is added to the cart, and again in the cart and at checkout if the price is more than a minute old. The shopper's name, email and address are not sent.
* **When a shopper sees the 3D.** The shopper's browser loads the 3D from https://ijewel3d.com, in a frame on your product page. A configurator loads with the page. On other products, the 3D loads when the shopper opens it. On desktop it can also load by itself after the page, if "Load in the background" or "Show the 3D first" is on in the settings.

[Terms of service](https://ijewel3d.com/terms/) and [privacy policy](https://ijewel3d.com/privacy-policy/).

== Installation ==

1. In WordPress, go to Plugins › Add Plugin and search for "iJewel3D". Install it and activate it.
2. Go to Products › iJewel 3D and sign in with your iJewel email and password.
3. Open a product and go to its iJewel 3D tab. Select "Choose a design", pick one, and update the product.

Your product now has a "3D" button on its photo.

To sell a ring configurator, publish it in iJewel and share it as "Anyone with the link". Then go to Products › iJewel 3D and select "Add to store". It is saved as a draft, so you can check it before you publish it.

== Frequently Asked Questions ==

= I signed up to iJewel with Google. How do I sign in here? =

The plugin needs a password. Select "Forgot password?" on the iJewel sign-in page to set one, then use it with your email.

= Will the 3D slow down my product pages? =

The photo loads first, as it does now. On phones, the 3D of a product loads only when the shopper taps "3D". On desktop, it loads after the page has finished. Turn off "Load in the background" and "Show the 3D first" to load it only on a click. A ring configurator is different: it takes the place of the photo, so it loads with the page.

= Where do I set the price of a ring configurator? =

In iJewel, in the configurator's price list. When you change it, publish the configurator again and your store uses the new prices.

= The 3D does not change when a shopper picks another metal. =

Open the product's iJewel 3D tab and check that each metal is matched to a material. If there are no materials to choose from, add material variations to the design in iJewel first.

= A ring says "This item cannot be ordered online right now". =

In iJewel, check that the configurator is published and shared as "Anyone with the link". Then check it under Products › iJewel 3D in WordPress.

= Can I use it in more than one language? =

Yes. You can translate the plugin like any other (its text domain is ijewel3d), and it works with WPML and Polylang:

* A translated product shows the same 3D as the original, so you set it up once.
* Open the configurator product once in your store. Its steps and options are then ready to translate in WPML › String Translation (domain "iJewel configurator") or in Polylang under Languages › Translations (group "iJewel configurator").
* If the configurator already has the shopper's language in iJewel, that translation is used.

This works when the configurator has the look "Your theme's style". The look "iJewel configurator" stays in the configurator's own language. Developers can also change the names with the `ijewel3d_label` filter.

= Where can I get help? =

Start with the [guide](https://ijewel3d.com/docs/share/stores/woocommerce-plugin.html). If you are still stuck, [contact us](https://ijewel3d.com/docs/help/contact.html).

== Screenshots ==

1. Customers design their own ring and see the price right away.
2. Pick rose gold, and the ring in 3D turns rose gold.
3. The cart shows every choice.
4. The order tells you exactly what to make, with a link to the ring in 3D.
5. Choose a design for a product and match its metals.
6. All your 3D products in one list.

== Changelog ==

= 1.0.3 =
* New: a large "Try it on your hand" button for products whose design has Try-On. It is off until you turn it on in the settings.
* The Try-On button can now be translated, like the rest of the plugin.

= 1.0.2 =
* New: shoppers can use Try-On in the 3D.
* New: show the 3D first, in place of the photo, once it has loaded (desktop).
* New: set the height of a ring configurator, with a separate height for phones.
* New: translate a configurator's steps and options with WPML or Polylang.
* Fixed: some themes, such as Uncode, showed two prices on a configurator product.
* Fixed: the "Add to cart" button moved when a shopper picked an option.

= 1.0.1 =
* Fixed: ring configurators now work with themes that use their own product gallery or their own "Add to cart", such as Uncode.
* If a theme hides the 3D of a configurator, the product page now says so.
* For developers: the `ijewel3d_label` filter changes the names of steps and options.

= 1.0.0 =
* First release.
