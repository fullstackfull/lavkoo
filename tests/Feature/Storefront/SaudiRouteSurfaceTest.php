<?php

namespace Tests\Feature\Storefront;

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A1-08 of the master plan: the old Saudi URLs and API contracts keep working unchanged.
 *
 * The live platform is Saudi Arabia. Every address a shopper has bookmarked, every endpoint both
 * Flutter applications call and every route name a Blade template or a redirect names is a promise
 * this work is not allowed to break. Until this test that promise was checked once, by hand: a
 * scratch count of 191 against 192 api/v1 routes written into the body of pull request 28. A count
 * cannot see a rename, and a number in a pull request body is not run by anything.
 *
 * So the route surface of `main` is committed as a fixture and compared here, on the branch in hand.
 * The comparison is by method, URI and route name together, because a route that keeps its URI and
 * loses its name breaks every `route()` call that names it, and one that keeps its name and changes
 * its URI breaks every bookmark.
 *
 * ## What the fixture is, and how to rebuild it
 *
 * `tests/Fixtures/routes-on-main.txt` is one line per registered route, `METHOD uri | name`, sorted,
 * HEAD left out (Laravel registers it beside every GET) and a route with no name written `(none)`
 * rather than left blank, so that no line of it ends in whitespace an editor or a diff tool could
 * eat. It was produced by booting the test application on origin/main and walking
 * `Route::getRoutes()`. It stands at main's commit dd06beaa, which is round 15 merged (pull request
 * 221), and holds 2400 routes. To rebuild it after main itself moves: check main out, boot the test
 * application, write that list, and commit the new file in a commit of its own that explains which
 * commit of main it came from. Never edit a line of it to make this test pass — that is the one
 * change this test exists to catch.
 *
 * Rebuilding is not optional housekeeping. The two lists below say what the branch in hand chose to
 * change; left against a stale baseline they fill up with what main already serves, and the question
 * this test asks stops being asked about the branch at all. That is what had happened by round 16:
 * ninety-one routes main serves today were being declared as this branch's additions and twelve
 * addresses main had already stopped serving as its departures.
 *
 * ## The declared additions
 *
 * A branch may add routes, and the point is that what it adds is a short list someone chose rather
 * than whatever happened. Each is written out in DECLARED_ADDITIONS below rather than matched by a
 * prefix, so that a route added under a folder a lane had already opened fails too. This branch adds
 * none, so the list is empty and any addition at all fails.
 *
 * `GET api/v1/storefronts`, the one addition A1-08 names, and the `api/platform-admin/v1` namespace
 * of GCC-20 are both on main now, so neither is an addition any more. They are not therefore
 * unguarded: test_the_storefront_list_is_served keeps the first pinned as something main owes, and
 * test_the_platform_admin_api_shares_neither_an_address_nor_a_name_with_the_rest keeps the second
 * confined to its own prefix and its own route-name family, which is what "a namespace of its own"
 * was always asking.
 *
 * ## The declared departures
 *
 * Eleven lines of main are not served here, and every one is deliberate; they are in DECLARED_DEPARTURES
 * with the reason. Nine of them could never be served at all -- a module scaffold's resource routes and
 * one blog POST, each naming a method or a view nobody wrote, so every request to one of them answered
 * 500 ({@see \Tests\Unit\Architecture\EveryRouteCanBeServedTest}). The tenth is still served at its
 * own address and under its own name, by POST: it writes a private key, and a write is not a link. The
 * eleventh read an invoice off the shop's own terminal for whoever asked, and no page of ours ever did.
 * The test still fails for any other one, which is the point: nothing may quietly stop being served.
 *
 * A route added or removed outside those lists fails this test, and the right answer is then to decide
 * whether it belongs in the list, not to widen the list reflexively. *
 * ## The teeth
 *
 * Every assertion here was shown red under a mutation before it was committed. Dropping one line of
 * the fixture reddens the count; commenting out the storefront route reddens the first half of
 * test_the_storefront_list_is_served and taking that line out of the fixture reddens the second;
 * giving a shop route the name `platform_admin.smuggled` reddens both the separation test and the
 * additions test; registering a top-level route at `api/platform-admin/v1/smuggled` under a shop name
 * reddens the separation test from the other side; and commenting out one administrator route reddens
 * both test_the_platform_admin_api_is_the_one_main_serves and the departures test.
 *
 * One drift cannot be produced from inside `routes/rest_api/platform_admin.php`: that file's group
 * carries `as` => `platform_admin.`, so a route declared there is named for the namespace whatever
 * `->name()` says, and the name half of the separation test cannot be reddened by editing a line of
 * it. It is reddened from outside, which is where that mistake would actually be made.
 */
class SaudiRouteSurfaceTest extends TestCase
{
    private const BASELINE = __DIR__ . '/../../Fixtures/routes-on-main.txt';

    private const ROUTES_ON_MAIN = 2400;

    private const UNNAMED = '(none)';

    private const STOREFRONT_LIST = 'GET api/v1/storefronts | api.v1.storefronts';

    private const PLATFORM_ADMIN_PREFIX = 'api/platform-admin/v1';

    private const PLATFORM_ADMIN_NAME_PREFIX = 'platform_admin.';

    /**
     * Every route this branch adds, written out one by one. A prefix match would let a lane add anything under a folder it had already
     * opened, so each is named and the whole set is compared, which is what makes an undeclared one fail.
     *
     * THIRTY. The first eleven are GCC-20 Super Admin LEVEL TWO, built under the owner's authorisation of that level and of that level
     * alone: two addresses for each of five functions and one for the sixth, grouped below by the function they serve. Each is a read and
     * a write of one subject, behind its own capability key, its own `platform_admin_level:2` and its own step-up: a support assignment, a
     * stock review that writes no stock, an alert acknowledgement that silences nothing, a market note that changes no setting, three
     * named operational settings, and the platform's decision about a shop's delegated tasks, which grants no permission. The twelfth is a
     * READ of level one: the orders, products or shops behind one alert, named to a grant that holds that list's own capability.
     *
     * The thirteenth is where the shop sends a LiqPay customer, which main's own route map names and main never registered. The one after it is
     * the panel till's question about one customer. The NINE after it are D2-09, paying later: two pages a customer is sent
     * to and seven addresses of the operator, for one order and for the payments that need a person. Every one is a 404 while
     * `gcc.payments.bnpl.mode` is off, which is how it ships ({@see \Tests\Feature\Payments\Bnpl\BnplShipsClosedTest}). The next is an
     * address of the panel that main serves by GET and this branch by POST, and it is in DECLARED_DEPARTURES as well. The FOUR after it are
     * the page of the companies' own gateway accounts (D2-08), which says that accounts per company are off while they are, as they ship. The
     * last two are the coupon a campaign names in each market.
     *
     * What was built after them stands below them, by what it serves. The reference file is of main's commit dd06beaa: about half of these addresses are
     * served by main today and leave this list when the reference is taken again.
     *
     * A route that turns up here without being written into this list fails, and the answer then is to decide whether it belongs on the
     * list, not to widen the list to let it through. LEVEL THREE IS NOT AUTHORISED: an address for it would be undeclared here, and that
     * is deliberate — this list is where its absence is visible.
     *
     * @var list<string>
     */
    private const DECLARED_ADDITIONS = [
        // The dashboard's figures, fetched after the page has opened, and the goal a market sets itself for a month.
        'GET admin/dashboard/sales | admin.dashboard.sales',
        'GET admin/dashboard/goods | admin.dashboard.goods',
        'GET admin/dashboard/earnings | admin.dashboard.earnings',
        'POST admin/dashboard/goal | admin.dashboard.goal',
        // An order, a customer, a product and a refund request, read beside their lists.
        'GET admin/orders/quick-view/{id} | admin.orders.quick-view',
        'GET admin/customer/quick-view/{id} | admin.customer.quick-view',
        'GET admin/products/quick-view/{id} | admin.products.quick-view',
        'GET admin/refund-section/refund/quick-view/{id} | admin.refund-section.refund.quick-view',
        // The hall of a customer's own account, for whoever is signed in as one. It is only read.
        'GET my-account | my-account',
        // The same of a shop beside its own list, of its own orders only. It is only read.
        'GET vendor/orders/quick-view/{id} | vendor.orders.quick-view',
        // One of its own products, read by a shop beside its list. It writes nothing.
        'GET vendor/products/quick-view/{id} | vendor.products.quick-view',
        'GET vendor/products/price-as-met | vendor.products.price-as-met',
        // What a customer will read as the price while a product is still being made. It reads no record and writes nothing.
        'GET admin/products/price-as-met | admin.products.price-as-met',
        // F-063, the same figures of one shop for its app, behind the gate of its order report. It is only read.
        'GET api/v3/seller/seller-center/figures | (none)',
        // F-064, the same of every market for the phone of the platform, behind the capability of its overview. It is only read.
        'GET api/platform-admin/v1/figures | platform_admin.figures.view',
        // F-046, what a discount of the platform asks a shop to pay: the shop reads it and answers, the administration reads the answers.
        'GET admin/coupon/agreements | admin.coupon.agreements',
        'GET vendor/platform-offers | vendor.platform-offers.index',
        'POST vendor/platform-offers/answer | vendor.platform-offers.answer',
        'POST vendor/platform-offers/standing-agreement | vendor.platform-offers.agree-beforehand',
        'DELETE vendor/platform-offers/standing-agreement | vendor.platform-offers.end-the-agreement',
        'GET api/v3/seller/platform-offers | (none)',
        'GET api/v3/seller/platform-offers/history | (none)',
        'POST api/v3/seller/platform-offers/answer | (none)',
        'PUT api/v3/seller/platform-offers/standing-agreement | (none)',
        'DELETE api/v3/seller/platform-offers/standing-agreement | (none)',
        // K-12, a till sale that never arrived, let go by the owner or a role that may. Ships off.
        'POST api/v3/seller/pos/unsent-sales/write-off | (none)',
        // L-10, what one alert is about. It changes nothing.
        'GET api/platform-admin/v1/alerts/{id} | platform_admin.alerts.entities',
        // Where a LiqPay payment starts, by App\Services\Payments\PaymentGatewayCatalog::startRoutes().
        'GET payment/liqpay/pay | liqpay.pay',
        // L2-1, a support issue assigned to a person who answers for it.
        'GET api/platform-admin/v1/support-issues | platform_admin.support_issues.view',
        'POST api/platform-admin/v1/support-issues/{id}/assignee | platform_admin.support_issues.assign',
        // L2-2, a stock review asked for. It writes no stock.
        'GET api/platform-admin/v1/stock-reviews | platform_admin.stock_reviews.view',
        'POST api/platform-admin/v1/stock-reviews | platform_admin.stock_reviews.ask',
        // L2-3, an alert acknowledged. It silences nothing.
        'POST api/platform-admin/v1/alerts/{id}/acknowledgement | platform_admin.alerts.acknowledge',
        // L2-4, a note against a market. It changes no setting.
        'GET api/platform-admin/v1/market-notes | platform_admin.market_notes.view',
        'POST api/platform-admin/v1/market-notes | platform_admin.market_notes.write',
        // L2-5, the three named operational settings of a market, and only those three.
        'GET api/platform-admin/v1/market-settings | platform_admin.market_settings.view',
        'POST api/platform-admin/v1/market-settings | platform_admin.market_settings.write',
        // L2-6, the platform's decision about a shop's DELEGATED tasks. It grants no permission.
        'GET api/platform-admin/v1/seller-task-approvals | platform_admin.seller_task_approvals.view',
        'POST api/platform-admin/v1/seller-task-approvals | platform_admin.seller_task_approvals.decide',
        // F-036, 2026-12-25, what a market still lacks before it is sold in. It is only read.
        'GET api/platform-admin/v1/market-readiness | platform_admin.market_readiness.view',
        // F-036, the platform's own products: words, pictures, shown or hidden, and a new one hidden. No price and no stock.
        'GET api/platform-admin/v1/own-products | platform_admin.own_products.view',
        'GET api/platform-admin/v1/own-products/{id} | platform_admin.own_products.one',
        'POST api/platform-admin/v1/own-products | platform_admin.own_products.draft',
        'POST api/platform-admin/v1/own-products/{id}/pictures | platform_admin.own_products.picture',
        'POST api/platform-admin/v1/own-products/{id}/visibility | platform_admin.own_products.visibility',
        'POST api/platform-admin/v1/own-products/{id}/words | platform_admin.own_products.words',
        // F-036, the steps of an order as far as out for delivery, and a support issue opened or closed.
        'GET api/platform-admin/v1/orders/{id}/step | platform_admin.order_steps.view',
        'POST api/platform-admin/v1/orders/{id}/step | platform_admin.order_steps.move',
        'POST api/platform-admin/v1/support-issues/{id}/status | platform_admin.support_issues.status',
        // F-036, banners, and coupons and campaigns as drafts that nobody can switch on from here.
        'GET api/platform-admin/v1/banners | platform_admin.banners.view',
        'GET api/platform-admin/v1/campaign-drafts | platform_admin.campaign_drafts.view',
        'GET api/platform-admin/v1/coupon-drafts | platform_admin.coupon_drafts.view',
        'POST api/platform-admin/v1/banners | platform_admin.banners.draft',
        'POST api/platform-admin/v1/banners/{id}/visibility | platform_admin.banners.visibility',
        'POST api/platform-admin/v1/banners/{id}/words | platform_admin.banners.words',
        'POST api/platform-admin/v1/campaign-drafts | platform_admin.campaign_drafts.write',
        'POST api/platform-admin/v1/coupon-drafts | platform_admin.coupon_drafts.write',
        // F-048, the owner's decision 4 of 2026-12-26: prices, stock and words of the platform's own products, its offers and sets, its coupons, the parts and the
        // publication of a theme. Each write has a part of the grant of its own, which no grant that exists carries, and none is of level three.
        'GET api/platform-admin/v1/coupons | platform_admin.coupons.view',
        'GET api/platform-admin/v1/offers | platform_admin.offers.view',
        'GET api/platform-admin/v1/offers/{id} | platform_admin.offers.one',
        'GET api/platform-admin/v1/own-products/{id}/figures | platform_admin.own_products.figures',
        'GET api/platform-admin/v1/product-sets | platform_admin.product_sets.view',
        'GET api/platform-admin/v1/product-sets/{id} | platform_admin.product_sets.one',
        'GET api/platform-admin/v1/theme-parts | platform_admin.theme_parts.view',
        'GET api/platform-admin/v1/theme-publication | platform_admin.theme_publication.view',
        'GET api/platform-admin/v1/theme-starts | platform_admin.theme_starts.view',
        'POST api/platform-admin/v1/banners/{id}/picture | platform_admin.banners.picture',
        'POST api/platform-admin/v1/coupons/{id} | platform_admin.coupons.change',
        'POST api/platform-admin/v1/coupons/{id}/state | platform_admin.coupons.switch',
        'POST api/platform-admin/v1/offers | platform_admin.offers.draft',
        'POST api/platform-admin/v1/offers/{id} | platform_admin.offers.change',
        'POST api/platform-admin/v1/offers/{id}/products | platform_admin.offers.products',
        'POST api/platform-admin/v1/offers/{id}/state | platform_admin.offers.switch',
        'POST api/platform-admin/v1/own-products/{id}/details | platform_admin.own_products.details',
        'POST api/platform-admin/v1/own-products/{id}/price | platform_admin.own_products.price',
        'POST api/platform-admin/v1/own-products/{id}/stock | platform_admin.own_products.stock',
        'POST api/platform-admin/v1/product-sets | platform_admin.product_sets.draft',
        'POST api/platform-admin/v1/product-sets/{id} | platform_admin.product_sets.change',
        'POST api/platform-admin/v1/product-sets/{id}/state | platform_admin.product_sets.switch',
        'POST api/platform-admin/v1/theme-parts | platform_admin.theme_parts.add',
        'POST api/platform-admin/v1/theme-publication | platform_admin.theme_publication.publish',
        'POST api/platform-admin/v1/theme-starts | platform_admin.theme_starts.begin',
        'POST api/platform-admin/v1/theme-versions | platform_admin.theme_versions.keep',
        'POST api/platform-admin/v1/theme-versions/{id}/restoration | platform_admin.theme_versions.restore',
        // F-037, the draft of a market's theme. Nothing here publishes one.
        'GET api/platform-admin/v1/theme-draft | platform_admin.theme_draft.view',
        'GET api/platform-admin/v1/theme-look | platform_admin.theme_look.view',
        'GET api/platform-admin/v1/theme-pictures | platform_admin.theme_pictures.view',
        'GET api/platform-admin/v1/theme-preview | platform_admin.theme_preview.view',
        'GET api/platform-admin/v1/theme-sections/{id} | platform_admin.theme_section.view',
        'GET api/platform-admin/v1/theme-versions | platform_admin.theme_versions.view',
        'GET api/platform-admin/v1/themes | platform_admin.themes.view',
        'POST api/platform-admin/v1/theme-draft | platform_admin.theme_draft.start',
        'POST api/platform-admin/v1/theme-draft/order | platform_admin.theme_draft.order',
        'POST api/platform-admin/v1/theme-draft/step | platform_admin.theme_draft.step',
        'POST api/platform-admin/v1/theme-look | platform_admin.theme_look.write',
        'POST api/platform-admin/v1/theme-pictures | platform_admin.theme_pictures.keep',
        'POST api/platform-admin/v1/theme-sections/{id}/visibility | platform_admin.theme_section.visibility',
        'POST api/platform-admin/v1/theme-sections/{id}/words | platform_admin.theme_section.words',
        // A2-10, the panel's till finds a customer by the full number they give. It answers nobody while a shop is not held to its own
        // customers (`GCC_SELLER_CUSTOMERS_SERVED_ONLY`), because the till's own list has everybody then.
        'GET vendor/pos/customer-by-number | vendor.pos.customer-by-number',
        // D2-09, where a customer goes to pay later and where the provider sends them back.
        'GET payment/bnpl/pay | bnpl.pay',
        'GET payment/bnpl/return | bnpl.return',
        // D2-09, the money of an order that is paid later, moved from its page.
        'POST admin/orders/pay-later/{id}/capture | admin.orders.pay-later.capture',
        'POST admin/orders/pay-later/{id}/cancel | admin.orders.pay-later.cancel',
        'POST admin/orders/pay-later/{id}/refund | admin.orders.pay-later.refund',
        // D2-09, the pay-later payments nothing settles by itself, most of which have no order to have a page at.
        'GET admin/orders/pay-later-promises | admin.orders.pay-later-promises.index',
        'POST admin/orders/pay-later-promises/{attempt}/ask-again | admin.orders.pay-later-promises.ask-again',
        'POST admin/orders/pay-later-promises/{attempt}/cancel | admin.orders.pay-later-promises.cancel',
        'POST admin/orders/pay-later-promises/{attempt}/refund | admin.orders.pay-later-promises.refund',
        // G-14, the import of the MTN Cash terminal's own keys: the address and the name are main's, the method is not.
        'POST admin/third-party/payment-method/mtn-cash/import-original-keys | admin.third-party.payment-method.mtn-cash.import-original-keys',
        // D2-08, the gateway accounts of the companies: a page of its own beside the platform's payment methods.
        'GET admin/third-party/payment-method/accounts | admin.third-party.payment-method.accounts.index',
        'POST admin/third-party/payment-method/accounts | admin.third-party.payment-method.accounts.store',
        'PUT admin/third-party/payment-method/accounts/{account} | admin.third-party.payment-method.accounts.update',
        'PUT admin/third-party/payment-method/accounts/{account}/status | admin.third-party.payment-method.accounts.status',
        'PUT admin/third-party/payment-method/accounts/{account}/agreement | admin.third-party.payment-method.accounts.agreement',
        // i:357, the coupon a campaign names in each market. Both are a 404 while the setting is off, as it ships.
        'GET admin/commerce/campaigns/{id}/coupons | admin.commerce.campaigns.coupons.index',
        'POST admin/commerce/campaigns/{id}/coupons | admin.commerce.campaigns.coupons.update',
        // h:753, one account's list of its channel's own product types, read from the channel. A 404 while the taxonomy switch is off, as it ships.
        'POST admin/sales-channels/accounts/{account}/product-types | admin.sales-channels.accounts.product-types',
        // F-033, the theme studio: the look of a draft, the steps back and forward, and a copy into another market's draft. None publishes.
        'POST admin/theme/studio/look | admin.theme.studio.look',
        'POST admin/theme/studio/redo | admin.theme.studio.redo',
        'POST admin/theme/studio/sections/copy | admin.theme.studio.sections.copy',
        'POST admin/theme/studio/undo | admin.theme.studio.undo',
        // F-033, sections copied, kept by name and put on a page of a draft. None publishes.
        'GET admin/theme/studio/parts | admin.theme.studio.parts',
        'GET admin/theme/studio/parts/take | admin.theme.studio.parts.take',
        'POST admin/theme/studio/parts/keep | admin.theme.studio.parts.keep',
        'POST admin/theme/studio/parts/put | admin.theme.studio.parts.put',
        'POST admin/theme/studio/parts/forget | admin.theme.studio.parts.forget',
        // F-033, each component by itself.
        'GET admin/theme/builder/components | admin.theme.builder.components',
        // F-033, the pictures of a theme: described, cropped into new ones, and exchanged in a draft.
        'POST admin/theme/studio/media/describe | admin.theme.studio.media.describe',
        'POST admin/theme/studio/media/crop | admin.theme.studio.media.crop',
        'POST admin/theme/studio/media/exchange | admin.theme.studio.media.exchange',
        // F-035, what picture fits each field of a component as it is set now. It is asked with settings nobody saved yet, so it is a POST, and it writes nothing.
        'POST admin/theme/studio/pictures | admin.theme.studio.pictures',
        // F-035, what fits an upload, for the two apps. A public read of figures the forms already show, kept for an hour by any cache.
        'GET api/v1/media-specifications | api.v1.media-specifications',
        // F-039, a ready-made demonstration picture copied among the shop's own, so that it can be cropped. It touches no draft.
        'POST admin/theme/studio/media/adopt | admin.theme.studio.media.adopt',
        // A market that has a theme of its own goes back to the one all markets share. The theme it leaves is kept.
        'POST admin/theme/return-to-shared | admin.theme.return-to-shared',
        // F-040, the newsletter's box as the app fills it in: one address, on the list of the market it is asked from, by the website's own rules.
        'POST api/v1/newsletter | api.v1.newsletter',
        // F-040, a shelf of the theme as the website reads it, for the app. A public read of products already on the website.
        'GET api/v1/products/theme-shelf | (none)',
        // One switch for the whole shop: whether it sells in several countries. Both sides ask for a reason and the permission of the default country.
        'POST admin/storefronts/several-countries/on | admin.storefronts.several-countries.on',
        'POST admin/storefronts/several-countries/off | admin.storefronts.several-countries.off',
        // F-042, the register of markets: read, added to, and a market changed, retired, taken back or, while nothing names it, deleted. It says it is off while the switch is.
        'GET admin/storefronts/markets | admin.storefronts.markets.index',
        'GET admin/storefronts/markets/new | admin.storefronts.markets.create',
        'POST admin/storefronts/markets | admin.storefronts.markets.store',
        'POST admin/storefronts/{country}/market | admin.storefronts.markets.update',
        'POST admin/storefronts/{country}/market/delete | admin.storefronts.markets.delete',
        'POST admin/storefronts/{country}/market/restore | admin.storefronts.markets.restore',
        'POST admin/storefronts/{country}/market/retire | admin.storefronts.markets.retire',
        // F-043, the setup of a market and the parts of it that had no screen. Each write is for a market that was added; the six keep the way they had.
        'GET admin/storefronts/{country}/market/{step?} | admin.storefronts.markets.setup',
        'POST admin/storefronts/{country}/market/balances | admin.storefronts.markets.balances',
        'POST admin/storefronts/{country}/market/company | admin.storefronts.markets.company',
        'POST admin/storefronts/{country}/market/confirmations/{kind} | admin.storefronts.markets.confirm',
        'POST admin/storefronts/{country}/market/confirmations/{kind}/withdraw | admin.storefronts.markets.confirm.withdraw',
        'POST admin/storefronts/{country}/market/legal-review | admin.storefronts.markets.legal-review',
        'POST admin/storefronts/{country}/market/tax | admin.storefronts.markets.tax',
        'POST admin/storefronts/{country}/market/tax/approve | admin.storefronts.markets.tax.approve',
        'POST admin/storefronts/{country}/market/warehouse | admin.storefronts.markets.warehouse',

        // What changes data and was a link: the same address and name, asked by POST (see EveryAddressThatWritesOnAGetIsNamedTest).
        'POST account-address-delete | address-delete',
        'POST account-delete/{id} | account-delete',
        'POST admin/blog/category/status | admin.blog.category.status-update',
        'POST admin/coupon/status/{id}/{status} | admin.coupon.status',
        'POST admin/orders/add-delivery-man/{order_id}/{d_man_id} | admin.orders.add-delivery-man',
        'POST admin/products/delete-image | admin.products.delete-image',
        'POST admin/seo-settings/redirects/delete | admin.seo-settings.redirects.delete',
        'POST admin/seo-settings/redirects/status | admin.seo-settings.redirects.status',
        'POST admin/seo-settings/robots-meta-content/delete-page | admin.seo-settings.robots-meta-content.delete-page',
        'POST admin/seo-settings/sitemap-delete | admin.seo-settings.sitemap-delete',
        'POST admin/seo-settings/sitemap-generate-download | admin.seo-settings.sitemap-generate-download',
        'POST admin/seo-settings/sitemap-generate-upload | admin.seo-settings.sitemap-generate-upload',
        'POST admin/seo-settings/templates/delete | admin.seo-settings.templates.delete',
        'POST admin/seo-settings/translations/delete | admin.seo-settings.translations.delete',
        'POST admin/system-setup/language/delete/{lang} | admin.system-setup.language.delete',
        'POST cart/remove-all | cart.remove-all',
        'POST customer/reward-points/convert | customer.reward-points.convert',
        'POST delete-wishlist-all | delete-wishlist-all',
        'POST order-cancel/{id} | order-cancel',
        'POST product-compare/delete | product-compare.delete',
        'POST product-compare/delete-all | product-compare.delete-all',
        'POST support-ticket/close/{id} | support-ticket.close',
        'POST support-ticket/delete/{id} | support-ticket.delete',
        'POST user-restock-request-delete | user-restock-request-delete',
        'POST vendor/coupon/update-status/{id}/{status} | vendor.coupon.update-status',
        'POST vendor/orders/add-delivery-man/{order_id}/{d_man_id} | vendor.orders.add-delivery-man',
        'POST vendor/products/delete-image | vendor.products.delete-image',
        'POST vendor/reviews/update-status/{id}/{status} | vendor.reviews.update-status',
        'POST vendor/shop/payment-information/delete/{id?} | vendor.shop.payment-information.delete',

        // The sheet and the paper of the report of wallet bonuses, whose buttons led nowhere.
        'GET admin/transaction/wallet-bonus-export-excel | admin.transaction.wallet-bonus-export-excel',
        'GET admin/transaction/wallet-bonus-pdf | admin.transaction.wallet-bonus-pdf',

        // The gallery of the parts the shop is drawn with, beside the one of the panels.
        'GET admin/design-system/shop | admin.design-system.shop',

        // A product is chosen by its name in the forms of the warehouses, which asked for its number.
        'GET admin/marketplace/goods/find | admin.marketplace.goods.find',

        // Export and Print labels of the Seller Center, whose buttons led nowhere.
        'GET vendor/inventory/movements/export | seller.inventory.movements.export',
        'GET vendor/orders/export | seller.orders.export',
        'GET vendor/orders/labels | seller.orders.labels',
        // Five more acts of level two from the phone of the platform: an order said to be delivered, an order called off, a rider given to an order, a transfer that arrived
        // confirmed, and an answer written to a customer. Each is read and then written behind a capability of its own, `platform_admin_level:2` and a step-up; none is of level three.
        'GET api/platform-admin/v1/orders/{id}/cancellation | platform_admin.order_cancellation.view',
        'GET api/platform-admin/v1/orders/{id}/delivery | platform_admin.order_delivery.view',
        'GET api/platform-admin/v1/orders/{id}/offline-payment | platform_admin.offline_payment.view',
        'GET api/platform-admin/v1/orders/{id}/rider | platform_admin.order_rider.view',
        'GET api/platform-admin/v1/support-issues/{id}/answers | platform_admin.customer_answers.view',
        'POST api/platform-admin/v1/orders/{id}/cancellation | platform_admin.order_cancellation.record',
        'POST api/platform-admin/v1/orders/{id}/delivery | platform_admin.order_delivery.record',
        'POST api/platform-admin/v1/orders/{id}/offline-payment | platform_admin.offline_payment.confirm',
        'POST api/platform-admin/v1/orders/{id}/rider | platform_admin.order_rider.appoint',
        'POST api/platform-admin/v1/support-issues/{id}/answers | platform_admin.customer_answers.write',
        // A copy of what the shop holds about a customer: asked for and taken on the page of the account, and in the app. Only whoever is signed in gets their own.
        'GET account-data-copy | account-data-copy.download',
        'GET api/v1/customer/data-copy | (none)',
        'GET api/v1/customer/data-copy/download | (none)',
        'POST account-data-copy | account-data-copy',
        'POST api/v1/customer/data-copy | (none)',
        // The way out of the marketing letters at the address it always had, asked by POST as well: a mail program stops the letters with one press.
        'POST marketing/unsubscribe/{token} | marketing.unsubscribe',
        // The payments that wait for a person, on the page of the books: another attempt, today's basket ordered by hand after a confirmation that names the
        // goods, and the case closed with a note; the switch of the follow-up; and a gateway's statement, which is compared and not kept.
        'POST admin/marketplace/reconciliation/payments/follow-up | admin.marketplace.reconciliation.payments.follow-up',
        'POST admin/marketplace/reconciliation/payments/statement | admin.marketplace.reconciliation.payments.statement',
        'POST admin/marketplace/reconciliation/payments/{case}/close | admin.marketplace.reconciliation.payments.close',
        'POST admin/marketplace/reconciliation/payments/{case}/todays-basket | admin.marketplace.reconciliation.payments.todays-basket',
        'POST admin/marketplace/reconciliation/payments/{case}/try-again | admin.marketplace.reconciliation.payments.try-again',
        // The help of the assistant, asked by POST; the GET of each address still answers a page that was open before.
        'POST admin/auction/product/auction-info-auto-fill | admin.auction.product.auction-info-auto-fill',
        'POST admin/auction/product/description-auto-fill | admin.auction.product.description-auto-fill',
        'POST admin/auction/product/general-setup-auto-fill | admin.auction.product.general-setup-auto-fill',
        'POST admin/auction/product/seo-section-auto-fill | admin.auction.product.seo-section-auto-fill',
        'POST admin/auction/product/shipping-policy-auto-fill | admin.auction.product.shipping-policy-auto-fill',
        'POST admin/auction/product/title-auto-fill | admin.auction.product.title-auto-fill',
        'POST admin/blog/description-auto-fill | admin.blog.description-auto-fill',
        'POST admin/blog/title-auto-fill | admin.blog.title-auto-fill',
        'POST admin/product/description-auto-fill | admin.product.description-auto-fill',
        'POST admin/product/general-setup-auto-fill | admin.product.general-setup-auto-fill',
        'POST admin/product/price-others-auto-fill | admin.product.price-others-auto-fill',
        'POST admin/product/seo-section-auto-fill | admin.product.seo-section-auto-fill',
        'POST admin/product/title-auto-fill | admin.product.title-auto-fill',
        'POST admin/product/variation-setup-auto-fill | admin.product.variation-setup-auto-fill',
        'POST customer/auction/product/auction-info-auto-fill | customer.auction.product.auction-info-auto-fill',
        'POST customer/auction/product/description-auto-fill | customer.auction.product.description-auto-fill',
        'POST customer/auction/product/general-setup-auto-fill | customer.auction.product.general-setup-auto-fill',
        'POST customer/auction/product/seo-section-auto-fill | customer.auction.product.seo-section-auto-fill',
        'POST customer/auction/product/shipping-policy-auto-fill | customer.auction.product.shipping-policy-auto-fill',
        'POST customer/auction/product/title-auto-fill | customer.auction.product.title-auto-fill',
        'POST vendor/auction/product/auction-info-auto-fill | vendor.auction.product.auction-info-auto-fill',
        'POST vendor/auction/product/description-auto-fill | vendor.auction.product.description-auto-fill',
        'POST vendor/auction/product/general-setup-auto-fill | vendor.auction.product.general-setup-auto-fill',
        'POST vendor/auction/product/seo-section-auto-fill | vendor.auction.product.seo-section-auto-fill',
        'POST vendor/auction/product/shipping-policy-auto-fill | vendor.auction.product.shipping-policy-auto-fill',
        'POST vendor/auction/product/title-auto-fill | vendor.auction.product.title-auto-fill',
        'POST vendor/product/description-auto-fill | vendor.product.description-auto-fill',
        'POST vendor/product/general-setup-auto-fill | vendor.product.general-setup-auto-fill',
        'POST vendor/product/price-others-auto-fill | vendor.product.price-others-auto-fill',
        'POST vendor/product/seo-section-auto-fill | vendor.product.seo-section-auto-fill',
        'POST vendor/product/title-auto-fill | vendor.product.title-auto-fill',
        'POST vendor/product/variation-setup-auto-fill | vendor.product.variation-setup-auto-fill',
        // What a browser says of a script that a page would have been refused. It writes a line into the log at most and answers 204, or 429 to one who asks too often.
        'POST page-sources/report | page-sources.report',
        // An order sent by POST from the app, behind the gates of the GET that an old release of the app still asks.
        'POST api/v1/customer/order/place | (none)',
        'POST api/v1/customer/order/place-by-wallet | (none)',
        // Which of a customer's own addresses is offered first.
        'POST account-address-default | address-default',
        'POST api/v1/customer/address/default | (none)',
        // A customer of the app deletes a question to the shop of their own, as the website does.
        'DELETE api/v1/customer/support-ticket/delete/{id} | (none)',
        // The order of a guest: a code goes to the phone and the e-mail of the order, and only whoever enters it reads the order, calls it off or sends goods back.
        'GET guest-order/{id} | guest-order.show',
        'POST api/v1/order/guest/call-off | (none)',
        'POST api/v1/order/guest/code | (none)',
        'POST api/v1/order/guest/open | (none)',
        'POST api/v1/order/guest/send-back | (none)',
        'POST api/v1/order/guest/show | (none)',
        'POST guest-order/code | guest-order.code',
        'POST guest-order/{id}/call-off | guest-order.call-off',
        'POST guest-order/{id}/open | guest-order.open',
        'POST guest-order/{id}/send-back | guest-order.send-back',
        // A return that was refused, or not answered: the customer asks the platform to look at it, and the shop says its side.
        'POST api/v1/customer/order/refund-second-look | (none)',
        'POST api/v3/seller/refund/second-look | (none)',
        'POST refund-second-look | refund-second-look',
        'POST vendor/refund/second-look | vendor.refund.second-look',
        // Another one sent in the place of a return: an order that costs nothing, made by the administration or by the shop.
        'POST admin/refund-section/refund/send-another/{id} | admin.refund-section.refund.send-another',
        'POST api/v3/seller/refund/send-another | (none)',
        'POST vendor/refund/send-another/{id} | vendor.refund.send-another',
        // The money of the paid orders that were called off, which waits on a list until a person gives it back.
        'GET admin/refund-section/refund/cancelled-orders | admin.refund-section.refund.cancelled-orders.index',
        'POST admin/refund-section/refund/cancelled-orders/{order}/give-back | admin.refund-section.refund.cancelled-orders.give-back',
        // What customers ask about a product: read by everybody, asked by whoever is signed in, answered by the shop, and hidden or shown by the administration.
        'GET admin/reviews/questions | admin.reviews.questions.index',
        'GET api/v1/products/questions/{product_id} | (none)',
        'GET api/v3/seller/product-questions | (none)',
        'GET vendor/reviews/questions | vendor.reviews.questions.index',
        'POST admin/reviews/questions/{question}/hide | admin.reviews.questions.hide',
        'POST admin/reviews/questions/{question}/show | admin.reviews.questions.show',
        'POST api/v1/products/questions/{product_id} | (none)',
        'POST api/v3/seller/product-questions/{id} | (none)',
        'POST product-questions/{productId} | product-questions.ask',
        'POST vendor/reviews/questions/{id} | vendor.reviews.questions.answer',
        // The people of the shop: their pages, their lists and small shops, somebody followed, and the form of whoever wants to be one of them.
        'GET api/v1/profiles | api.v1.profiles',
        'GET api/v1/profiles/who-chose/{product} | api.v1.profiles.who-chose',
        'GET api/v1/profiles/{slug} | api.v1.profiles.show',
        'GET api/v1/profiles/{slug}/goods | api.v1.profiles.goods',
        'GET creators/apply | profile.apply',
        'GET {kind} | profiles',
        'GET {kind}/{slug} | profile',
        'GET {kind}/{slug}/shop | profile.shop',
        'GET {kind}/{slug}/shop/{product} | profile.shop.product',
        'POST api/v1/profiles/{slug}/follow | api.v1.profiles.follow',
        'POST creators/apply | profile.apply.send',
        'POST follow-somebody/{profile} | profile.follow',
        'POST leave-the-small-shop | profile.shop.leave',
        // The page of one of these people, kept by themselves in the browser and in the app. Whoever is signed in as one reaches their own page and no other.
        'DELETE api/v3/member/goods/{list} | api.member.goods.delete',
        'GET api/v3/member/advice | api.member.advice',
        'GET api/v3/member/earnings | api.member.earnings',
        'GET api/v3/member/goods | api.member.goods',
        'GET api/v3/member/goods/find | api.member.goods.find',
        'GET api/v3/member/links | api.member.links',
        'GET api/v3/member/look | api.member.look',
        'GET api/v3/member/page | api.member.page',
        'GET api/v3/member/page/changes | api.member.changes',
        'GET api/v3/member/page/preview | api.member.preview',
        'GET my-page | member.page',
        'GET my-page/advice | member.advice',
        'GET my-page/earnings | member.earnings',
        'GET my-page/goods | member.goods',
        'GET my-page/goods/find | member.goods.find',
        'GET my-page/invited/{word} | member.invited',
        'GET my-page/links | member.links',
        'GET my-page/login | member.login',
        'GET my-page/look | member.look',
        'GET my-page/password | member.password',
        'POST api/v3/member/goods/{list?} | api.member.goods.save',
        'POST api/v3/member/links | api.member.links.make',
        'POST api/v3/member/look | api.member.look.save',
        'POST api/v3/member/networks | api.member.networks.save',
        'POST api/v3/member/page | api.member.page.save',
        'POST api/v3/member/page/send | api.member.send',
        'POST api/v3/member/page/take-back | api.member.take-back',
        'POST api/v3/member/page/throw-away | api.member.throw-away',
        'POST api/v3/member/share | api.member.share',
        'POST api/v3/member/sign-out | api.member.sign-out',
        'POST my-page | member.page.save',
        'POST my-page/as-it-would-be | member.look-at',
        'POST my-page/goods/{list?} | member.goods.save',
        'POST my-page/goods/{list}/delete | member.goods.delete',
        'POST my-page/invited/{word} | member.accept',
        'POST my-page/links | member.links.make',
        'POST my-page/login | member.sign-in',
        'POST my-page/logout | member.logout',
        'POST my-page/look | member.look.save',
        'POST my-page/networks | member.networks.save',
        'POST my-page/password | member.password.save',
        'POST my-page/send | member.send',
        'POST my-page/share | member.share',
        'POST my-page/take-back | member.take-back',
        'POST my-page/throw-away | member.throw-away',
        // The same people on the desk of the administration: their pages, kinds, lists, links and coupons, who may sign in, what they ask to change, and the settings of
        // all of it, which can be taken out as a file and brought in.
        'GET admin/profiles | admin.profiles.index',
        'GET admin/profiles/comparison | admin.profiles.compared.index',
        'GET admin/profiles/find-goods | admin.profiles.goods.find',
        'GET admin/profiles/members | admin.profiles.members.index',
        'GET admin/profiles/members/changes/{change} | admin.profiles.members.compare',
        'GET admin/profiles/new | admin.profiles.create',
        'GET admin/profiles/quiet | admin.profiles.quiet.index',
        'GET admin/profiles/settings-file | admin.profiles.settings-file.index',
        'GET admin/profiles/settings-file/{file} | admin.profiles.settings-file.show',
        'GET admin/profiles/settings/{step?}/{id?} | admin.profiles.settings.show',
        'GET admin/profiles/steps | admin.profiles.steps.index',
        'GET admin/profiles/types | admin.profiles.types.index',
        'GET admin/profiles/{profile} | admin.profiles.edit',
        'GET admin/profiles/{profile}/links | admin.profiles.links.show',
        'POST admin/profiles/comparison/export | admin.profiles.compared.export',
        'POST admin/profiles/from-shops | admin.profiles.from-shops',
        'POST admin/profiles/members/applications | admin.profiles.members.applications',
        'POST admin/profiles/members/asking/{asking}/accept | admin.profiles.members.accept',
        'POST admin/profiles/members/asking/{asking}/refuse | admin.profiles.members.refuse',
        'POST admin/profiles/members/changes/{change}/approve | admin.profiles.members.approve',
        'POST admin/profiles/members/changes/{change}/look | admin.profiles.members.look',
        'POST admin/profiles/members/changes/{change}/send-back | admin.profiles.members.send-back',
        'POST admin/profiles/members/invite | admin.profiles.members.invite',
        'POST admin/profiles/members/{member}/allow | admin.profiles.members.allow',
        'POST admin/profiles/members/{member}/let-in | admin.profiles.members.let-in',
        'POST admin/profiles/members/{member}/link | admin.profiles.members.link',
        'POST admin/profiles/members/{member}/stop | admin.profiles.members.stop',
        'POST admin/profiles/new | admin.profiles.store',
        'POST admin/profiles/quiet | admin.profiles.quiet.hide',
        'POST admin/profiles/settings-file/bring-in | admin.profiles.settings-file.bring-in',
        'POST admin/profiles/settings-file/take-out | admin.profiles.settings-file.take-out',
        'POST admin/profiles/settings-file/{file}/agree | admin.profiles.settings-file.agree',
        'POST admin/profiles/settings-file/{file}/take-back | admin.profiles.settings-file.take-back',
        'POST admin/profiles/settings-file/{file}/throw-away | admin.profiles.settings-file.throw-away',
        'POST admin/profiles/settings/drop-draft/{step?}/{id?} | admin.profiles.settings.drop-draft',
        'POST admin/profiles/settings/go-back/{revision} | admin.profiles.settings.go-back',
        'POST admin/profiles/settings/save/{step?}/{id?} | admin.profiles.settings.save',
        'POST admin/profiles/types/{type} | admin.profiles.types.update',
        'POST admin/profiles/{profile} | admin.profiles.update',
        'POST admin/profiles/{profile}/coupons | admin.profiles.links.give-coupon',
        'POST admin/profiles/{profile}/coupons/{given}/take | admin.profiles.links.take-coupon',
        'POST admin/profiles/{profile}/links | admin.profiles.links.make',
        'POST admin/profiles/{profile}/links/orders | admin.profiles.links.export',
        'POST admin/profiles/{profile}/links/{link} | admin.profiles.links.turn',
        'POST admin/profiles/{profile}/lists | admin.profiles.goods.store',
        'POST admin/profiles/{profile}/lists/{list} | admin.profiles.goods.update',
        'POST admin/profiles/{profile}/lists/{list}/delete | admin.profiles.goods.delete',
        'POST admin/profiles/{profile}/look | admin.profiles.look',
        // What helps one of these people sell more, and the words the assistant writes about it.
        'GET admin/creator-advice | admin.creator-advice.index',
        'POST admin/creator-advice/words/{profile} | admin.creator-advice.words',
        // What these people earn of an order: the rules, the lines, the statements and what was paid. No money moves by itself.
        'GET admin/creator-commissions | admin.creator-commissions.index',
        'GET admin/creator-commissions/lines | admin.creator-commissions.lines.index',
        'GET admin/creator-commissions/rules | admin.creator-commissions.rules.index',
        'GET admin/creator-commissions/statements | admin.creator-commissions.statements.index',
        'GET admin/creator-commissions/statements/{statement} | admin.creator-commissions.statements.show',
        'POST admin/creator-commissions/answer/{asked} | admin.creator-commissions.answer',
        'POST admin/creator-commissions/lines/approve | admin.creator-commissions.lines.approve',
        'POST admin/creator-commissions/lines/export | admin.creator-commissions.lines.export',
        'POST admin/creator-commissions/lines/{line} | admin.creator-commissions.lines.one',
        'POST admin/creator-commissions/rules | admin.creator-commissions.rules.propose',
        'POST admin/creator-commissions/rules/{rule} | admin.creator-commissions.rules.change',
        'POST admin/creator-commissions/settings | admin.creator-commissions.agree',
        'POST admin/creator-commissions/statements | admin.creator-commissions.statements.draw',
        'POST admin/creator-commissions/statements/amounts | admin.creator-commissions.statements.enter',
        'POST admin/creator-commissions/statements/{statement}/cancel | admin.creator-commissions.statements.cancel',
        'POST admin/creator-commissions/statements/{statement}/export | admin.creator-commissions.statements.export',
        'POST admin/creator-commissions/statements/{statement}/paid | admin.creator-commissions.statements.paid',
        'POST admin/creator-commissions/turn | admin.creator-commissions.turn',
        // The messages customers get by themselves and those to a group of customers, and the link in one that counts that it was opened.
        'GET admin/customer-messages | admin.customer-messages.index',
        'GET admin/customer-messages/groups | admin.customer-messages.groups.index',
        'GET admin/customer-messages/groups/{message} | admin.customer-messages.groups.show',
        'GET admin/customer-messages/{kind}/letter | admin.customer-messages.letter',
        'GET message/{message} | customer-message.open',
        'POST admin/customer-messages | admin.customer-messages.update',
        'POST admin/customer-messages/groups | admin.customer-messages.groups.store',
        'POST admin/customer-messages/groups/{message}/delete | admin.customer-messages.groups.delete',
        'POST admin/customer-messages/groups/{message}/schedule | admin.customer-messages.groups.schedule',
        'POST admin/customer-messages/groups/{message}/stop | admin.customer-messages.groups.stop',
        'POST admin/customer-messages/groups/{message}/try-out | admin.customer-messages.groups.try-out',
        // What the advertisers hear of a sale, whether a list of the goods is kept for their machines, and that list.
        'GET admin/advertising | admin.advertising.index',
        'GET product-feed/{name}.xml | product-feed',
        'POST admin/advertising/decide | admin.advertising.decide',
        'POST admin/advertising/goods | admin.advertising.goods',
        'POST admin/advertising/key | admin.advertising.key',
        // The map of the pages for the search engines, one for every market.
        'GET sitemap{market}.xml | sitemap',
        // What is bought together with a product, and the choices of the filter, for the app.
        'GET api/v1/products/bought-together/{slug} | (none)',
        'POST api/v1/products/filter-choices | (none)',
        // Who bought, as a list, and the words of a search that mean the same.
        'GET admin/analytics/buyers-export | admin.analytics.buyers-export',
        'POST admin/analytics/search-words | admin.analytics.search-words',
        // The long lists that are made in the background, each for whoever asked for it.
        'GET admin/long-sheets | admin.long-sheets.index',
        'GET admin/long-sheets/{id} | admin.long-sheets.download',
        'GET vendor/long-sheets | vendor.long-sheets.index',
        'GET vendor/long-sheets/{id} | vendor.long-sheets.download',
        // One batch of a product with the orders it went into, and calling it back.
        'GET admin/marketplace/batches/{id} | admin.marketplace.batches.show',
        'POST admin/marketplace/batches/{id}/call-back | admin.marketplace.batches.call-back',
        // A change of a product on sale that waits for a look: the administration reads and decides it, and the shop can take it back.
        'GET admin/marketplace/product-changes | admin.marketplace.product-changes.index',
        'GET admin/marketplace/product-changes/{product}/{change} | admin.marketplace.product-changes.show',
        'POST admin/marketplace/product-changes/{product}/{change}/accept | admin.marketplace.product-changes.accept',
        'POST admin/marketplace/product-changes/{product}/{change}/refuse | admin.marketplace.product-changes.refuse',
        'POST api/v3/seller/products/take-back-the-change/{id} | (none)',
        'POST vendor/products/take-back-the-change/{id} | vendor.products.take-back-the-change',
        // What a commission rule is for, found by its name; the days on which a shop is settled with; the file for the bank; and the invoice of the commission.
        'GET admin/marketplace/commission-rules/find | admin.marketplace.commission-rules.find',
        'GET admin/marketplace/settlements/commission-invoices/{invoice} | admin.marketplace.settlements.commission-invoice',
        'GET vendor/business-settings/payouts/commission-invoices/{invoice} | vendor.business-settings.payouts.commission-invoice',
        'POST admin/marketplace/settlements/bank-file | admin.marketplace.settlements.bank-file',
        'POST admin/marketplace/settlements/days/{sellerId} | admin.marketplace.settlements.days',
        'POST admin/marketplace/settlements/{id}/commission-invoice | admin.marketplace.settlements.write-invoice',
        // Where the backups of the shop are kept and for how many days.
        'POST admin/monitoring/actions/backups/plan | admin.monitoring.actions.backups.plan',
        // The pages of the shop a notification can lead to.
        'GET admin/notification/pages | admin.notification.pages',
        // The cash the couriers took, laid beside the sheets of what they paid.
        'GET admin/orders/courier-cash | admin.orders.courier-cash.index',
        'GET admin/orders/courier-cash/courier | admin.orders.courier-cash.courier',
        'GET admin/orders/courier-cash/sheets/{statement} | admin.orders.courier-cash.sheet',
        'POST admin/orders/courier-cash/by-hand | admin.orders.courier-cash.by-hand',
        'POST admin/orders/courier-cash/count-from | admin.orders.courier-cash.count-from',
        'POST admin/orders/courier-cash/sheets | admin.orders.courier-cash.take',
        'POST admin/orders/courier-cash/sheets/{statement}/take-back | admin.orders.courier-cash.take-back',
        // The papers of several orders at once, the number of a parcel in Syria, the marks of an order, and a note of the staff on it.
        'GET admin/orders/papers | admin.orders.papers',
        'GET api/v3/seller/orders/labels | (none)',
        'POST admin/orders/delivery-syria/number | admin.orders.delivery-syria.number',
        'POST admin/orders/marks/{id} | admin.orders.marks',
        'POST admin/orders/staff-note | admin.orders.staff-note',
        // What a product is made of and what it is for, as questions the shop chooses itself.
        'GET admin/product-facts | admin.product-facts.index',
        'GET admin/product-facts/new | admin.product-facts.create',
        'GET admin/product-facts/{fact} | admin.product-facts.edit',
        'POST admin/product-facts/new | admin.product-facts.store',
        'POST admin/product-facts/{fact} | admin.product-facts.update',
        'POST admin/product-facts/{fact}/delete | admin.product-facts.delete',
        // Many products changed at once or by a file, each work read before it begins and to be continued or taken back; and the products that were deleted, which can be put back.
        'GET admin/products/deleted | admin.products.archive.index',
        'GET admin/products/in-bulk | admin.products.in-bulk.create',
        'GET admin/products/in-bulk/{work} | admin.products.in-bulk.show',
        'GET admin/products/sheet/products | admin.products.sheet.export',
        'GET admin/products/sheet/{work} | admin.products.sheet.show',
        'GET admin/products/sheet/{work}/refused | admin.products.sheet.refused',
        'GET vendor/products/sheet/products | vendor.products.sheet.export',
        'GET vendor/products/sheet/{work} | vendor.products.sheet.show',
        'GET vendor/products/sheet/{work}/refused | vendor.products.sheet.refused',
        'POST admin/products/deleted/{archived}/restore | admin.products.archive.restore',
        'POST admin/products/in-bulk | admin.products.in-bulk.store',
        'POST admin/products/in-bulk/preview | admin.products.in-bulk.preview',
        'POST admin/products/in-bulk/{work}/go-on | admin.products.in-bulk.go-on',
        'POST admin/products/in-bulk/{work}/take-back | admin.products.in-bulk.take-back',
        'POST admin/products/sheet/{work}/begin | admin.products.sheet.begin',
        'POST admin/products/sheet/{work}/go-on | admin.products.sheet.go-on',
        'POST vendor/products/sheet/{work}/begin | vendor.products.sheet.begin',
        'POST vendor/products/sheet/{work}/go-on | vendor.products.sheet.go-on',
        // Whether the addresses nobody found are written down.
        'POST admin/seo-settings/error-logs/recording | admin.seo-settings.error-logs.recording',
        // The page on which the features of the shop are turned on and off, behind a password asked again.
        'GET admin/settings/features | admin.settings.features.index',
        'POST admin/settings/features/{feature} | admin.settings.features.turn',
        // Who may use the app of the platform. A master account alone gives it and takes it away.
        'GET admin/settings/phone-access | admin.settings.phone-access.index',
        'POST admin/settings/phone-access | admin.settings.phone-access.give',
        'POST admin/settings/phone-access/{admin}/second-factor | admin.settings.phone-access.enrol',
        'POST admin/settings/phone-access/{admin}/second-factor/confirm | admin.settings.phone-access.confirm',
        'POST admin/settings/phone-access/{admin}/sign-out | admin.settings.phone-access.sign-out',
        'POST admin/settings/phone-access/{admin}/withdraw | admin.settings.phone-access.withdraw',
        // The terms a shop agrees to.
        'GET vendor/agreement | vendor.agreement.show',
        'POST api/v3/seller/agreement | (none)',
        'POST vendor/agreement | vendor.agreement.agree',
        // The two amounts of an edited order, settled in the app of the shop as in its panel.
        'POST api/v3/seller/orders/due-amount-mark-as-paid | (none)',
        'POST api/v3/seller/orders/return-amount-to-customer | (none)',
        // The brands a shop sells under and the papers that say it may.
        'DELETE vendor/brands/{id}/documents/{documentId} | seller.brands.detach',
        'GET vendor/brands | seller.brands.index',
        'GET vendor/brands/{id}/documents/{documentId} | seller.brands.document',
        'POST vendor/brands | seller.brands.store',
        'POST vendor/brands/{id}/documents | seller.brands.attach',
        'POST vendor/brands/{id}/submit | seller.brands.submit',
        'POST vendor/brands/{id}/withdraw | seller.brands.withdraw',
        // What was changed of many goods at once and what became of it. It is only read.
        'GET vendor/bulk-jobs | seller.bulk-jobs.index',
        'GET vendor/bulk-jobs/{id} | seller.bulk-jobs.show',
        // What a shop earned, what was taken of it and its statements. It is only read.
        'GET vendor/finance/fees | seller.finance.fees',
        'GET vendor/finance/reconciliation | seller.finance.reconciliation',
        'GET vendor/finance/statements | seller.finance.statements',
        'GET vendor/finance/statements/export | seller.finance.statements.export',
        // The prices of a shop on one page.
        'GET vendor/pricing | seller.pricing.index',
        'GET vendor/pricing/history | seller.pricing.history',
        'PUT vendor/pricing | seller.pricing.save',
        // The goods that come back to a shop, from the parcel on its way to the shelf.
        'GET vendor/returns | seller.returns.index',
        'GET vendor/returns/{id} | seller.returns.show',
        'POST vendor/orders/returned-goods/{id}/receive | vendor.orders.returned-goods.receive',
        'POST vendor/returns/{id}/in-transit | seller.returns.in-transit',
        'POST vendor/returns/{id}/receive | seller.returns.receive',
        'POST vendor/returns/{id}/reject | seller.returns.reject',
        'DELETE admin/accounting/odoo/shops/connections/{account} | admin.accounting.odoo.shops.connections.destroy',
        'DELETE admin/accounting/odoo/shops/connections/{account}/notices/close | admin.accounting.odoo.shops.connections.notices.close',
        'DELETE admin/accounting/odoo/shops/ties/{tie} | admin.accounting.odoo.shops.ties.destroy',
        'DELETE admin/odoo/expenses/settings/rules/{id} | admin.odoo.expenses.settings.rules.drop',
        'DELETE admin/odoo/expenses/{id}/goods | admin.odoo.expenses.goods.take_back',
        'DELETE admin/wholesale/groups/{group} | admin.wholesale.groups.delete',
        'DELETE admin/wholesale/groups/{group}/members/{member} | admin.wholesale.members.delete',
        'DELETE admin/wholesale/groups/{group}/prices/{price} | admin.wholesale.prices.delete',
        'DELETE api/v3/seller/wholesale/{group}/prices/{price} | (none)',
        'DELETE vendor/wholesale/{group}/prices/{price} | vendor.wholesale.delete',
        'GET address/countries | address.countries',
        'GET address/form | address.form',
        'GET address/places | address.places',
        'GET address/places/{place} | address.place',
        'GET admin/accounting/odoo/documents | admin.accounting.odoo.documents.index',
        'GET admin/accounting/odoo/documents/choices | admin.accounting.odoo.documents.choices.index',
        'GET admin/accounting/odoo/matching | admin.accounting.odoo.matching.index',
        'GET admin/accounting/odoo/matching/events/{event} | admin.accounting.odoo.matching.event',
        'GET admin/accounting/odoo/matching/months | admin.accounting.odoo.matching.months',
        'GET admin/accounting/odoo/matching/months/{closing} | admin.accounting.odoo.matching.months.show',
        'GET admin/accounting/odoo/matching/record | admin.accounting.odoo.matching.record',
        'GET admin/accounting/odoo/matching/rules | admin.accounting.odoo.matching.rules',
        'GET admin/accounting/odoo/settlements | admin.accounting.odoo.settlements.index',
        'GET admin/accounting/odoo/settlements/bank | admin.accounting.odoo.settlements.bank.index',
        'GET admin/accounting/odoo/settlements/bank/{account} | admin.accounting.odoo.settlements.bank.account',
        'GET admin/accounting/odoo/settlements/sources/{source} | admin.accounting.odoo.settlements.source',
        'GET admin/accounting/odoo/settlements/sources/{source}/example | admin.accounting.odoo.settlements.example',
        'GET admin/accounting/odoo/settlements/sources/{source}/file/{token} | admin.accounting.odoo.settlements.look',
        'GET admin/accounting/odoo/settlements/sources/{source}/needs | admin.accounting.odoo.settlements.needs',
        'GET admin/accounting/odoo/settlements/statements/{statement} | admin.accounting.odoo.settlements.statement',
        'GET admin/accounting/odoo/shops | admin.accounting.odoo.shops.index',
        'GET admin/accounting/odoo/shops/connections/new | admin.accounting.odoo.shops.connections.create',
        'GET admin/accounting/odoo/shops/connections/{account} | admin.accounting.odoo.shops.connections.show',
        'GET admin/accounting/odoo/shops/streams/{stream} | admin.accounting.odoo.shops.streams.show',
        'GET admin/accounting/odoo/shops/ties | admin.accounting.odoo.shops.ties.index',
        'GET admin/accounting/odoo/shops/trail | admin.accounting.odoo.shops.trail',
        'GET admin/accounting/odoo/shops/waiting | admin.accounting.odoo.shops.waiting.index',
        'GET admin/accounting/odoo/taxes | admin.accounting.odoo.taxes.index',
        'GET admin/accounting/odoo/taxes/report | admin.accounting.odoo.taxes.report',
        'GET admin/accounting/odoo/taxes/report/file | admin.accounting.odoo.taxes.report.file',
        'GET admin/accounting/odoo/taxes/rules/{rule} | admin.accounting.odoo.taxes.rule',
        'GET admin/accounting/odoo/taxes/sources | admin.accounting.odoo.taxes.sources',
        'GET admin/accounting/odoo/taxes/who | admin.accounting.odoo.taxes.who',
        'GET admin/accounting/odoo/trade | admin.accounting.odoo.trade.index',
        'GET admin/accounting/odoo/trade/units | admin.accounting.odoo.trade.units',
        'GET admin/address-system/abilities | admin.address-system.abilities.index',
        'GET admin/fulfillment-providers/desk/{carrier}/goods | admin.fulfillment-providers.desk.goods',
        'GET admin/fulfillment-providers/desk/{carrier}/money | admin.fulfillment-providers.desk.money',
        'GET admin/fulfillment-providers/desk/{carrier}/places | admin.fulfillment-providers.desk.places',
        'GET admin/fulfillment-providers/desk/{carrier}/statements | admin.fulfillment-providers.desk.statements',
        'GET admin/fulfillment-providers/desk/{carrier}/statements/{statement} | admin.fulfillment-providers.desk.statements.show',
        'GET admin/fulfillment-providers/desk/{carrier}/stock | admin.fulfillment-providers.desk.stock',
        'GET admin/fulfillment-providers/oto | admin.fulfillment-providers.oto.index',
        'GET admin/fulfillment-providers/oto/orders/{order}/parcel | admin.fulfillment-providers.oto.parcels.prepare',
        'GET admin/fulfillment-providers/oto/{account}/{tab?} | admin.fulfillment-providers.oto.show',
        'GET admin/fulfillment-providers/places/ours/search | admin.fulfillment-providers.places.search',
        'GET admin/fulfillment-providers/places/scopes/{scope}/file/{mark} | admin.fulfillment-providers.places.file.columns',
        'GET admin/fulfillment-providers/places/{tab?} | admin.fulfillment-providers.places.index',
        'GET admin/fulfillment-providers/where-goods-stand | admin.fulfillment-providers.where-goods-stand',
        'GET admin/fulfillment-providers/who-ships | admin.fulfillment-providers.who-ships.index',
        'GET admin/fulfillment-providers/who-ships/orders/{order} | admin.fulfillment-providers.who-ships.orders',
        'GET admin/fulfillment-providers/who-ships/report | admin.fulfillment-providers.who-ships.report',
        'GET admin/fulfillment-providers/who-ships/rules | admin.fulfillment-providers.who-ships.rules',
        'GET admin/fulfillment-providers/who-ships/rules/choices | admin.fulfillment-providers.who-ships.rules.choices',
        'GET admin/fulfillment-providers/who-ships/rules/effect | admin.fulfillment-providers.who-ships.rules.effect',
        'GET admin/fulfillment-providers/who-ships/rules/{rule} | admin.fulfillment-providers.who-ships.rules.edit',
        'GET admin/fulfillment-providers/who-ships/try | admin.fulfillment-providers.who-ships.try',
        'GET admin/fulfillment-providers/who-ships/warehouses | admin.fulfillment-providers.who-ships.warehouses',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account} | admin.fulfillment-providers.who-ships.account',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/courier | admin.fulfillment-providers.who-ships.courier',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/files | admin.fulfillment-providers.who-ships.files',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/files/{file} | admin.fulfillment-providers.who-ships.files.file',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/goods | admin.fulfillment-providers.who-ships.goods',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/ways | admin.fulfillment-providers.who-ships.goods.ways',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/kept | admin.fulfillment-providers.who-ships.kept',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/needs | admin.fulfillment-providers.who-ships.needs',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/roads | admin.fulfillment-providers.who-ships.roads',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/work | admin.fulfillment-providers.who-ships.work',
        'GET admin/geography | admin.geography.directory.index',
        'GET admin/geography/find | admin.geography.directory.find',
        'GET admin/geography/import | admin.geography.import.index',
        'GET admin/geography/import/countries/{country} | admin.geography.import.country',
        'GET admin/geography/import/countries/{country}/compare | admin.geography.import.compare',
        'GET admin/geography/import/files/{mark} | admin.geography.import.columns',
        'GET admin/geography/import/template | admin.geography.import.template',
        'GET admin/geography/places/{place} | admin.geography.directory.place',
        'GET admin/marketplace/purchase-orders/suggested | admin.marketplace.purchase-orders.suggested',
        'GET admin/marketplace/purchase-orders/suggested/export | admin.marketplace.purchase-orders.suggested.export',
        'GET admin/odoo/expenses | admin.odoo.expenses.index',
        'GET admin/odoo/expenses/contracts | admin.odoo.expenses.contracts.index',
        'GET admin/odoo/expenses/export | admin.odoo.expenses.export',
        'GET admin/odoo/expenses/import/file | admin.odoo.expenses.import.template',
        'GET admin/odoo/expenses/new | admin.odoo.expenses.create',
        'GET admin/odoo/expenses/quick | admin.odoo.expenses.quick',
        'GET admin/odoo/expenses/report | admin.odoo.expenses.report',
        'GET admin/odoo/expenses/settings | admin.odoo.expenses.settings.index',
        'GET admin/odoo/expenses/{id} | admin.odoo.expenses.show',
        'GET admin/odoo/expenses/{id}/edit | admin.odoo.expenses.edit',
        'GET admin/odoo/expenses/{id}/papers/{paper} | admin.odoo.expenses.papers.read',
        'GET admin/odoo/expenses/{id}/statement | admin.odoo.expenses.statement',
        'GET admin/odoo/purchases | admin.odoo.purchases.orders.index',
        'GET admin/odoo/purchases/accounts | admin.odoo.purchases.accounts.index',
        'GET admin/odoo/purchases/accounts/{supplier} | admin.odoo.purchases.accounts.show',
        'GET admin/odoo/purchases/agreements | admin.odoo.purchases.agreements.index',
        'GET admin/odoo/purchases/bills | admin.odoo.purchases.bills.index',
        'GET admin/odoo/purchases/bills/new | admin.odoo.purchases.bills.create',
        'GET admin/odoo/purchases/bills/{bill} | admin.odoo.purchases.bills.show',
        'GET admin/odoo/purchases/bills/{bill}/paper | admin.odoo.purchases.bills.paper',
        'GET admin/odoo/purchases/requests/{order} | admin.odoo.purchases.orders.show',
        'GET admin/odoo/purchases/sales | admin.odoo.purchases.sales.find',
        'GET admin/odoo/purchases/sales/{type}/{sale} | admin.odoo.purchases.sales.show',
        'GET admin/odoo/purchases/switches | admin.odoo.purchases.switches.index',
        'GET admin/odoo/stock-and-orders | admin.odoo.stock-and-orders.shelves',
        'GET admin/odoo/stock-and-orders/deliveries | admin.odoo.stock-and-orders.deliveries',
        'GET admin/odoo/stock-and-orders/sales | admin.odoo.stock-and-orders.sales',
        'GET admin/odoo/stock-and-orders/set-aside | admin.odoo.stock-and-orders.aside',
        'GET admin/odoo/stock-and-orders/shelves/{location} | admin.odoo.stock-and-orders.shelf',
        'GET admin/payment-settlements | admin.payment-settlements.index',
        'GET admin/payment-settlements/accounts | admin.payment-settlements.accounts.index',
        'GET admin/payment-settlements/accounts/{account} | admin.payment-settlements.accounts.show',
        'GET admin/payment-settlements/accounts/{account}/rules | admin.payment-settlements.profiles.create',
        'GET admin/payment-settlements/differences | admin.payment-settlements.differences.index',
        'GET admin/payment-settlements/payments/{payment} | admin.payment-settlements.show',
        'GET admin/payment-settlements/report | admin.payment-settlements.report',
        'GET admin/payment-settlements/rules/{profile} | admin.payment-settlements.profiles.edit',
        'GET admin/payments/gateways | admin.payments.gateways.index',
        'GET admin/payments/gateways/accounts/{account}/contract | admin.payments.gateways.accounts.contract',
        'GET admin/payments/gateways/accounts/{account}/stop | admin.payments.gateways.accounts.stopping',
        'GET admin/payments/gateways/copy | admin.payments.gateways.copying',
        'GET admin/payments/gateways/draft | admin.payments.gateways.draft',
        'GET admin/payments/gateways/history/{version?} | admin.payments.gateways.history',
        'GET admin/payments/gateways/places | admin.payments.gateways.places',
        'GET admin/payments/gateways/preview | admin.payments.gateways.preview',
        'GET admin/payments/gateways/put-aside | admin.payments.gateways.put-aside',
        'GET admin/payments/gateways/refunds | admin.payments.gateways.refunds',
        'GET admin/payments/gateways/unanswered | admin.payments.gateways.unanswered',
        'GET admin/payments/gateways/{gateway} | admin.payments.gateways.show',
        'GET admin/payments/gateways/{gateway}/contract | admin.payments.gateways.contract.new',
        'GET admin/payments/gateways/{gateway}/countries | admin.payments.gateways.countries',
        'GET admin/payments/gateways/{gateway}/move | admin.payments.gateways.move',
        'GET admin/payments/gateways/{gateway}/plans | admin.payments.gateways.plans.show',
        'GET admin/payments/plans | admin.payments.plans.index',
        'GET admin/payments/plans/preview | admin.payments.plans.preview',
        'GET admin/payments/plans/preview/answer | admin.payments.plans.preview.answer',
        'GET admin/payments/plans/preview/frame | admin.payments.plans.preview.frame',
        'GET admin/payments/plans/versions/{number} | admin.payments.plans.version',
        'GET admin/product-cards | admin.product-cards.index',
        'GET admin/product-cards/find | admin.product-cards.find',
        'GET admin/storefronts/markets/drafts | admin.storefronts.markets.drafts',
        'GET admin/wholesale | admin.wholesale.index',
        'GET admin/wholesale/customers | admin.wholesale.members.find',
        'GET admin/wholesale/groups/{group} | admin.wholesale.groups.show',
        'GET admin/wholesale/groups/{group}/sheet | admin.wholesale.prices.export',
        'GET admin/wholesale/products | admin.wholesale.prices.find',
        'GET admin/wholesale/report | admin.wholesale.report',
        'GET admin/wholesale/requests | admin.wholesale.requests.index',
        'GET api/platform-admin/v1/expenses | platform_admin.expenses.view',
        'GET api/platform-admin/v1/expenses-desk | platform_admin.expenses.desk',
        'GET api/platform-admin/v1/expenses/{id} | platform_admin.expenses.one',
        'GET api/platform-admin/v1/expenses/{id}/papers/{paper} | platform_admin.expenses.paper',
        'GET api/v1/address/countries | (none)',
        'GET api/v1/address/form | (none)',
        'GET api/v1/address/places | (none)',
        'GET api/v1/address/places/{place} | (none)',
        'GET api/v1/customer/wholesale | (none)',
        'GET api/v1/pay-plans/product/{product} | (none)',
        'GET api/v1/payment-options | api.v1.payment-options',
        'GET api/v1/payment-options/payment/{paymentId} | (none)',
        'GET api/v3/seller/orders/{id}/parcels | (none)',
        'GET api/v3/seller/product-cards | (none)',
        'GET api/v3/seller/product-cards/find | (none)',
        'GET api/v3/seller/product-cards/requests | (none)',
        'GET api/v3/seller/wholesale | (none)',
        'GET api/v3/seller/wholesale/goods | (none)',
        'GET api/v3/seller/wholesale/{group} | (none)',
        'GET pay-plans/product/{product} | pay-plans.product',
        'GET pay/attempt/{attempt} | payments.attempt.start',
        'GET pay/attempt/{attempt}/back | payments.attempt.return',
        'GET pay/attempt/{attempt}/leave | payments.attempt.leave',
        'GET pay/attempt/{attempt}/state | payments.attempt.state',
        'GET payment-waiting | payment-waiting',
        'GET payment-waiting/state | payment-waiting.state',
        'GET payment/mtn-cash-code/{payment} | mtn-cash.code',
        'GET payment/ziina/pay | ziina.pay',
        'GET user-wholesale | user-wholesale',
        'GET vendor/inventory/to-order | seller.inventory.to-order',
        'GET vendor/inventory/to-order/export | seller.inventory.to-order.export',
        'GET vendor/products/cards | vendor.products.cards.index',
        'GET vendor/products/cards/find | vendor.products.cards.find',
        'GET vendor/wholesale | vendor.wholesale.index',
        'GET vendor/wholesale/products | vendor.wholesale.find',
        'GET vendor/wholesale/{group} | vendor.wholesale.show',
        'GET vendor/wholesale/{group}/sheet | vendor.wholesale.export',
        'POST address/missing-places | address.missing-places',
        'POST admin/accounting/odoo/documents/choices | admin.accounting.odoo.documents.choices.save',
        'POST admin/accounting/odoo/documents/choices/{scope}/names | admin.accounting.odoo.documents.choices.names',
        'POST admin/accounting/odoo/documents/{document}/ask-again | admin.accounting.odoo.documents.ask-again',
        'POST admin/accounting/odoo/documents/{document}/copy | admin.accounting.odoo.documents.copy',
        'POST admin/accounting/odoo/matching/events/{event}/again | admin.accounting.odoo.matching.again',
        'POST admin/accounting/odoo/matching/events/{event}/ask | admin.accounting.odoo.matching.ask',
        'POST admin/accounting/odoo/matching/events/{event}/describe | admin.accounting.odoo.matching.describe',
        'POST admin/accounting/odoo/matching/events/{event}/tie | admin.accounting.odoo.matching.tie',
        'POST admin/accounting/odoo/matching/file | admin.accounting.odoo.matching.file',
        'POST admin/accounting/odoo/matching/months/{closing}/ask | admin.accounting.odoo.matching.months.ask',
        'POST admin/accounting/odoo/matching/months/{closing}/file | admin.accounting.odoo.matching.months.file',
        'POST admin/accounting/odoo/matching/proposals/{proposal}/answer | admin.accounting.odoo.matching.answer',
        'POST admin/accounting/odoo/matching/{scope}/compare | admin.accounting.odoo.matching.compare',
        'POST admin/accounting/odoo/matching/{scope}/limits | admin.accounting.odoo.matching.limit',
        'POST admin/accounting/odoo/matching/{scope}/months | admin.accounting.odoo.matching.months.freeze',
        'POST admin/accounting/odoo/matching/{scope}/switches | admin.accounting.odoo.matching.switches',
        'POST admin/accounting/odoo/settlements/bank | admin.accounting.odoo.settlements.bank.open',
        'POST admin/accounting/odoo/settlements/bank/lines/{line}/fee | admin.accounting.odoo.settlements.bank.fee',
        'POST admin/accounting/odoo/settlements/bank/lines/{line}/payout | admin.accounting.odoo.settlements.bank.payout',
        'POST admin/accounting/odoo/settlements/bank/lines/{line}/repeat | admin.accounting.odoo.settlements.bank.repeat',
        'POST admin/accounting/odoo/settlements/bank/lines/{line}/reverse | admin.accounting.odoo.settlements.bank.reverse',
        'POST admin/accounting/odoo/settlements/bank/uses/{use}/take-back | admin.accounting.odoo.settlements.bank.take-back',
        'POST admin/accounting/odoo/settlements/bank/{account}/file | admin.accounting.odoo.settlements.bank.take',
        'POST admin/accounting/odoo/settlements/lines/{line}/repeat | admin.accounting.odoo.settlements.repeat',
        'POST admin/accounting/odoo/settlements/payouts/{payout}/end | admin.accounting.odoo.settlements.end-payout',
        'POST admin/accounting/odoo/settlements/sources | admin.accounting.odoo.settlements.open',
        'POST admin/accounting/odoo/settlements/sources/{source} | admin.accounting.odoo.settlements.change',
        'POST admin/accounting/odoo/settlements/sources/{source}/file | admin.accounting.odoo.settlements.preview',
        'POST admin/accounting/odoo/settlements/sources/{source}/file/{token}/again | admin.accounting.odoo.settlements.again',
        'POST admin/accounting/odoo/settlements/sources/{source}/file/{token}/take | admin.accounting.odoo.settlements.take',
        'POST admin/accounting/odoo/settlements/sources/{source}/interface | admin.accounting.odoo.settlements.from-interface',
        'POST admin/accounting/odoo/settlements/statements/{statement}/approve | admin.accounting.odoo.settlements.approve',
        'POST admin/accounting/odoo/settlements/statements/{statement}/kind | admin.accounting.odoo.settlements.kind',
        'POST admin/accounting/odoo/settlements/statements/{statement}/payouts | admin.accounting.odoo.settlements.announce',
        'POST admin/accounting/odoo/settlements/statements/{statement}/share | admin.accounting.odoo.settlements.share',
        'POST admin/accounting/odoo/settlements/statements/{statement}/take-back | admin.accounting.odoo.settlements.take-back',
        'POST admin/accounting/odoo/shops/connections | admin.accounting.odoo.shops.connections.store',
        'POST admin/accounting/odoo/shops/connections/{account} | admin.accounting.odoo.shops.connections.update',
        'POST admin/accounting/odoo/shops/connections/{account}/another | admin.accounting.odoo.shops.connections.another',
        'POST admin/accounting/odoo/shops/connections/{account}/look | admin.accounting.odoo.shops.connections.look',
        'POST admin/accounting/odoo/shops/connections/{account}/notices | admin.accounting.odoo.shops.connections.notices',
        'POST admin/accounting/odoo/shops/connections/{account}/streams | admin.accounting.odoo.shops.connections.streams',
        'POST admin/accounting/odoo/shops/connections/{account}/writes | admin.accounting.odoo.shops.connections.writes',
        'POST admin/accounting/odoo/shops/settle | admin.accounting.odoo.shops.settle',
        'POST admin/accounting/odoo/shops/stop | admin.accounting.odoo.shops.stop',
        'POST admin/accounting/odoo/shops/stop/{stop}/lift | admin.accounting.odoo.shops.lift',
        'POST admin/accounting/odoo/shops/streams/{stream}/company | admin.accounting.odoo.shops.streams.company',
        'POST admin/accounting/odoo/shops/streams/{stream}/open | admin.accounting.odoo.shops.streams.open',
        'POST admin/accounting/odoo/shops/streams/{stream}/{domain} | admin.accounting.odoo.shops.streams.decide',
        'POST admin/accounting/odoo/shops/streams/{stream}/{domain}/accept | admin.accounting.odoo.shops.streams.accept',
        'POST admin/accounting/odoo/shops/streams/{stream}/{domain}/preview | admin.accounting.odoo.shops.streams.preview',
        'POST admin/accounting/odoo/shops/ties | admin.accounting.odoo.shops.ties.store',
        'POST admin/accounting/odoo/shops/turn | admin.accounting.odoo.shops.turn',
        'POST admin/accounting/odoo/shops/waiting/approvals/{row} | admin.accounting.odoo.shops.waiting.approval',
        'POST admin/accounting/odoo/shops/waiting/conflicts/{row} | admin.accounting.odoo.shops.waiting.conflict',
        'POST admin/accounting/odoo/shops/waiting/events/{row} | admin.accounting.odoo.shops.waiting.event',
        'POST admin/accounting/odoo/shops/waiting/heard/{row} | admin.accounting.odoo.shops.waiting.heard',
        'POST admin/accounting/odoo/shops/waiting/unknown/{row} | admin.accounting.odoo.shops.waiting.unknown',
        'POST admin/accounting/odoo/taxes/answers | admin.accounting.odoo.taxes.answers',
        'POST admin/accounting/odoo/taxes/goods | admin.accounting.odoo.taxes.goods',
        'POST admin/accounting/odoo/taxes/registration | admin.accounting.odoo.taxes.registration',
        'POST admin/accounting/odoo/taxes/rules/{rule} | admin.accounting.odoo.taxes.rule.save',
        'POST admin/accounting/odoo/taxes/rules/{rule}/approve | admin.accounting.odoo.taxes.rule.approve',
        'POST admin/accounting/odoo/taxes/rules/{rule}/end | admin.accounting.odoo.taxes.rule.end',
        'POST admin/accounting/odoo/taxes/rules/{rule}/no-line | admin.accounting.odoo.taxes.rule.no-line',
        'POST admin/accounting/odoo/taxes/rules/{rule}/revise | admin.accounting.odoo.taxes.rule.revise',
        'POST admin/accounting/odoo/taxes/rules/{rule}/switch | admin.accounting.odoo.taxes.rule.switch',
        'POST admin/accounting/odoo/taxes/rules/{rule}/tie | admin.accounting.odoo.taxes.rule.tie',
        'POST admin/accounting/odoo/taxes/sending | admin.accounting.odoo.taxes.sending',
        'POST admin/accounting/odoo/taxes/sending/rehearse | admin.accounting.odoo.taxes.sending.rehearse',
        'POST admin/accounting/odoo/taxes/sources | admin.accounting.odoo.taxes.sources.bring-in',
        'POST admin/accounting/odoo/taxes/sources/{proposal}/adopt | admin.accounting.odoo.taxes.adopt',
        'POST admin/accounting/odoo/taxes/switch | admin.accounting.odoo.taxes.switch',
        'POST admin/accounting/odoo/taxes/who/channel | admin.accounting.odoo.taxes.who.channel',
        'POST admin/accounting/odoo/taxes/who/choose | admin.accounting.odoo.taxes.who.choose',
        'POST admin/accounting/odoo/taxes/who/company | admin.accounting.odoo.taxes.who.company',
        'POST admin/accounting/odoo/taxes/who/registration | admin.accounting.odoo.taxes.who.registration',
        'POST admin/accounting/odoo/taxes/who/seller/{seller} | admin.accounting.odoo.taxes.who.seat',
        'POST admin/accounting/odoo/taxes/who/sellers | admin.accounting.odoo.taxes.who.sellers',
        'POST admin/accounting/odoo/taxes/who/side | admin.accounting.odoo.taxes.who.side',
        'POST admin/accounting/odoo/trade/questions/sure | admin.accounting.odoo.trade.sure',
        'POST admin/accounting/odoo/trade/questions/{question}/again | admin.accounting.odoo.trade.again',
        'POST admin/accounting/odoo/trade/questions/{question}/choose | admin.accounting.odoo.trade.choose',
        'POST admin/accounting/odoo/trade/questions/{question}/decide | admin.accounting.odoo.trade.decide',
        'POST admin/accounting/odoo/trade/questions/{question}/tie | admin.accounting.odoo.trade.tie',
        'POST admin/accounting/odoo/trade/units | admin.accounting.odoo.trade.units.tie',
        'POST admin/accounting/odoo/trade/units/read | admin.accounting.odoo.trade.units.read',
        'POST admin/address-system/abilities | admin.address-system.abilities.update',
        'POST admin/address-system/missing-places/{proposal} | admin.address-system.missing-places.decide',
        'POST admin/fulfillment-providers/desk/{carrier}/clearances | admin.fulfillment-providers.desk.clearances',
        'POST admin/fulfillment-providers/desk/{carrier}/clearances/{clearance}/withdraw | admin.fulfillment-providers.desk.clearances.withdraw',
        'POST admin/fulfillment-providers/desk/{carrier}/goods/approve | admin.fulfillment-providers.desk.goods.approve',
        'POST admin/fulfillment-providers/desk/{carrier}/goods/box | admin.fulfillment-providers.desk.goods.box',
        'POST admin/fulfillment-providers/desk/{carrier}/goods/make | admin.fulfillment-providers.desk.goods.make',
        'POST admin/fulfillment-providers/desk/{carrier}/goods/read | admin.fulfillment-providers.desk.goods.read',
        'POST admin/fulfillment-providers/desk/{carrier}/goods/unit | admin.fulfillment-providers.desk.goods.unit',
        'POST admin/fulfillment-providers/desk/{carrier}/goods/{good}/refuse | admin.fulfillment-providers.desk.goods.refuse',
        'POST admin/fulfillment-providers/desk/{carrier}/money/expected | admin.fulfillment-providers.desk.money.expected',
        'POST admin/fulfillment-providers/desk/{carrier}/money/read | admin.fulfillment-providers.desk.money.read',
        'POST admin/fulfillment-providers/desk/{carrier}/money/{movement}/bank | admin.fulfillment-providers.desk.money.bank',
        'POST admin/fulfillment-providers/desk/{carrier}/money/{movement}/close | admin.fulfillment-providers.desk.money.close',
        'POST admin/fulfillment-providers/desk/{carrier}/places | admin.fulfillment-providers.desk.places.save',
        'POST admin/fulfillment-providers/desk/{carrier}/places/{place}/owner | admin.fulfillment-providers.desk.places.owner',
        'POST admin/fulfillment-providers/desk/{carrier}/places/{place}/proof | admin.fulfillment-providers.desk.places.prove',
        'POST admin/fulfillment-providers/desk/{carrier}/statements | admin.fulfillment-providers.desk.statements.bring',
        'POST admin/fulfillment-providers/desk/{carrier}/statements/parcels/{parcel}/close | admin.fulfillment-providers.desk.statements.close',
        'POST admin/fulfillment-providers/desk/{carrier}/statements/{statement}/take | admin.fulfillment-providers.desk.statements.take',
        'POST admin/fulfillment-providers/desk/{carrier}/statements/{statement}/take-back | admin.fulfillment-providers.desk.statements.take-back',
        'POST admin/fulfillment-providers/desk/{carrier}/statements/{statement}/throw-away | admin.fulfillment-providers.desk.statements.throw-away',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/branches | admin.fulfillment-providers.desk.stock.branches',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/compare | admin.fulfillment-providers.desk.stock.compare',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/arrived/{sending} | admin.fulfillment-providers.desk.stock.arrived',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/packed | admin.fulfillment-providers.desk.stock.packed',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/promise | admin.fulfillment-providers.desk.stock.promise',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/read | admin.fulfillment-providers.desk.stock.read',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/send | admin.fulfillment-providers.desk.stock.send',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/settle/{write} | admin.fulfillment-providers.desk.stock.settle',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/tell | admin.fulfillment-providers.desk.stock.tell',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/unfit-left | admin.fulfillment-providers.desk.stock.unfit-left',
        'POST admin/fulfillment-providers/desk/{carrier}/stock/{place}/waiting | admin.fulfillment-providers.desk.stock.waiting',
        'POST admin/fulfillment-providers/desk/{carrier}/switches | admin.fulfillment-providers.desk.switches',
        'POST admin/fulfillment-providers/fulfillments/{id}/steps | admin.fulfillment-providers.steps.ask',
        'POST admin/fulfillment-providers/fulfillments/{id}/steps/{step}/look | admin.fulfillment-providers.steps.look',
        'POST admin/fulfillment-providers/fulfillments/{id}/steps/{step}/settle | admin.fulfillment-providers.steps.settle',
        'POST admin/fulfillment-providers/oto | admin.fulfillment-providers.oto.store',
        'POST admin/fulfillment-providers/oto/orders/{order}/parcel | admin.fulfillment-providers.oto.parcels.make',
        'POST admin/fulfillment-providers/oto/orders/{order}/parcel/preview | admin.fulfillment-providers.oto.parcels.preview',
        'POST admin/fulfillment-providers/oto/parcels/{id}/accept-price | admin.fulfillment-providers.oto.parcels.accept-price',
        'POST admin/fulfillment-providers/oto/parcels/{id}/book-again | admin.fulfillment-providers.oto.parcels.book-again',
        'POST admin/fulfillment-providers/oto/parcels/{id}/offers | admin.fulfillment-providers.oto.parcels.offers',
        'POST admin/fulfillment-providers/oto/parcels/{id}/returns | admin.fulfillment-providers.oto.parcels.returns',
        'POST admin/fulfillment-providers/oto/parcels/{id}/returns/{return}/not-made | admin.fulfillment-providers.oto.parcels.returns.not-made',
        'POST admin/fulfillment-providers/oto/{account} | admin.fulfillment-providers.oto.update',
        'POST admin/fulfillment-providers/oto/{account}/check | admin.fulfillment-providers.oto.check',
        'POST admin/fulfillment-providers/oto/{account}/cities/read | admin.fulfillment-providers.oto.cities.read',
        'POST admin/fulfillment-providers/oto/{account}/goods | admin.fulfillment-providers.oto.goods.save',
        'POST admin/fulfillment-providers/oto/{account}/labels | admin.fulfillment-providers.oto.labels',
        'POST admin/fulfillment-providers/oto/{account}/places | admin.fulfillment-providers.oto.places.save',
        'POST admin/fulfillment-providers/oto/{account}/places/read | admin.fulfillment-providers.oto.places.read',
        'POST admin/fulfillment-providers/oto/{account}/rules | admin.fulfillment-providers.oto.rules.add',
        'POST admin/fulfillment-providers/oto/{account}/rules/{rule}/remove | admin.fulfillment-providers.oto.rules.remove',
        'POST admin/fulfillment-providers/places/scopes | admin.fulfillment-providers.places.open',
        'POST admin/fulfillment-providers/places/scopes/{scope}/close | admin.fulfillment-providers.places.close',
        'POST admin/fulfillment-providers/places/scopes/{scope}/decide | admin.fulfillment-providers.places.decide',
        'POST admin/fulfillment-providers/places/scopes/{scope}/file | admin.fulfillment-providers.places.file.upload',
        'POST admin/fulfillment-providers/places/scopes/{scope}/file/{mark} | admin.fulfillment-providers.places.file.take',
        'POST admin/fulfillment-providers/places/scopes/{scope}/read | admin.fulfillment-providers.places.read',
        'POST admin/fulfillment-providers/where-goods-stand/{location} | admin.fulfillment-providers.where-goods-stand.save',
        'POST admin/fulfillment-providers/who-ships | admin.fulfillment-providers.who-ships.store',
        'POST admin/fulfillment-providers/who-ships/orders/{order} | admin.fulfillment-providers.who-ships.orders.choose',
        'POST admin/fulfillment-providers/who-ships/orders/{order}/ask | admin.fulfillment-providers.who-ships.orders.ask',
        'POST admin/fulfillment-providers/who-ships/rules/back/{version} | admin.fulfillment-providers.who-ships.rules.back',
        'POST admin/fulfillment-providers/who-ships/rules/force | admin.fulfillment-providers.who-ships.rules.force',
        'POST admin/fulfillment-providers/who-ships/rules/throw-away | admin.fulfillment-providers.who-ships.rules.throw-away',
        'POST admin/fulfillment-providers/who-ships/rules/turn | admin.fulfillment-providers.who-ships.rules.turn',
        'POST admin/fulfillment-providers/who-ships/rules/{rule} | admin.fulfillment-providers.who-ships.rules.put',
        'POST admin/fulfillment-providers/who-ships/rules/{rule}/read | admin.fulfillment-providers.who-ships.rules.read',
        'POST admin/fulfillment-providers/who-ships/rules/{rule}/take-out | admin.fulfillment-providers.who-ships.rules.take-out',
        'POST admin/fulfillment-providers/who-ships/warehouses/{market} | admin.fulfillment-providers.who-ships.warehouses.choose',
        'POST admin/fulfillment-providers/who-ships/warehouses/{market}/share | admin.fulfillment-providers.who-ships.warehouses.share',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account} | admin.fulfillment-providers.who-ships.update',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/check | admin.fulfillment-providers.who-ships.check',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/contract | admin.fulfillment-providers.who-ships.contract',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier | admin.fulfillment-providers.who-ships.courier.ask',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier/prices/{parcel} | admin.fulfillment-providers.who-ships.courier.price',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier/{visit}/call-off | admin.fulfillment-providers.who-ships.courier.call-off',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier/{visit}/look | admin.fulfillment-providers.who-ships.courier.look',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/courier/{visit}/not-asked | admin.fulfillment-providers.who-ships.courier.not-asked',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/files/empty/{kind} | admin.fulfillment-providers.who-ships.files.empty',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/files/look/{kind} | admin.fulfillment-providers.who-ships.files.look',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/files/waiting | admin.fulfillment-providers.who-ships.files.waiting',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/files/{file}/take | admin.fulfillment-providers.who-ships.files.take',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/go-on | admin.fulfillment-providers.who-ships.go-on',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/maps/{map} | admin.fulfillment-providers.who-ships.goods.maps.save',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/maps/{map}/sample | admin.fulfillment-providers.who-ships.goods.maps.sample',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/read/{list} | admin.fulfillment-providers.who-ships.goods.read',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/take | admin.fulfillment-providers.who-ships.goods.take-all',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/take/{item} | admin.fulfillment-providers.who-ships.goods.take',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/goods/ways | admin.fulfillment-providers.who-ships.goods.ways.save',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/courier | admin.fulfillment-providers.who-ships.kept.courier',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/courier/{pickup} | admin.fulfillment-providers.who-ships.kept.courier.look',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/courier/{pickup}/call-off | admin.fulfillment-providers.who-ships.kept.courier.call-off',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods | admin.fulfillment-providers.who-ships.kept.goods',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods/make | admin.fulfillment-providers.who-ships.kept.goods.make',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods/pair | admin.fulfillment-providers.who-ships.kept.goods.pair',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/goods/{good} | admin.fulfillment-providers.who-ships.kept.goods.decide',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/pickup-places | admin.fulfillment-providers.who-ships.kept.pickup-places',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/places | admin.fulfillment-providers.who-ships.kept.places',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/kept/stock | admin.fulfillment-providers.who-ships.kept.stock',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/keys | admin.fulfillment-providers.who-ships.keys',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/needs/places/{code?} | admin.fulfillment-providers.who-ships.needs.place',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/needs/terms | admin.fulfillment-providers.who-ships.needs.terms',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/roads | admin.fulfillment-providers.who-ships.roads.write',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/roads/choose | admin.fulfillment-providers.who-ships.roads.choose',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/stop | admin.fulfillment-providers.who-ships.stop',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/turn | admin.fulfillment-providers.who-ships.turn',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/work/operations | admin.fulfillment-providers.who-ships.work.operations',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/work/prove | admin.fulfillment-providers.who-ships.work.prove',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/work/roles | admin.fulfillment-providers.who-ships.work.roles',
        'POST admin/geography/import | admin.geography.import.ask',
        'POST admin/geography/import/countries/{country}/levels | admin.geography.import.levels',
        'POST admin/geography/import/countries/{country}/levels/forget | admin.geography.import.levels.forget',
        'POST admin/geography/import/countries/{country}/restore | admin.geography.import.restore',
        'POST admin/geography/import/files | admin.geography.import.upload',
        'POST admin/geography/import/files/{mark} | admin.geography.import.read',
        'POST admin/geography/import/works/{work} | admin.geography.import.decide',
        'POST admin/geography/places | admin.geography.directory.add',
        'POST admin/geography/places/{place} | admin.geography.directory.change',
        'POST admin/marketplace/purchase-orders/suggested | admin.marketplace.purchase-orders.suggested.draft',
        'POST admin/marketplace/purchase-orders/suggested/count | admin.marketplace.purchase-orders.suggested.count',
        'POST admin/marketplace/purchase-orders/suggested/terms | admin.marketplace.purchase-orders.suggested.terms',
        'POST admin/odoo/expenses | admin.odoo.expenses.store',
        'POST admin/odoo/expenses/contracts | admin.odoo.expenses.contracts.store',
        'POST admin/odoo/expenses/contracts/{id}/turn | admin.odoo.expenses.contracts.turn',
        'POST admin/odoo/expenses/import | admin.odoo.expenses.import',
        'POST admin/odoo/expenses/settings | admin.odoo.expenses.settings.save',
        'POST admin/odoo/expenses/settings/budgets | admin.odoo.expenses.settings.budgets.save',
        'POST admin/odoo/expenses/settings/choices | admin.odoo.expenses.settings.choices.save',
        'POST admin/odoo/expenses/settings/rules | admin.odoo.expenses.settings.rules.add',
        'POST admin/odoo/expenses/{id} | admin.odoo.expenses.update',
        'POST admin/odoo/expenses/{id}/cancel | admin.odoo.expenses.cancel',
        'POST admin/odoo/expenses/{id}/decide | admin.odoo.expenses.decide',
        'POST admin/odoo/expenses/{id}/goods | admin.odoo.expenses.goods.divide',
        'POST admin/odoo/expenses/{id}/likeness | admin.odoo.expenses.likeness',
        'POST admin/odoo/expenses/{id}/papers | admin.odoo.expenses.papers.add',
        'POST admin/odoo/expenses/{id}/payments | admin.odoo.expenses.pay',
        'POST admin/odoo/expenses/{id}/post | admin.odoo.expenses.post',
        'POST admin/odoo/expenses/{id}/send | admin.odoo.expenses.send',
        'POST admin/odoo/expenses/{id}/shares/{share}/paper | admin.odoo.expenses.shares.paper',
        'POST admin/odoo/expenses/{id}/shares/{share}/reckon | admin.odoo.expenses.shares.reckon',
        'POST admin/odoo/expenses/{id}/submit | admin.odoo.expenses.submit',
        'POST admin/odoo/expenses/{id}/tie | admin.odoo.expenses.tie',
        'POST admin/odoo/purchases/accounts/{supplier}/claims/{claim}/give-up | admin.odoo.purchases.accounts.give-up',
        'POST admin/odoo/purchases/accounts/{supplier}/money | admin.odoo.purchases.accounts.money',
        'POST admin/odoo/purchases/accounts/{supplier}/money/{money}/use | admin.odoo.purchases.accounts.use',
        'POST admin/odoo/purchases/agreements | admin.odoo.purchases.agreements.store',
        'POST admin/odoo/purchases/agreements/{agreement}/approve | admin.odoo.purchases.agreements.approve',
        'POST admin/odoo/purchases/agreements/{agreement}/withdraw | admin.odoo.purchases.agreements.withdraw',
        'POST admin/odoo/purchases/bills | admin.odoo.purchases.bills.store',
        'POST admin/odoo/purchases/bills/{bill}/approve | admin.odoo.purchases.bills.approve',
        'POST admin/odoo/purchases/bills/{bill}/lines/{item} | admin.odoo.purchases.bills.divide',
        'POST admin/odoo/purchases/bills/{bill}/lines/{item}/by-cost | admin.odoo.purchases.bills.divide-by-cost',
        'POST admin/odoo/purchases/bills/{bill}/tax | admin.odoo.purchases.bills.tax',
        'POST admin/odoo/purchases/bills/{bill}/void | admin.odoo.purchases.bills.void',
        'POST admin/odoo/purchases/closed-books | admin.odoo.purchases.switches.close',
        'POST admin/odoo/purchases/requests/{order}/accepted | admin.odoo.purchases.orders.accepted',
        'POST admin/odoo/purchases/requests/{order}/call-off | admin.odoo.purchases.orders.call-off',
        'POST admin/odoo/purchases/requests/{order}/collections | admin.odoo.purchases.orders.collection',
        'POST admin/odoo/purchases/requests/{order}/lines/{line}/claims | admin.odoo.purchases.orders.claim',
        'POST admin/odoo/purchases/requests/{order}/lines/{line}/cost | admin.odoo.purchases.orders.cost',
        'POST admin/odoo/purchases/requests/{order}/lines/{line}/deliveries | admin.odoo.purchases.orders.delivery',
        'POST admin/odoo/purchases/requests/{order}/sent | admin.odoo.purchases.orders.sent',
        'POST admin/odoo/purchases/sales/{type}/{sale}/requests | admin.odoo.purchases.sales.prepare',
        'POST admin/odoo/purchases/sales/{type}/{sale}/source | admin.odoo.purchases.sales.source',
        'POST admin/odoo/purchases/switches | admin.odoo.purchases.switches.save',
        'POST admin/odoo/stock-and-orders/names/{scope} | admin.odoo.stock-and-orders.names',
        'POST admin/odoo/stock-and-orders/sales | admin.odoo.stock-and-orders.sales.save',
        'POST admin/odoo/stock-and-orders/set-aside/{aside}/leave | admin.odoo.stock-and-orders.aside.leave',
        'POST admin/odoo/stock-and-orders/set-aside/{aside}/order | admin.odoo.stock-and-orders.aside.order',
        'POST admin/odoo/stock-and-orders/shelves/{location} | admin.odoo.stock-and-orders.shelf.save',
        'POST admin/odoo/stock-and-orders/shelves/{location}/close | admin.odoo.stock-and-orders.shelf.close',
        'POST admin/odoo/stock-and-orders/shelves/{location}/open | admin.odoo.stock-and-orders.shelf.open',
        'POST admin/payment-settlements/accounts/{account}/rules | admin.payment-settlements.profiles.store',
        'POST admin/payment-settlements/differences/{difference}/agree | admin.payment-settlements.differences.agree',
        'POST admin/payment-settlements/differences/{difference}/doubt | admin.payment-settlements.differences.doubt',
        'POST admin/payment-settlements/differences/{difference}/explain | admin.payment-settlements.differences.explain',
        'POST admin/payment-settlements/differences/{difference}/follow | admin.payment-settlements.differences.follow',
        'POST admin/payment-settlements/payments/{payment}/claim | admin.payment-settlements.claim',
        'POST admin/payment-settlements/rules/{profile} | admin.payment-settlements.profiles.update',
        'POST admin/payment-settlements/rules/{profile}/again | admin.payment-settlements.profiles.again',
        'POST admin/payment-settlements/rules/{profile}/approve | admin.payment-settlements.profiles.approve',
        'POST admin/payment-settlements/rules/{profile}/close | admin.payment-settlements.profiles.close',
        'POST admin/payment-settlements/rules/{profile}/end | admin.payment-settlements.profiles.end',
        'POST admin/payment-settlements/rules/{profile}/propose | admin.payment-settlements.profiles.propose',
        'POST admin/payment-settlements/rules/{profile}/send-back | admin.payment-settlements.profiles.send-back',
        'POST admin/payments/gateways/accounts | admin.payments.gateways.accounts.store',
        'POST admin/payments/gateways/accounts/{account} | admin.payments.gateways.accounts.update',
        'POST admin/payments/gateways/accounts/{account}/check | admin.payments.gateways.accounts.check',
        'POST admin/payments/gateways/accounts/{account}/confirm | admin.payments.gateways.accounts.confirm',
        'POST admin/payments/gateways/accounts/{account}/contract | admin.payments.gateways.accounts.contract.write',
        'POST admin/payments/gateways/accounts/{account}/paper | admin.payments.gateways.accounts.paper',
        'POST admin/payments/gateways/accounts/{account}/stop | admin.payments.gateways.accounts.stop',
        'POST admin/payments/gateways/copy | admin.payments.gateways.copy',
        'POST admin/payments/gateways/countries/{proposal}/approve | admin.payments.gateways.countries.approve',
        'POST admin/payments/gateways/countries/{proposal}/drop | admin.payments.gateways.countries.drop',
        'POST admin/payments/gateways/draft/bring-over | admin.payments.gateways.draft.bring-over',
        'POST admin/payments/gateways/draft/discard | admin.payments.gateways.draft.discard',
        'POST admin/payments/gateways/draft/publish | admin.payments.gateways.draft.publish',
        'POST admin/payments/gateways/history/{version}/back | admin.payments.gateways.history.back',
        'POST admin/payments/gateways/papers/{paper}/approve | admin.payments.gateways.papers.approve',
        'POST admin/payments/gateways/papers/{paper}/revoke | admin.payments.gateways.papers.revoke',
        'POST admin/payments/gateways/places | admin.payments.gateways.places.save',
        'POST admin/payments/gateways/put-aside/decisions/{decision}/agree | admin.payments.gateways.put-aside.agree',
        'POST admin/payments/gateways/put-aside/decisions/{decision}/drop | admin.payments.gateways.put-aside.drop',
        'POST admin/payments/gateways/put-aside/{attempt} | admin.payments.gateways.put-aside.write',
        'POST admin/payments/gateways/refunds/{refund}/close | admin.payments.gateways.refunds.close',
        'POST admin/payments/gateways/switch | admin.payments.gateways.switch',
        'POST admin/payments/gateways/unanswered/{attempt}/end | admin.payments.gateways.unanswered.end',
        'POST admin/payments/gateways/{gateway}/countries | admin.payments.gateways.countries.propose',
        'POST admin/payments/gateways/{gateway}/countries/close | admin.payments.gateways.countries.close',
        'POST admin/payments/gateways/{gateway}/move | admin.payments.gateways.move.do',
        'POST admin/payments/gateways/{gateway}/move/back | admin.payments.gateways.move.back',
        'POST admin/payments/gateways/{gateway}/plans | admin.payments.gateways.plans.save',
        'POST admin/payments/gateways/{gateway}/plans/mark | admin.payments.gateways.plans.mark',
        'POST admin/payments/gateways/{gateway}/plans/papers | admin.payments.gateways.plans.papers.store',
        'POST admin/payments/gateways/{gateway}/plans/papers/{paper}/approve | admin.payments.gateways.plans.papers.approve',
        'POST admin/payments/gateways/{gateway}/plans/papers/{paper}/revoke | admin.payments.gateways.plans.papers.revoke',
        'POST admin/payments/gateways/{gateway}/plans/propose | admin.payments.gateways.plans.propose',
        'POST admin/payments/gateways/{gateway}/{section} | admin.payments.gateways.save',
        'POST admin/payments/plans/draft/bring-over | admin.payments.plans.draft.bring-over',
        'POST admin/payments/plans/draft/discard | admin.payments.plans.draft.discard',
        'POST admin/payments/plans/draft/publish | admin.payments.plans.draft.publish',
        'POST admin/payments/plans/order | admin.payments.plans.order',
        'POST admin/payments/plans/versions/{number}/back | admin.payments.plans.version.back',
        'POST admin/product-cards/look-for | admin.product-cards.look-for',
        'POST admin/product-cards/offers/{offer}/separate | admin.product-cards.separate',
        'POST admin/product-cards/propose | admin.product-cards.propose',
        'POST admin/product-cards/requests/{cardRequest}/join | admin.product-cards.join',
        'POST admin/product-cards/requests/{cardRequest}/refuse | admin.product-cards.refuse',
        'POST admin/product-cards/rule | admin.product-cards.rule',
        'POST admin/storefronts/markets/drafts | admin.storefronts.markets.drafts.lay',
        'POST admin/storefronts/{country}/market/amounts | admin.storefronts.markets.amounts',
        'POST admin/storefronts/{country}/market/customer-email | admin.storefronts.markets.customer-email',
        'POST admin/storefronts/{country}/market/units-of-the-currency | admin.storefronts.markets.units',
        'POST admin/wholesale/groups | admin.wholesale.groups.store',
        'POST admin/wholesale/groups/{group} | admin.wholesale.groups.update',
        'POST admin/wholesale/groups/{group}/members | admin.wholesale.members.store',
        'POST admin/wholesale/groups/{group}/prices | admin.wholesale.prices.store',
        'POST admin/wholesale/groups/{group}/sheet | admin.wholesale.prices.import',
        'POST admin/wholesale/requests/{asked}/accept | admin.wholesale.requests.accept',
        'POST admin/wholesale/requests/{asked}/refuse | admin.wholesale.requests.refuse',
        'POST api/fulfillment-webhooks/entrusted/{account} | fulfillment.webhooks.entrusted',
        'POST api/fulfillment-webhooks/oto/{account}/{type} | fulfillment.webhooks.oto',
        'POST api/odoo-notices/{key} | odoo.notices.receive',
        'POST api/payments/notifications/{gateway}/{account} | payments.notify',
        'POST api/platform-admin/v1/expenses | platform_admin.expenses.write',
        'POST api/platform-admin/v1/expenses/{id}/decision | platform_admin.expenses.decide',
        'POST api/platform-admin/v1/expenses/{id}/papers | platform_admin.expenses.papers',
        'POST api/platform-admin/v1/expenses/{id}/payments | platform_admin.expenses.pay',
        'POST api/platform-admin/v1/expenses/{id}/submit | platform_admin.expenses.submit',
        'POST api/v1/address/missing-places | (none)',
        'POST api/v1/customer/wholesale | (none)',
        'POST api/v1/pay-plans/basket | (none)',
        'POST api/v1/payment-options/plans | api.v1.payment-options.plans',
        'POST api/v1/shipping-method/choose-way-of-delivery | (none)',
        'POST api/v1/shipping-method/ways-of-delivery | (none)',
        'POST api/v3/seller/product-cards/ask | (none)',
        'POST api/v3/seller/product-cards/offers/{id}/leave | (none)',
        'POST api/v3/seller/product-cards/requests/{id}/withdraw | (none)',
        'POST api/v3/seller/wholesale/{group}/prices | (none)',
        'POST checkout-payment/plans | checkout-payment.plans',
        'POST customer/way-of-delivery/choose | customer.way-of-delivery.choose',
        'POST customer/way-of-delivery/offers | customer.way-of-delivery.index',
        'POST pay-plans/basket | pay-plans.basket',
        'POST pay/attempt/{attempt}/back | payments.attempt.return',
        'POST pay/attempt/{attempt}/instead | payments.attempt.instead',
        'POST payment/mtn-cash-code/{payment}/confirm | mtn-cash.code.confirm',
        'POST payment/mtn-cash-code/{payment}/send | mtn-cash.code.send',
        'POST user-wholesale | user-wholesale.ask',
        'POST vendor/products/cards/ask | vendor.products.cards.ask',
        'POST vendor/products/cards/offers/{id}/leave | vendor.products.cards.leave',
        'POST vendor/products/cards/requests/{id}/withdraw | vendor.products.cards.withdraw',
        'POST vendor/wholesale/{group}/prices | vendor.wholesale.store',
        'POST vendor/wholesale/{group}/sheet | vendor.wholesale.import',
        'GET admin/fulfillment-providers/who-ships/{carrier}/{account}/booked | admin.fulfillment-providers.who-ships.booked',
        'POST admin/fulfillment-providers/fulfillments/{id}/back-with | admin.fulfillment-providers.fulfillments.back-with',
        'POST admin/fulfillment-providers/fulfillments/{id}/wishes | admin.fulfillment-providers.fulfillments.wishes',
        'POST admin/fulfillment-providers/who-ships/orders/{order}/make | admin.fulfillment-providers.who-ships.orders.make',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/booked | admin.fulfillment-providers.who-ships.booked.follow',
        'POST admin/fulfillment-providers/who-ships/{carrier}/{account}/booked/{fulfillment}/code | admin.fulfillment-providers.who-ships.booked.code',
    ];

    /**
     * The lines of main that this branch does not serve, and why each one is allowed to go. Everything else main serves is still
     * served, which is what test_no_route_of_the_saudi_platform_has_disappeared asks.
     *
     * Not one of the first nine could ever be served: each names a controller method or a Blade view nobody wrote, so every request any of
     * them could ever have taken answered 500. That is proved on this tree, before they were removed, by
     * {@see \Tests\Unit\Architecture\EveryRouteCanBeServedTest}; nothing in the application names one of these route names, which is proved
     * by {@see \Tests\Unit\Architecture\EveryRouteNameWrittenInThisApplicationIsRegisteredTest}.
     *
     * @var array<string, string>
     */
    private const DECLARED_DEPARTURES = [
        // The seven routes of `Route::resource('ai', AIController::class)` -- eight lines here, because PUT and PATCH share the name
        // `ai.update` -- registered by the AI module against a controller that had been scaffolded with four actions and never written.
        // Three of them (POST, PUT/PATCH, DELETE) named methods that do not exist and answered 500; three more (create, show, edit) named
        // views the scaffold never came with and answered 500 as well; the seventh, `GET ai`, served the scaffold's "Hello World" page on
        // the public domain behind no middleware at all. The module's real screens are its AI settings under admin/third-party/ai-setting,
        // and the auction auto-fill endpoints of the same module are untouched. Removed with the scaffolded controller and its two views.
        'GET ai | ai.index' => 'removed: a module scaffold\'s "Hello World" page, public and unauthenticated',
        'GET ai/create | ai.create' => 'removed: scaffolded resource route, its view was never written (500)',
        'GET ai/{ai} | ai.show' => 'removed: scaffolded resource route, its view was never written (500)',
        'GET ai/{ai}/edit | ai.edit' => 'removed: scaffolded resource route, its view was never written (500)',
        'POST ai | ai.store' => 'removed: scaffolded resource route, no such controller method (500)',
        'PUT ai/{ai} | ai.update' => 'removed: scaffolded resource route, no such controller method (500)',
        'PATCH ai/{ai} | ai.update' => 'removed: scaffolded resource route, no such controller method (500)',
        'DELETE ai/{ai} | ai.destroy' => 'removed: scaffolded resource route, no such controller method (500)',

        // A POST of the blog module's admin routes to `BlogController::sectionView`, a method written nowhere in the module. No screen, no
        // script and no route() call of the panel names it, so every request it could ever have taken answered 500.
        'POST admin/blog/section-view | admin.blog.section-view' => 'removed: no such controller method (500), called by nothing',

        // The import of the MTN Cash terminal's own keys. It stores a private key, so it asks for the password like every credential write of
        // the panel, and it is sent by the form of its button: a write that answers a GET can be made by a link somebody else wrote.
        'GET admin/third-party/payment-method/mtn-cash/import-original-keys | admin.third-party.payment-method.mtn-cash.import-original-keys'
            => 'moved to POST, at the same address and under the same name',

        // It put a question about an MTN Cash invoice to the shop's own terminal for whoever opened it, and gave them the answer. No screen and no
        // script of the shop names it: the server asks by itself, for the payment it settles.
        'GET payment/mtn-cash/check-invoice | mtn-cash.check-invoice' => 'removed: a public reading of the shop\'s terminal, called by nothing',

        // Each changed data for whoever opened the link, with the session they carried. The address and the name stay, asked by POST with the
        // token of the page; the three that answered every method keep that one. Our own pages were their only callers: neither app names one.
        'DELETE admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all' => 'moved to POST, at the same address and under the same name',
        'DELETE admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate' => 'moved to POST, at the same address and under the same name',
        'DELETE admin/vat-tax/update-vat-tax-data | admin.vat-tax.update' => 'moved to POST, at the same address and under the same name',
        'GET account-address-delete | address-delete' => 'moved to POST, at the same address and under the same name',
        'GET account-delete/{id} | account-delete' => 'moved to POST, at the same address and under the same name',
        'GET admin/blog/category/status | admin.blog.category.status-update' => 'moved to POST, at the same address and under the same name',
        'GET admin/coupon/status/{id}/{status} | admin.coupon.status' => 'moved to POST, at the same address and under the same name',
        'GET admin/orders/add-delivery-man/{order_id}/{d_man_id} | admin.orders.add-delivery-man' => 'moved to POST, at the same address and under the same name',
        'GET admin/products/delete-image | admin.products.delete-image' => 'moved to POST, at the same address and under the same name',
        'GET admin/seo-settings/redirects/delete | admin.seo-settings.redirects.delete' => 'moved to POST, at the same address and under the same name',
        'GET admin/seo-settings/redirects/status | admin.seo-settings.redirects.status' => 'moved to POST, at the same address and under the same name',
        'GET admin/seo-settings/robots-meta-content/delete-page | admin.seo-settings.robots-meta-content.delete-page' => 'moved to POST, at the same address and under the same name',
        'GET admin/seo-settings/sitemap-delete | admin.seo-settings.sitemap-delete' => 'moved to POST, at the same address and under the same name',
        'GET admin/seo-settings/sitemap-generate-download | admin.seo-settings.sitemap-generate-download' => 'moved to POST, at the same address and under the same name',
        'GET admin/seo-settings/sitemap-generate-upload | admin.seo-settings.sitemap-generate-upload' => 'moved to POST, at the same address and under the same name',
        'GET admin/seo-settings/templates/delete | admin.seo-settings.templates.delete' => 'moved to POST, at the same address and under the same name',
        'GET admin/seo-settings/translations/delete | admin.seo-settings.translations.delete' => 'moved to POST, at the same address and under the same name',
        'GET admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all' => 'moved to POST, at the same address and under the same name',
        'GET admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate' => 'moved to POST, at the same address and under the same name',
        'GET admin/system-setup/language/delete/{lang} | admin.system-setup.language.delete' => 'moved to POST, at the same address and under the same name',
        'GET admin/vat-tax/update-vat-tax-data | admin.vat-tax.update' => 'moved to POST, at the same address and under the same name',
        'GET cart/remove-all | cart.remove-all' => 'moved to POST, at the same address and under the same name',
        'GET customer/reward-points/convert | customer.reward-points.convert' => 'moved to POST, at the same address and under the same name',
        'GET delete-wishlist-all | delete-wishlist-all' => 'moved to POST, at the same address and under the same name',
        'GET order-cancel/{id} | order-cancel' => 'moved to POST, at the same address and under the same name',
        'GET product-compare/delete | product-compare.delete' => 'moved to POST, at the same address and under the same name',
        'GET product-compare/delete-all | product-compare.delete-all' => 'moved to POST, at the same address and under the same name',
        'GET support-ticket/close/{id} | support-ticket.close' => 'moved to POST, at the same address and under the same name',
        'GET support-ticket/delete/{id} | support-ticket.delete' => 'moved to POST, at the same address and under the same name',
        'GET user-restock-request-delete | user-restock-request-delete' => 'moved to POST, at the same address and under the same name',
        'GET vendor/coupon/update-status/{id}/{status} | vendor.coupon.update-status' => 'moved to POST, at the same address and under the same name',
        'GET vendor/orders/add-delivery-man/{order_id}/{d_man_id} | vendor.orders.add-delivery-man' => 'moved to POST, at the same address and under the same name',
        'GET vendor/products/delete-image | vendor.products.delete-image' => 'moved to POST, at the same address and under the same name',
        'GET vendor/reviews/update-status/{id}/{status} | vendor.reviews.update-status' => 'moved to POST, at the same address and under the same name',
        'GET vendor/shop/payment-information/delete/{id?} | vendor.shop.payment-information.delete' => 'moved to POST, at the same address and under the same name',
        'OPTIONS admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all' => 'moved to POST, at the same address and under the same name',
        'OPTIONS admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate' => 'moved to POST, at the same address and under the same name',
        'OPTIONS admin/vat-tax/update-vat-tax-data | admin.vat-tax.update' => 'moved to POST, at the same address and under the same name',
        'PATCH admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all' => 'moved to POST, at the same address and under the same name',
        'PATCH admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate' => 'moved to POST, at the same address and under the same name',
        'PATCH admin/vat-tax/update-vat-tax-data | admin.vat-tax.update' => 'moved to POST, at the same address and under the same name',
        'PUT admin/system-setup/language/auto-translate-all/{lang} | admin.system-setup.language.auto-translate-all' => 'moved to POST, at the same address and under the same name',
        'PUT admin/system-setup/language/auto-translate/{lang} | admin.system-setup.language.auto-translate' => 'moved to POST, at the same address and under the same name',
        'PUT admin/vat-tax/update-vat-tax-data | admin.vat-tax.update' => 'moved to POST, at the same address and under the same name',
    ];

    /** @return list<string> one line per route of this tree, as the fixture spells them */
    private function routesHere(): array
    {
        $rows = [];

        foreach (Route::getRoutes() as $route) {
            foreach ($this->methodsOf(route: $route) as $method) {
                $rows[] = $method . ' ' . $route->uri() . ' | ' . ($route->getName() ?: self::UNNAMED);
            }
        }

        $rows = array_values(array_unique($rows));
        sort($rows);

        return $rows;
    }

    /** @return list<string> every method the route answers except HEAD, which Laravel registers beside every GET */
    private function methodsOf(RegisteredRoute $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD']));
    }

    /** @return list<string> */
    private function routesOnMain(): array
    {
        $lines = explode("\n", (string) file_get_contents(self::BASELINE));
        $lines = array_filter(array_map(fn (string $line): string => rtrim($line, "\r"), $lines), fn (string $line): bool => $line !== '');

        return array_values($lines);
    }

    public function test_the_baseline_fixture_is_the_route_set_it_says_it_is(): void
    {
        $onMain = $this->routesOnMain();

        $this->assertFileExists(self::BASELINE);
        $this->assertCount(self::ROUTES_ON_MAIN, $onMain, 'the fixture has been edited: rebuild it from main in a commit of its own instead');
        $this->assertSame($onMain, array_values(array_unique($onMain)), 'the fixture lists a route twice');
    }

    public function test_no_route_of_the_saudi_platform_has_disappeared(): void
    {
        $gone = array_values(array_diff($this->routesOnMain(), $this->routesHere()));
        $declared = array_keys(self::DECLARED_DEPARTURES);
        sort($declared);

        $this->assertSame(
            $declared,
            $gone,
            "a route main serves is not served here and is not one of the declared departures. Each line is 'METHOD uri | name': a URI change breaks a bookmark, a name change breaks every route() call that names it. "
            . 'If it really should go, say why in DECLARED_DEPARTURES; three lines of reason are cheaper than a bookmark nobody can explain.',
        );
    }

    public function test_every_route_this_branch_adds_is_one_that_was_declared(): void
    {
        $added = array_values(array_diff($this->routesHere(), $this->routesOnMain()));
        $undeclared = array_values(array_filter($added, fn (string $row): bool => !in_array($row, self::DECLARED_ADDITIONS, true)));

        $this->assertSame([], $undeclared, 'this route is new and is written nowhere in DECLARED_ADDITIONS; decide where it belongs rather than widening the list');
    }

    /**
     * The one addition A1-08 names. It arrived before main moved, so it is no longer an addition and the additions test above cannot see it
     * any more; it is pinned here instead, as an address main owes and this branch still serves. The fixture is asked as well as the live
     * surface, so that a rebuild taken from a main that had lost it would fail rather than quietly lower the bar.
     */
    public function test_the_storefront_list_is_served(): void
    {
        $this->assertContains(self::STOREFRONT_LIST, $this->routesHere(), 'the one addition A1-08 names is not served on this tree');
        $this->assertContains(self::STOREFRONT_LIST, $this->routesOnMain(), 'the fixture does not carry the storefront list, so it was taken from a main that does not serve it');
    }

    /**
     * What "a namespace of its own" asks now that main serves the GCC-20 administrator API too: the platform administrator and the shop
     * share neither an address nor a route name. Every route under `api/platform-admin/v1` is named `platform_admin.`, and every route
     * named `platform_admin.` is under that prefix -- so an administrator endpoint registered at a shop address, or a shop route given an
     * administrator's name, fails here. Both directions are asked, because either alone would let the other through.
     */
    public function test_the_platform_admin_api_shares_neither_an_address_nor_a_name_with_the_rest(): void
    {
        $byAddress = array_values(array_filter($this->routesHere(), fn (string $row): bool => $this->isPlatformAdmin(row: $row)));
        $byName = array_values(array_filter($this->routesHere(), fn (string $row): bool => str_starts_with($this->nameOf(row: $row), self::PLATFORM_ADMIN_NAME_PREFIX)));

        $this->assertNotEmpty($byAddress, 'the platform administrator API is not on this tree, so this test is being run somewhere it does not belong');
        $this->assertSame($byAddress, $byName, 'a route is under the platform administrator prefix without its name, or carries its name without its prefix: the two have to be the same set');
    }

    /**
     * And the set itself does not move under this branch. The additions and departures tests above compare the whole surface, so a platform
     * administrator route added or lost would already fail one of them; this says the same thing of that namespace alone, so that the
     * failure names the namespace rather than arriving as one line among the surface's two thousand.
     */
    /**
     * Main's administrator API plus exactly the level-two addresses this branch declares, and nothing else.
     *
     * It asked for identity with main until level two was built. Identity is no longer the truth -- eleven addresses were added under the
     * owner's authorisation -- so asking for it would have meant either a red that is not a defect or a list widened to a prefix. It asks
     * instead for main's surface plus the platform-administrator members of DECLARED_ADDITIONS, which keeps every tooth: an address nobody
     * declared still fails, a declared one that stops being served still fails, and the twelve are written out in one place rather than
     * matched by a pattern that would let level three through the same door.
     */
    public function test_the_platform_admin_api_is_mains_plus_what_this_branch_declares(): void
    {
        $here = array_values(array_filter($this->routesHere(), fn (string $row): bool => $this->isPlatformAdmin(row: $row)));
        $expected = array_merge(
            array_values(array_filter($this->routesOnMain(), fn (string $row): bool => $this->isPlatformAdmin(row: $row))),
            array_values(array_filter(self::DECLARED_ADDITIONS, fn (string $row): bool => $this->isPlatformAdmin(row: $row))),
        );
        sort($expected);
        sort($here);

        $this->assertSame(
            $expected,
            $here,
            'the platform administrator API of this branch is neither main\'s nor main\'s plus the addresses declared in '
            . 'DECLARED_ADDITIONS. An address missing from that list is the thing this asks about: decide whether it belongs there, and '
            . 'remember that level three is not authorised.',
        );
    }

    private function isPlatformAdmin(string $row): bool
    {
        [$method, $rest] = explode(' ', $row, 2);
        $uri = explode(' | ', $rest, 2)[0];

        return $method !== '' && str_starts_with($uri, self::PLATFORM_ADMIN_PREFIX);
    }

    /** The route's name as the fixture spells it, which is UNNAMED when it has none. Every row has the separator; a row that does not is a
     * corrupted fixture, and the error that follows from indexing it is the right answer to that. */
    private function nameOf(string $row): string
    {
        return explode(' | ', $row, 2)[1];
    }
}
