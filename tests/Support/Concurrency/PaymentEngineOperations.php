<?php

namespace Tests\Support\Concurrency;

use App\Enums\Payments\PaymentState;
use App\Exceptions\StalePaymentSettingsException;
use App\Models\PaymentAttempt;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\DecidesMoneyPutAside;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\ConnectorRegistry;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use DomainException;
use Illuminate\Support\Facades\Event;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakeConnectorOfManyWays;

/**
 * What a worker process does in the races of the payments engine. The provider is invented and lives in every process by itself, so each process reports
 * how often ITS provider was asked and how often a payment was carried out in it, and the tests add the figures up. What is shared is the database.
 */
final class PaymentEngineOperations
{
    /** @param array{config: array<string, mixed>, attempt: string} $args @return array{started: int} */
    public static function start(array $args): array
    {
        $connector = self::connector(args: $args);
        app(AsksTheProvider::class)->start(attemptId: $args['attempt'], returnTo: 'https://shop.test/back', notifyAt: '');

        return ['started' => $connector->provider->timesCalled('start')];
    }

    /** The same through a provider that shows a code to pay with anywhere. @param array{config: array<string, mixed>, attempt: string} $args @return array{started: int} */
    public static function startWithACode(array $args): array
    {
        $connector = new FakeConnectorOfManyWays();
        $connector->shows = new ShownToPay(as: ShownToPay::CODE, text: '770011');
        $connector = self::connector(args: $args, connector: $connector);
        app(AsksTheProvider::class)->start(attemptId: $args['attempt'], returnTo: 'https://shop.test/back', notifyAt: '');

        return ['started' => $connector->provider->timesCalled('start')];
    }

    /** The provider says the money of this attempt came. @param array{config: array<string, mixed>, attempt: string, numbered_per_merchant?: bool} $args @return array{carried_out: int} */
    public static function hearThatItWasPaid(array $args): array
    {
        $connector = self::connector(args: $args);
        class_exists(CountsWhatWasPaidFor::class);
        $attempt = PaymentAttempt::query()->findOrFail($args['attempt']);
        $connector->provider->numbersPerMerchant = $args['numbered_per_merchant'] ?? false;
        $number = $connector->provider->numbersPerMerchant ? $attempt->external_merchant . '|' . $attempt->provider_reference : $attempt->provider_reference;
        $connector->provider->payments[$number] = [
            'number' => $attempt->provider_reference, 'our_reference' => $attempt->id, 'merchant' => $attempt->external_merchant, 'environment' => $attempt->environment,
            'units' => $attempt->units, 'currency' => $attempt->currency, 'state' => PaymentState::COLLECTED,
        ];
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        return ['carried_out' => array_sum(CountsWhatWasPaidFor::$times)];
    }

    /** @param array{config: array<string, mixed>, decision: int, by: int} $args @return array{carried_out: int, refusal: ?string} */
    public static function agreeAboutMoneyPutAside(array $args): array
    {
        self::connector(args: $args);
        class_exists(CountsWhatWasPaidFor::class);
        $refusal = null;
        try {
            app(DecidesMoneyPutAside::class)->agree(decisionId: $args['decision'], by: $args['by']);
        } catch (DomainException $refused) {
            $refusal = $refused->getMessage();
        }

        return ['carried_out' => array_sum(CountsWhatWasPaidFor::$times), 'refusal' => $refusal];
    }

    /** @param array{config: array<string, mixed>, attempt: string, amount: string, as: string} $args @return array{sent: int, refusal: ?string} */
    public static function giveBack(array $args): array
    {
        $connector = self::connector(args: $args);
        $refusal = null;
        try {
            app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: PaymentAttempt::query()->findOrFail($args['attempt']), amount: $args['amount'], askedAs: $args['as']));
        } catch (DomainException $refused) {
            $refusal = $refused->getMessage();
        }

        return ['sent' => $connector->provider->timesCalled('refund'), 'refusal' => $refusal];
    }

    /**
     * An employee presses a button of the panel, through its route.
     *
     * @param array{config: array<string, mixed>, admin: int, uri: string, data: array<string, mixed>} $args
     * @return array{sent: int, status: int}
     */
    public static function press(array $args, int $index): array
    {
        $connector = self::connector(args: $args);
        Event::fake();
        $answer = ApprovalOperations::sendAForm(args: $args, index: $index);

        return ['sent' => $connector->provider->timesCalled('refund'), 'status' => $answer['status']];
    }

    /** @param array{config: array<string, mixed>, draft: int} $args @return array{number: ?int, stale: bool} */
    public static function publish(array $args): array
    {
        self::connector(args: $args);
        try {
            return ['number' => app(SettingsVersions::class)->publish(draft: PaymentSettingsVersion::query()->findOrFail($args['draft']), by: null)->number, 'stale' => false];
        } catch (StalePaymentSettingsException) {
            return ['number' => null, 'stale' => true];
        }
    }

    /** @param array{config: array<string, mixed>} $args */
    private static function connector(array $args, FakeConnector $connector = new FakeConnector()): FakeConnector
    {
        config(['gcc' => $args['config']]);
        app()->instance(PaymentConnectors::class, new ConnectorRegistry(tagged: [$connector], described: []));

        return $connector;
    }
}
