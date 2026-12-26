<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\RefuseAForeignAskForAChange;
use App\Services\Security\AddressesThatWriteOnAGet;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** A link or a picture on the page of another site carries the session of whoever opens it. It must not be able to change anything with it. */
final class APageOfAnotherSiteChangesNothingHereTest extends TestCase
{
    /** @return array<string, array{array<string, string>, bool}> what the browser says about the page it comes from => is it let through */
    public static function questions(): array
    {
        return [
            'a page of another site' => [['Sec-Fetch-Site' => 'cross-site'], false],
            'another site that also names our own page' => [['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://shop.test/a'], false],
            'our own page' => [['Sec-Fetch-Site' => 'same-origin'], true],
            'a page of a host beside ours' => [['Sec-Fetch-Site' => 'same-site'], true],
            'typed or kept as a bookmark' => [['Sec-Fetch-Site' => 'none'], true],
            'an older browser on another site' => [['Referer' => 'https://elsewhere.test/page'], false],
            'an older browser on a name that begins like ours' => [['Referer' => 'https://shop.test.elsewhere.test/'], false],
            'an older browser whose page is hidden' => [['Origin' => 'null'], false],
            'an older browser on our own page' => [['Referer' => 'https://SHOP.test/cart'], true],
            'an older browser that names nothing' => [[], true],
        ];
    }

    /** @param array<string, string> $says */
    #[DataProvider('questions')]
    public function test_an_address_that_writes_is_refused_to_another_site(array $says, bool $letThrough): void
    {
        $this->assertSame($letThrough, $this->lets(method: 'GET', address: 'customer/auth/logout', says: $says));
        $this->assertTrue($this->lets(method: 'GET', address: 'payment/paytabs/callback', says: $says), 'the payment company sends the customer back');
        $this->assertTrue($this->lets(method: 'GET', address: 'products', says: $says), 'a page that is only read');
    }

    public function test_every_address_of_the_list_goes_through_the_check(): void
    {
        foreach (Routes::getRoutes()->getRoutesByMethod()['GET'] as $route) {
            /** @var Route $route */
            if (AddressesThatWriteOnAGet::refusesAnotherSite(address: $route->uri())) {
                $this->assertContains(RefuseAForeignAskForAChange::class, Routes::gatherRouteMiddleware($route), $route->uri());
            }
        }
        $this->assertGreaterThan(20, count(AddressesThatWriteOnAGet::REFUSED_FROM_ANOTHER_SITE));
    }

    /** @return array<string, array{string}> */
    public static function whatWasALink(): array
    {
        return [
            'the account is deleted' => ['/account-delete/1'],
            'an order is cancelled' => ['/order-cancel/1'],
            'the basket is emptied' => ['/cart/remove-all'],
            'a coupon is switched off' => ['/admin/coupon/status/1/0'],
            'a language is deleted' => ['/admin/system-setup/language/delete/ae'],
            'a rider is given an order' => ['/vendor/orders/add-delivery-man/1/1'],
            'a payout account is deleted' => ['/vendor/shop/payment-information/delete/1'],
        ];
    }

    #[DataProvider('whatWasALink')]
    public function test_what_changes_data_is_no_link_any_more(string $address): void
    {
        $this->get($address)->assertMethodNotAllowed();
    }

    /** @param array<string, string> $says */
    private function lets(string $method, string $address, array $says): bool
    {
        $request = Request::create('https://shop.test/' . $address, $method);
        $request->headers->add($says);
        $request->setRouteResolver(static fn (): Route => new Route([$method], $address, []));

        try {
            return (new RefuseAForeignAskForAChange())->handle($request, static fn (): Response => new Response())->isOk();
        } catch (HttpException $refusal) {
            $this->assertSame(403, $refusal->getStatusCode());

            return false;
        }
    }
}
