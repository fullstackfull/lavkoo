<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;

/**
 * Whose payment the app starts, when the request names one shopper and the gate checked another (A2-07). A PIN, not a fix.
 *
 * `POST /api/v1/digital-payment` is behind `apiGuestCheck`, which asks `GuestIdentifier` whether `guest_id` is an identity this shop
 * issued, and behind `auth('api')` for a signed-in customer. The app also sends `customer_id` and `is_guest` in the BODY, and
 * `getCustomerPaymentRequest()` reads `customer_id` three times over: the payment row's `payer_id`, the `customer_id` inside the stored
 * `additional_data` that the gateway's callback builds the order from, and the guest whose latest saved address supplies the payer name,
 * e-mail and telephone handed to the gateway. A body that named a stranger there would send that stranger's contact details to a payment
 * page and file the order under their identity -- and while `gcc.identity.guest_id.unguessable` ships off the ids are the counter's,
 * which makes a stranger's the number before or the number after.
 *
 * It does not, because `PaymentController::payment()` merges the authenticated identity over both fields before any of those three
 * reads -- "the payer is whoever the request is authenticated as", in the comment above the merge. This suite is the measurement of that
 * claim at the checkout start, which nothing asserted: `ApiDuePaymentOwnershipTest` pins the same rule for the DUE-payment routes
 * (`test_h2_a_posted_user_field_does_not_create_a_payment_under_that_identity`), and no test read `payer_id` or the stored
 * `customer_id` of a start at all. Remove the merge and the first and third cases here fail.
 *
 * The app sends `customer_id` = its own guest token for a guest and the account id for a customer
 * (`lib/features/checkout/screens/checkout_screen.dart`), which is what the server derives anyway -- so the merge costs no caller
 * anything, and the second case is that control.
 */
class TheGuestAPaymentStartsForIsTheOneTheGateCheckedTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;

    private const DIGITAL_PAYMENT = '/api/v1/digital-payment';

    /** A gateway that declares every one of the six markets' currencies, so nothing here turns on the currency. */
    private const GATEWAY = 'hyper_pay';

    private const THE_CALLER = 4100;

    private const A_STRANGER = 4200;

    private const THE_PRODUCT = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting('currency_model', 'single_currency');
        $this->setSetting('system_default_currency', (string) DB::table('currencies')->where('code', 'SAR')->value('id'));
        foreach (['company_name' => 'Lavkoo', 'company_web_logo' => '{"image_name":"logo.png","storage":"public"}'] as $type => $value) {
            $this->setSetting($type, $value);
        }
    }

    /** A guest's cart of the Saudi product, with the shipping row a checkout prices. */
    private function aGuestsCart(int $guestId): void
    {
        $group = 'guest-' . $guestId;
        DB::table('carts')->insert([
            'customer_id' => $guestId, 'is_guest' => true, 'cart_group_id' => $group, 'product_id' => self::THE_PRODUCT,
            'quantity' => 1, 'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1,
            'product_type' => 'physical', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cart_shippings')->insert(['cart_group_id' => $group, 'shipping_method_id' => 1, 'shipping_cost' => 25]);
    }

    /** @param array<string, mixed> $body */
    private function startsAPayment(array $body, ?User $customer = null): TestResponse
    {
        $request = $customer === null ? $this : $this->asCustomer($customer);

        return $request->withHeader('X-Storefront', 'SA')->postJson(self::DIGITAL_PAYMENT, $body + [
            'payment_method' => self::GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app',
        ]);
    }

    /** @return array{payer: string, customer: string} who the one written payment row says it is for */
    private function thePaymentIsFor(): array
    {
        $rows = DB::table('payment_requests')->get();
        $this->assertCount(1, $rows, 'read with ' . $rows->count() . ' payment rows in the table');

        return [
            'payer' => (string) $rows->first()->payer_id,
            'customer' => (string) (json_decode($rows->first()->additional_data, true)['customer_id'] ?? ''),
        ];
    }

    public function test_a_guest_payment_is_filed_under_the_guest_the_gate_checked_and_not_the_one_the_body_named(): void
    {
        $this->aGuestsCart(self::THE_CALLER);
        $this->makeLegacyAddress(self::A_STRANGER, true);

        $this->startsAPayment(['guest_id' => self::THE_CALLER, 'customer_id' => self::A_STRANGER, 'is_guest' => 1])->assertOk();

        $this->assertSame(
            ['payer' => (string) self::THE_CALLER, 'customer' => (string) self::THE_CALLER],
            $this->thePaymentIsFor(),
            'the payment was started for the guest named in the body rather than the one the gate checked',
        );
    }

    /** The control: a caller whose body names their own id -- which is what the app sends -- is filed exactly as before. */
    public function test_a_guest_whose_body_names_their_own_id_is_filed_under_it(): void
    {
        $this->aGuestsCart(self::THE_CALLER);

        $this->startsAPayment(['guest_id' => self::THE_CALLER, 'customer_id' => self::THE_CALLER, 'is_guest' => 1])->assertOk();

        $this->assertSame(['payer' => (string) self::THE_CALLER, 'customer' => (string) self::THE_CALLER], $this->thePaymentIsFor());
    }

    /** And a signed-in customer is the one the token names, whatever the body says. */
    public function test_a_signed_in_customers_payment_is_filed_under_their_token_and_not_the_body(): void
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: self::THE_PRODUCT);

        $this->startsAPayment(['customer_id' => self::A_STRANGER, 'is_guest' => 0], customer: $customer)->assertOk();

        $this->assertSame(
            ['payer' => (string) $customer->id, 'customer' => (string) $customer->id],
            $this->thePaymentIsFor(),
            'a token said who was paying and the body was believed instead',
        );
    }
}
