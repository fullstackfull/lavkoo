<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Models\PaymentGatewayAccount;
use App\Models\User;
use App\Services\Payments\GatewayAccountRegistry;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\DrivesThePayLaterPaymentPage;

/**
 * With the switch as it ships, a checkout is what it was: the other half of {@see BnplShipsClosedTest}, asked of the pages themselves (D2-09).
 *
 * Everything an operator and an adapter supply is in place in every case here, so what keeps paying later away is the switch and nothing that happens to
 * be missing. "What it was" is read in two ways that need no memory of an older version: the method is answered like one nobody ever heard of, and the
 * statements a page runs are, one by one, those it runs on a shop where none of it was ever set up.
 */
class BnplShipsClosedAtTheCheckoutTest extends ApiAddressTestCase
{
    use DrivesThePayLaterPaymentPage;

    private const A_STRANGER = 'a_gateway_nobody_ever_heard_of';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterPaymentPage();
    }

    private function theSwitchIsAsItShips(): void
    {
        config(['gcc.payments.bnpl.mode' => $this->asItShips('mode')]);
    }

    private function asItShips(string $setting): mixed
    {
        return (require config_path('gcc.php'))['payments']['bnpl'][$setting];
    }

    /** The shop of before: the adapters it ships with, no account, nothing confirmed and no limits. */
    private function nothingOfItWasEverSetUp(): void
    {
        app()->forgetInstance('bnpl.provider.tabby');
        PaymentGatewayAccount::query()->delete();
        app(GatewayAccountRegistry::class)->flush();
        config([
            'gcc.payments.bnpl.amount_ranges' => $this->asItShips('amount_ranges'),
            'gcc.payments.capabilities.gateways' => (require config_path('gcc.php'))['payments']['capabilities']['gateways'],
        ]);
    }

    /** @return list<string> */
    private function theStatementsOf(Closure $part): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $part();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    // ---------------------------------------------------------------- the checkout

    public function test_the_payment_page_and_an_ordinary_payment_run_the_statements_they_ran(): void
    {
        $this->theSwitchIsAsItShips();
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $parts = [
            'the payment page' => fn () => $this->assertSame([self::GATEWAY], array_column($this->theMethodsOnThePageOf($customer), 'key_name')),
            'a payment with the shop\'s own gateway' => fn () => $this->startInTheApp($customer, 'KW', ['payment_method' => self::GATEWAY])->assertOk(),
        ];
        $statements = [];
        foreach ($parts as $name => $part) {
            // Once beforehand: the first request of a process fills caches the next ones read.
            $part();
            $statements[$name] = $this->theStatementsOf($part);
            $this->assertSame([], preg_grep('/bnpl_/', $statements[$name]), $name);
            $this->assertNotSame([], $statements[$name], 'a list that recorded nothing would prove nothing');
        }

        $this->nothingOfItWasEverSetUp();

        foreach ($parts as $name => $part) {
            $this->assertSame($this->theStatementsOf($part), $statements[$name], $name);
        }
        $this->assertSame([], $this->provider->calls);
    }

    /** @return array{int, ?string, string} */
    private function answerTo(TestResponse $started, string $method): array
    {
        return [$started->status(), $started->headers->get('location'), str_replace($method, 'the method', (string) $started->getContent())];
    }

    public function test_both_starts_answer_it_like_a_method_nobody_ever_heard_of(): void
    {
        $this->theSwitchIsAsItShips();
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $starts = [
            'app' => fn (User $customer, string $method): TestResponse => $this->startInTheApp($customer, 'KW', ['payment_method' => $method]),
            'web' => fn (User $customer, string $method): TestResponse => $this->startOnTheWebsite($customer, 'KW', ['payment_method' => $method]),
        ];

        foreach ($starts as $where => $start) {
            $this->assertSame(
                $this->answerTo($start($customer, self::A_STRANGER), self::A_STRANGER),
                $this->answerTo($start($customer, 'tabby'), 'tabby'),
                $where,
            );
        }

        $this->assertSame(0, DB::table('payment_requests')->count(), 'and no payment of it is ever written');
        $this->assertSame([], $this->provider->calls);
    }

    // ---------------------------------------------------------------- its own pages

    /** A payment that was started while it was on, and the customer on their way back when it was switched off. */
    public function test_neither_page_is_there_even_for_a_payment_that_was_under_way(): void
    {
        $payment = $this->aStartedPayment();
        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);
        $attempt = $this->theLastAttempt();
        $rows = fn (): array => [
            DB::table('payment_requests')->get()->all(), DB::table('bnpl_payment_attempts')->get()->all(), DB::table('bnpl_attempt_operations')->count(),
        ];
        $before = $rows();
        $calls = $this->provider->calls;

        $this->theSwitchIsAsItShips();
        $statements = $this->theStatementsOf(function () use ($payment, $attempt): void {
            $this->openThePayPageOf($payment)->assertNotFound();
            $this->comeBackFrom($attempt)->assertNotFound();
        });

        $this->assertSame([], preg_grep('/bnpl_|payment_requests/', $statements), 'neither looks the payment up');
        $this->assertEquals($before, $rows());
        $this->assertSame($calls, $this->provider->calls);
    }
}
