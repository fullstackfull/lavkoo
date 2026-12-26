<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontPathPrefix;

/** A message about an order of one market leads to the pages of that market, whoever writes it: a worker and the app name no market in an address. */
class TheLinksOfAMessageAreOfItsMarketTest extends OrderNotificationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->switchStorefrontsOn();
        config(['gcc.storefronts.paths.enabled' => true]);
        $this->captureTheEmailsTheMailerRenders();
        $this->seedOrderPlacedEmailTemplate(titleInEnglish: 'Your order is placed', titleInArabic: 'تم إنشاء طلبك', design: 'order-place');
    }

    public function test_every_link_of_a_kuwaiti_orders_message_is_kuwaiti(): void
    {
        $this->placeOrderMailFor($this->sellOrderIn(country: 'KW', orderId: self::KW_ORDER));

        $message = $this->bodyOfTheEmailTheMailerSent();
        $this->assertStringContainsString('/kw/track-order"', $message);
        $this->assertStringContainsString('/kw/contacts"', $message);
        $this->assertStringNotContainsString('/kw', route('contacts'), 'what comes after the message has the addresses it had');
    }

    public function test_the_first_market_keeps_the_bare_addresses_even_when_another_markets_page_writes_the_message(): void
    {
        $order = $this->sellOrderIn(country: 'SA', orderId: self::KW_ORDER);
        url()->formatPathUsing(static fn (string $path): string => app(StorefrontPathPrefix::class)->pathWithin(path: $path, country: 'AE'));

        $this->placeOrderMailFor($order);

        $this->assertMatchesRegularExpression('~href="https?://[^/]+/track-order"~', $this->bodyOfTheEmailTheMailerSent());
    }

    public function test_an_address_that_the_app_asks_for_is_sent_in_the_market_of_the_app(): void
    {
        $this->serveRequestFrom('KW');

        $this->assertStringEndsWith('/kw/contacts', app(StorefrontPathPrefix::class)->addressToSend(url: route('contacts')));
    }

    public function test_while_the_markets_have_no_paths_every_address_is_the_bare_one(): void
    {
        config(['gcc.storefronts.paths.enabled' => false]);
        $this->serveRequestFrom('KW');

        $this->assertSame(route('contacts'), app(StorefrontPathPrefix::class)->addressToSend(url: route('contacts')));
    }
}
