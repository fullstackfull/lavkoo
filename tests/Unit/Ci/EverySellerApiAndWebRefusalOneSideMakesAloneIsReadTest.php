<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The asymmetry census's OTHER two runs, read the way the admin/vendor run is read.
 *
 * `docs/gcc/tools/which_refusals_one_side_makes_alone.php` reads the `translate()` keys of each method body in two sibling controller
 * trees and prints every action whose words differ. `EveryRefusalOneSideMakesAloneIsReadTest` pins its DEFAULT run,
 * `app/Http/Controllers/Admin` against `app/Http/Controllers/Vendor`. The tool also reads two more pairs when `LEFT` and `RIGHT` name
 * them, and that register says in its own Scope docblock that pinning those two is its next task. This is that task.
 *
 *   v2/v3    app/Http/Controllers/RestAPI/v2/seller against app/Http/Controllers/RestAPI/v3/seller -- the seller app's two API versions
 *   web/v1   app/Http/Controllers/Web            against app/Http/Controllers/RestAPI/v1          -- the website against the customer app
 *
 * A second class rather than two more tables in the first one, so a failure message names ONE pair and the thirty readings of the
 * admin/vendor run stay where a reader of that pair will look for them.
 *
 * The verdicts are the three card #151 named and this programme has used since:
 *
 *   ROLES       the two sides legitimately differ in what they may reach, or model the same thing differently
 *   WORDINGS    both sides refuse, or both report, and one says it differently; nothing to carry across
 *   OPEN        a check one side never got: a defect with a card, not a reading
 *
 * And one mechanism the admin/vendor register does not need: FAMILIES. 49 of this pair's 79 lines are the same sentence on the same
 * side, because v2 asks who the caller is in every action body and v3 asks once in middleware. Writing that reading out 49 times would
 * bury the 30 lines that say something. A family is an EXACT refusal text on a named side, read once -- and because a family's reading
 * is a claim about structure rather than about one method, `test_the_structural_claim_each_family_rests_on_still_holds` checks the claim
 * itself, so the family cannot quietly start covering lines its reading no longer explains.
 *
 * What the census cannot see on these two pairs, measured while reading them, and so neither can this register:
 *
 *   - a refusal that lives in a FormRequest. `RestAPI/v3/seller/ChatController::send_message` takes a `SellerSendMessageRequest`, whose
 *     `messages()` carries `translate('type_something')`; the census reads the method body and sees nothing.
 *   - a refusal made through a trait. Five v2 actions refuse with `$this->recordNotFound(code: ..., message: 'not_found')` from
 *     `App\Traits\ResponseHandler`, so the key is the helper's argument and not a `translate()` call the census can read; and since card
 *     #306 both versions' `SellerController::account_delete` ask their three clearance questions in
 *     `App\Traits\ClosesASellerAccountOnlyWhenNothingIsOutstanding`, so v2's method body holds none of the three sentences it now says.
 *   - a refusal made from a shared private method. `RestAPI/v3/seller/ProductController` makes four of its refusals in
 *     `refuseWhatBothOfThisApisProductFormsRefuse()` (#248's collapse), which the census cannot attribute to the two actions that call it.
 */
class EverySellerApiAndWebRefusalOneSideMakesAloneIsReadTest extends TestCase
{
    private const CENSUS = 'docs/gcc/tools/which_refusals_one_side_makes_alone.php';

    /**
     * The runs this register pins, by the name its lines carry.
     *
     * @var array<string, array{string, string}>
     */
    private const PAIRS = [
        'v2/v3' => ['app/Http/Controllers/RestAPI/v2/seller', 'app/Http/Controllers/RestAPI/v3/seller'],
        'web/v1' => ['app/Http/Controllers/Web', 'app/Http/Controllers/RestAPI/v1'],
    ];

    /**
     * One reading that covers every line carrying an exact refusal text on one side, with the structural claim it rests on.
     *
     * `claim` is checked by a test of its own: a family is only allowed to stand in for its lines while the thing that makes them one
     * reading is still true.
     *
     * @var array<string, array{pair: string, side: string, text: string, claim: string, reason: string}>
     */
    private const FAMILIES = [
        'v2 asks who the caller is in every action body; v3 asks once, in middleware' => [
            'pair' => 'v2/v3',
            'side' => 'left',
            'text' => 'Your existing session token does not authorize you any more',
            'claim' => 'the v3 seller routes declare seller_api_auth',
            'reason' => 'Not 49 missing checks: one structural difference. Every v2 seller action opens with `Helpers::get_seller_by_token($request)` '
                . 'and answers `[\'auth-001\' => translate(\'Your existing session token does not authorize you any more\')], 401` itself when it fails '
                . '-- 52 copies across 7 controllers. v3 asks the same question once, in `App\Http\Middleware\SellerApiAuthMiddleware`, which is on the '
                . 'route group (`routes/rest_api/v3/seller.php:101`) and ends with that exact sentence and status. So both versions refuse a token that '
                . 'no longer authorizes, with the same words; only the layer differs, and the census reads method bodies. The two v3 actions that DO '
                . 'carry the sentence inline (`ProductController::getRestockRequestList`, `::getRestockRequestBrands`) are the ones that resolve the '
                . 'seller themselves, and they were made to say the same thing for a client matching on the message.',
        ],
        'both versions ask the three account-closing questions in a trait; only v3 asks them in the method body' => [
            'pair' => 'v2/v3',
            'side' => 'right',
            'text' => 'please_make_sure_you_don`t_have_any_ongoing_order',
            'claim' => 'both versions close an account through ClosesASellerAccountOnlyWhenNothingIsOutstanding',
            'reason' => 'Not a missing check since card #306: the same question, moved. `RestAPI/v2/seller/SellerController::account_delete` used to '
                . 'resolve the token and call `$seller->delete()`, which is what made this line and the two below it an OPEN card -- a seller closed '
                . 'their shop from the older app with a parcel still out for delivery. Both versions now ask through '
                . '`App\\Traits\\ClosesASellerAccountOnlyWhenNothingIsOutstanding::whatThisSellerMustSettleBeforeClosing()`, which carries the keys '
                . 'and the order v3 has always used, so the answer is the same on both. The census reads method bodies, so v2\'s now holds none of the '
                . 'three sentences it says -- the trait blind spot this register\'s own scope paragraph names. Driven for both calls in '
                . '`Tests\\Feature\\Security\\ASellerAccountClosesOnlyWhenNothingIsOutstandingTest`.',
        ],
        'the commission question of the same trait' => [
            'pair' => 'v2/v3',
            'side' => 'right',
            'text' => 'please_clear_all_the_transaction_with_admin',
            'claim' => 'both versions close an account through ClosesASellerAccountOnlyWhenNothingIsOutstanding',
            'reason' => 'The second of the three, in the same trait method and therefore in neither method body. It was also the one that could '
                . 'not refuse -- it compared `sum(order_transactions.admin_commission)` against `seller_wallets.admin_commission`, a column that '
                . 'table has never had, so the right-hand side was 0 and a sum of a non-negative column is never below it. Card #308 settled the '
                . 'figure: `App\\Traits\\ClosesASellerAccountOnlyWhenNothingIsOutstanding::adminCommissionIsCleared()` now reads the settlement rows '
                . 'themselves -- a delivered order of this seller whose `order_transactions.status` never moved to `disburse`, the predicate '
                . '`App\\Services\\Monitoring\\Panels\\PaymentsPanel::codNotDisbursed()` already monitors. It may not read a cancelled or returned '
                . "order's row: `App\\Services\\Settlement\\DeliverySettlement` only moves a row on the delivery path, so that one stays on hold for "
                . 'good. Driven for both calls, both halves, in '
                . '`Tests\\Feature\\Security\\ASellerAccountClosesOnlyWhenNothingIsOutstandingTest`.',
        ],
        'the courier question of the same trait' => [
            'pair' => 'v2/v3',
            'side' => 'right',
            'text' => 'please_clear_all_the_transaction_with_delivery_man',
            'claim' => 'both versions close an account through ClosesASellerAccountOnlyWhenNothingIsOutstanding',
            'reason' => 'The third of the three, in the same trait method. v2 also skipped the coupon cleanup that goes with the closing, which is '
                . 'not a refusal and so was never a census line: `ClosesASellerAccountOnlyWhenNothingIsOutstanding::closeTheAccountOf()` now deletes the '
                . 'seller\'s own coupons on both calls, and the test above asserts the platform\'s and another shop\'s survive it.',
        ],
    ];

    /**
     * The sides legitimately differ in what they may reach, or model the same thing differently.
     *
     * @var array<string, string>
     */
    private const ROLES = [
        "v2/v3\tProductController.php::add_new\tright only: Digital_files_are_required" =>
            '`RestAPI/v3/seller/ProductController::add_new:672` takes a digital product with several variants, each with a file of its own, and refuses one whose file did not come. v2 knows no variants of a '
            . 'digital product: it asks for the one file by `digital_file_ready`, required with a ready product by the rule set of the same method.',
        "web/v1\tCartController.php::addProductRestockRequest\tleft only: Product_is_unavailable" =>
            'The website is bound to a storefront and the app\'s v1 half is not, so only one of them can ask this. '
            . '`Web/CartController::addProductRestockRequest:701` refuses with it, and the `&&` that reads as a dead operand is the '
            . 'refusal being narrowed on purpose: `getWebFirstWhereActive()` ends in `Product::scopeInCurrentStorefront()`, so for a product '
            . 'another storefront sells it finds nothing while `Product::find()` still reads the row, and `StorefrontCatalog::offers()` then says '
            . 'no. A product that is merely inactive takes the other path -- `offers()` says yes about its own country -- and is accepted as it '
            . 'always was, which is what commit 63619b18 set out to keep. `RestAPI/v1/CartController::addProductRestockRequest:260` asks no '
            . 'storefront question at all. Both halves are driven by '
            . '`Tests\\Feature\\Storefront\\StorefrontCartEdgesTest::test_a_restock_request_for_a_product_only_another_storefront_sells_is_refused_and_creates_nothing` '
            . 'and its `_while_storefronts_are_off_` twin. Card #304 read this line as unreachable and is corrected.',
        "v2/v3\tOrderController.php::update_payment_status\tright only: Can not change payment status before order delivered!" =>
            'Two consistent models of the same cash-on-delivery order, and carrying this refusal across would deadlock the older app. '
            . '`RestAPI/v3/seller/OrderController::update_payment_status:702` refuses to record payment on a COD order the courier has not '
            . 'delivered, and v3 lets that order be marked delivered while it is still unpaid, so on v3 the money is recorded after the door. '
            . 'v2 is the other way round: `RestAPI/v2/seller/OrderController::order_detail_status` refuses to deliver ANY unpaid order, cash '
            . 'included -- the one channel of the five that does, measured in the table in `App\\Services\\Payments\\WhenADeliveryNeedsItsMoneyFirst` '
            . '-- so on v2 the cash has to be recordable before the delivery, and `update_payment_status` is what records it. Adding v3\'s '
            . 'condition would leave every COD order on the legacy app neither deliverable (unpaid) nor payable (undelivered). Pinned, with that '
            . 'reason, by `Tests\\Feature\\Fulfillment\\APaidOrderIsNotPutBackToUnpaidTest::test_the_older_seller_app_still_records_cash_before'
            . '_the_delivery_it_refuses_without`, written so a later reader does not close this line by symmetry. Card #305 asked for the '
            . 'symmetry and is corrected, not taken. The paid->unpaid gate the same v2 method DOES carry is card #179\'s.',
        "v2/v3\tauth/LoginController.php::login\tright only: your_account_is_in_review_process" =>
            'Two models of one state, not a missing check -- since card #307 put a credential check in front of the branch that says it. '
            . '`RestAPI/v3/seller/auth/LoginController::login:113` now reads '
            . '`elseif (isset($seller) && $seller[\'status\'] == \'pending\' && auth(\'seller\')->validate($data))`, so the sentence reaches only a '
            . 'caller who has proved who they are; before that the branch stood in front of `attempt()` and answered whatever password was sent, which '
            . 'told an unauthenticated caller that an address belongs to a seller awaiting approval. v2 has no such branch because its app has no '
            . 'waiting screen to route to: it folds the state into the one sentence above. The vendor panel draws the same line, refusing the state '
            . 'only after `Hash::check` has passed, which the admin/vendor register records as the line between an account-state message and a '
            . 'credential oracle. `Tests\\Feature\\Security\\SellerStatusAccessTest` drives both answers.',
        "v2/v3\tauth/LoginController.php::login\tright only: please-wait_for_admin_approval" =>
            'The second half of the same sentence, built by the same branch at `RestAPI/v3/seller/auth/LoginController::login:115` and answered with '
            . '`loginStatus: pending`, which is the part the seller app reads. `validate()` rather than `attempt()` there, so a seller who is not '
            . 'approved is never signed in on the guard by being told to wait.',
        "v2/v3\tSellerController.php::shop_info_update\tright only: no_exchange_rate_is_recorded_for_this_store" =>
            'Only one of the two shop updates converts money, so only one has anything to refuse. '
            . '`RestAPI/v3/seller/SellerController::shop_info_update` writes `minimum_order_amount` and `free_delivery_over_amount` through '
            . '`BackEndHelper::currency_to_usd()`, which under the multi-currency model needs the default currency\'s rate and the `USD` row; '
            . 'where either is absent or zero it refuses rather than convert at a rate the store does not hold, which is the decision '
            . '`App\\Services\\WithdrawRequestService` settled and `App\\Services\\Money\\TheStoresExchangeRate` now holds for every caller. '
            . '`RestAPI/v2/seller/SellerController::shop_info_update:122` touches NEITHER field -- read line by line, it writes the banners, the '
            . 'logo, the name, the address and the contact details and converts nothing -- so carrying the refusal across would refuse a seller '
            . 'for a rate their request never asks the platform to use. Both answers are driven by '
            . '`Tests\\Feature\\Money\\AStoreWithNoUsableRateRefusesRatherThanConvertTest`, whose own case '
            . '`test_the_shop_update_is_not_refused_when_no_converted_field_is_posted` draws the same line inside v3.',
        "v2/v3\tSellerController.php::withdraw_request\tleft only: Update your bank info first" =>
            'Two models of the same thing, not a missing check. `RestAPI/v2/seller/SellerController::withdraw_request:204` refuses a seller whose '
            . '`account_no` or `bank_name` column is null, because v2 keeps payout details on the seller row. `RestAPI/v3/seller/SellerController::withdraw_request:439` '
            . 'asks `VendorWithdrawalMethod::offeredToVendors($request[\'withdraw_method_id\'])` and then collects that method\'s own declared '
            . '`method_fields`, which is the model cards #62 and #63 built; there is no bank column for it to find empty. v2 carries the newer gates too '
            . '(:211 the cooling window, :214 the KYC-for-payout gate), so the legacy path is not the laxer one.',
    ];

    /**
     * Both sides refuse, or both report, and one says it differently. Nothing to carry across; the row is a sentence, not a check.
     *
     * @var array<string, string>
     */
    private const WORDINGS = [
        "web/v1\tGuestOrderController.php::sendCode\tleft only: invalid_Order_Id_or_phone_Number" =>
            'The website\'s spelling of the refusal the next line makes: `Web/GuestOrderController::sendCode` and its v1 twin ask the same three things (is there an order, is it one of a guest that may still be changed, was it placed with this phone) and answer one sentence for all three, so neither says which order numbers exist. The key is the one the website\'s page that follows an order uses.',
        "web/v1\tGuestOrderController.php::sendCode\tright only: answer_invalid_order_id_or_phone_number" =>
            'The app\'s spelling of that sentence: `RestAPI/v1/GuestOrderController::sendCode` answers it with a 403 for the same three questions.',
        "web/v1\tGuestOrderController.php::callOff\tleft only: successfully_canceled" =>
            'The success sentence of the website. Both sides ask `App\Services\Refund\CancellationByItsCustomer::cancel()` after the key of the order was shown.',
        "web/v1\tGuestOrderController.php::callOff\tright only: order_canceled_successfully" =>
            'The app\'s spelling of the same success, answered by `RestAPI/v1/GuestOrderController::callOff` from the same `cancel()`.',
        "web/v1\tGuestOrderController.php::callOff\tleft only: status_not_changable_now" =>
            'The refusal of that one service on the website, spelled as `Web/UserProfileController` spells it on the page of a customer\'s own order.',
        "web/v1\tGuestOrderController.php::callOff\tright only: status_not_changeable_now" =>
            'The app\'s spelling of the same refusal, answered by `RestAPI/v1/GuestOrderController::callOff` with a 403.',
        "web/v1\tGuestOrderController.php::sendBack\tleft only: refund_requested_successful!!" =>
            'The success sentence of the website. Both sides hand the request to the one `FilingAReturn::file()` and show the sentence of its refusal.',
        "web/v1\tGuestOrderController.php::sendBack\tright only: refunded_request_updated_successfully!!" =>
            'The app\'s sentence for the same success, the one `RestAPI/v1/OrderController` has always answered a customer\'s own request with.',
        "web/v1\tSecondLookController.php::ask\tright only: refund_request_not_found" =>
            'Both sides look for the request among the customer\'s own. The app answers a request that is not there with this sentence and a 404; `Web/SecondLookController::ask` uses `findOrFail()`, which is the 404 page.',
        "web/v1\tCartController.php::addProductRestockRequest\tleft only: please_login_your_account" =>
            'The website\'s half of the refusal the line below makes, in the words that surface already uses for it. Card #304 put it there: '
            . '`Web/CartController::addProductRestockRequest:696` now refuses a caller who is signed in to nothing, because '
            . '`RestockProductService::getProductRestockRequestAddData()` names the asker from `auth(\'customer\')->id()` and the column is '
            . 'nullable, so the row was filed naming nobody. The key is the one `Web/WebController::storeWishlist()` answers the same caller '
            . 'with, kept in this method\'s own JSON shape because the button posts by AJAX. Driven by '
            . '`Tests\\Feature\\Security\\ARestockRequestNamesTheCustomerWhoAskedTest`.',
        "web/v1\tCartController.php::addProductRestockRequest\tright only: invalid_product" =>
            'One key for two questions, and the identity half now has its twin above. '
            . '`RestAPI/v1/CartController::addProductRestockRequest:260` runs its whole body inside `if ($product && $user != \'offline\')` and '
            . 'answers this one 403 for either half: a caller with no customer, which the website refuses as `please_login_your_account`, and a '
            . 'product `getWebFirstWhereActive()` does not return, which the website deliberately still accepts -- the storefront reading above '
            . 'says why. `Tests\\Feature\\Security\\ARestockRequestNamesTheCustomerWhoAskedTest::test_the_app_refuses_the_same_caller_with_its_own_sentence` '
            . 'drives this side, beside the website\'s, so the pair is read as one.',
        "v2/v3\tauth/RegisterController.php::store\tright only: something_went_wrong" =>
            '`RestAPI/v2/seller/auth/RegisterController::store` and its v3 twin both answer 403 for a shop that could not be saved. v3 answers a second field, `error`, that v2 never had; it '
            . 'carried the text of the exception to a stranger and now carries this sentence.',
        "v2/v3\tauth/LoginController.php::login\tleft only: Invalid credential or account no verified yet" =>
            'One sentence where v3 says three. `RestAPI/v2/seller/auth/LoginController::login:53` answers a single `auth-001` message for a missing '
            . 'account, a wrong password and an unapproved one alike, so it is no enumeration oracle of any kind. v3\'s generic half is `invalid_credential`, '
            . 'answered by the method its login ends in, and its review sentence is filed under ROLES, behind the credential check card #307 put in front of it.',
        "v2/v3\tauth/RegisterController.php::store\tleft only: Shop apply fail!" =>
            'v2\'s catch-all. `RestAPI/v2/seller/auth/RegisterController::store:80-82` wraps the whole registration in a try/catch, rolls the '
            . 'transaction back and answers this sentence on any exception. `RestAPI/v3/seller/auth/RegisterController::store` has no try/catch, so the '
            . 'same exception is a 500 there -- v2 is the one with the extra sentence, and nothing is missing from v2.',
        "v2/v3\tauth/RegisterController.php::store\tright only: Vendor_Registration_Successfully_Completed" =>
            'One side is silent, which the census cannot tell from one side being different. v3 reports a completed registration; '
            . '`RestAPI/v2/seller/auth/RegisterController::store` ends at `DB::commit()` (:79) with no return statement at all, so a successful '
            . 'registration on the old app answers an empty 200 body. The old app reads the status code, which is why nobody noticed.',
        "v2/v3\tProductController.php::add_new\tleft only: Discount can not be more or equal to the price!" =>
            'Both halves make this refusal; the census cannot see v3\'s because it is in a shared private method. '
            . '`RestAPI/v2/seller/ProductController::add_new:221-228` holds an inline copy, and `RestAPI/v3/seller/ProductController` makes it at :2008 '
            . 'inside `refuseWhatBothOfThisApisProductFormsRefuse()`, which both its halves call (:647, :995) -- the collapse card #248 did. The '
            . 'amount is worked out by `TheDiscountAProductFormPosts::amountOff()` on both sides.',
        "v2/v3\tProductController.php::status_update\tleft only: updated_successfully" =>
            'A success sentence: `RestAPI/v2/seller/ProductController::status_update:654` reports a product whose status was written. v3 reports the '
            . 'same thing in the next line of this register, spelled specifically.',
        "v2/v3\tProductController.php::status_update\tright only: invalid_prodcut" =>
            'Both sides refuse a product that is not theirs; the census sees only v3\'s because v2 refuses through a trait. '
            . '`RestAPI/v2/seller/ProductController::status_update:646-648` reads `Product::ofSeller(...)->find(...)` and answers '
            . '`$this->recordNotFound(code: \'product\', message: \'product_not_found\')`; `RestAPI/v3/seller/ProductController::status_update:1416-1419` '
            . 'reads `productOfThisShop(...)` and answers `invalid_prodcut` inline. The misspelling is one of #298\'s keys and belongs to that backlog.',
        "v2/v3\tProductController.php::status_update\tright only: status_update_successfully" =>
            'The same success sentence as `updated_successfully` above, spelled for this action by '
            . '`RestAPI/v3/seller/ProductController::status_update`. A sentence, not a check.',
        "v2/v3\tRefundController.php::refund_details\tright only: not_found" =>
            'Both sides refuse a line that is not theirs, through different machinery. '
            . '`RestAPI/v2/seller/RefundController::refund_details:76-79` reads `OrderDetail::ofSeller(...)->find(...)` and answers '
            . '`$this->recordNotFound(code: \'order-details\', message: \'not_found\')` -- the key is the helper\'s argument, which the census cannot '
            . 'read. `RestAPI/v3/seller/RefundController:113-117` builds the same `order-details`/`not_found` 404 inline, and additionally narrows by '
            . 'the markets the token was granted (card #263).',
        "v2/v3\tOrderController.php::details\tright only: order_not_found" =>
            'One side refuses and the other answers nothing, which the census cannot tell apart. '
            . '`RestAPI/v3/seller/OrderController::details:214-222` asks whether the order is theirs AND in a market the token was granted, and 404s if '
            . 'not. `RestAPI/v2/seller/OrderController::details:84` reads `OrderDetail::ofSeller(...)->where(\'order_id\', $id)->get()` and returns the '
            . 'collection, so an order that is not theirs comes back as an empty list rather than a refusal. The seller scope IS on both sides; what v2 '
            . 'lacks is the market narrowing, which is K-09\'s question for the v2 tree and not a word difference.',
        "v2/v3\tOrderController.php::assign_delivery_man\tleft only: Order_not_found" =>
            'The capitalised spelling of one key. `RestAPI/v2/seller/OrderController::assign_delivery_man:114-116` reads the order with `seller_id` and '
            . '`seller_is` and refuses `Order_not_found`; the v3 twin refuses the same thing with the lowercase spelling. #298\'s family, four actions wide.',
        "v2/v3\tOrderController.php::assign_delivery_man\tright only: order_not_found" =>
            'The lowercase spelling of the same refusal in `RestAPI/v3/seller/OrderController::assign_delivery_man`, after the same seller scope. One '
            . 'check, two cases.',
        "v2/v3\tOrderController.php::amount_date_update\tleft only: Order_not_found" =>
            'The same spelling pair one action on: `RestAPI/v2/seller/OrderController::amount_date_update:154-156` reads the order scoped by `seller_id` '
            . 'and `seller_is` and refuses with the capitalised key.',
        "v2/v3\tOrderController.php::amount_date_update\tright only: order_not_found" =>
            'The lowercase half of the same refusal in `RestAPI/v3/seller/OrderController::amount_date_update`. Both bound the courier charge with '
            . '`Order::DELIVERY_CHARGE_RULES` (card #162), so the money check is on both sides too.',
        "v2/v3\tOrderController.php::order_detail_status\tleft only: Order_not_found" =>
            'The third action of the spelling family: `RestAPI/v2/seller/OrderController::order_detail_status` refuses an order that is not the seller\'s '
            . 'with the capitalised key, after the same `seller_id`/`seller_is` read.',
        "v2/v3\tOrderController.php::order_detail_status\tright only: order_not_found" =>
            'Its lowercase half in `RestAPI/v3/seller/OrderController::order_detail_status`. The three money gates this action applies were given to v2 '
            . 'by card #180, so the checks match and only the spelling does not.',
        "v2/v3\tOrderController.php::assign_third_party_delivery\tleft only: Order_not_found" =>
            'The fourth action of the spelling family: `RestAPI/v2/seller/OrderController::assign_third_party_delivery` refuses with the capitalised key '
            . 'after the seller-scoped read.',
        "v2/v3\tOrderController.php::assign_third_party_delivery\tright only: order_not_found" =>
            'Its lowercase half in `RestAPI/v3/seller/OrderController::assign_third_party_delivery`. Same check, same scope, one capital letter apart.',
        "v2/v3\tChatController.php::send_message\tleft only: type_something" =>
            'Both sides refuse a message with nothing in it; v3\'s refusal lives in a FormRequest the census cannot read. '
            . '`RestAPI/v2/seller/ChatController::send_message:209-214` declares `\'message\' => \'required\'` with this sentence. '
            . '`RestAPI/v3/seller/ChatController::send_message` takes `App\Http\Requests\API\v3\SellerSendMessageRequest`, whose rules declare '
            . '`\'message\' => \'required_without_all:file,media\'` and whose `messages()` answers `translate(\'type_something\') . \'!\'`. v3 is '
            . 'deliberately wider: an attachment with no text is a legitimate chat message, and v2 refuses one.',
        "v2/v3\tOrderController.php::order_detail_status\tright only: Customer_account_has_been_deleted" =>
            'Both versions refuse a status change on an order whose customer account is gone, and v3 spells the sentence as two keys. '
            . '`RestAPI/v3/seller/OrderController::order_detail_status:515` answers `translate("Customer_account_has_been_deleted") . \' \' '
            . '. translate("you_cant_update_status")`; `RestAPI/v2/seller/OrderController::order_detail_status:242` answers one key that is '
            . 'the whole sentence. Both are in double quotes, which this census could not read until batch 13. Reading the row found that v2 '
            . 'also asked half the question -- `empty($order->customer)` where v3 asks `!$order->is_guest && empty($order->customer)` -- and '
            . '`Order::customer()` is `belongsTo(User::class, \'customer_id\')`, so the relation is null for a GUEST order too and the legacy '
            . 'app refused every one of them as a deleted account. That half is closed and driven in '
            . '{@see \\Tests\\Feature\\Fulfillment\\AnOrdersStatusIsOneOfTheEightTest}; the wording is all that is left between them.',
        "v2/v3\tOrderController.php::order_detail_status\tright only: you_cant_update_status" =>
            'The second half of that sentence: `RestAPI/v3/seller/OrderController::order_detail_status` joins two keys where its v2 twin '
            . 'carries one. Neither spelling is held by any locale, which is the spelling census\'s business and not this register\'s.',
        "web/v1\tCartController.php::addToCart\tright only: Product ID is required!" =>
            'The refusal lives one layer down on the website\'s side. `RestAPI/v1/CartController::addToCart:151-156` validates `id` and `quantity` at the '
            . 'controller and names the field, then calls `CartManager::add_to_cart()` anyway. `Web/CartController::addToCart:182` hands the request '
            . 'straight to that same manager, which refuses a product it cannot find at `CartManager:920` with '
            . '`[\'status\' => 0, \'message\' => translate(\'Product_is_unavailable\')]` -- and a null id finds nothing. Both refuse a post with no '
            . 'product in it; v1 just says which field was missing.',
        "web/v1\tWholesaleController.php::callAction\tright only: not_found" =>
            'While wholesale is off `Web/WholesaleController::callAction` answers its own 404 page and the app the word `not_found`: the same refusal, spelled for an app.',
    ];

    /**
     * A check one side never got. Each names the card that owns it -- a defect is closed and driven, never pinned here, and the line
     * leaves this list when the fix lands.
     *
     * @var array<string, string>
     */
    private const OPEN = [
    ];

    public function test_both_runs_answer_in_the_shape_this_register_reads(): void
    {
        $this->assertFileExists(base_path(self::CENSUS));

        foreach (array_keys(self::PAIRS) as $pair) {
            $this->assertNotEmpty($this->measuredFor($pair), "the census answered nothing at all for {$pair}, which is not a result but a broken tool");
        }
    }

    #[DataProvider('thePairsThisRegisterPins')]
    public function test_every_difference_the_census_prints_has_been_read(string $pair): void
    {
        $unread = array_values(array_filter(
            $this->measuredFor($pair),
            fn (string $line): bool => !$this->isAccounted($line),
        ));

        $this->assertSame([], $unread, implode("\n", [
            "One side of the {$pair} pair says something its twin does not, and nobody has read it:",
            ...$unread,
            'Read both methods. A ROLE or a WORDING goes in the list of that name with the reason. A check one side never got is a',
            'defect: open a card, close it with a driven test, and the line goes away on its own.',
        ]));
    }

    #[DataProvider('thePairsThisRegisterPins')]
    public function test_no_line_of_this_register_describes_a_difference_the_census_no_longer_reports(string $pair): void
    {
        $measured = $this->measuredFor($pair);
        $mine = array_filter($this->accounted(), static fn (string $line): bool => str_starts_with($line, $pair . "\t"));
        $gone = array_values(array_diff($mine, $measured));

        $this->assertSame([], $gone, implode("\n", [
            "This register accounts for {$pair} differences the census no longer prints, so it describes a tree that has moved on:",
            ...$gone,
            'A line goes away when the two sides are made to say one thing, which is usually the fix: delete it in the same commit.',
        ]));
    }

    public function test_no_line_is_filed_under_two_verdicts(): void
    {
        $counts = array_count_values($this->accounted());

        $this->assertSame(
            [],
            array_keys(array_filter($counts, static fn (int $times): bool => $times > 1)),
            'a line is filed twice, so the register does not say which verdict it carries',
        );
    }

    /** A family stands in for many lines, so a line it covers may not ALSO be filed by hand: that would hide one of the two from a reader. */
    public function test_no_line_a_family_covers_is_also_filed_by_hand(): void
    {
        $both = array_values(array_filter($this->accounted(), fn (string $line): bool => $this->familyFor($line) !== null));

        $this->assertSame([], $both, implode("\n", [
            'These lines are covered by a family AND filed by hand, so the register says two things about each:',
            ...$both,
            'Keep the family and delete the hand-written line, or narrow the family so it no longer reaches that line.',
        ]));
    }

    /**
     * A family's reading is a claim about structure rather than about one method, so the claim itself is checked.
     *
     * Without this, removing `seller_api_auth` from the v3 route group would leave 49 lines still "read" by a reading that had become
     * false -- the register would be asserting that v3 refuses an expired token when nothing did.
     */
    #[DataProvider('theClaimsTheFamiliesRestOn')]
    public function test_the_structural_claim_each_family_rests_on_still_holds(string $claim): void
    {
        match ($claim) {
            'the v3 seller routes declare seller_api_auth' => $this->assertStringContainsString(
                "'seller_api_auth'",
                (string) file_get_contents(base_path('routes/rest_api/v3/seller.php')),
                'the v3 seller routes no longer declare seller_api_auth, so the family reading that rests on it is no longer true',
            ),
            'both versions close an account through ClosesASellerAccountOnlyWhenNothingIsOutstanding' => $this->assertTheThreeClosingQuestionsAreAskedInTheTrait(),
            default => $this->fail("the family claim `{$claim}` is checked by nothing"),
        };
    }

    /**
     * Both `account_delete` methods ask the trait, and the trait is where the three sentences live.
     *
     * Three readings rest on this: if a version stopped asking the trait, its own body would have to carry the questions again, and the
     * census lines they answer would be a missing check once more rather than a difference of layer.
     */
    private function assertTheThreeClosingQuestionsAreAskedInTheTrait(): void
    {
        foreach (['v2', 'v3'] as $version) {
            $this->assertStringContainsString(
                'whatThisSellerMustSettleBeforeClosing',
                (string) file_get_contents(base_path("app/Http/Controllers/RestAPI/{$version}/seller/SellerController.php")),
                "seller API {$version} no longer asks the shared trait what a seller must settle before closing",
            );
        }

        $trait = (string) file_get_contents(base_path('app/Traits/ClosesASellerAccountOnlyWhenNothingIsOutstanding.php'));
        foreach (['please_make_sure_you_don`t_have_any_ongoing_order', 'please_clear_all_the_transaction_with_admin', 'please_clear_all_the_transaction_with_delivery_man'] as $key) {
            $this->assertStringContainsString($key, $trait, "the trait no longer says `{$key}`, so the family reading that rests on it is not true");
        }
    }

    /** @return array<string, array{string}> */
    public static function theClaimsTheFamiliesRestOn(): array
    {
        $cases = [];
        foreach (self::FAMILIES as $name => $family) {
            $cases[$name] = [$family['claim']];
        }

        return $cases;
    }

    /** @return array<string, array{string}> */
    public static function thePairsThisRegisterPins(): array
    {
        $cases = [];
        foreach (array_keys(self::PAIRS) as $pair) {
            $cases[$pair] = [$pair];
        }

        return $cases;
    }

    #[DataProvider('readings')]
    public function test_every_reading_names_the_code_it_was_read_from(string $line, string $reason): void
    {
        $this->assertGreaterThan(80, strlen($reason), "the reading of `{$line}` is too short to be a reading");
        $this->assertMatchesRegularExpression('/::|\.php|Service|Controller|Middleware/', $reason, "the reading of `{$line}` names no code");
    }

    /** @return array<string, array{string, string}> */
    public static function readings(): array
    {
        $cases = [];
        foreach ([...self::ROLES, ...self::WORDINGS, ...self::OPEN] as $line => $reason) {
            $cases[str_replace("\t", ' ', $line)] = [$line, $reason];
        }

        foreach (self::FAMILIES as $name => $family) {
            $cases["family: {$name}"] = [$name, $family['reason']];
        }

        return $cases;
    }

    private function isAccounted(string $line): bool
    {
        return in_array($line, $this->accounted(), true) || $this->familyFor($line) !== null;
    }

    /** Which family covers this line, if any: an exact refusal text on a named side of a named pair. */
    private function familyFor(string $line): ?string
    {
        foreach (self::FAMILIES as $name => $family) {
            if ($line === $family['pair'] . "\t" . $this->actionOf($line) . "\t" . $family['side'] . ' only: ' . $family['text']) {
                return $name;
            }
        }

        return null;
    }

    private function actionOf(string $line): string
    {
        return explode("\t", $line)[1] ?? '';
    }

    /** @return list<string> */
    private function accounted(): array
    {
        return [...array_keys(self::ROLES), ...array_keys(self::WORDINGS), ...array_keys(self::OPEN)];
    }

    /**
     * One run of the census, folded to one line per DIFFERENCE and prefixed with the pair's name -- so a new word under an action
     * somebody has already read is a new line here, and has to be read too.
     *
     * @return list<string>
     */
    private function measuredFor(string $pair): array
    {
        [$left, $right] = self::PAIRS[$pair];

        exec(
            'LEFT=' . escapeshellarg($left) . ' RIGHT=' . escapeshellarg($right) . ' php ' . escapeshellarg(base_path(self::CENSUS)),
            $output,
            $status,
        );
        $this->assertSame(0, $status, "the census did not run for {$pair}");

        $lines = [];
        $action = null;
        foreach ($output as $line) {
            if (str_starts_with($line, '=== ')) {
                $action = substr($line, 4);
                continue;
            }

            if ($action !== null && preg_match('/^  (left|right)\s+only: (.+)$/', $line, $matches)) {
                $lines[] = $pair . "\t" . $action . "\t" . $matches[1] . ' only: ' . $matches[2];
            }
        }

        return $lines;
    }
}
