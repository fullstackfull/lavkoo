<?php

namespace Tests\Feature\Web;

use App\Services\Web\CustomerAuthService;
use Tests\TestCase;

/** The page somebody came from when they signed in is where they are left when they sign out, unless it is a page of the account. */
class WhoSignsOutIsNotAskedToSignInTest extends TestCase
{
    public function test_a_page_of_the_account_is_left_for_the_home_page(): void
    {
        foreach (['my-account', 'account-oder', 'wishlists'] as $page) {
            $this->assertSame(route('home'), $this->leftAt(address: route($page)), $page);
        }
    }

    public function test_a_page_open_to_everybody_is_not_left(): void
    {
        $this->assertSame(route('shop-cart'), $this->leftAt(address: route('shop-cart')));
    }

    public function test_an_address_that_is_no_page_leads_home(): void
    {
        $this->assertSame(route('home'), $this->leftAt(address: url('no-such/page/of/the/shop')));
        $this->assertSame(route('home'), $this->leftAt(address: null));
    }

    private function leftAt(?string $address): string
    {
        session()->forget('keep_customer_login_redirect_url');
        if ($address !== null) {
            session()->put('keep_customer_login_redirect_url', $address);
        }

        return app(CustomerAuthService::class)->getAddressAfterSigningOut();
    }
}
