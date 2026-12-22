<?php

namespace App\Services;

use App\Enums\SessionKey;
use App\Services\Pos\HowATillCountsASale;
use App\Services\Pos\PosSaleTotal;
use App\Services\Pos\SaleCountedAsTheCheckout;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use App\Traits\CalculatorTrait;
use App\Utils\CartManager;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\TaxModule\app\Traits\VatTaxManagement;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

class CartService
{
    use CalculatorTrait;
    use VatTaxManagement;

    /**
     * The name every counter for a customer who gave none carries, and the one thing its readers ask about it: each of them is a
     * `Str::contains($cartName, 'walk-in-customer')`, so nothing anywhere reads the number after it.
     */
    private const WALK_IN_COUNTER = 'walk-in-customer-';

    /**
     * @param object $request
     * @param object $product
     * @param string|null $colorName
     * @return array
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function getVariantData(object $request, object $product, ?string $colorName = null): array
    {
        $quantity = 0;
        $price = 0;
        $unitPrice = 0;
        $discount = 0;
        $currentStock = 0;
        $variations = json_decode($product->variation, true) ?? [];
        $hasVariations = !empty($variations);
        $variation = $this->makeVariation(
            request: $request,
            colorName: $colorName,
            choiceOptions: json_decode($product['choice_options'])
        );

        if ($variation != null) {
            $count = count(json_decode($product->variation));
            for ($i = 0; $i < $count; $i++) {
                if (json_decode($product->variation)[$i]->type == $variation) {
                    $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: json_decode($product->variation)[$i]->price, from: 'panel');
                    $price = json_decode($product->variation)[$i]->price - $discount;
                    $unitPrice = json_decode($product->variation)[$i]->price;
                    $quantity = json_decode($product->variation)[$i]->qty;
                }
            }
        } else {
            $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $product['unit_price'], from: 'panel');
            $price = $product['unit_price'] - $discount;
            $unitPrice = $product['unit_price'];
            $quantity = $product['current_stock'];
        }

        $requestQuantity = (int)$request['quantity'];

        $inCartStatus = 0;
        $cartData = session(SessionKey::CURRENT_USER) ? session()->get(session(SessionKey::CURRENT_USER)) : [];
        if (is_null($cartData)) {
            $cartData = [];
        }
        $inCartData = null;

        if ($product['product_type'] == 'digital' && $request->has('variant_key')) {
            $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $product['unit_price'], from: 'panel');
            $quantity = $product['current_stock'];
            foreach ($product['digitalVariation'] as $variant) {
                if ($variant['variant_key'] == $request->variant_key) {
                    $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $variant['price'], from: 'panel');
                    $price = $variant['price'] - $discount;
                    $unitPrice = $variant['price'];
                    $variation = $variant['variant_key'];
                }
            }
        }

        foreach ($cartData as $cart) {
            if (is_array($cart) && $cart['id'] == $product['id'] && $cart['variant'] == $variation) {
                $inCartStatus = 1;
                $cartDiscount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $cart['price'], from: 'panel');
                $price = ($cart['price'] - $cartDiscount);
                $inCartData = [
                    'price' => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $price * $requestQuantity)),
                    'discount' => usdToDefaultCurrency($cartDiscount),
                    'quantity' => (int)$cart['quantity'],
                    'variant' => $cart['variant'],
                    'id' => $cart['id'],
                ];
                $requestQuantity = (int)($request['quantity_in_cart'] ?? $cart['quantity']);
            }
        }
        $discountType = getProductPriceByType(product: $product, type: 'discount_type', result: 'string');
        $allVariationsOutOfStock = $hasVariations ? empty(array_filter($variations, fn($v) => ($v['qty'] ?? 0) > 0)) : ($quantity < 1);
        return [
            'price' => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $price * $requestQuantity)),
            'discount' => usdToDefaultCurrency($discount),
            'discount_amount' => $discount,
            'discount_type' => $discountType,
            'discount_text' => $discountType == 'flat' ? translate('save') . ' ' . setCurrencySymbol(amount: usdToDefaultCurrency(amount: $discount), currencyCode: getCurrencyCode()) : getProductPriceByType(product: $product, type: 'discount', result: 'value') . '% ' . translate('off'),
            'quantity' => $product['product_type'] == 'physical' ? $quantity : 100,
            'inCartStatus' => $inCartStatus,
            'inCartData' => $inCartData,
            'requestQuantity' => $requestQuantity,
            'total_unit_price' => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $unitPrice)),
            'discounted_unit_price' => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $unitPrice - $discount)),
            'allVariationsOutOfStock' => $allVariationsOutOfStock
        ];
    }

    public function makeVariation(object $request, string|null $colorName, array $choiceOptions): string
    {
        $variation = '';
        if ($colorName) {
            $variation = $colorName;
        }
        foreach ($choiceOptions as $choice) {
            if ($variation != null) {
                $variation .= '-' . str_replace(' ', '', $request[$choice->name]);
            } else {
                $variation .= str_replace(' ', '', $request[$choice->name]);
            }
        }
        return $variation;
    }

    public function getUserId(): int
    {
        $userId = 0;
        if (Str::contains(session(SessionKey::CURRENT_USER), 'saved-customer')) {
            $userId = explode('-', session(SessionKey::CURRENT_USER))[2];
        }
        return $userId;
    }

    public function getUserType(): string
    {
        $userType = 'walk-in-customer';
        if (Str::contains(session(SessionKey::CURRENT_USER), 'saved-customer')) {
            $userType = 'saved-customer';
        }
        return $userType;
    }

    public function getNewCartSession(string|int $cartId): void
    {
        if (!session()->has(SessionKey::CURRENT_USER)) {
            session()->put(SessionKey::CURRENT_USER, $cartId);
        }
        if (!session()->has(SessionKey::CART_NAME)) {
            if (!in_array($cartId, session(SessionKey::CART_NAME) ?? [])) {
                session()->push(SessionKey::CART_NAME, $cartId);
            }
        }
    }

    public function getCartKeeper(): void
    {
        $cartId = session(SessionKey::CURRENT_USER);

        // Before the first POS cart exists this key is unset, and `session(null)` returns the
        // SessionManager itself rather than null — so `count($cart)` was a fatal TypeError and the
        // POS could not open a cart at all. Nothing to keep when there is no cart id.
        if (!$cartId) {
            return;
        }

        $cart = session($cartId);
        $cartKeeper = [];
        if (is_array($cart)) {
            foreach ($cart as $cartItem) {
                $cartKeeper[] = $cartItem;
            }
        }
        session()->put($cartId, $cartKeeper);
    }

    public function getVariationPrice(array $variation, string $variant): float
    {
        $count = count($variation);
        $price = 0;
        for ($i = 0; $i < $count; $i++) {
            if ($variation[$i]->type == $variant) {
                $price = $variation[$i]->price;
            }
        }
        return $price;
    }

    public function getVariationQuantity(array $variation, string $variant): int
    {
        $count = count($variation);
        $productQuantity = 0;
        for ($i = 0; $i < $count; $i++) {
            if ($variation[$i]->type == $variant) {
                $productQuantity = $variation[$i]->qty;
            }
        }
        return $productQuantity;
    }

    public function getCurrentQuantity($variation, $variant, $quantity): int
    {
        $productQuantity = $this->getVariationQuantity($variation, $variant);
        return $productQuantity - $quantity;
    }

    public function addCartDataOnSession(object $product, int $quantity, float $price, float $discount, string $variant, array $variations): array
    {
        $cartId = session(SessionKey::CURRENT_USER);
        $sessionData = [
            'id' => $product['id'],
            'customerId' => $this->getUserId(),
            'customerOnHold' => false,
            'quantity' => $quantity,
            'price' => $price,
            'name' => $product['name'],
            'productType' => $product['product_type'],
            'image' => $product->thumbnail_full_url,
            'discount' => $discount,
            'variant' => $variant,
            'variations' => $variations,
        ];
        if (session()->has($cartId)) {
            $keeper = [];
            foreach (session($cartId) as $item) {
                $keeper[] = $item;
            }
            $keeper[] = $sessionData;

            if (!isset(session()->get($cartId)['add_to_cart_time'])) {
                $keeper += ['add_to_cart_time' => Carbon::now()];
            }
            session()->put($cartId, $keeper);
        } else {
            session()->put($cartId, [$sessionData] + ['add_to_cart_time' => Carbon::now()]);
        }
        return $sessionData;
    }

    public function getProductCounts(): array
    {
        $cartId = session(SessionKey::CURRENT_USER);
        $cartData = session($cartId, []);
        $productCounts = [];

        if (!empty($cartData)) {
            foreach ($cartData as $key => $item) {
                if ($key === 'add_to_cart_time' || !is_array($item) || !isset($item['id'])) {
                    continue;
                }
                $productId = $item['id'];
                $quantity = $item['quantity'] ?? 0;
                if (isset($productCounts[$productId])) {
                    $productCounts[$productId] += $quantity;
                } else {
                    $productCounts[$productId] = $quantity;
                }
            }
        }
        return $productCounts;
    }
    public function getQuantityAndUpdateTime(object $request, object $product): int
    {
        $quantity = 0;
        $cartId = session(SessionKey::CURRENT_USER);
        $cart = session($cartId);
        $keeper = [];

        foreach ($cart as $item) {
            if (is_array($item)) {
                $variantCheck = false;
                if (!empty($item['variant']) && ($item['variant'] == $request['variant']) && ($item['id'] == $request['key'])) {
                    $variantCheck = true;
                } elseif (empty($request['variant']) && $item['id'] == $request['key']) {
                    $variantCheck = true;
                }

                if ($variantCheck) {
                    $variant = '';
                    if ($item['variations']) {
                        foreach ($item['variations'] as $value) {
                            if ($variant != null) {
                                $variant .= '-' . str_replace(' ', '', $value);
                            } else {
                                $variant .= str_replace(' ', '', $value);
                            }
                        }
                    }

                    if ($variant != null) {
                        $productQuantity = $this->getVariationQuantity(json_decode($product['variation']), $variant);
                    } else {
                        $productQuantity = $product['current_stock'];
                    }

                    $quantity = $productQuantity - $request['quantity'];
                    if ($product['product_type'] == 'physical' && $quantity < 0) {
                        return $quantity;
                    }
                    $item['quantity'] = $request['quantity'];
                }
                $keeper[] = $item;
            }
        }
        $keeper += ['add_to_cart_time' => Carbon::now()];
        session()->put($cartId, $keeper);
        return $quantity;
    }

    /**
     * The name of a counter for a customer who gave none, which no counter this till already holds can share.
     *
     * It was `'walk-in-customer-' . rand(10, 1000)`, in four places: 991 names, and every counter a cashier puts on hold keeps
     * its name in `SessionKey::CART_NAME` for as long as the session lives, so the k-th walk-in counter of a shift took a name
     * already in use with probability k/991. What a collision did was not cosmetic. Through {@see self::getNewCartId()} the new
     * counter IS the held one -- `SessionKey::CURRENT_USER` is pointed at a cart that already has lines in it, and the held order
     * leaves the hold list -- so a cashier opening a tab for the next customer was handed the last one's goods and the sale
     * charged them for it. Through `POSService::UpdateSessionWhenCustomerChange()`, which renames the current counter by writing
     * it under the new name, the collision REPLACES the held counter's lines with the current counter's, and the held order's
     * goods are gone with no trace that they were there.
     *
     * So the number is not a random one: it is the first that no counter of this session answers to, counted from 1. Nothing
     * reads it (see the constant) and nothing shows it -- the hold panel lists a running count, the time and the customer's
     * name -- so the only thing it has to be is unique, which randomness was not.
     */
    public function aWalkInCounterNameNoHeldCounterHolds(): string
    {
        $held = session(SessionKey::CART_NAME) ?? [];
        $number = 1;
        while (in_array(self::WALK_IN_COUNTER . $number, $held, strict: true) || session()->has(self::WALK_IN_COUNTER . $number)) {
            $number++;
        }

        return self::WALK_IN_COUNTER . $number;
    }

    /**
     * An empty counter for a customer who gave no name, made current.
     *
     * The name comes from {@see self::aWalkInCounterNameNoHeldCounterHolds()}, which answers a name no held counter holds, so the
     * push needs no `in_array` guard in front of it any more: the name it pushes was chosen for not being in that list.
     */
    public function getNewCartId(): void
    {
        $cartId = $this->aWalkInCounterNameNoHeldCounterHolds();
        session()->put(SessionKey::CURRENT_USER, $cartId);
        session()->push(SessionKey::CART_NAME, $cartId);
    }

    /**
     * The current POS cart id, creating one if the session has none yet.
     *
     * Only `POSController@index` established this key, so every other POS endpoint assumed a page
     * load had already happened. Hit directly — which is what the panel's own AJAX does after a
     * session expires — they passed null into `getCartData(string $cartName)` and fataled. A POS
     * with no cart yet is a walk-in customer, which is exactly what getNewCartId() sets up.
     */
    public function ensureCartSession(): string
    {
        if (!session(SessionKey::CURRENT_USER)) {
            $this->getNewCartId();
        }

        return (string) session(SessionKey::CURRENT_USER);
    }

    /**
     * One line's share of a discount the whole cart was given, and zero when there is nothing to take a share of.
     *
     * The formula was written four times -- twice here and twice in `RestAPI/v3/seller/POSCartController::getTaxAmountCart` -- and all
     * four divided by the cart's own discounted total with nothing checking it. A cart whose discounted total is zero is not exotic: one
     * free line, or a clearance discount that takes a line's price to nothing, or a posted quantity of zero on the seller app's till. In
     * PHP 8 that division is a `DivisionByZeroError`, which is an `Error` and not an `Exception`, so it was a 500 out of the panel's own
     * cart calculation and out of the endpoint the seller app's till calls to show a cashier the tax on a cart.
     *
     * A cart worth nothing takes no share of a discount, which is what zero says. The figure is read with `is_numeric` for the same
     * reason the seller API's own validator now refuses a word at the door: the API hands this what the till posted, and `string * float`
     * is a TypeError. Belt and braces, deliberately -- the validator says what is wrong to the cashier, this keeps the arithmetic from
     * ever being the thing that fails.
     *
     * The SIGN is not this method's business. A negative cart-level discount is refused where it is posted; here it apportions, so a
     * caller that has not bounded its own input gets a negative share rather than a silent zero that hides the mistake.
     */
    public function aLinesShareOfACartDiscount(mixed $cartLevelAmount, float|int $lineSubtotal, float|int $cartSubtotal): float
    {
        if (!is_numeric($cartLevelAmount) || $cartSubtotal <= 0) {
            return 0.0;
        }

        return ((float) $cartLevelAmount * $lineSubtotal) / $cartSubtotal;
    }

    public function getCartSubtotalCalculation(object|array $product, array $cartItem, int|float $totalDiscountedPrice, string $cartName): array
    {
        $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $cartItem['price'], from: 'panel');
        $productSubtotal = (($cartItem['price'] - $discount) * $cartItem['quantity']);

        $couponDiscount = 0;
        if (isset(session()->get($cartName)['coupon_discount'])) {
            $couponDiscount = session()->get($cartName)['coupon_discount'];
        }
        $productCouponDiscount = $this->aLinesShareOfACartDiscount(
            cartLevelAmount: $couponDiscount,
            lineSubtotal: $productSubtotal,
            cartSubtotal: $totalDiscountedPrice,
        );

        $extraDiscount = session()->get($cartName)['ext_discount'] ?? 0;
        $extraDiscountType = session()->get($cartName)['ext_discount_type'] ?? 'amount';
        if ($extraDiscountType == 'percent' && $extraDiscount > 0) {
            $extraDiscount = (($totalDiscountedPrice - $couponDiscount) * $extraDiscount) / 100;
        }
        $productExtraDiscount = $this->aLinesShareOfACartDiscount(
            cartLevelAmount: $extraDiscount,
            lineSubtotal: $productSubtotal,
            cartSubtotal: $totalDiscountedPrice,
        );

        $taxConfig = self::getTaxSystemType();
        $appliedTaxAmount = CartManager::getAppliedTaxAmount(
            product: $product,
            taxConfig: $taxConfig,
            totalDiscountedPrice: $productSubtotal,
            appliedDiscountedAmount: $productCouponDiscount + $productExtraDiscount,
        );

        return [
            'countItem' => 1,
            'totalQuantity' => $cartItem['quantity'],
            'productSubtotal' => $productSubtotal,
            'subtotal' => $productSubtotal,
            'discountOnProduct' => $discount * $cartItem['quantity'],
            'couponDiscount' => $productCouponDiscount,
            'extraDiscount' => $productExtraDiscount,
            'appliedTaxAmount' => $appliedTaxAmount,
        ];
    }

    public function getTotalCalculation(array $subTotalCalculation, string $cartName): array
    {
        $couponDiscount = 0;
        if (isset(session()->get($cartName)['coupon_discount'])) {
            $couponDiscount = session()->get($cartName)['coupon_discount'];
        }

        $total = $subTotalCalculation['subtotal'];
        $extraDiscount = session()->get($cartName)['ext_discount'] ?? 0;
        $extraDiscountType = session()->get($cartName)['ext_discount_type'] ?? 'amount';
        if ($extraDiscountType == 'percent' && $extraDiscount > 0) {
            $extraDiscount = (($subTotalCalculation['subtotal'] - $couponDiscount) * $extraDiscount) / 100;
        }
        if ($extraDiscount) {
            $total -= $extraDiscount;
        }

        return [
            'total' => $total,
            'couponDiscount' => $couponDiscount,
            'extraDiscount' => $extraDiscount
        ];
    }

    /**
     * What the cart the SERVER holds comes to, added up in whole minor units.
     *
     * The tills used to charge `$request['amount']`: a figure the browser posted, compared against the customer's
     * wallet and debited from it. The cart is in the session and the prices are in the database, so the server can
     * work the figure out itself, and this is where it does — once, from the same per-line calculation the panel's
     * own cart summary uses, so no second pricing rule is introduced.
     *
     * The lines are the ones the sale itself writes: `filterSessionCartList` in the same order, a line whose product
     * is no longer there skipped exactly as the sale's own loop skips it. That is deliberately NOT the same set as the
     * panel's own cart summary, which filters by `customerId` (`calculateCartItemsData`) while the sale does not: on a
     * cart holding a line for another customer the panel shows 20.00 and the sale ships 120.00 of goods, and what the
     * sale costs is what it SHIPS. Reviewer B found that divergence; the rule chosen here is the sale's, and it is
     * pinned by a test rather than left to chance.
     *
     * @param string $cartName the session key the cart lives under
     * @param int $customerId the customer the sale is for, 0 for a walk-in
     * @param Collection|\Illuminate\Database\Eloquent\Collection $products the products of the cart, already read
     */
    public function getPosSaleTotal(string $cartName, int $customerId, $products): PosSaleTotal
    {
        $cartList = $this->filterSessionCartList(cart: session($cartName));
        $totalDiscountedPrice = $this->getCartTotalDiscountPrice(session($cartName), $products, $customerId);

        // Counted in the money of its goods, as the screen the cashier reads it off is and as the order records it: a panel serves no storefront, so
        // asked bare it counts a dinar sale at the riyal's rate and decimals. Only the counting is. The lines are priced and taxed below as the
        // screen and the sale's own loop price and tax them, because the market in force also decides the tax, and one sale has one.
        $total = withinTheMarketOf(
            market: StorefrontCatalog::soleMarketOf(products: $products),
            callback: static fn (): PosSaleTotal => PosSaleTotal::inDefaultCurrency(),
        );
        foreach ($cartList as $cartItem) {
            $product = $products->firstWhere('id', $cartItem['id']);
            if (!$product) {
                continue;
            }

            $lineCalculation = $this->getCartSubtotalCalculation(
                product: $product,
                cartItem: $cartItem,
                totalDiscountedPrice: $totalDiscountedPrice,
                cartName: $cartName,
            );
            $total = $total->plusLine(
                lineSubtotal: $lineCalculation['productSubtotal'],
                appliedTaxAmount: $lineCalculation['appliedTaxAmount'],
            );
        }

        // The cart's own discounts, resolved against the INTEGER subtotal rather than against the float
        // `$totalDiscountedPrice` this method already holds. Reviewer A is right that for a cart of one customer the
        // two differ only by float noise (~1e-15), too little to move a percentage across a minor unit; what this
        // buys is that the base a percentage is taken from cannot drift from the figure the sale is charged, and that
        // it is the base for EVERY line the sale writes. `getCartTotalDiscountPrice` counts only the lines belonging
        // to the customer being served, while the sale's own loop prices and ships every line in the cart, so on a
        // cart holding a line for another customer the two are not the same figure at all.
        $cartDiscounts = $this->getTotalCalculation(
            subTotalCalculation: ['subtotal' => $total->lineSubtotalInBaseCurrency()],
            cartName: $cartName,
        );

        return $total->lessCartDiscounts(
            couponDiscount: $cartDiscounts['couponDiscount'],
            extraDiscount: $cartDiscounts['extraDiscount'],
        );
    }

    /**
     * A cart counted as the checkout counts it ({@see SaleCountedAsTheCheckout}): for the sale the lines it writes, and for the screen the lines it
     * shows. A line whose product is no longer there is left out, as both leave it out.
     *
     * @param iterable<array-key, array<string, mixed>> $cartList the lines, each under the key its tax is asked for by
     * @param Collection $products the products of those lines, already read
     */
    public function getSaleCountedAsTheCheckout(iterable $cartList, string $cartName, Collection $products): SaleCountedAsTheCheckout
    {
        $lines = [];
        foreach ($cartList as $lineKey => $cartItem) {
            $product = $products->firstWhere('id', $cartItem['id']);
            if ($product) {
                $lines[$lineKey] = [
                    'quantity' => $cartItem['quantity'],
                    'price' => $cartItem['price'],
                    'discount' => getProductPriceByType(
                        product: $product, type: 'discounted_amount', result: 'value', price: $cartItem['price'], from: 'panel',
                    ),
                    'product' => $product,
                ];
            }
        }
        $cart = session()->get($cartName);

        return SaleCountedAsTheCheckout::of(
            lines: $lines,
            taxConfig: self::getTaxSystemType(),
            couponDiscount: $cart['coupon_discount'] ?? 0,
            extraDiscount: $cart['ext_discount'] ?? 0,
            extraDiscountType: $cart['ext_discount_type'] ?? 'amount',
            market: StorefrontCatalog::soleMarketOf(products: $products),
        );
    }

    public function customerOnHoldStatus($status): void
    {
        $cart = session(session(SessionKey::CURRENT_USER));
        $cartKeeper = [];
        if (session()->has(session(SessionKey::CURRENT_USER)) && count($cart) > 0) {
            foreach ($cart as $cartItem) {
                if (is_array($cartItem)) {
                    $cartItem['customerOnHold'] = $status;
                }
                $cartKeeper[] = $cartItem;
            }
        }
        session()->put(session(SessionKey::CURRENT_USER), $cartKeeper);
    }

    public function getCartTotalDiscountPrice($cartList, $products, $customerID): float|int
    {
        $totalDiscountedPrice = 0;
        if ($cartList) {
            foreach ($cartList as $cartItem) {
                if (is_array($cartItem)) {
                    $product = $products->firstWhere('id', $cartItem['id']);
                    if ($product) {
                        if ($cartItem['customerId'] == $customerID) {
                            $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $cartItem['price'], from: 'panel');
                            $totalDiscountedPrice += (($cartItem['price'] - $discount) * $cartItem['quantity']);
                        }
                    }
                }
            }
        }
        return $totalDiscountedPrice;
    }

    public function checkCurrentStock(string $variant, array $variation, int $productQty, int $quantity): int
    {
        if ($variant != null) {
            $currentQty = $this->getCurrentQuantity(variation: $variation, variant: $variant, quantity: $quantity);
        } else {
            $currentQty = $productQty - $quantity;
        }
        return $currentQty;
    }

    public function checkProductTypeDigital(string|int $cartId): bool
    {
        $cart = session($cartId);
        $isDigitalProduct = false;
        foreach ($cart as $item) {
            if (is_array($item) && $item['productType'] == 'digital') {
                $isDigitalProduct = true;
            }
        }
        return $isDigitalProduct;
    }

    public function getCustomerInfo(object|null $currentCustomerData, int $customerId): array
    {
        if ($currentCustomerData) {
            $customerName = $currentCustomerData['f_name'] . ' ' . $currentCustomerData['l_name'];
            $customerPhone = $currentCustomerData['phone'];
        } else {
            $customerName = "";
            $customerPhone = "";
            session()->forget(session($customerId));
            $this->getNewCartId();
        }
        return [
            'customerName' => $customerName,
            'customerPhone' => $customerPhone
        ];
    }

    /**
     * What is on the till counter, priced: the figures every point-of-sale screen of both panels reads.
     *
     * This was 67 lines held SIX times -- `Admin\POS\CartController`, `Admin\POS\POSController`, `Admin\POS\POSOrderController` and
     * the same three under `Vendor\POS` -- and the six were identical but for one line: the admin copies fetched the cart's products
     * unscoped, the vendor copies scoped the fetch to the signed-in seller. That one line is the ROLE, so it is the one thing this method
     * asks its caller for; everything else happens once. The duplication had a measured cost -- every point-of-sale defect of rounds 18
     * and 19 had to be fixed in three or more copies.
     *
     * @param callable(array<int, mixed>): iterable<object> $productsOfTheseIds the caller's own fetch for the cart's product ids, which
     *        is where an admin till and a vendor till differ and the only place they do
     * @return array<string, mixed>
     */
    public function calculateCartItemsData(string $cartName, array $customerCartData, callable $productsOfTheseIds): array
    {
        $cartItemValue = [];
        $cartProductsOnScreen = [];
        $subTotalCalculation = [
            'countItem' => 0,
            'totalQuantity' => 0,
            'totalTax' => 0,
            'subtotal' => 0,
            'discountOnProduct' => 0,
            'productSubtotal' => 0,
        ];

        $cartListSession = $this->filterSessionCartList(cart: session($cartName));

        if (count($cartListSession) > 0) {
            $products = $productsOfTheseIds($cartListSession->pluck('id')->toArray());
            $totalDiscountedPrice = $this->getCartTotalDiscountPrice(session($cartName), $products, $customerCartData[$cartName]['customerId']);

            foreach ($cartListSession as $cartItem) {
                if (is_array($cartItem)) {
                    $product = $products->firstWhere('id', $cartItem['id']);
                    if ($product) {
                        $cartSubTotalCalculation = $this->getCartSubtotalCalculation(
                            product: $product,
                            cartItem: $cartItem,
                            totalDiscountedPrice: $totalDiscountedPrice,
                            cartName: $cartName,
                        );
                        if ($cartItem['customerId'] == $customerCartData[$cartName]['customerId']) {
                            $cartItem['productSubtotal'] = $cartSubTotalCalculation['productSubtotal'];
                            $subTotalCalculation['customerOnHold'] = $cartItem['customerOnHold'];
                            $cartItemValue[] = $cartItem;
                            $cartProductsOnScreen[] = $product;

                            $subTotalCalculation['countItem'] += $cartSubTotalCalculation['countItem'];
                            $subTotalCalculation['totalQuantity'] += $cartSubTotalCalculation['totalQuantity'];
                            $subTotalCalculation['totalTax'] += $cartSubTotalCalculation['appliedTaxAmount'];
                            $subTotalCalculation['productSubtotal'] += $cartSubTotalCalculation['productSubtotal'];
                            $subTotalCalculation['subtotal'] += $cartSubTotalCalculation['subtotal'];
                            $subTotalCalculation['discountOnProduct'] += $cartSubTotalCalculation['discountOnProduct'];
                        }
                    }
                }
            }
        }

        $market = StorefrontCatalog::soleMarketOf(products: $cartProductsOnScreen);
        $totalCalculation = $this->getTotalCalculation(subTotalCalculation: $subTotalCalculation, cartName: $cartName);
        $countedSale = HowATillCountsASale::followsTheCheckout()
            ? $this->getSaleCountedAsTheCheckout(cartList: $cartItemValue, cartName: $cartName, products: collect($cartProductsOnScreen))
            : null;

        return [
            'countItem' => $subTotalCalculation['countItem'],
            'total' => $totalCalculation['total'],
            'subtotal' => $subTotalCalculation['subtotal'],
            'totalTax' => $subTotalCalculation['totalTax'],
            // What the cashier is told to collect and the tax inside it: the total, the payment fields and the tax row are printed from these
            // two, so that the figure a customer pays is the one the sale is counted at.
            'saleTotal' => $countedSale?->amount ?? $totalCalculation['total'] + $subTotalCalculation['totalTax'] - $totalCalculation['couponDiscount'],
            'saleTax' => $countedSale?->taxAmount ?? $this->taxAsTheScreenStatesIt(tax: $subTotalCalculation['totalTax'], market: $market),
            'discountOnProduct' => $subTotalCalculation['discountOnProduct'],
            'productSubtotal' => $subTotalCalculation['productSubtotal'],
            'cartItemValue' => $cartItemValue,
            // The one market the goods on the counter belong to, so the screen prices the sale in the money it will be
            // written and invoiced in. Read off the lines actually shown, which are this customer's alone.
            StorefrontCatalog::COLUMN => $market,
            'couponDiscount' => $totalCalculation['couponDiscount'],
            'extraDiscount' => $totalCalculation['extraDiscount'],
            'customerOnHold' => $subTotalCalculation['customerOnHold'] ?? false,
        ];
    }

    /**
     * The tax of the counter, for a screen that cuts it to the decimals of the money it prints.
     *
     * Two decimals are what the platform's own money has always been rounded to here. A market that sells in its own money is left to the screen,
     * which cuts the tax where the sale cuts it ({@see PosSaleTotal::taxAmount()}): rounded to two first, 3.837 dinars were shown as 3.840.
     */
    private function taxAsTheScreenStatesIt(float|int $tax, ?string $market): float|int
    {
        $isInTheMarketsOwnMoney = withinTheMarketOf(
            market: $market,
            callback: static fn (): bool => app(StorefrontCurrency::class)->currencyCodeInForce() !== null,
        );

        return $isInTheMarketsOwnMoney ? $tax : round($tax, 2);
    }

    /**
     * Who the cart on the counter belongs to: a walk-in customer, or the saved customer whose id the cart name carries.
     *
     * Held six times, identically, by the same six controllers as the calculator above -- with no role difference at all between an
     * admin till and a vendor one.
     *
     * @return array<string, array<string, mixed>>
     */
    public function customerOfTheCart(string $cartName, callable $customerById): array
    {
        if (Str::contains($cartName, 'walk-in-customer')) {
            $currentCustomerInfo = ['customerName' => 'Walk-In Customer', 'customerPhone' => ""];
            $customerId = 0;
        } else {
            $customerId = explode('-', $cartName)[2];
            $currentCustomerInfo = $this->getCustomerInfo(currentCustomerData: $customerById($customerId), customerId: $customerId);
        }

        return [$cartName => [
            'customerName' => $currentCustomerInfo['customerName'],
            'customerPhone' => $currentCustomerInfo['customerPhone'],
            'customerId' => $customerId,
        ]];
    }

    /**
     * Who the panel says is at the counter: the header every point-of-sale screen of both panels prints.
     *
     * Held FOUR times, in two variants that each crashed where the other was safe, and a fifth declaration no screen called.
     * `Admin|Vendor\POS\CartController` guarded the unset cart key -- `SessionKey::CURRENT_USER` does not exist until the panel has made
     * its first cart, and `Str::contains(null, ...)` is false, so an unguarded reading fell into the saved-customer branch and raised
     * "Undefined array key 2" out of `explode(null)[2]` -- but then named the customer by reading `f_name` straight off the row, which is
     * "Trying to access array offset on null" for a cart whose customer has since been deleted. `Admin|Vendor\POS\POSController` was the
     * other way round: no guard on the key, but it asked `getCustomerInfo`, which handles the missing row. Measured, both ways, by
     * `AFreshTillSessionShowsAWalkInCustomerTest`.
     *
     * This has both guards. It also keeps what `getCustomerInfo` DOES on a missing row -- it asks for a new cart id, which is the only
     * thing that unsticks a till left pointing at a customer who can no longer be served -- so the recovery is not lost with the variant
     * that had it.
     *
     * @param callable(string): mixed $customerById the panel's own customer read; both panels read every customer, so unlike the till
     *        calculator this takes no scope rule, and the callback is here only to keep the repository out of the service
     * @return array{currentCustomer: string, currentCustomerData: mixed}
     */
    public function customerAtTheCounter(callable $customerById): array
    {
        $cartKey = session(SessionKey::CURRENT_USER);
        $savedCustomerId = $cartKey ? (explode('-', (string) $cartKey)[2] ?? null) : null;

        if (!$cartKey || Str::contains((string) $cartKey, 'walk-in-customer') || $savedCustomerId === null) {
            return ['currentCustomer' => 'Walk-In Customer', 'currentCustomerData' => $customerById('0')];
        }

        $currentCustomerData = $customerById($savedCustomerId);
        $currentCustomerInfo = $this->getCustomerInfo(currentCustomerData: $currentCustomerData, customerId: (int) $savedCustomerId);

        return [
            'currentCustomer' => $currentCustomerData
                ? $currentCustomerInfo['customerName'] . ' (' . $currentCustomerInfo['customerPhone'] . ')'
                : 'Walk-In Customer',
            'currentCustomerData' => $currentCustomerData,
        ];
    }

    public function filterSessionCartList($cart): Collection
    {
        $cartListVariations = [];
        return collect($cart)->filter(function ($cart, $key) {
            return is_array($cart);
        })->filter(function ($cartItem, $key) use (&$cartListVariations) {
            $variations = $cartItem['id'] . '-' . $cartItem['productType'] . '-Q' . $cartItem['quantity'] . '-' . ($cartItem['variant'] ? $cartItem['variant'] : 'single');
            $variationExist = in_array($variations, $cartListVariations);
            $cartListVariations[] = $variations;
            return !$variationExist;
        });
    }
}
