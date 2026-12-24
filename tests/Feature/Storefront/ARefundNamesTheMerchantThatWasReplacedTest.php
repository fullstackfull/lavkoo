<?php

namespace Tests\Feature\Storefront;

use App\Events\RefundEvent;
use App\Models\User;
use App\Services\Payments\GatewayAccountRegistry;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsTheRefundPayoutWorld;
use Tests\Support\ReplacesTheMerchantOfAnAccount;

/**
 * D2-07, the refund of a Paymob payment whose merchant was replaced since: 'verification, settlement and refund use that account'.
 *
 * Nothing here asks Paymob to give money back, so what a refund uses of the account is its name: the refund's own record says through which merchant's
 * account, and which company's, the money was taken, and the person who returns it at Paymob reads it there. An order is paid through the old merchant
 * and another through the new one, both customers ask for their money, and each record has to name the merchant that has it.
 */
class ARefundNamesTheMerchantThatWasReplacedTest extends ApiAddressTestCase
{
    use BuildsTheRefundPayoutWorld;
    use ReplacesTheMerchantOfAnAccount;

    private const KUWAITI_PRODUCT = 3;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([RefundEvent::class]);
        Http::fake();
        $this->buildTheRefundPayoutWorld();
        (require database_path('migrations/2027_03_12_100000_keep_the_account_of_a_replaced_merchant.php'))->up();
        $this->turnCompanyAccountsOn();
        $this->turnTheOriginalPaymentPayoutOn();
    }

    protected function tearDown(): void
    {
        $this->dropTheRefundPayoutWorld();

        parent::tearDown();
    }

    #[DataProvider('eachDoor')]
    public function test_each_refund_names_the_merchant_that_took_its_payment(string $door): void
    {
        $company = (int) $this->aCompanyIn('KW')->id;
        $old = $this->anAccountFor('KW', $company);
        [$itsCustomer, , [$itsLine]] = $this->payFrom('KW', [self::KUWAITI_PRODUCT], 'TXN-OLD');

        $answer = $this->theOperatorTypes(
            $door,
            $old,
            ['secret_key' => 'sk-another', 'integration_id' => '3333', 'public_key' => 'pk-another', 'hmac' => 'hmac-another'],
            merchant: 'another',
        );
        $this->assertTrue($answer['changed'], $answer['told']);
        $new = app(GatewayAccountRegistry::class)->forStorefront(country: 'KW', gateway: self::GATEWAY, environment: 'test');
        $this->assertFalse($new->is($old));
        [$anotherCustomer, , [$anotherLine]] = $this->payFrom('KW', [self::KUWAITI_PRODUCT], 'TXN-NEW');

        $this->assertSame([(int) $old->id, $company], $this->refunded($itsCustomer, $itsLine));
        $this->assertSame([(int) $new->id, $company], $this->refunded($anotherCustomer, $anotherLine));
        $this->assertCount(1, $this->theWalletCreditsOf($itsCustomer));
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'refund'));
    }

    /** @return array{int, int} the account and the company the record of the refund names */
    private function refunded(User $customer, int $line): array
    {
        $this->askForRefund($customer, 'KW', $line);
        $request = DB::table('refund_requests')->where('order_details_id', $line)->first();
        $this->refundItThroughTheAdminScreen((int) $request->id)->assertOk();

        $refund = DB::table('refund_transactions')->where('refund_id', $request->id)->sole();
        $this->assertSame(
            [(int) $refund->payment_gateway_account_id, (int) $refund->payment_legal_entity_id],
            [(int) $request->payment_gateway_account_id, (int) $request->payment_legal_entity_id],
            'the request named the same account when it was filed',
        );

        return [(int) $refund->payment_gateway_account_id, (int) $refund->payment_legal_entity_id];
    }
}
