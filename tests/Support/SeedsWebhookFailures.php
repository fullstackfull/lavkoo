<?php

namespace Tests\Support;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\MyFatoorah\AttemptStatus;
use App\Jobs\DeliverSellerWebhook;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\ProviderFulfillment;
use App\Models\SellerWebhook;
use App\Models\SellerWebhookDelivery;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\WebhookEventProcessor;
use App\Services\Marketplace\SellerWebhookDispatcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Webhook events that came to something or to nothing, each written down by the part of the platform that handles it: a courier's by the processor of
 * its events, a payment's by the address the gateway calls, a shop's by the dispatcher that gives up on its endpoint.
 *
 * Only the outside world is played: the courier's adapter, the gateway's answer and the shop's server. What an event is recorded as is the platform's
 * own decision, so a figure read over these rows is read over what an installation would have written.
 */
trait SeedsWebhookFailures
{
    use BuildsMyFatoorahSchema;
    use BuildsSellerIssueTables;
    use SpeaksForMyFatoorah;

    protected FakeTorodAdapter $courier;

    /** What the shops' own servers answer. */
    protected int $shopsAnswer = 500;

    /** @var array<string, array<string, mixed>> what the gateway answers when it is asked about a payment, by the payment's id */
    private array $gatewayAnswers = [];

    /** What the three of them need beside a world that is built already: the tables of each, by their own migrations where they have one. */
    protected function buildWebhookWorld(): void
    {
        if (!Schema::hasTable('provider_fulfillment_events')) {
            (require database_path('migrations/2026_11_05_100000_create_provider_fulfillment_tables.php'))->up();
        }

        $this->createAddonSettingsTable();
        $this->createPaymentRequestsTable();
        $this->runMyFatoorahMigrations();
        $this->createSellerWebhookTables();
        $this->sarIsActive();
        $this->digitalPaymentOn();
        require_once __DIR__ . '/myfatoorah_test_hooks.php';

        config([
            'fulfillment.enabled' => true,
            'fulfillment.providers.torod_point.adapter' => FakeTorodAdapter::class,
            'myfatoorah.enabled' => true,
            'myfatoorah.currency' => 'SAR',
            'myfatoorah.http.max_retries' => 0,
        ]);
        FulfillmentSchema::flush();
        $this->app->singleton(FakeTorodAdapter::class);
        $this->courier = $this->app->make(FakeTorodAdapter::class);
        $this->configureGateway();

        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => str_contains($request->url(), '/v3/payments/')
            ? Http::response($this->gatewayAnswers[Str::afterLast($request->url(), '/')])
            : Http::response('', $this->shopsAnswer));
    }

    /** The country the courier's connection says it serves, or none when it is not given. */
    protected function theCouriersConnectionServes(?string $country): void
    {
        DB::table('integration_settings')->updateOrInsert(
            ['provider' => ProviderCode::TorodPoint->value],
            ['enabled' => true, 'settings' => json_encode($country === null ? [] : ['storefront_country' => $country]), 'updated_at' => now()],
        );
    }

    /** A shipment the courier took for an order, by the reference the courier's events name it with. */
    protected function aShipmentOf(int $orderId): string
    {
        $reference = 'TRD-' . $orderId;

        ProviderFulfillment::create([
            'reference' => $orderId . '-TP1',
            'order_id' => $orderId,
            'provider' => ProviderCode::TorodPoint->value,
            'idempotency_key' => hash('sha256', $reference),
            'status' => FulfillmentStatus::Submitted,
            'provider_reference' => $reference,
            'submitted_at' => now(),
        ]);

        return $reference;
    }

    /**
     * The courier tells us a shipment was delivered, and the event is taken in and processed as the queue would.
     *
     * @param bool|null $courierConfirms what the courier says when it is asked whether that is so; null when it cannot be reached
     *
     * @return string what the event was closed with
     */
    protected function aCouriersEvent(string $reference, ?bool $courierConfirms = true): string
    {
        $this->courier->confirmStatusAnswer = $courierConfirms;
        $processor = app(WebhookEventProcessor::class);
        $taken = $processor->ingest(ProviderCode::TorodPoint, 'lastmile', ['ref' => $reference, 'status' => 'delivered', 'time' => now()->getTimestampMs()]);
        self::assertSame('accepted', $taken['status'], 'the courier\'s event was stored');

        return $processor->process((int) $taken['event_id']);
    }

    /** An event of a courier whose entry in the configuration is gone by the time the event is processed: it fails, and it names no shipment. */
    protected function anEventOfACourierTakenOutOfTheConfiguration(string $servesCountry): string
    {
        $configured = config('fulfillment.providers');
        config(['fulfillment.providers.gulf_courier' => ['adapter' => FakeTorodAdapter::class, 'label' => 'Gulf courier']]);
        DB::table('integration_settings')->insert(['provider' => 'gulf_courier', 'enabled' => true, 'settings' => json_encode(['storefront_country' => $servesCountry])]);

        $processor = app(WebhookEventProcessor::class);
        $courier = app(ProviderRegistry::class)->identity('gulf_courier');
        $taken = $processor->ingest($courier, 'lastmile', ['ref' => 'GULF-1', 'status' => 'delivered', 'time' => now()->getTimestampMs()]);
        config(['fulfillment.providers' => $configured]);

        return $processor->process((int) $taken['event_id']);
    }

    /**
     * The gateway tells us, at the address it is given, that a payment was made.
     *
     * @param array<string, mixed> $about what the payment records of itself: the storefront it was started in, and the order it is for when it is for one
     * @param string $paid what the gateway says was paid; the payment asked for 150.00
     * @param bool $settles whether what the payment pays for can be carried out
     *
     * @return string what the event was closed with
     */
    protected function aPaymentEvent(string $id, array $about, string $attribute = 'order', string $paid = '150.00', bool $settles = true): string
    {
        $this->makePaymentRequest([
            'id' => $id,
            'attribute' => $attribute,
            'attribute_id' => (string) now()->getTimestamp(),
            'additional_data' => json_encode(['payment_mode' => 'web'] + $about),
        ]);
        MyFatoorahPaymentAttempt::create([
            'payment_request_id' => $id,
            'attempt_number' => 1,
            'external_identifier' => 'ref-' . $id,
            'expected_amount' => '150.00',
            'expected_currency' => 'SAR',
            'status' => AttemptStatus::Pending->value,
            'mode' => 'test',
            'invoice_id' => 'INV-' . $id,
        ]);
        $this->gatewayAnswers['PAY-' . $id] = $this->paymentDetails('ref-' . $id, amount: $paid, paymentId: 'PAY-' . $id, invoiceId: 'INV-' . $id);
        $GLOBALS['myfatoorah_success_should_throw'] = !$settles;

        $event = $this->webhookPayload('ref-' . $id, paymentId: 'PAY-' . $id, invoiceId: 'INV-' . $id, eventReference: 'EV-' . $id);
        $this->postJson('/api/myfatoorah/webhook', $event, ['MyFatoorah-Signature' => $this->signatureFor($event)])->assertOk();

        return (string) DB::table('myfatoorah_webhook_events')->where('external_identifier', 'ref-' . $id)->value('process_result');
    }

    /** An event a shop asked to be told about, offered to its server as many times as the platform offers one. */
    protected function anEventForAShop(int $shop, int $serverAnswers = 500): string
    {
        $this->shopsAnswer = $serverAnswers;
        $dispatcher = app(SellerWebhookDispatcher::class);

        SellerWebhook::query()->firstOrCreate(['seller_id' => $shop], [
            'name' => 'Stock system',
            'url' => 'https://203.0.113.10/hooks/' . $shop,
            'events' => ['order.placed'],
            'secret' => Str::random(32),
            'status' => SellerWebhook::STATUS_ACTIVE,
        ]);
        self::assertSame(1, $dispatcher->dispatch(sellerId: $shop, event: 'order.placed', payload: ['order_id' => 1]), 'the shop asked for this event');

        $delivery = SellerWebhookDelivery::query()->where('seller_id', $shop)->latest('id')->firstOrFail();
        for ($attempt = 1; $attempt <= $dispatcher->maxAttempts(); $attempt++) {
            (new DeliverSellerWebhook((int) $delivery->id))->handle($dispatcher);
        }

        return (string) $delivery->fresh()->status;
    }
}
