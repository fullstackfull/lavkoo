<?php

namespace Tests\Support\Concurrency;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplSettlement;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\Bnpl\ABnplProviderDouble;
use Tests\Support\BuildsApiAddressSchema;

/**
 * What a worker process does in the buy-now-pay-later race tests: one operation asked of one attempt, the way an operator's request
 * asks it, one delivery of the provider's notification, or one opening of a payment's own address -- against a provider of its own.
 *
 * The provider is a double in every process, so what is shared and real is the database -- and each process reports whether ITS
 * provider was asked, which is the figure the tests add up. A test that wants one interleaving names the points: `at_the_provider`
 * is marked while the provider is holding the request, `until` keeps it held, `after` keeps a process back until another has got there.
 */
final class BnplOperations
{
    /**
     * @param array{attempt: int, method: string, key: string, amount?: string, at_the_provider?: string, until?: string, after?: string, then?: string} $args
     * @return array{asked: int, moved: bool, already: bool, refusal: ?string}
     */
    public static function ask(array $args): array
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);

        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: $args['method'] === 'cancel' ? AttemptStatus::Cancelled : AttemptStatus::Captured,
            providerReference: $args['method'] . '-' . getmypid(),
        ));
        if (isset($args['at_the_provider'])) {
            $provider->whileTheNextIsHeld(static function () use ($args): void {
                Rendezvous::mark($args['at_the_provider']);
                isset($args['until']) && Rendezvous::waitFor($args['until']);
            });
        }

        isset($args['after']) && Rendezvous::waitFor($args['after']);
        $result = self::askTheSettlement($args, $provider);
        isset($args['then']) && Rendezvous::mark($args['then']);

        return [
            'asked' => $provider->timesAsked($args['method']),
            'moved' => $result->moved,
            'already' => $result->wasAlreadyAsked,
            'refusal' => $result->refusal,
        ];
    }

    /**
     * One delivery of the notification about an attempt the provider has authorised, through the real address and into the real order hook.
     *
     * @param array{attempt: int} $args
     * @return array{status: int, body: mixed}
     */
    public static function deliver(array $args): array
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
        (new class {
            use BuildsApiAddressSchema {
                useTaxIncludedPrices as public;
            }
        })->useTaxIncludedPrices();

        $attempt = BnplPaymentAttempt::query()->findOrFail($args['attempt']);
        app()->instance('bnpl.provider.' . $attempt->provider, (new ABnplProviderDouble())->willAnswerTo('read', new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: $attempt->provider_reference,
            amount: $attempt->requested_amount,
            currency: $attempt->requested_currency,
        )));

        $response = app(HttpKernel::class)->handle(Request::create(
            uri: '/api/payments/bnpl/' . $attempt->provider . '/notification',
            method: 'POST',
            parameters: ['external_identifier' => $attempt->external_identifier],
            server: ['HTTP_ACCEPT' => 'application/json'],
        ));

        return ['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getContent(), true)];
    }

    /**
     * One opening of a payment's own address, as the customer's browser opens it, against a provider that takes whatever it is asked for.
     *
     * @param array{
     *     config: array<string, mixed>, payment: string, reads_with?: list<string>, holds_the_payment_for?: int, after?: string, at_the_payment?: string
     * } $args
     * @return array{status: int, location: ?string, asked: list<string>}
     */
    public static function open(array $args): array
    {
        config(['gcc' => $args['config']]);
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Created,
            providerReference: 'prov-' . getmypid(),
            redirectUrl: 'https://checkout.provider.example/session/' . getmypid(),
        ));
        app()->instance('bnpl.provider.tabby', $provider);

        isset($args['after']) && Rendezvous::waitFor($args['after']);
        self::meetAfterReadingTheAttempts($args['reads_with'] ?? []);
        self::pauseAfterReadingWhichNumberIsNext((int) ($args['holds_the_payment_for'] ?? 0));
        isset($args['at_the_payment']) && self::sayWhenItIsAtThePayment($args['at_the_payment']);

        $response = app(HttpKernel::class)->handle(Request::create('/payment/bnpl/pay', 'GET', ['payment_id' => $args['payment']]));

        return ['status' => $response->getStatusCode(), 'location' => $response->headers->get('location'), 'asked' => array_column($provider->calls, 'key')];
    }

    /**
     * Another process marks the payment paid, and is still about to commit that when the one that opens it gets to the payment.
     *
     * @param array{payment: string, then: string, until: string, holds_the_payment_for: int} $args
     */
    public static function payMeanwhile(array $args): void
    {
        DB::transaction(static function () use ($args): void {
            DB::table('payment_requests')->where('id', $args['payment'])->update(['is_paid' => 1]);
            Rendezvous::mark($args['then']);
            Rendezvous::waitFor($args['until']);
            usleep($args['holds_the_payment_for']);
        });
    }

    /**
     * Every one of them has read that nobody has tried this payment yet, before any of them goes on.
     *
     * @param list<string> $everybody the points of all of them, this one's first
     */
    private static function meetAfterReadingTheAttempts(array $everybody): void
    {
        $met = $everybody === [];
        DB::listen(static function (QueryExecuted $query) use (&$met, $everybody): void {
            if ($met || !str_contains($query->sql, 'bnpl_payment_attempts')) {
                return;
            }

            $met = true;
            Rendezvous::mark($everybody[0]);
            array_map(static fn (string $point): float => Rendezvous::waitFor($point), $everybody);
        });
    }

    /** The moment two of them would share, if the second did not have to wait for the first. */
    private static function pauseAfterReadingWhichNumberIsNext(int $microseconds): void
    {
        DB::listen(static function (QueryExecuted $query) use ($microseconds): void {
            if (str_contains($query->sql, 'max(') && str_contains($query->sql, 'bnpl_payment_attempts')) {
                usleep($microseconds);
            }
        });
    }

    private static function sayWhenItIsAtThePayment(string $point): void
    {
        DB::connection()->beforeExecuting(static function (string $query) use ($point): void {
            if (DB::transactionLevel() > 0 && str_contains($query, 'payment_requests')) {
                Rendezvous::mark($point);
            }
        });
    }

    /** @param array<string, mixed> $args */
    private static function askTheSettlement(array $args, ABnplProviderDouble $provider): BnplOperationResult
    {
        $settlement = app(BnplSettlement::class);
        $attempt = BnplPaymentAttempt::query()->findOrFail($args['attempt']);

        return match ($args['method']) {
            'capture' => $settlement->capture($attempt, $provider, $args['amount'], $args['key']),
            'refund' => $settlement->refund($attempt, $provider, $args['amount'], $args['key']),
            'cancel' => $settlement->cancel($attempt, $provider, $args['key']),
        };
    }
}
