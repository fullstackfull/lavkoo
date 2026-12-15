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
        "DashboardController.php::getRealTimeActivities\tleft only: New_Message" =>
            'Not a missing feature: the two panels organise the same one differently. `Admin/DashboardController::getRealTimeActivities` folds the unseen-chat count into the activities poll, while the vendor panel has an endpoint of its own for it -- `vendor.messages.new-notification`, `Vendor/ChattingController::getNewNotification`, which answers the same `newMessagesExist` and `message` keys and is what the vendor layout\'s `#getChattingNewNotificationCheckRoute` names.',
        "Product/ProductController.php::update\tleft only: stock_is_set_by_the_warehouse_sync" =>
            'This programme\'s own refusal, and card #157 is the derivation of why it is admin-only: a seller\'s stock paths cannot reach a warehouse-synced product, so `Vendor/Product/ProductController` has nothing to refuse. Pinned by `Tests\Feature\Fulfillment\TorodStockOwnershipTest`.',
        "Product/ProductController.php::updateQuantity\tleft only: stock_is_set_by_the_warehouse_sync" =>
            'The same refusal in `Admin/Product/ProductController::updateQuantity`, the stock screen, admin-only for the same reason #157 derived and `Tests\Feature\Fulfillment\TorodStockOwnershipTest` holds.',
    ];

    /**
     * Both sides refuse, or both report, and one says it differently. Nothing to carry across; the row is a sentence, not a check.
     *
     * @var array<string, string>
     */
    private const WORDINGS = [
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
        "DashboardController.php::getRealTimeActivities\tleft only: products_have_restock_request" =>
            'Two spellings of the activity feed\'s plural line: `Admin/DashboardController::getRealTimeActivities` builds it from `products_have_restock_request`, the vendor\'s from `more_products_have_restock_request`.',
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
