<?php

namespace App\Services\Pos;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Enums\LedgerActor;
use App\Services\CartService;
use App\Models\User;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Wallet\MarketBalanceReader;

/**
 * What is on a till counter, read once for both panels: whose cart it is, and what the goods on it come to.
 *
 * The figures themselves are {@see CartService::calculateCartItemsData()} and the customer is
 * {@see CartService::customerOfTheCart()}, both collapsed there by the sixty-ninth pass. What was left behind was the GLUE, and there was
 * a great deal of it: each of the six point-of-sale controllers declared its own `getCustomerCartData()` -- byte-identical in all six --
 * its own `calculateCartItemsData()` delegation, differing only in the panel's product scope, and then its own composition of the two,
 * `getCartData()` in four of them and `getHoldOrderCalculationData()` in the two order controllers. Nineteen declarations of about a
 * hundred and ninety lines, and nothing in any of them that the panel does not already say.
 *
 * So the panel says it: {@see LedgerActor}, the guard the cashier is signed in under, exactly as {@see TillSaleWriter} takes it for the
 * sale. Each controller keeps one line that names its own till, every one of the forty-six call sites is untouched, and the composition
 * exists once.
 *
 * `Pos\TheSixTillsPriceOneCartAlikeTest` is what measured the six equal before any of this moved -- admin 320.00 over 2 lines and 5
 * units, vendor 120.00 over 1 line and 3 units -- and `Storefront\TheTillsReceiptAndHeldCartsPrintTheirOwnMoneyTest` is what drives the
 * held-cart composition.
 */
final class TillCounter
{
    public function __construct(
        private readonly ProductRepositoryInterface  $productRepo,
        private readonly TillCustomers               $tillCustomers,
        private readonly CartService                 $cartService,
        private readonly MarketBalanceReader         $balances,
    ) {
    }

    /**
     * One cart on the counter, priced: the customer's details and the figures, in the one array every point-of-sale screen reads.
     *
     * @return array<string, mixed>
     */
    public function cart(string $cartName, LedgerActor $panel): array
    {
        $customer = null;
        $customerCartData = $this->whoseCartThisIs(cartName: $cartName, panel: $panel, customer: $customer);

        $cartItemData = $this->cartService->calculateCartItemsData(
            cartName: $cartName,
            customerCartData: $customerCartData,
            productsOfTheseIds: fn (array $ids): mixed => $this->productRepo->getListWithScope(
                filters: TillProductScope::of(panel: $panel),
                whereIn: ['id' => $ids],
                relations: TillPricingRelations::atAPanel(),
                dataLimit: 'all',
            ),
        );

        return array_merge($customerCartData[$cartName], $cartItemData, [
            // What the customer has to pay with in the country these goods are sold in, or null when nobody is named at the counter.
            'walletBalance' => $customer === null ? null : $this->balances->wallet(customer: $customer, market: (string) $cartItemData[StorefrontCatalog::COLUMN]),
        ]);
    }

    /**
     * The carts a cashier has put aside, each priced the same way.
     *
     * The two order controllers built this by hand, and their two loops differed in nothing but the names of their variables: both read
     * the customer, priced the items and merged the pair, which is {@see cart()} exactly.
     *
     * @param array<int, string> $cartNames
     * @return array<string, array<string, mixed>>
     */
    public function heldCarts(array $cartNames, LedgerActor $panel): array
    {
        $cartData = [];

        foreach ($cartNames as $cartName) {
            $cartData[$cartName] = $this->cart(cartName: $cartName, panel: $panel);
        }

        return $cartData;
    }

    /**
     * Who the cart belongs to, in the shape the calculator takes it in.
     *
     * Kept private, and NOT named after the service's own `customerOfTheCart`: a second declaration of that name is what
     * `TheTillCalculatorHasOneOwnerTest` refuses, and rightly -- a reader looking for the customer read should find one method, in the
     * service. A till asks for the whole counter, and the one screen that shows a customer on its own has
     * {@see CartService::customerAtTheCounter()} for it.
     *
     * @return array<string, array<string, mixed>>
     */
    private function whoseCartThisIs(string $cartName, LedgerActor $panel, ?User &$customer): array
    {
        $shop = $this->tillCustomers->shopOf(panel: $panel);

        return $this->cartService->customerOfTheCart(
            cartName: $cartName,
            customerById: function (mixed $customerId) use ($shop, &$customer): mixed {
                return $customer = $this->tillCustomers->withId(customerId: $customerId, sellerId: $shop);
            },
        );
    }
}
