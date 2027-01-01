<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentCapability;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\Local\Paymob\PaymobPurchase;
use App\Services\Payments\Local\Paymob\TellsWhatIsPaidFor;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAPayLaterCheckout;
use Tests\Support\Payments\PaysLocally;

/** The lines and the payer, read from a payment the checkout itself wrote. Its dinars stand for any currency, in the hundredths Paymob counts. */
class PaymobIsToldWhatWillBeSoldTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;
    use PaysLocally;

    private PaymentRequest $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterCheckout();
        $this->setSetting('shipping_method', 'inhouse_shipping');
        $this->payment = $this->aStartedPayment();
    }

    public function test_the_lines_come_to_the_amount_and_the_payer_is_the_one_of_the_payment(): void
    {
        $this->thePayerIs(['name' => 'Mona  El Said', 'email' => 'mona@example.test', 'phone' => '+20 100 123 4567']);

        $purchase = $this->purchase();

        $this->assertInstanceOf(PaymobPurchase::class, $purchase, is_string($purchase) ? $purchase : '');
        $this->assertSame([3000, 2500], array_column($purchase->lines, 'amount'), 'the goods, then the delivery');
        $this->assertSame(5500, array_sum(array_column($purchase->lines, 'amount')));
        $this->assertSame(['Mona', 'El Said', 'mona@example.test', '+20 100 123 4567'], [$purchase->firstName, $purchase->lastName, $purchase->email, $purchase->phone]);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function whatACustomerMayLeaveOut(): array
    {
        $whole = ['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => '+201001234567'];

        return [
            'no name' => [['name' => ' '] + $whole, 'customer_name_missing'],
            'no e-mail' => [['email' => ''] + $whole, 'customer_email_missing'],
            'no telephone' => [['phone' => '-'] + $whole, 'customer_phone_missing'],
        ];
    }

    /** @param array<string, string> $payer */
    #[DataProvider('whatACustomerMayLeaveOut')]
    public function test_what_is_missing_is_named_and_nothing_is_made_up(array $payer, string $reason): void
    {
        $this->thePayerIs($payer);

        $this->assertSame($reason, $this->purchase());
    }

    public function test_a_payment_that_is_no_basket_is_one_line(): void
    {
        $this->thePayerIs(['name' => 'Mona', 'email' => 'mona@example.test', 'phone' => '+201001234567']);
        $this->payment->forceFill(['success_hook' => 'add_fund_to_wallet_success'])->save();

        $purchase = $this->purchase();

        $this->assertSame([5500], array_column($purchase->lines, 'amount'));
        $this->assertSame(['Mona', 'Mona'], [$purchase->firstName, $purchase->lastName]);
    }

    public function test_the_three_connectors_are_known_to_the_engine_and_say_what_they_can_do(): void
    {
        $connectors = collect($this->app->tagged('payments.connectors'))->keyBy(fn (object $one): string => $one->describe()->key);

        foreach ([PaymobConnector::KEY => ['EGP', true], PaymeraConnector::KEY => ['SYP', false], MtnCashConnector::KEY => ['SYP', false]] as $key => [$currency, $givesBack]) {
            $about = $connectors[$key]->describe();
            $this->assertArrayHasKey($currency, $about->currencies);
            $this->assertSame($givesBack, $about->can(PaymentCapability::REFUND), $key);
        }
    }

    /** @param array<string, string> $payer */
    private function thePayerIs(array $payer): void
    {
        $this->payment->forceFill(['payer_information' => json_encode($payer)])->save();
    }

    private function purchase(): PaymobPurchase|string
    {
        $attempt = $this->attempt();

        return app(TellsWhatIsPaidFor::class)->of($attempt, ExactAmount::of($attempt->route->amount, $attempt->route->currency, PaymobConnector::PLACES));
    }

    private function attempt(): Attempt
    {
        return $this->attemptThrough($this->accountOf(PaymobConnector::KEY, [], region: 'egypt'), (string) $this->payment->payment_amount, $this->payment->currency_code, 'KW', $this->payment->id);
    }
}
