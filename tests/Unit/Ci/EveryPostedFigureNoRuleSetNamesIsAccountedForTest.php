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
 * The customer cart's eight rows came next, and they went to ANSWERED rather than out of the census, which is the first time this
 * register has had to say WHERE a bound is because the census structurally cannot see it. The guard belongs in the dispatcher --
 * `CartManager::add_to_cart()` is the only caller of both add paths, and `Web\CartController::update_variation()` the only caller of that
 * controller's own copies -- so the methods the census reads still contain the bare comparisons while the figure can no longer reach them.
 * Putting the judge inside each of the four writers instead would have been four copies of one question, which is the shape the last four
 * rounds of this family kept finding.
 *
 * What the add path had instead was two integer-against-string comparisons, and PHP 8 compares those as TEXT: whether a word was refused
 * depended on how the shelf figure's digits sorted against the word's. Measured: a shelf of 10 refused `'1abc'`, a shelf of 2 and a shelf
 * of 4 accepted it, a shelf of 40 took `'3abc'`, a shelf of 7 took `'5abc'`; the digital path, having no stock check at all, took any word.
 * A fraction was accepted everywhere -- 2.5 stored, read back as 2, priced at 200.0 on a unit price of 100
 * (AQuantityTheCartTakesIsWholeUnitsTest). `CartService::getQuantityAndUpdateTime` joined them for the same reason: its subtraction is
 * behind the till door that the commit before this one shut.
 *
 * What is left below is no longer one family, and none of it is still unread. The census reports 20 rows now, every one of them
 * answered, against the 52 this register opened with. The last three unread lines were the `CouponService::checkConditions`
 * comparisons, and they left the census on 2026-12-14 without a rule set being added: the two questions moved into
 * `App\Services\Coupon\CouponFigures`, which is handed typed parameters instead of reading the request, so there is no longer a posted
 * value beside an operator for the census to see. What refuses the word `banana` in those fields is what always refused it --
 * `Coupon::MONEY_FIGURE_RULES`, in each of the six writers' own rule sets. What the move added is the percentage ceiling that four of
 * those six never applied; the amount rule stays absent from the two seller-API writers on purpose, which is round 15's pin
 * (EveryCouponWriterJudgesItsFiguresTest holds both halves).
 *
 * The blind spot named two paragraphs up -- a figure handed straight to something typed, with no operator beside it -- is half closed, and
 * closing it is why the count went UP by two while nothing was broken. The census now reads a posted value handed to one of PHP's own
 * numeric built-ins (`abs`, `round`, `floor`, `ceil`, `sqrt`, `intdiv`, `fdiv`, `number_format`) as a figure used as a number, because
 * `abs('banana')` is the same TypeError as dividing by a word. It also reads a field name the form INVENTS: a product form posts one
 * `qty_<combination>` and one `price_<combination>` per variant, under names built at runtime, so the census reports the literal stem of
 * the name and a `*` -- `price_*` -- and a rule set built from the request's own keys
 * (`PostedProductFigures::rules(fields: array_keys($request->all()))`) is read as naming that family.
 *
 * Together those two passes printed TEN new rows and then answered eight of them, which is the measurement worth keeping: the eight were
 * the four seller API writers and the two panel stock screens, every one of them already bounded in the three rounds before this one, and
 * the census can now SEE those bounds rather than being unable to see the figures. The two that remain are `ProductService::getVariations()`,
 * which is the service all four panel product forms reach through and has no rule set of its own -- the first-order limit, answered below.
 * Nine `abs()` sites were invisible to this register until 2026-12-12, and every one of them was a 500 on a word for most of this
 * repository's life.
 *
 * `ProductListController::getFlashDealsView() ratings +` left on the same day, and it was the odd one of the family: a filter NOTHING can
 * set. No storefront form, no theme partial, no API route and neither Flutter app sends `ratings`, and no theme reads the star facet the
 * screen computes beside it. It is a GET parameter all the same. Its two readers were each wrong in a different way: the list query's
 * `->when($request['ratings'] != null, fn ($q) => $q->whereHas('rating', fn ($q) => $q))` never read the star, so `?ratings=5` kept every
 * reviewed product whatever it was rated; and this screen's own block ran after `->paginate(20)`, where
 * `$product->rating->pluck('average')[0]` is `ErrorException: Undefined array key 0` for a reviewless product and
 * `$request['ratings'] + 1` is a TypeError on a word -- two 500s on a public URL. The third fault was the quiet one: `map()` on a
 * paginator answers a Collection, so the filter only ever saw the twenty rows already fetched. `App\Services\Catalogue\RatingFilter`
 * is the one judge now, five whole stars or no filter, applied in the query where the no-op closure was
 * (`ARatingFilterIsAWholeNumberOfStarsTest`, which drives the list query for each star).
 *
 * `UserProfileController::addressAttributes() only +` left the same day and was never a figure at all: the site is
 * `] + $request->only('zip');`, where the `+` unions two arrays and `only` is a METHOD. The census special-cased the four readers that
 * name a field -- `input`, `get`, `post`, `query` -- and read every other word after the arrow as a property, so a method call became a
 * field called `only`. It now skips a `$request->name(` that is not one of those four. One consequence is worth stating: a figure read
 * through a CASTING reader (`$request->float('x') * 2`) is invisible here now, and that is the right silence, because the cast is the
 * bound -- `$request->float('banana')` is 0.0 and not a TypeError.
 *
 * The one that left on 2026-12-12 was `Web/UserLoyaltyController::getLoyaltyCurrencyAmount amount *`, and it was worth the walk: the
 * figure beside the loyalty conversion box was a third inline copy of an arithmetic the platform already keeps in one class, and on a
 * single-currency store it quoted a customer 3.75 times what their wallet was about to receive. A word posted into that free-text box was
 * `TypeError: Unsupported operand types: float * string` on a GET route with no validator. Both are in
 * `tests/Feature/Loyalty/TheLoyaltyQuoteComesFromOnePlaceTest.php`; which of the two figures is the right one is the owner's
 * (`docs/gcc/OPEN-FINANCIAL-DECISIONS.md` section 1), so the quote is pinned where it has always stood and moves only when that is answered.
 *
 * Three more left later the same day -- the `ChatController::list offset -` rows -- and reading them found a fourth site no census sees.
 * All four chat controllers hold TWO paging methods: `get_message()` asks `PagedList::PAGE_RULES` and `SIZE_RULES`, and `list()`, in the
 * same file, asked for nothing and then did `array_slice($ids, $request->offset - 1, $request->limit)` -- a TypeError on a word either
 * side, and `array_slice($ids, -1, null)` with no paging at all, which is the LAST chat answered to a caller that asked for the first
 * page. v2/seller's `list()` is the fourth: it hands both to `->paginate()`, which is an argument rather than an operand, so the census
 * cannot see it. They are driven by `APageOfAListIsAskedForInNumbersTest`.
 *
 * Narrowing that fourth site's shape -- a posted figure reaching a paginator or a slice rather than an operator -- found fourteen more
 * methods with no rule set anywhere, and bounding them took the two `WebController` `offset +` rows out of this census as well, because
 * `$request->validate()` now names the fields it was watching. Those fourteen are in
 * `tests/Feature/Api/AnOptionalPageIsStillAskedForInNumbersTest.php`, and they ask `nullable` rather than `required`, because a call that
 * sends no paging at all has answered on every one of them since the first commit. *
 * The last three to leave on 2026-12-12 were not bounded: they were never posted figures. `PayoutService::openApprovalIfLarge` takes a
 * `VendorPayoutRequest` MODEL row, `GatewayRefundLink::refundRequestOf` names its arrow function's database row `$request`, and
 * `PaymentsPanel::amountMismatch` iterates ledger rows into `$request`. The census read `$request->amount` in all three as a figure a
 * caller posted, so it printed three lines that no validator could ever have answered, because the figure is a column. It now asks
 * whether `$request` in a unit IS the HTTP request: the unit's own signature must introduce it, and where it gives it a concrete class,
 * that class must be `Request` or a FormRequest this tree declares. A closure's `use ($request)` passes, which is how a controller's
 * transaction closure keeps the real one -- and so does a WEAK type, because `CouponService::checkConditions(object $request)`,
 * `CartService::getQuantityAndUpdateTime(object $request, ...)` and `ProductListController::default_theme(object|array $request, ...)`
 * are handed the real request as `object`. That mattered: the first cut of the rule treated `object` as a disqualifying type and
 * silenced nine rows instead of three, six of them genuine, which is why the removals were read one by one before the rule was kept.
 *
 * The seven withdrawal `amount >` lines are now driven rather than merely read: `AWithdrawalAmountIsANumberBeforeItMovesMoneyTest`
 * posts six figures that are not an amount at all five write paths and asserts the wallet and the pending request stay as they were.
 * With the service's `is_numeric` removed, the three API routes answer 200 and file a withdrawal for `banana`, while the two panel
 * paths stay green on their own FormRequest. That is the difference between a reason and a measurement. *
 * The eight price-filter lines left on the same day, and reading them found a SIXTH copy no census had reported.
 * `ProductManager::getProductListData`, `v3/seller/ProductController::theShopsOwnCatalogue` and the three browsing screens all read
 * `min_price` and `max_price` raw, and `Web/WebController::discounted_products` did too, through a shape the census does not match: an
 * OR feeding `whereBetween` with BOTH ends, where the absent end converted to 0.0. So `?min_price=100` with no maximum asked for
 * `unit_price between 100 and 0` -- no products at all, on every single-currency store, since the first commit. The five matched copies
 * were milder and still wrong: `'banana' != null` is true and the converter answers `floatval('banana')`, so `?max_price=banana`
 * filtered on `unit_price <= 0` and emptied the catalogue, while `'banana' > '5'` is TRUE as a string comparison, so a word in the
 * minimum box made three screens say the minimum exceeded the maximum. All six now read through `App\Services\Catalogue\PriceFilter`,
 * which answers null for anything that is not a number and leaves every NUMBER meaning exactly what it meant before. They are driven by
 * `tests/Feature/Catalogue/APriceFilterIsANumberOrNothingTest.php`, whose own source census would have caught the sixth copy on the day
 * it was written.
 *
 * The two `barcode_generate limit >` rows left by deletion rather than by a bound. Both seller API routes opened with
 * `if ($request['limit'] > 270 || !$barcodeSheetService->isAllowedQuantity(quantity: $request['quantity']))` -- a ceiling spelled a
 * fifth time, on a field that is not the one the sheet prints from, and `'banana' > 270` is TRUE in PHP 8, so a word in a `limit` nobody
 * sends refused a legal sheet. `ProductBarcodeSheetService::isAllowedQuantity()` already answers the ceiling for `quantity`, which is
 * the figure the labels come from, so the clause is gone and the service is the only judge. The deferral that kept it
 * (`ABarcodeSheetPrintsTheLabelsAskedForTest`, round 19) asked for the Flutter apps in hand before it was touched; they are in hand, and
 * `lavkooappseller/lib/features/barcode/domain/repositories/barcode_repository.dart` sends `?id=$id&quantity=$quantity` and nothing
 * else. Both routes keep their 403 body. Driven by `SellerApiBarcodeSheetTest`.
 *
 * The two `current_stock` rows left on the same day, one by deletion and one by reading. `updateRestockQuantity`'s `>= 0` is gone,
 * replaced by `ShelfQuantity::unitsOnTheShelf()`, because that comparison refused a negative and nothing else: `'banana' >= 0` is TRUE in
 * PHP 8, so a word reached an INTEGER column, where SQLite keeps the string (the model's `integer` cast then reads the shelf as 0) and
 * MySQL in strict mode refuses the UPDATE outright. Reading it found that FOUR doors write that column from a posted figure and gave four
 * different answers, and that `updateProductQuantity` asked nothing at all, so it alone stored a posted -5 as a shelf of minus five units.
 * All four now ask one judge. `Vendor\Product\ProductController::update()`'s row is the other kind: it is a notification test, not a bound,
 * and it is answered above rather than removed. Reading these also enumerated the whole family -- ten methods write this column from a
 * posted figure -- and the six that are product forms rather than stock screens are pinned, with what each currently does, in
 * `tests/Feature/Catalog/AShelfFigureIsAWholeNumberOfUnitsTest.php`.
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
        "app/Services/CouponService.php\tshareOfTheShop()\tshop_share_percent\tround()" =>
            'CouponService::whoPaysRules asks for a number from 1 to 99, and CouponAddRequest and CouponUpdateRequest both spread it into their rules, which the census does not follow (WhoPaysForACouponTest and AShopAnswersTheOffersOfThePlatformTest post it).',
        "app/Http/Controllers/Admin/Promotion/ClearanceSaleController.php\tupdateDiscountAmount()\tdiscount_amount\t<=" =>
            'Its own `<= 0` guard lets a word past, but the figure then reaches StockClearanceProductService::checkConditions, whose one judge refuses anything !is_numeric before the typed converter sees it; the screens write only when that judge says status (AClearanceDiscountIsJudgedWhateverTheSetupTypeTest).',
        "app/Http/Controllers/RestAPI/v2/seller/SellerController.php\twithdraw_request()\tamount\t>" =>
            'WithdrawRequestService::getWithdrawAmountInWalletCurrency(mixed) answers null for anything !is_numeric, and the site refuses on is_null before the comparison runs, inside the locked transaction (SellerController.php:231). All eight lines of this family are driven at their routes by AWithdrawalAmountIsANumberBeforeItMovesMoneyTest, which measures that without that one guard this route answers 200 for `banana` and files a withdrawal for 0.0.',
        "app/Http/Controllers/RestAPI/v2/seller/SellerController.php\twithdraw_request() closure\tamount\t>" =>
            'The closure IS that transaction body (SellerController.php:231): one comparison, counted twice because the census reads the method and the closure both.',
        "app/Http/Controllers/RestAPI/v3/seller/SellerController.php\twithdraw_request()\tamount\t>" =>
            'The same converter and the same is_null refusal, inside the locked transaction (SellerController.php:462).',
        "app/Http/Controllers/RestAPI/v3/seller/SellerController.php\twithdraw_request() closure\tamount\t>" =>
            'The closure IS that transaction body (SellerController.php:462): one comparison, counted twice because the census reads the method and the closure both.',
        "app/Http/Controllers/RestAPI/v3/seller/SellerController.php\twithdraw_request_update()\tamount\t>" =>
            'The same converter and the same is_null refusal (SellerController.php:519).',
        "app/Http/Controllers/RestAPI/v3/seller/SellerController.php\twithdraw_request_update() closure\tamount\t>" =>
            'The closure IS that transaction body (SellerController.php:519): the same comparison, counted twice by the same reading.',
        "app/Http/Controllers/Vendor/DashboardController.php\tgetWithdrawRequest() closure\tamount\t>" =>
            'The same converter and the same is_null refusal, under the wallet lock (DashboardController.php:242), AND a rule set the census cannot see from here: App\\Http\\Requests\\Vendor\\WithdrawRequest names amount as required|numeric, but the census reads this transaction closure as its own unit and a closure names no FormRequest. Measured: with the service guard removed the two panel paths stay green and only the three API routes start accepting a word.',
        "app/Http/Controllers/Vendor/DashboardController.php\tupdateWithdrawRequest() closure\tamount\t>" =>
            'The same converter and the same is_null refusal (DashboardController.php:302).',
        "app/Utils/CartManager.php\taddToCartPhysicalProduct()\tquantity\t*" =>
            'CartManager::add_to_cart() refuses anything that is not whole units before it dispatches to either add path (CartManager.php:924); it is the only caller of both (AQuantityTheCartTakesIsWholeUnitsTest).',
        "app/Utils/CartManager.php\taddToCartPhysicalProduct()\tquantity\t<" =>
            'The same guard at CartManager.php:924: this comparison is the stock check standing behind it, not a bound on the figure.',
        "app/Utils/CartManager.php\taddToCartPhysicalProduct()\tquantity\t>" =>
            'The same guard at CartManager.php:924: this comparison (CartManager.php:536) is the minimum-order check, the shop\'s own rule rather than a bound on what was posted.',
        "app/Utils/CartManager.php\taddToCartDigitalProduct()\tquantity\t*" =>
            'The same guard at CartManager.php:924, and this path (CartManager.php:764) had no stock check of its own at all before it.',
        "app/Utils/CartManager.php\taddToCartDigitalProduct()\tquantity\t>" =>
            'The same guard at CartManager.php:924: the minimum-order check (CartManager.php:767), which a word passed by string comparison until the judge was put in front of it.',
        "app/Http/Controllers/Web/CartController.php\taddToCartPhysicalProduct()\tquantity\t*" =>
            'This controller\'s own copy, reached only from its update_variation(), which asks CartManager::wholeUnitsACustomerMayOrder() before it dispatches (CartController.php:617).',
        "app/Http/Controllers/Web/CartController.php\taddToCartPhysicalProduct()\tquantity\t<" =>
            'The same copy, reached only through the guard at CartController.php:617: a variant stock comparison behind it.',
        "app/Services/Catalog/TheVariantsASellerFormPosts.php\tvariantsPostedFor()\tprice_*\tabs()" =>
            'This owner has no rule set of its own and is asked by exactly four callers -- add_new and update of RestAPI/v2/seller/ProductController and add_new and updateProduct of the v3 twin, which AnEmptiedVariationAttributeDoesNotCollapseASellerFormTest censuses -- and all four end their validator with PostedProductFigures::rules(fields: array_keys($request->all())), which names every posted price_<combination> as required|numeric|min:0 (TheProductFormsAgreeOnWhatTheShelfIsTest pins that rule; AShelfFigureIsAWholeNumberOfUnitsTest drives the four writers with a figure that is not one). The census reads the builder in the controller and cannot follow a request into a service, the same blind spot as the ProductService::getVariations() row below.',
        "app/Http/Controllers/RestAPI/v3/seller/ProductController.php\trefuseWhatBothOfThisApisProductFormsRefuse()\tunit_price\t<=" =>
            'This owner has no rule set of its own and is asked by exactly two callers -- add_new (ProductController.php:644) and updateProduct (:980) of this same file -- and both name unit_price as required|numeric|gt:0 in their own Validator::make (:620, :955) before they call it. The census reads the method the comparison sits in, so while this block stood written out twice inside those two methods it saw their rules and printed nothing; the block has a name of its own now and no rules, which is the same blind spot as the two rows below. What the comparison does with a figure those rules will refuse, measured on PHP 8.3.6: a non-numeric word is FALSE against both 0.0 and 5.0, so it neither crashes the comparison nor slips a discount past it, and an empty string and -7 are both TRUE, so they add a second message behind the one required and gt:0 already added. Either way the refusal returned at :717 and :1118 is the validator\'s. Driven on both halves by BothV3ProductFormsRefuseTheSameTaxAndDiscountTest (the discount at, above and below the price) and by EveryPriceASellerPostsIsMeasuredByItsValueTest (the price judged by its value, not by its character count).',
        "app/Services/ProductService.php\tgetVariations()\tprice_*\tabs()" =>
            'This service has no rule set of its own and is reached only through getAddProductData()/getUpdateProductData(), whose only callers are the four panel product-form actions: Admin and Vendor ProductController::add(ProductAddRequest) and ::update(ProductUpdateRequest). Both FormRequests end their rules() with PostedProductFigures::rules(fields: array_keys($this->all())), which names every posted price_<combination> as required|numeric|min:0 (AVariantsOwnPriceIsAnAmountOfMoneyTest). The census reads a builder called on $request->all() but not on $this->all() inside a FormRequest, which is why the bound is invisible from here.',
        "app/Services/ProductService.php\tgetVariations()\tqty_*\tabs()" =>
            'The same two FormRequests and the same builder name every posted qty_<combination> (AShelfFigureIsAWholeNumberOfUnitsTest, TheProductFormsAgreeOnWhatTheShelfIsTest); the abs() one line below the price is the other half of the same loop in ProductService::getVariations().',
        "app/Services/CartService.php\tgetQuantityAndUpdateTime()\tquantity\t-" =>
            'Called only by TillCart::updateLineQuantity() (TillCart.php:505), which refuses anything that is not a whole number of units at its own door (TheTwoTillsRePriceALineAlikeTest); the subtraction is what the TypeError used to be.',
    ];

    /**
     * A question nobody has answered yet. Each is a site to read, not a defect that has been proved.
     *
     * Empty since 2026-12-14, which is the register working rather than the register unused: a line the census prints with no answer
     * fails the test below on the next run, and belongs here until someone has read the site it names.
     *
     * @var list<string>
     */
    private const NOT_YET_READ = [];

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
            // The whole line, not the path and method alone: two figures of one method are two separate answers, and keying by the method
            // silently kept only the last of them. Thirteen cases ran for sixteen answers until 2026-12-12.
            $cases[str_replace("\t", ' ', $line)] = [$line, $reason];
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
