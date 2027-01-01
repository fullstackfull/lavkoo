<?php

namespace Tests\Support\Concurrency;

use App\Http\Controllers\Payment_Methods\MtnCashPaymentController;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\NamesOfProvidersAreMadeUp;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\SimulatedMtnCash;
use Tests\Support\Payments\SimulatedPaymob;

/** What the race tests of the local gateways run in each process. Every process has a simulator of its own, so what it was asked is counted there. */
final class LocalGatewayOperations
{
    /**
     * Presses "pay" on one attempt of Paymob.
     *
     * @param array{attempt: string, shops: list<array<string, mixed>>} $args
     * @return array{asked: list<string>, state: string}
     */
    public static function press(array $args): array
    {
        $paymob = self::paymob(shops: $args['shops']);
        $attempt = app(AsksTheProvider::class)->start(attemptId: $args['attempt'], returnTo: 'https://shop.example.invalid/back', notifyAt: '');

        return ['asked' => array_column($paymob->asked, 'path'), 'state' => $attempt->state->value];
    }

    /**
     * Paymob tells of one transaction that was paid, or the customer comes back.
     *
     * @param array{attempt: string, shops: list<array<string, mixed>>, comes_back: bool, units: int, currency: string, integration: int, merchant: string} $args
     * @return array{hosts: list<string>, state: string, carried_out: int}
     */
    public static function hear(array $args): array
    {
        $paymob = self::paymob(shops: $args['shops']);
        $paymob->intentions[$args['attempt']] = [
            'amount' => $args['units'], 'currency' => $args['currency'], 'payment_methods' => [$args['integration']], 'merchant' => $args['merchant'], 'order' => $args['order'],
        ];
        $paid = $paymob->pay($args['attempt']);
        CountsWhatWasPaidFor::forget();
        $provider = app(AsksTheProvider::class);
        $account = PaymentGatewayAccount::query()->findOrFail(PaymentAttempt::query()->findOrFail($args['attempt'])->account_id);
        $args['comes_back']
            ? $provider->read(attemptId: $args['attempt'], kind: 'return')
            : $provider->hearANotice(account: $account, notice: app(PaymobConnector::class)->noticeOf(notification: $paymob->notification($paid)));

        return [
            'hosts' => array_values(array_unique(array_column($paymob->asked, 'host'))),
            'state' => PaymentAttempt::query()->findOrFail($args['attempt'])->state->value,
            'carried_out' => array_sum(CountsWhatWasPaidFor::$times),
        ];
    }

    /**
     * Presses "pay" on one attempt of MTN Cash.
     *
     * @param array{attempt: string, key: string} $args
     * @return array{made: int, state: string}
     */
    public static function pressMtn(array $args): array
    {
        $mtn = SimulatedMtnCash::open($args['key'], 'TERM-1');
        $attempt = app(AsksTheProvider::class)->start(attemptId: $args['attempt'], returnTo: 'https://shop.example.invalid/back', notifyAt: '');

        return ['made' => $mtn->countOf('pos_web/invoice/create'), 'state' => $attempt->state->value];
    }

    /**
     * Presses "pay" on the page of MTN Cash that stands today.
     *
     * @param array{payment: string} $args
     * @return array{made: list<int>}
     */
    public static function pressTheOldMtn(array $args): array
    {
        $made = [];
        NamesOfProvidersAreMadeUp::inThisApplication();
        Http::preventStrayRequests();
        Http::fake(function (Sent $sent) use (&$made): mixed {
            $name = $sent->header('Request-Name')[0];
            if ($name === 'pos_web/invoice/create') {
                $made[] = json_decode($sent->body(), true)['Invoice'];
            }

            return Http::response(['Errno' => 0, 'OperationNumber' => 77, 'Receipt' => ['Status' => 1]]);
        });
        app(MtnCashPaymentController::class)->initiate(Request::create('/', 'POST', ['payment_id' => $args['payment'], 'phone' => '0944123456']));

        return ['made' => $made];
    }

    /** @param list<array<string, mixed>> $shops */
    private static function paymob(array $shops): SimulatedPaymob
    {
        Http::preventStrayRequests();
        $paymob = SimulatedPaymob::open();
        foreach ($shops as $shop) {
            $paymob->merchant(...$shop);
        }

        return $paymob;
    }
}
