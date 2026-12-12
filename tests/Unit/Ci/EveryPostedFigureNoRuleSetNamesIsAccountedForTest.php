<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The other side of the unbounded-figure family: a posted value a method USES as a number while no rule set names it.
 *
 * `EveryUnboundedFigureIsAccountedForTest` pins the census that reads RULE SETS -- a field a validator names with no bound on what it may
 * hold. That census could not see the defect of commit 120d8fe6 at all: `RestAPI/v3/seller/CouponController::check_coupon` had no validator
 * and no FormRequest, so neither it nor `order_amount` existed as far as a rule-set census was concerned, while the method compared that
 * posted value against a minimum purchase and divided it by a hundred. A word cleared the minimum (PHP 8 compares a non-numeric string
 * with a numeric one as text) and was then divided, which is a TypeError and a 500 on the route the seller app's till calls for every
 * coupon a cashier types.
 *
 * So `docs/gcc/tools/which_posted_figures_no_rule_set_names.php` reads what the CODE DOES instead: every `$request->x`, `$request['x']`,
 * `$request->input('x')` and `$request->get('x')` that sits next to `/ * + - %` or `< > <= >= <=>`, in a method where no rule set on its own
 * path names `x` and the body does not itself ask `is_numeric($request['x'])`.
 *
 * This register is what makes that census worth running. Every line it prints is in exactly one of two lists below:
 *
 *   ANSWERED        a bound this census cannot see was found and verified by reading, and the reason says where it is
 *   NOT_YET_READ    a question nobody has answered yet
 *
 * A new line in neither list fails this test, which is the point: a figure used as a number with nothing asking what it is cannot be added
 * to this repository unnoticed again. Moving a line from NOT_YET_READ to ANSWERED, or off the list by fixing it, is the work; the test only
 * refuses to let the list grow in silence.
 *
 * What the census cannot see, and so neither can this register: a value carried through a local variable first (`$amount =
 * $request->order_amount;` then `$amount / 100`), and a value handed straight to something typed without any operator next to it --
 * `currencyConverter(amount: $request['discount_amount'])` is `float|null` and therefore a TypeError on a word, and no operator makes it
 * visible here. That second blind spot is this family's next task.
 *
 * It is also why a shrinking count is not by itself good news, and this register says so where it happened. The three
 * `StockClearanceProductService::checkConditions` lines left the census in the same commit that fixed them, and BOTH facts are true: the
 * judge now refuses anything `!is_numeric` before the typed converter sees it, AND the figure now arrives as a parameter of one private
 * method rather than as `$request['discount_amount']` read four times, which is exactly the local-variable form this census cannot see.
 * The fix is real; the census would have stopped reporting those lines either way.
 *
 * The four `POSCartController::getTaxAmountCart` lines left the same way, and the two halves are worth separating. The two METHOD rows
 * left because the endpoint now opens with a validator that names `coupon_discount_amount` and `extra_discount` -- a bound this census
 * reads, so it is right not to report them. The two CLOSURE rows left for the other reason: the apportionment moved into
 * `CartService::aLinesShareOfACartDiscount()` and the figures are now named arguments to it, with no operator beside them. The closure's
 * own body no longer multiplies anything, so the census could not see those two whatever the validator said
 * (ACartWorthNothingTakesNoShareOfADiscountTest holds both facts: the endpoint refuses a word and a negative figure, and a cart worth
 * nothing takes no share rather than raising a DivisionByZeroError).
 *
 * The three `TillCart::applyExtraDiscount` rows went the same way one commit later, and that one was a fix on all three counts the
 * census could not tell apart: `'0abc'` passed the percentage guard by text comparison and then multiplied (a 500), any word passed the
 * money branch into `currencyConverter(float|null)` (the same 500), and a NEGATIVE money discount was accepted and apportioned across the
 * lines, which raises the tax base. The figure is now judged by one private method before anything is done with it, so the rows left for
 * the blind-spot reason as well as the real one (`TheTwoTillsDiscountACartAlikeTest`).
 *
 * The three till QUANTITY rows -- `addLine()` twice and `updateLineQuantity()` once -- left in the commit after that, and they are the
 * clearest case yet of three rows being one question asked three different ways. `addLine()`'s existing-line branch asked `<= 0` of two
 * figures, its new-line branch asked nothing at all, and `updateLineQuantity()` asked `> 0`: so a negative quantity was refused on the
 * second add and accepted on the first, and a word passed all three into typed arithmetic (`checkCurrentStock(int $quantity)` from both
 * add paths, `int - string` inside `getQuantityAndUpdateTime` from the re-price path) -- three 500s. One private method now asks the one
 * question a till can answer, a whole number of units and at least one of them, at all three sites, each refusing in the shape its own
 * screen already reads (`TheTwoTillsAddALineAlikeTest`, `TheTwoTillsRePriceALineAlikeTest`). Closing the door moved a test rather than
 * deleting it: `PosTillStockTest`'s negative-line test used to reach the sale stage THROUGH the first add, and now writes the cart
 * directly, so the sale stage's own `current_stock >= -4` guard stays proven for a basket that arrives by any other route.
 *
 * What is left below is the same question on the website and app cart -- `Web/CartController::addToCartPhysicalProduct`,
 * `CartManager`'s three, and `CartService::getQuantityAndUpdateTime` -- which is the next group, and the one the till's judge is a
 * precedent for rather than a fix: those paths serve customers, not cashiers, and have their own refusal shapes.
 */
class EveryPostedFigureNoRuleSetNamesIsAccountedForTest extends TestCase
{
    private const CENSUS = 'docs/gcc/tools/which_posted_figures_no_rule_set_names.php';

    /**
     * A bound this census cannot see, found by reading, with where it is.
     *
     * @var array<string, string>
     */
    private const ANSWERED = [
        "app/Http/Controllers/Admin/Promotion/ClearanceSaleController.php\tupdateDiscountAmount()\tdiscount_amount\t<=" =>
            'Its own `<= 0` guard lets a word past, but the figure then reaches StockClearanceProductService::checkConditions, whose one judge refuses anything !is_numeric before the typed converter sees it; the screens write only when that judge says status (AClearanceDiscountIsJudgedWhateverTheSetupTypeTest).',
        "app/Http/Controllers/RestAPI/v2/seller/SellerController.php\twithdraw_request()\tamount\t>" =>
            'WithdrawRequestService::getWithdrawAmountInWalletCurrency(mixed) answers null for anything !is_numeric, and the site refuses on is_null before the comparison runs (SellerController.php:220).',
        "app/Http/Controllers/RestAPI/v3/seller/SellerController.php\twithdraw_request()\tamount\t>" =>
            'The same converter and the same is_null refusal, inside the locked transaction (SellerController.php:462).',
        "app/Http/Controllers/RestAPI/v3/seller/SellerController.php\twithdraw_request() closure\tamount\t>" =>
            'The closure IS that transaction body (SellerController.php:462): one comparison, counted twice because the census reads the method and the closure both.',
        "app/Http/Controllers/RestAPI/v3/seller/SellerController.php\twithdraw_request_update()\tamount\t>" =>
            'The same converter and the same is_null refusal (SellerController.php:519).',
        "app/Http/Controllers/RestAPI/v3/seller/SellerController.php\twithdraw_request_update() closure\tamount\t>" =>
            'The closure IS that transaction body (SellerController.php:519): the same comparison, counted twice by the same reading.',
        "app/Http/Controllers/Vendor/DashboardController.php\tgetWithdrawRequest() closure\tamount\t>" =>
            'The same converter and the same is_null refusal, under the wallet lock (DashboardController.php:242).',
        "app/Http/Controllers/Vendor/DashboardController.php\tupdateWithdrawRequest() closure\tamount\t>" =>
            'The same converter and the same is_null refusal (DashboardController.php:302).',
    ];

    /**
     * A question nobody has answered yet. Each is a site to read, not a defect that has been proved.
     *
     * @var list<string>
     */
    private const NOT_YET_READ = [
        "app/Http/Controllers/RestAPI/v1/ChatController.php\tlist()\toffset\t-",
        "app/Http/Controllers/RestAPI/v2/delivery_man/ChatController.php\tlist()\toffset\t-",
        "app/Http/Controllers/RestAPI/v2/seller/ProductController.php\tbarcode_generate()\tlimit\t>",
        "app/Http/Controllers/RestAPI/v3/seller/ChatController.php\tlist()\toffset\t-",
        "app/Http/Controllers/RestAPI/v3/seller/ProductController.php\tbarcode_generate()\tlimit\t>",
        "app/Http/Controllers/RestAPI/v3/seller/ProductController.php\ttheShopsOwnCatalogue()\tmin_price\t>",
        "app/Http/Controllers/RestAPI/v3/seller/ProductController.php\tupdateRestockQuantity()\tcurrent_stock\t>=",
        "app/Http/Controllers/Vendor/Product/ProductController.php\tupdate()\tcurrent_stock\t>",
        "app/Http/Controllers/Web/CartController.php\taddToCartPhysicalProduct()\tquantity\t*",
        "app/Http/Controllers/Web/CartController.php\taddToCartPhysicalProduct()\tquantity\t<",
        "app/Http/Controllers/Web/ProductListController.php\tdefault_theme()\tmax_price\t>",
        "app/Http/Controllers/Web/ProductListController.php\tdefault_theme()\tmin_price\t>",
        "app/Http/Controllers/Web/ProductListController.php\tgetFlashDealsProducts()\tmax_price\t>",
        "app/Http/Controllers/Web/ProductListController.php\tgetFlashDealsProducts()\tmin_price\t>",
        "app/Http/Controllers/Web/ProductListController.php\tgetFlashDealsView()\tratings\t+",
        "app/Http/Controllers/Web/ShopViewController.php\tfilterProductsAjaxResponse()\tmax_price\t>",
        "app/Http/Controllers/Web/ShopViewController.php\tfilterProductsAjaxResponse()\tmin_price\t>",
        "app/Http/Controllers/Web/UserLoyaltyController.php\tgetLoyaltyCurrencyAmount()\tamount\t*",
        "app/Http/Controllers/Web/UserProfileController.php\taddressAttributes()\tonly\t+",
        "app/Http/Controllers/Web/WebController.php\tgetShopReviewList()\toffset\t+",
        "app/Http/Controllers/Web/WebController.php\treview_list_product()\toffset\t+",
        "app/Services/CartService.php\tgetQuantityAndUpdateTime()\tquantity\t-",
        "app/Services/CouponService.php\tcheckConditions()\tdiscount\t>",
        "app/Services/CouponService.php\tcheckConditions()\tdiscount\t>=",
        "app/Services/CouponService.php\tcheckConditions()\tmin_purchase\t>",
        "app/Services/Marketplace/PayoutService.php\topenApprovalIfLarge()\tamount\t<",
        "app/Services/Monitoring/Panels/PaymentsPanel.php\tamountMismatch()\tamount\t-",
        "app/Services/Refund/GatewayRefundLink.php\trefundRequestOf()\tamount\t-",
        "app/Utils/CartManager.php\taddToCartDigitalProduct()\tquantity\t*",
        "app/Utils/CartManager.php\taddToCartDigitalProduct()\tquantity\t>",
        "app/Utils/CartManager.php\taddToCartPhysicalProduct()\tquantity\t*",
        "app/Utils/CartManager.php\taddToCartPhysicalProduct()\tquantity\t<",
        "app/Utils/CartManager.php\taddToCartPhysicalProduct()\tquantity\t>",
        "app/Utils/ProductManager.php\tgetProductListData()\tmin_price\t>",
    ];

    public function test_the_census_runs_and_answers_in_the_shape_this_register_reads(): void
    {
        $this->assertFileExists(base_path(self::CENSUS));
        $this->assertNotEmpty($this->measured(), 'the census answered nothing at all, which is not a result but a broken tool');
    }

    public function test_every_line_the_census_prints_is_answered_or_waiting_to_be_read(): void
    {
        $accounted = [...array_keys(self::ANSWERED), ...self::NOT_YET_READ];

        $unaccounted = array_values(array_diff($this->measured(), $accounted));

        $this->assertSame([], $unaccounted, implode("\n", [
            'A posted value is used as a number where no rule set names it and no reader has looked at it:',
            ...$unaccounted,
            'Read the site. If something bounds it, add the line to ANSWERED with where that bound is. If nothing does, bound it and the',
            'line disappears. If the reading has not been done yet, add it to NOT_YET_READ.',
        ]));
    }

    public function test_no_line_of_this_register_describes_a_site_the_census_no_longer_reports(): void
    {
        $accounted = [...array_keys(self::ANSWERED), ...self::NOT_YET_READ];

        $gone = array_values(array_diff($accounted, $this->measured()));

        $this->assertSame([], $gone, implode("\n", [
            'This register accounts for lines the census no longer prints, so it is describing a tree that has moved on:',
            ...$gone,
            'A line goes away when the figure is bounded, which is good news: delete it from the register in the same commit.',
        ]));
    }

    public function test_no_line_is_both_answered_and_waiting(): void
    {
        $this->assertSame(
            [],
            array_values(array_intersect(array_keys(self::ANSWERED), self::NOT_YET_READ)),
            'a line is in both lists, so the register does not say whether it has been read',
        );
    }

    #[DataProvider('answeredLines')]
    public function test_every_answered_line_says_where_the_bound_is(string $line, string $reason): void
    {
        $this->assertGreaterThan(40, strlen($reason), "the reason for `{$line}` is too short to name where the bound is");
        $this->assertMatchesRegularExpression('/\.php|::|Service|Request/', $reason, "the reason for `{$line}` names no code");
    }

    /** @return array<string, array{string, string}> */
    public static function answeredLines(): array
    {
        $cases = [];
        foreach (self::ANSWERED as $line => $reason) {
            $cases[strtok($line, "\t") . ' ' . explode("\t", $line)[1]] = [$line, $reason];
        }

        return $cases;
    }

    /** @return list<string> */
    private function measured(): array
    {
        exec('php ' . escapeshellarg(base_path(self::CENSUS)), $output, $status);
        $this->assertSame(0, $status, 'the census did not run');

        return array_values(array_filter($output, static fn (string $line): bool => str_contains($line, "\t")));
    }
}
