<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every difference the admin/vendor asymmetry census prints has been read, and the reading says which of three things it is.
 *
 * `docs/gcc/tools/which_refusals_one_side_makes_alone.php` reads the `translate()` keys of each method body in two sibling controller
 * trees and prints every action whose words differ. It is the instrument that found round 19's digital-file gate and the three channels
 * that mark a prepaid order delivered -- and it had no register, so each pass re-read the same rows from scratch and a row that was read
 * three rounds ago looked exactly like a row nobody has ever opened. `TheDuplicateAndAsymmetryNetsStillAnswerTest` pins that the net still
 * ANSWERS; this pins that somebody has read what it answered.
 *
 * Each line is in exactly one of three lists, which are the three verdicts card #151 named and this programme has used since:
 *
 *   ROLES       the two sides legitimately differ in what they may reach -- a seller must own the row, an operator need not ask
 *   WORDINGS    both sides refuse, or both report, and one says it differently; nothing to carry across
 *   OPEN        a check one side never got, or a question an owner has to settle: a defect with a card, not a reading
 *
 * A line in none of them fails this test, which is the point: a refusal added to one panel and not its twin cannot enter this repository
 * unnoticed. A line in a list the census no longer prints fails too, because the register would then be describing a tree that has moved
 * on -- and a line leaving is usually GOOD news, so the fix and the deletion belong in one commit.
 *
 * Scope. This register pins the census's DEFAULT run, `app/Http/Controllers/Admin` against `app/Http/Controllers/Vendor`. The tool also
 * reads `RestAPI/v2/seller` against `v3/seller` and `Web` against `RestAPI/v1` when `LEFT`/`RIGHT` name them, and those two runs are pinned
 * by {@see EverySellerApiAndWebRefusalOneSideMakesAloneIsReadTest} -- a class of its own so that a failure names ONE pair. Reading them
 * found four checks one side never got (cards #304 to #307), which is what the earlier note here, that they had been "read once" and
 * needed no second reading, had been hiding: the one reading behind it was that v3 is strictly stricter than v2 but for the money rule,
 * and that is true of the product forms and false of the login, the account delete and the payment status.
 *
 * What the census cannot see, measured while reading these rows, and so neither can this register:
 *
 *   - a key built at runtime. `Admin/Shipping/ShippingMethodController::add` refuses with `translate($refusal)`, so the census reports
 *     only its success sentence and reads the admin's half of that action as having no refusal at all. Same shape as the variant figures
 *     of #230.
 *   - a sentence that lives in the view. `Vendor/Shipping/ShippingTypeController::addOrUpdate` answers `response()->json()` with no body
 *     on purpose: `public/assets/back-end/js/vendor/shipping-method.js` shows a toast from the page's own
 *     `data-success="{{ translate('shipping_method_updated_successfully') }}"` and never reads the response.
 *   - a refusal that is a redirect with nothing said. Three of the rows below are one side being SILENT rather than saying something
 *     different, and the census cannot tell those apart: it sees a key on one side and no key on the other either way.
 *   - a refusal that lives in the FORM REQUEST. `Admin/Deliveryman/DeliveryManController::add` has no duplicate-phone question in its
 *     own body because `App\Http\Requests\Admin\DeliveryManAddRequest` carries `unique:delivery_men` with a message of its own, so the
 *     census reads that action as refusing nothing where its twin refuses inline.
 *   - a refusal that is `abort_if`. `Vendor/Coupon/CouponController::getUpdateView` answers `abort_if(!$coupon, 404)`: the same refusal
 *     the admin's twin spells out, with no sentence in it to read.
 *
 * A seventh entry stood in that list until batch 13: a key in DOUBLE quotes, which `wordsOf()` did not match, so
 * `Admin/Deliveryman/DeliveryManController::updateStatus`, whose success sentence is `translate("status_updated_successfully")`, read as a
 * method that said nothing at all. The note here predicted that widening the match would add rows across every pair at once. Measured on a
 * copy of the tool before it was changed: TWO rows in the whole default run, this one and the order edit's `Update_to_cart`, which batch 13
 * closed by sending the same key from the seller's handler. The match now reads both quote styles.
 *
 * ## The nine pairs this register could not see until 2026-12-17
 *
 * The census paired a file with the file of the same relative path in the other tree, and the two trees do not file the same class at the
 * same depth. `Admin/Deliveryman/DeliveryManController.php` and `Vendor/DeliveryMan/DeliveryManController.php` are one capital M apart,
 * and `Admin/Customer/CustomerController.php`, `Admin/Order/RefundController.php`, `Admin/Product/ReviewController.php`,
 * `Admin/Promotion/CouponController.php`, `Admin/Notification/NotificationController.php`, `Admin/Telemetry/AnalyticsController.php`,
 * `Admin/CategoryShippingCostController.php` and `Admin/Deliveryman/EmergencyContactController.php` each sit at a different depth from
 * their twin. Measured: 20 files paired where 29 pairs exist by class name. The tool now falls back to the class name when the path
 * finds nothing, provided that name is unique in both trees, and those nine pairs brought 30 differences nobody had read -- ten of them a
 * check one side never got, which is what cards #355 to #358 close.
 */
class EveryRefusalOneSideMakesAloneIsReadTest extends TestCase
{
    private const CENSUS = 'docs/gcc/tools/which_refusals_one_side_makes_alone.php';

    /**
     * The sides legitimately differ in what they may reach. Nothing to carry across; the row is the difference working as intended.
     *
     * @var array<string, string>
     */
    private const ROLES = [
        "Auth/LoginController.php::login\tleft only: Please_login_from_the_admin_login_page" =>
            'The admin tree has two front doors and refuses crossing them: `Admin/Auth/LoginController::login` sends the account whose id is 1 to the admin page and everyone else to the employee page. The vendor panel has one door, so there is no crossing to refuse.',
        "Auth/LoginController.php::login\tleft only: Please_login_from_the_employee_login_page" =>
            'The other half of the same door: `Admin/Auth/LoginController::login` refuses an employee signing in at the admin page. A seller is never an employee of anything, so `Vendor/Auth/LoginController` has no second role to check.',
        "Auth/LoginController.php::login\tleft only: the_e_mail_the_password_or_the_code_is_not_right_or_too_many_codes_were_tried_or_the_account_is_suspended" =>
            'The second factor of the panel\'s highest role (`gcc.staff.second_factor`, off as it ships): `Admin/Auth/LoginController::login` asks that role for a code beside the password and answers one sentence for whichever of the two was wrong. No seller holds that role, so `Vendor/Auth/LoginController` has no code to ask for.',
        "Auth/LoginController.php::login\tright only: Not_approve_yet" =>
            'A seller account has an approval state an admin account has not: `Vendor/Auth/LoginController::login` refuses `$vendor[\'status\'] !== \'approved\'`, and only AFTER `Hash::check` has passed, so it is an account-state message and not a credential oracle. `Admin/Auth/LoginController` reads `$admin->status` as a boolean in its own guard.',
        "Shipping/ShippingMethodController.php::updateStatus\tright only: access_Denied" =>
            'The ownership scope. `Vendor/Shipping/ShippingMethodController::updateStatus` asks `ownedByCurrentSeller()` before it writes; every shipping method is the platform\'s to an operator, so `Admin/Shipping/ShippingMethodController` has nobody to refuse.',
        "Shipping/ShippingMethodController.php::update\tright only: access_Denied" =>
            'The same scope on the same table: `Vendor/Shipping/ShippingMethodController::update` asks `ownedByCurrentSeller()`. The admin\'s twin writes a row of the platform\'s own.',
        "Shipping/ShippingMethodController.php::getUpdateView\tright only: access_Denied" =>
            'The same scope on the read: `Vendor/Shipping/ShippingMethodController::getUpdateView` refuses a method that is not the seller\'s and redirects. The admin\'s twin renders every method there is -- and renders for one that is NOT there, which is filed under OPEN below.',
        "Order/OrderController.php::orderReturnAmountToCustomer\tright only: Order_not_found" =>
            'The vendor\'s scope clause, added by this programme: `Vendor/Order/OrderController::orderReturnAmountToCustomer` reads the order with `seller_id` and `seller_is` so a seller cannot debit another vendor\'s wallet. The admin\'s `order_id` is `exists:orders,id`, so the row the validator passed is there.',
        "Order/OrderController.php::orderDueAmountSwitchToCOD\tright only: Order_not_found" =>
            'The same scope clause one action on: `Vendor/Order/OrderController::orderDueAmountSwitchToCOD` reads the order with `seller_id` and `seller_is`. The admin\'s `order_id` is `exists:orders,id` and every order is the platform\'s to switch.',
        "Order/OrderController.php::uploadDigitalFileAfterSell\tleft only: Order_not_found" =>
            'Both halves refuse a line they cannot reach and the REASON differs, which is why the words do. `Admin/Order/OrderController::uploadDigitalFileAfterSell` reads `order_details` by id alone, so its refusal means the line is not there.',
        "Order/OrderController.php::uploadDigitalFileAfterSell\tright only: access_Denied" =>
            'The other half: `Vendor/Order/OrderController::uploadDigitalFileAfterSell` reads `OrderDetail::ofSeller(auth(\'seller\')->id())->find(...)`, so its refusal means the line is not THEIRS -- it covers a line that is missing and a line that is somebody else\'s with one sentence, deliberately.',
        "DashboardController.php::getEarningStatistics\tright only: you_do_not_have_permission_for_this_action" =>
            'A shop splits its rights finer than the platform splits its modules. A shop has a right of its own for its money (`finance.view`), and an employee without it opens the dashboard and is not given the earnings, which `Vendor/DashboardController::getEarningStatistics` asks `OpenDoors` about. The platform has one module for its whole dashboard, and the route of the admin\'s twin stands behind that module.',
        "DashboardController.php::getRealTimeActivities\tleft only: New_Message" =>
            'Not a missing feature: the two panels organise the same one differently. `Admin/DashboardController::getRealTimeActivities` folds the unseen-chat count into the activities poll, while the vendor panel has an endpoint of its own for it -- `vendor.messages.new-notification`, `Vendor/ChattingController::getNewNotification`, which answers the same `newMessagesExist` and `message` keys and is what the vendor layout\'s `#getChattingNewNotificationCheckRoute` names.',
        "Product/ProductController.php::update\tleft only: stock_is_set_by_the_warehouse_sync" =>
            'This programme\'s own refusal, and card #157 is the derivation of why it is admin-only: a seller\'s stock paths cannot reach a warehouse-synced product, so `Vendor/Product/ProductController` has nothing to refuse. Pinned by `Tests\Feature\Fulfillment\TorodStockOwnershipTest`.',
        "Product/ProductController.php::updateQuantity\tleft only: stock_is_set_by_the_warehouse_sync" =>
            'The same refusal in `Admin/Product/ProductController::updateQuantity`, the stock screen, admin-only for the same reason #157 derived and `Tests\Feature\Fulfillment\TorodStockOwnershipTest` holds.',
        "Customer/CustomerController.php::index\tleft only: Invalid_date_range_format" =>
            'The two sides offer different screens. `Admin/Customer/CustomerController::index` is a filtered report with two date-range boxes and refuses a range it cannot read, once for each. `Vendor/CustomerController::index` is an unrouted stub whose whole body is `// TODO: Implement index() method.`, and the vendor panel reaches its customers through `getList`, a typeahead with no date filter and so no range to refuse.',
        "Telemetry/AnalyticsController.php::index\tleft only: access_Denied" =>
            'A permission the vendor panel has nobody to ask. `Admin/Telemetry/AnalyticsController::index` refuses a staff member a section they may not open, and does it before any data is fetched. `Vendor/AnalyticsController::index` has one section -- the seller\'s own shop -- and its only guard sends an unauthenticated caller to the login route.',
        "Promotion/CouponController.php::getUpdateView\tleft only: the_currency_of_this_storefront_is_not_active_so_the_amounts_of_this_coupon_cannot_be_edited" =>
            'This programme\'s own rule, and it is the platform\'s coupons it protects: `Admin/Promotion/CouponController::getUpdateView` asks `CouponCountry::isInItsOwnMoney()` before it fills a form whose three figures were typed in one storefront\'s money. A seller\'s coupon is written in the single money their shop sells in, so `Vendor/Coupon/CouponController` has no second currency to lose.',
        "Promotion/CouponController.php::update\tleft only: the_currency_of_this_storefront_is_not_active_so_the_amounts_of_this_coupon_cannot_be_edited" =>
            'The same rule on the write: `Admin/Promotion/CouponController::update` asks `CouponCountry::isInItsOwnMoney()` again, because a form that was already open when the currency was switched off would otherwise save the platform\'s money over the storefront\'s. The vendor\'s twin has one money and nothing to re-read.',
        "Promotion/CouponController.php::add\tright only: no_customer_found" =>
            'Which customers a shop may be shown. `Vendor/Coupon/CouponController::add` asks `CouponService::namesACustomerOfTheShop()`, so a '
            . 'shop\'s coupon names one of its own customers while `gcc.seller.customers_served_only` is on, and somebody else\'s is refused '
            . 'as an id nobody has. Every customer is the platform\'s own to an operator, so the admin\'s twin has nobody to refuse.',
        "Promotion/CouponController.php::update\tright only: no_customer_found" =>
            'The same question on the write of `Vendor/Coupon/CouponController::update`. The customer the coupon already names may stay on it.',
        "TransactionReportController.php::order_transaction_summary_pdf\tright only: no_customer_found" =>
            'The same rule on a report, and a line of the document rather than a refusal: `Vendor/TransactionReportController::order_transaction_summary_pdf` '
            . 'prints the name of the customer it was filtered by, and prints this instead for one the shop may not be shown. The admin\'s '
            . 'document may name everybody.',
        "Product/ReviewController.php::exportList\tright only: no_customer_found" =>
            'The same line in the same place: the sheet of `Vendor/ReviewController::exportList` names the customer its reviews were filtered by.',
    ];

    /**
     * Both sides refuse, or both report, and one says it differently. Nothing to carry across; the row is a sentence, not a check.
     *
     * @var array<string, string>
     */
    private const WORDINGS = [
        "Order/OrderController.php::orderReturnAmountToCustomer\tleft only: Return_amount_must_be_equal_to_return_amount" =>
            'The vendor\'s half says the same key one layer down: `Vendor/Order/OrderController::orderReturnAmountToCustomer` hands the return to `App\Services\Orders\SettlingAnEditedOrder::giveBack`, which the seller app asks too, and shows the sentence of its refusal. The amount is compared there and claimed there, as in the admin\'s twin.',
        "Order/OrderController.php::orderReturnAmountToCustomer\tleft only: this_order_was_paid_later_so_the_difference_goes_back_with_the_refund_form_of_its_page_and_is_then_recorded_as_returned_manually" =>
            'The same: `SettlingAnEditedOrder::giveBack` refuses a return to the wallet for an order that was paid later, with this key.',
        "Order/OrderController.php::orderReturnAmountToCustomer\tleft only: Amount_returned_currently_not_possible_to_wallet" =>
            'The same: `SettlingAnEditedOrder::giveBack` refuses a return to the wallet for a guest, for an order without a customer and while the wallet is off, with this key.',
        "Order/OrderController.php::orderDueAmountMarkAsPaid\tleft only: Order_already_paid" =>
            'The same one action on: `App\Services\Orders\SettlingAnEditedOrder::receive` refuses an order that is paid and owes nothing with this key, and the vendor\'s controller shows its sentence. It also refuses what only the administration confirms, which the admin\'s twin is there to confirm.',
        "Order/OrderController.php::updateStatus\tleft only: Please confirm the offline payment information before changing the order status." =>
            'Both sides refuse an order whose offline payment is not confirmed, by the same condition. The admin is told to confirm it. A seller cannot, so `Vendor/Order/OrderController::updateStatus` answers `App\Services\Payments\WhoConfirmsAPayment::waitForTheAdministration()`.',
        "Order/OrderController.php::updateStatus\tleft only: Please confirm the due payment has been paid before changing the order status." =>
            'The same pair of sentences in `Vendor/Order/OrderController::updateStatus` and its admin twin, for the balance of an edit that is not paid in cash, again by the same condition on both sides.',
        "Order/OrderController.php::updatePaymentStatus\tleft only: Please confirm the offline payment information before editing this order." =>
            'The same pair on the payment switch, `updatePaymentStatus` of both `OrderController`s: the admin is told to confirm the offline payment, the seller to wait for the administration.',
        "Promotion/CouponController.php::getAddListView\tleft only: All_Customer" =>
            'The line of the picker that stands for everybody, written by the admin\'s controller because `App\Services\Staff\PickerChoices` offers it beside the names; the vendor\'s screen writes the same words in its view.',
        "Promotion/CouponController.php::getUpdateView\tleft only: All_Customer" =>
            'The line of the picker that stands for everybody, written by the admin\'s controller because `App\Services\Staff\PickerChoices` offers it beside the names; the vendor\'s screen writes the same words in its view.',
        "TransactionReportController.php::order_transaction_list\tleft only: All_Customer" =>
            'The line of the picker that stands for everybody, written by the admin\'s controller because `App\Services\Staff\PickerChoices` offers it beside the names; the vendor\'s screen writes the same words in its view.',
        "Promotion/CouponController.php::add\tleft only: something_went_wrong" =>
            'The sentence for a write that failed, not a check: `Admin/Promotion/CouponController::add` answers JSON, so it catches the failure, reports it and says so. `Vendor/Coupon/CouponController::add` redirects and catches nothing, so a failure there reaches the handler, which reports it.',
        "Promotion/CouponController.php::update\tleft only: something_went_wrong" =>
            'The sentence for a write that failed, not a check: `Admin/Promotion/CouponController::update` answers JSON, so it catches the failure, reports it and says so. `Vendor/Coupon/CouponController::update` redirects and catches nothing, so a failure there reaches the handler, which reports it.',
        "Promotion/ClearanceSaleController.php::updateDiscountAmount\tleft only: discount_amount_can_not_be_zero" =>
            'A duplicated sentence, not a missing check. Both panels reach `StockClearanceProductService::checkConditions()`, which refuses `!is_numeric($amount) || $amount <= 0` with `Discount_amount_can_not_be_less_than_zero`; `Admin/Promotion/ClearanceSaleController::updateDiscountAmount` keeps an inline `<= 0` copy of that question ahead of it whose sentence differs, and the vendor has no inline copy. Reading this row is what surfaced the missing-product hole the same commit closes.',
        "Auth/LoginController.php::login\tleft only: credentials_does_not_match_or_your_account_has_been_suspended" =>
            'One sentence spelled two ways: `Admin/Auth/LoginController::login` names suspension and bad credentials in a single message, which is the right posture -- it does not say which of the two failed.',
        "Auth/LoginController.php::login\tright only: credentials_doesnt_match" =>
            'The other spelling: `Vendor/Auth/LoginController::login` answers the same sentence for a missing account and a wrong password alike, so it is no enumeration oracle either.',
        "Auth/LoginController.php::login\tright only: welcome_to_your_dashboard" =>
            'Not a refusal at all: `Vendor/Auth/LoginController::login` greets a seller whose sign-in succeeded. `Admin/Auth/LoginController` greets nobody and redirects.',
        "Shipping/ShippingTypeController.php::addOrUpdate\tleft only: Shipping_type_update_successfully" =>
            'The sentence lives in the view on the vendor\'s side. `Vendor/Shipping/ShippingTypeController::addOrUpdate` answers `response()->json()` with no body, and `public/assets/back-end/js/vendor/shipping-method.js` shows a toast from the page\'s own `data-success` attribute, which is `translate(\'shipping_method_updated_successfully\')`. The admin\'s twin carries its sentence in the JSON.',
        "Shipping/ShippingMethodController.php::add\tleft only: successfully_added" =>
            'The success sentence, spelled generically by `Admin/Shipping/ShippingMethodController::add`. Its own refusal is `translate($refusal)` -- a key built at runtime, which the census cannot read, so this row understates what that method says.',
        "Shipping/ShippingMethodController.php::add\tright only: Order_wise_shipping_method_added_successfully" =>
            'The same sentence spelled specifically by `Vendor/Shipping/ShippingMethodController::add`, which has no ownership question to ask: it writes a row of the seller\'s own.',
        "Shipping/ShippingMethodController.php::updateStatus\tleft only: Status_updated_successfully" =>
            'The success sentence of `Admin/Shipping/ShippingMethodController::updateStatus`, generic where the vendor\'s names the method. The key '
            . 'lost its bang in the 4/7 spelling pass: `ae` holds `Status_updated_successfully!` in English and `Status_updated_successfully` in '
            . 'Arabic, so that reader gains their own language. The asymmetry is unchanged -- only this side\'s spelling of it moved.',
        "Shipping/ShippingMethodController.php::updateStatus\tright only: Shipping_method_status_updated_successfully" =>
            'The vendor\'s spelling of the same sentence in `Vendor/Shipping/ShippingMethodController::updateStatus`, after the ownership question filed under ROLES.',
        "Shipping/ShippingMethodController.php::update\tleft only: successfully_updated" =>
            'The success sentence of `Admin/Shipping/ShippingMethodController::update`, generic where the vendor\'s is specific.',
        "Shipping/ShippingMethodController.php::update\tright only: Shipping_method_status_updated_successfully" =>
            'The vendor\'s `Vendor/Shipping/ShippingMethodController::update` reports a whole-method edit with the sentence its own `updateStatus` uses, so a seller who edits a method reads that its STATUS was updated. A wrong sentence rather than a missing one, and the same key at both sites.',
        "Shipping/ShippingMethodController.php::getUpdateView\tleft only: shipping_method_is_unavailable" =>
            'Added by the commit that closed the admin half of this row, so both sides now refuse a method they cannot reach and the words differ for the reason the ROLES entry below gives: `Admin/Shipping/ShippingMethodController::getUpdateView` refuses a method that is not THERE, the vendor one that is not THEIRS. The key is the one `RestAPI/v1/ShippingMethodController` and `Customer/SystemController` already answer for a method that cannot be served.',
        "Shipping/ShippingMethodController.php::delete\tright only: Shipping_method_deleted_successfully" =>
            'One side is silent, which the census cannot tell from one side being different: `Vendor/Shipping/ShippingMethodController::delete` says the method was deleted, and `Admin/Shipping/ShippingMethodController::delete` returns `redirect()->back()` with no message of any kind.',
        "DashboardController.php::getRealTimeActivities\tleft only: you_have_:messages_to_read" =>
            'The operator\'s feed also counts the letters of customers that nobody opened, `Admin/DashboardController::getRealTimeActivities`; the feed of a shop has no such line. The two sentences about awaited products are the same on both sides now.',
        "ProfileController.php::getUpdateView\tleft only: access_Denied" =>
            'Both panels ask the same question -- `auth()->id() != $id`, a profile that is not the signed-in one -- and refuse. `Admin/ProfileController::getUpdateView` says `access_Denied` as an error and redirects to the dashboard.',
        "ProfileController.php::getUpdateView\tright only: you_can_not_change_others_profile" =>
            'The other spelling of the same refusal: `Vendor/ProfileController::getUpdateView` says it as a warning and redirects back.',
        "ProfileController.php::updatePassword\tleft only: admin_password_updated_successfully" =>
            'A success sentence that names the panel: `Admin/ProfileController::updatePassword`.',
        "ProfileController.php::updatePassword\tright only: password_updated_successfully" =>
            'The same success sentence without the panel in it: `Vendor/ProfileController::updatePassword`.',
        "Product/ProductController.php::getUpdateView\tleft only: product_not_found" =>
            'Both sides refuse a product that is not there; the words differ. `Admin/Product/ProductController::getUpdateView` says `product_not_found`. The pair\'s OTHER read, `getView`, was the row where the vendor said nothing at all, and that one was closed -- `Tests\Feature\Catalog\BothProductViewsSayAProductIsNotThereTest`.',
        "Product/ProductController.php::getUpdateView\tright only: invalid_product" =>
            'The vendor\'s spelling of the same refusal in `Vendor/Product/ProductController::getUpdateView`, whose lookup is additionally scoped to the seller, so another seller\'s product is "invalid" to them.',
        "Order/OrderController.php::updateAmountDate\tleft only: invalid_request" =>
            'One side is silent again. Both halves refuse a write that touched nothing with a 403; `Admin/Order/OrderController::updateAmountDate` says `invalid_request` and `Vendor/Order/OrderController::updateAmountDate` answers `[\'status\' => false, \'message\' => \'\']`, so a seller editing a field the screen does not edit reads an empty sentence. Both bound the courier charge with `Order::DELIVERY_CHARGE_RULES` (#162), so the CHECK is on both sides.',
        "Promotion/CouponController.php::getUpdateView\tleft only: invalid_coupon" =>
            'Both sides refuse a coupon that is not there and one of them says so. `Admin/Promotion/CouponController::getUpdateView` reads the row, refuses with `invalid_coupon` and sends the operator to the add screen; `Vendor/Coupon/CouponController::getUpdateView` answers `abort_if(!$coupon, 404)` after scoping the read to the owning seller, so its refusal carries no sentence for the census to read.',
        "Promotion/CouponController.php::update\tleft only: invalid_coupon" =>
            'The same word on the write, added by this programme: `Admin/Promotion/CouponController::update` now reads the coupon under `[\'id\' => $id, \'added_by\' => \'admin\']` before it looks at a figure or touches a row, and refuses with the sentence its own edit form has always used. It answers 200 with `status` 0 and not a 404 because that is the only shape the form can show -- promotion-management/coupon.js prints `response.message` on 200 and the hard-coded "Something went wrong!" on anything else but 422.',
        "Promotion/CouponController.php::updateStatus\tleft only: invalid_coupon" =>
            'The same word on the switch: `Admin/Promotion/CouponController::updateStatus` reads the coupon under the same filter before flipping it, answering a toast and the way back for the GET form the list submits, and 404 for the `ajax()` arm no view in the tree reaches.',
        "Promotion/CouponController.php::delete\tleft only: invalid_coupon" =>
            'And on the delete, which was already scoped and only ever said `Coupon_deleted_successfully`: `Admin/Promotion/CouponController::delete` now reads the row first and says `invalid_coupon` when nothing matched. All three are driven by `Tests\\Feature\\Security\\TheAdminCouponWritesSayWhenThereIsNoSuchCouponTest`.',
        "Promotion/CouponController.php::update\tright only: coupon_not_found" =>
            'The vendor\'s spelling of the refusal the row above added. `Vendor/Coupon/CouponController::update` reads the row through `getOwnCoupon()` and says `coupon_not_found`; that key has text in English alone, where `invalid_coupon` has it in all seven locales, which is why the admin screen kept its own word instead of taking the twin\'s.',
        "Promotion/CouponController.php::updateStatus\tright only: coupon_not_found" =>
            'The same spelling on the switch, from the same scoped read in `Vendor/Coupon/CouponController::updateStatus`.',
        "Promotion/CouponController.php::delete\tright only: coupon_not_found" =>
            'And on the delete, where the vendor warns rather than errors: `Vendor/Coupon/CouponController::delete` answers `ToastMagic::warning(translate(\'coupon_not_found\'))` in the else arm of its own read.',
        "Promotion/CouponController.php::update\tleft only: coupon_updated_successfully" =>
            'The success sentence of `Admin/Promotion/CouponController::update`, spelled with the past participle.',
        "Promotion/CouponController.php::update\tright only: coupon_update_successfully" =>
            'The same success sentence spelled with the bare verb by `Vendor/Coupon/CouponController::update`. Two keys, one meaning; nothing to carry across.',
        "Promotion/CouponController.php::updateStatus\tleft only: coupon_status_updated" =>
            'The success sentence of `Admin/Promotion/CouponController::updateStatus`, which answers it both as JSON and as a toast and so says it twice in one method.',
        "Promotion/CouponController.php::updateStatus\tright only: coupon_status_updated_successfully" =>
            'The same sentence with `_successfully` on the end, in `Vendor/Coupon/CouponController::updateStatus`. The row beside this one, the vendor\'s `coupon_not_found`, is the real difference between the two methods.',
        "Deliveryman/EmergencyContactController.php::update\tleft only: emergency_contact_updated_successfully" =>
            'The success sentence of `Admin/Deliveryman/EmergencyContactController::update`, past participle again.',
        "Deliveryman/EmergencyContactController.php::update\tright only: emergency_contact_update_successfully" =>
            'The bare-verb spelling of the same sentence in `Vendor/DeliveryMan/EmergencyContactController::update`. The same pair of spellings as the coupon update two rows up, and the same nothing to do about it.',
        "Deliveryman/EmergencyContactController.php::delete\tleft only: access_Denied" =>
            'Both sides now read what the repository answers and refuse a contact the query did not remove, and the words differ because only one of them has any text. `Admin/Deliveryman/EmergencyContactController::delete` says `access_Denied`, which resolves in all seven locales; the vendor\'s `emergency_contact_delete_failed` beside it resolves in none, so borrowing that one would have shown an Arabic operator the humanised English key. Added by the commit that closed the admin half of this pair.',
        "Deliveryman/EmergencyContactController.php::delete\tright only: emergency_contact_delete_failed" =>
            'The vendor\'s word for the same refusal, read from the same return value: `Vendor/DeliveryMan/EmergencyContactController::delete` has branched on it since before this programme, and the admin\'s twin now does too. That the key resolves in none of the seven locales is the spelling census\'s business and not this register\'s.',
        "Deliveryman/EmergencyContactController.php::updateStatus\tright only: contact_status_change_failed" =>
            'A word on the vendor\'s switch that the row being missing no longer reaches. `Vendor/DeliveryMan/EmergencyContactController::updateStatus` answers it when `EmergencyContactRepository::update()` returns false, which it does for a row that is not there -- the case the guard added above it now refuses first, with `access_Denied`, the word the admin\'s twin answers for it as well. The arm is left standing rather than deleted because a model event that cancels the save would still return false into it.',
        "Deliveryman/DeliveryManController.php::add\tright only: this_phone_number_is_already_taken" =>
            'Both sides refuse a telephone number another rider already has, and the admin\'s refusal is not in the method. `App\Http\Requests\Admin\DeliveryManAddRequest` rules `phone` as `required|max:20|min:4|unique:delivery_men` with the message `The_phone_number_already_been_taken`, so `Admin/Deliveryman/DeliveryManController::add` has the stricter check of the two -- it also bounds the length -- and the census cannot see any of it.',
        "Deliveryman/DeliveryManController.php::updateStatus\tleft only: delivery_man_not_found" =>
            'Both sides refuse a rider the screen has no row for, and only one of them says so. `Admin/Deliveryman/DeliveryManController::updateStatus` answers `delivery_man_not_found` with a 404; `Vendor/DeliveryMan/DeliveryManController::updateStatus` answers `response()->json([], 404)`, an empty body, so the census reads a refusal on one side alone. Neither panel is the poorer for it: `public/assets/back-end/js/admin/deliveryman.js` and its vendor copy bind `.deliveryman_status_form` with the same handler, which has no `error` callback at all, so the sentence the admin answers is read by nobody.',
        "Deliveryman/DeliveryManController.php::updateStatus\tleft only: status_updated_successfully" =>
            'The success sentence of the same pair, and the one this register could not see until batch 13 widened `wordsOf()` to double-quoted keys. `Admin/Deliveryman/DeliveryManController::updateStatus` answers `translate("status_updated_successfully")` with a 200; the vendor\'s twin answers `response()->json([], 200)`. Both panels\' switch shows `$(\'#deliveryman-status-message\').data(\'text\')`, a word the page already carries, so neither reads the body it is sent and the admin\'s sentence goes nowhere.',
        "Deliveryman/DeliveryManController.php::delete\tleft only: Delivery_man_removed" =>
            'The success sentence of `Admin/Deliveryman/DeliveryManController::delete`, spelled with an underscore and a capital.',
        "Deliveryman/DeliveryManController.php::delete\tright only: delivery-man_removed" =>
            'The same sentence spelled with a HYPHEN by `Vendor/DeliveryMan/DeliveryManController::delete`, which is the one spelling difference in this register that a reader of the language files would also notice.',
        "Deliveryman/DeliveryManController.php::getRatingView\tleft only: invaild_review" =>
            'Both sides refuse a rating screen for a rider they cannot reach, and the keys differ by a typo. `Admin/Deliveryman/DeliveryManController::getRatingView` asks for `invaild_review` -- the misspelling -- and that is the key the language files actually hold: `en`, `ks` and `ae` all carry it.',
        "Deliveryman/DeliveryManController.php::getRatingView\tright only: invalid_review" =>
            'The correct spelling, asked for by `Vendor/DeliveryMan/DeliveryManController::getRatingView` and held by no locale at all, so that reader is shown the humanised key whatever their language. `RestAPI/v1/ProductController` asks for the same unheld spelling. A key with no text is the spelling census\'s business, not this register\'s; the refusal itself is on both sides.',
        "Product/ReviewController.php::index\tleft only: All_Customer" =>
            'Not a refusal: a filter label. `Admin/Product/ReviewController::index` prepends an `All_Customer` option to the customer picker, because an operator chooses from every customer there is. `Vendor/ReviewController::index` builds the same picker from `CustomersASellerMayServe::panelSeller()`, a list that is already only the seller\'s, so there is no "all" to offer.',
        "Product/ReviewController.php::updateStatus\tleft only: review_status_updated." =>
            'The success sentence of `Admin/Product/ReviewController::updateStatus`, full stop and all, answered as JSON or as a toast depending on the request.',
        "Product/ReviewController.php::updateStatus\tright only: review_status_updated_successfully." =>
            'The same sentence with `_successfully` in it, in `Vendor/ReviewController::updateStatus`. Both keep the full stop inside the key, and since batch 12 both refuse a review that is not there with `review_not_found`, so the wording is all that is left between them. The ADMIN\'s spelling is the one with text, in all seven locales, and the vendor\'s has it in none; repointing either is a wording decision for the owner.',
        "Product/ReviewController.php::addReviewReply\tright only: access_Denied" =>
            'Not a missing check: a setting that exists on one side only. `vendor_review_reply_status` is the operator\'s switch for whether a SELLER may answer a review, written on the seller-settings screen and read by `Vendor/ReviewController::addReviewReply` since batch 12 -- until then only the two vendor views and the app\'s configuration answer read it, so a posted form went past a hidden button. There is no such switch over the operator\'s own reply, so `Admin/Product/ReviewController::addReviewReply` has nothing to refuse for. Both sides now refuse a review that is not there (`review_not_found`) and an empty reply (`reply_text_is_required`), which is why those three rows left the open list.',
        "Product/ProductController.php::updateQuantity\tleft only: Odoo_keeps_the_stock_of_this_product" =>
            'The seller is refused as well, one layer down: `Vendor/Product/ProductController::updateQuantity` asks `ShelfCountedByHand::set`, which asks `ProviderStockOwnership::isSetElsewhere` and so Odoo too.',
    ];

    /**
     * A check one side never got, or a question an owner has to settle. Each names the card that owns it -- a defect is closed and
     * driven, never pinned here, and the line leaves this list when the fix lands.
     *
     * @var array<string, string>
     */
    private const OPEN = [
        "Order/OrderController.php::updatePaymentStatus\tright only: when_payment_status_paid_then_you_can`t_change_payment_status_paid_to_unpaid" =>
            '`Admin/Order/OrderController::updatePaymentStatus` is the only surface that can put a paid order back to unpaid, and whether it should be able to is an owner\'s question, not a session\'s -- `Vendor/Order/OrderController::updatePaymentStatus` refuses it, and so do the seller app and both API versions. Card #283. The question is written out for the owner, with the four-surface table measured and what each answer costs, as section 12 of `docs/gcc/OPEN-FINANCIAL-DECISIONS.md`; the recording half needed no decision and is done (`App\\Services\\Fulfillment\\OrderPaymentStatusByHand`, driven by `Tests\\Feature\\Security\\AnOrderUnPaidByHandRecordsItselfTest`).',
    ];

    public function test_the_census_runs_and_answers_in_the_shape_this_register_reads(): void
    {
        $this->assertFileExists(base_path(self::CENSUS));
        $this->assertNotEmpty($this->measured(), 'the census answered nothing at all, which is not a result but a broken tool');
    }

    public function test_every_difference_the_census_prints_has_been_read(): void
    {
        $unread = array_values(array_diff($this->measured(), $this->accounted()));

        $this->assertSame([], $unread, implode("\n", [
            'One side of a sibling controller pair says something its twin does not, and nobody has read it:',
            ...$unread,
            'Read both methods. A ROLE or a WORDING goes in the list of that name with the reason. A check one side never got is a',
            'defect: open a card, close it with a driven test, and the line goes away on its own.',
        ]));
    }

    public function test_no_line_of_this_register_describes_a_difference_the_census_no_longer_reports(): void
    {
        $gone = array_values(array_diff($this->accounted(), $this->measured()));

        $this->assertSame([], $gone, implode("\n", [
            'This register accounts for differences the census no longer prints, so it describes a tree that has moved on:',
            ...$gone,
            'A line goes away when the two sides are made to say one thing, which is usually the fix: delete it in the same commit.',
        ]));
    }

    public function test_no_line_is_filed_under_two_verdicts(): void
    {
        $counts = array_count_values($this->accounted());

        $this->assertSame([], array_keys(array_filter($counts, static fn (int $times): bool => $times > 1)), 'a line is filed twice, so the register does not say which verdict it carries');
    }

    #[DataProvider('readings')]
    public function test_every_reading_names_the_code_it_was_read_from(string $line, string $reason): void
    {
        $this->assertGreaterThan(80, strlen($reason), "the reading of `{$line}` is too short to be a reading");
        $this->assertMatchesRegularExpression('/::|\.php|Service|Controller/', $reason, "the reading of `{$line}` names no code");
    }

    /** @return array<string, array{string, string}> */
    public static function readings(): array
    {
        $cases = [];
        foreach ([...self::ROLES, ...self::WORDINGS, ...self::OPEN] as $line => $reason) {
            $cases[str_replace("\t", ' ', $line)] = [$line, $reason];
        }

        return $cases;
    }

    /** @return list<string> */
    private function accounted(): array
    {
        return [...array_keys(self::ROLES), ...array_keys(self::WORDINGS), ...array_keys(self::OPEN)];
    }

    /**
     * The census prints a header for each action and an indented line for each word, which this folds into one line per DIFFERENCE --
     * so a new word under an action somebody has already read is a new line here, and has to be read too.
     *
     * @return list<string>
     */
    private function measured(): array
    {
        exec('php ' . escapeshellarg(base_path(self::CENSUS)), $output, $status);
        $this->assertSame(0, $status, 'the census did not run');

        $lines = [];
        $action = null;
        foreach ($output as $line) {
            if (str_starts_with($line, '=== ')) {
                $action = substr($line, 4);
                continue;
            }

            if ($action !== null && preg_match('/^  (left|right)\s+only: (.+)$/', $line, $matches)) {
                $lines[] = $action . "\t" . $matches[1] . ' only: ' . $matches[2];
            }
        }

        return $lines;
    }
}
