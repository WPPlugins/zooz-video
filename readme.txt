=== ZooZ – product video ads for WooCommerce ===
Contributors: zoozvideo
Tags: woocommerce, video, ads, product video, marketing
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 7.9
WC tested up to: 11.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create a short video ad from a WooCommerce product with one click. The product's photos and description are turned into a video by ZooZ.

== Description ==

ZooZ makes short video ads from a product's photos and description. This plugin adds a **Create video** button to the product screen and a **Create video** link to the product list. One click sends that single product to ZooZ and opens ZooZ in a new browser tab, where you sign in or sign up and continue. A **ZooZ video** item in the admin menu explains the steps.

* Works with simple and variable products, drafts included.
* Nothing is sent until you click. No telemetry, no remote scripts or images, nothing stored in your WordPress database.
* Needs WooCommerce and a site served over https.

Video creation, pricing and your videos live on [zooz.cz](https://zooz.cz).

== External services ==

This plugin connects to ZooZ, a third-party service operated at [zooz.cz](https://zooz.cz), to make the video.

**What is sent and when.** Only when you click **Create video** on a product, the plugin sends that one product to `https://zooz.cz/api/integrations/woocommerce/handoff`:

* Site: address, name, locale and currency.
* The language of your WordPress account, so ZooZ opens in the same language.
* Product: id, name, short description and description (plain text), price, whether the price is a "from" price, SKU, first category name, stock status, whether it is published, and its address.
* Images: addresses of the featured image and the gallery (at most 12). ZooZ downloads these images from your site.
* Plugin version.

No customer or order data is sent, and nothing about you beyond the language of your WordPress account. ZooZ answers with a one-time address, and the browser tab is redirected to it.

* ZooZ terms of service: [https://zooz.cz/terms](https://zooz.cz/terms)
* ZooZ privacy policy: [https://zooz.cz/privacy](https://zooz.cz/privacy)

== Frequently Asked Questions ==

= Do I need a ZooZ account? =

Yes. After you click **Create video** the new tab asks you to sign in or sign up at ZooZ. The product waits there for seven days.

= Does it cost anything? =

The plugin is free. Pricing of video creation is set by ZooZ, see [zooz.cz](https://zooz.cz).

= Does it work with draft products? =

Yes. A product that was never saved (an auto-draft) or has no image cannot be sent, the button is disabled with a hint. A product without a price is stopped with a message asking you to set one first.

= Which editor does it work with? =

The button is on the classic product screen and in the product list. It does not depend on the block editor or a page builder.

= Why does it say my site is not served over https? =

ZooZ downloads product images from your site and accepts only https addresses. Switch your site address to https and try again.

= Can I test against a development server? =

Define `ZOOZ_VIDEO_ENDPOINT` in `wp-config.php` with the full address of the endpoint.

== Screenshots ==

1. The "ZooZ video" panel with the Create video button under the product gallery.
2. The Create video link in the product list.
3. The "ZooZ video" page in the admin menu explains the steps.
4. ZooZ asks you to confirm adding the product to your account.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
