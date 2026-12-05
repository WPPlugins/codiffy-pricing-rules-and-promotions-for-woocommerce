=== Codiffy Pricing Rules and Promotions for WooCommerce ===
Contributors: codiffy, haroon5233
Tags: woocommerce, dynamic pricing, bulk discount, bogo, cart discount
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dynamic pricing, automatic cart discounts and checkout fees for WooCommerce: bulk, tiered, BOGO, bundles, role and customer pricing.

== Description ==

**Codiffy Pricing Rules and Promotions for WooCommerce** controls every amount your customers are charged, from one screen. Build **product pricing rules** (bulk and tiered prices, buy x get y, product groups, sales, markups), **cart discounts** that apply automatically like a coupon nobody has to type, and **checkout fees**. Every rule can depend on dozens of conditions, combined in any way you like.

= Product pricing =

* **Simple adjustment:** percentage or price discount, a fixed price, or a percentage or price fee (markup), whatever the quantity.
* **Bulk pricing:** the quantity reached sets the price of all units (for example 10% off from 5 units, 20% off from 10).
* **Tiered pricing:** each tier of units gets its own price (units 4-6 at 10% off, unit 7 and up at 20% off).
* **Quantities based on:** each product (variations added together), each variation, each cart line, or all matched products together.
* **Group of products** (and repeating): buy these products together for a fixed price, a discount per group, a percentage or a price discount per product.
* **Buy x get y** and **Buy x get x** (and repeating): discount or give away units when others are bought. The cheapest units get the deal. The free product can be added to the cart automatically.
* **Exclude matched items from other rules** and **Restrict purchase** (stop customers buying some products under some conditions).
* **Rule selection:** apply all matched rules, the first matched rule, the biggest or the smallest discount; per rule: apply with others, only if no other rule applies, or exclusively.
* **Maximum discount** per rule, and a choice of base price for products on sale (sale price, regular price, or skip them).

= Cart discounts and checkout fees =

* Percentage or fixed amount, for the whole cart or per matching item.
* Shown in the cart totals with your title; discounts work like coupons the customer never has to enter.
* Combine several into one line or show each separately; choose whether they work with individual-use coupons and whether customers may still use regular coupons.
* Fees can be taxable with the tax class you choose.

= Conditions =

Combine as many as you need in a rule:

* **Product:** product or variation, category (including sub-categories), tag, attribute, custom taxonomy (for example brands), shipping class, regular price, on sale, stock quantity, product metadata.
* **Cart:** subtotal, total quantity, item count, total weight, coupons applied.
* **Products in cart:** contains (any, only, none of) products, categories, tags, attributes or shipping classes; quantity of; value of.
* **Customer:** logged in, specific customers, role, capability, user metadata.
* **Customer value:** total spent, order count, average order value, last order value, days since the last order, review count.
* **Purchase history:** has bought, quantity bought, amount spent on products, categories, tags, attributes or shipping classes, optionally within the last N days.
* **Checkout:** payment method, shipping method, shipping country, state, postcode (with wildcards and ranges) and shipping zone.
* **Date and time:** date and time range, time of day, days of the week, days of the month, months.
* **Other:** whether any product pricing rule applied (for cart discounts and fees).

= Promotion tools =

* **Prices in the shop:** show rule prices in the catalogue and on product pages, with the old price crossed out.
* **Your price:** the price for the chosen quantity, updated live on the product page.
* **Product banners:** the public description of the offers that apply to a product.
* **Countdown timer** for offers that end soon.
* **Volume pricing table:** quantity price ranges, vertical or horizontal, inline or in a pop-up.
* **Customer notifications** when a rule, discount or fee starts to apply, with your own text.
* **Cart item descriptions** under each discounted item, and the **price before discount crossed out**.
* **You saved:** the total saved in the cart and checkout totals.

Everything works in the **block** and **classic** cart and checkout, and with HPOS order storage. Rules and settings can be **exported and imported** to back them up or move them to another site.

= About Codiffy =

Codiffy Pricing Rules and Promotions is built and maintained by [Codiffy](https://codiffy.com/), a WordPress and WooCommerce development studio. Need a custom feature for your store? Get in touch.

== Installation ==

1. Make sure WooCommerce is installed and active.
2. In WordPress go to **Plugins > Add New**, search for "Codiffy Pricing Rules and Promotions" and click **Install Now**, then **Activate**. (Or upload the plugin ZIP through **Plugins > Add New > Upload Plugin**.)
3. Go to **WooCommerce > Pricing Rules** and add your first rule.

Activating the plugin changes no price on its own: prices only change once you add and enable a rule.

== Frequently Asked Questions ==

= In which order are rules applied? =

From top to bottom. With "Apply all matched rules" each rule works on the price left by the rules above it, so a 10% and a 20% discount give 28% off, not 30%. Drag rules, or use the arrow buttons, to change their order.

= Which items get a "buy x get y" discount? =

The cheapest matching units.

= Is the discount based on the sale price or the regular price? =

You choose: **Settings > Base price for products on sale** offers the sale price, the regular price, or skipping products that are on sale.

= What is the difference between bulk and tiered pricing? =

With bulk pricing the quantity in the cart sets one price for all units. With tiered pricing every range of units keeps its own price, so the average price falls gradually.

= Can I give wholesale or member prices? =

Yes: add a "User role" (or capability, user metadata or customer) condition to a rule.

= Do cart discounts work with coupons? =

Yes. Under **Settings** you choose whether customers may also use regular coupons and whether discounts apply together with "individual use only" coupons.

= Does it work with the block cart and checkout? =

Yes. Prices, discounts, fees, item descriptions and "You saved" all work in the block and the classic cart and checkout.

= Does the plugin send any data to other websites? =

No. It does not contact any external service and does not track anyone. The live "Your price" asks your own store for the price.

= What is removed when I delete the plugin? =

By default nothing, so you can reinstall without losing your rules. Tick **Delete all rules and settings when the plugin is deleted** under **Settings** to remove them.

== Screenshots ==

1. Product pricing rules: bulk pricing with quantity ranges and conditions.
2. A buy x get y rule and the condition types.
3. Cart discounts are applied automatically and shown with their title.
4. Promotion tools on the product page: banner, countdown, volume pricing table and "Your price".
5. The cart with the discounted prices, item descriptions, an automatic cart discount, a fee and "You saved".
6. The settings screen.

== Changelog ==

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.0.0 =
First public release.
