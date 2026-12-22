<?php

namespace App\Services\PlatformAdmin;

use App\Enums\Fulfillment\EventOutcome;
use App\Services\Fulfillment\ProviderStorefrontCountry;
use App\Services\Fulfillment\WebhookEventProcessor;
use App\Services\Marketplace\ShopIssueCounts;
use App\Services\MyFatoorah\WebhookProcessor;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The webhook events of a window that came to nothing, by the market each belongs to (L-09, GCC-20).
 *
 * Three parts of the platform handle webhooks and each records how one ended. A failure is what that part itself wrote down, never a second
 * opinion about it:
 *
 *  - a COURIER's event that failed, that the courier contradicted when it was asked, or that is still unmatched or unconfirmed past the hours it is
 *    tried again in (a younger one may still find its shipment);
 *  - a PAYMENT event of MyFatoorah whose payment was not the one asked for, or was verified as paid and could not be settled;
 *  - an event a SHOP asked to be told about and whose endpoint never accepted it, given up on after the last attempt.
 *
 * **Whose market.** An event of an order is of the market that order records. A courier's event with no order is of the country its connection
 * names, and a payment's is of the storefront the payment was started in. A shop's is of the shop's market, when it has exactly one. Anything else
 * has no market here: it is counted apart and never put in one by a guess.
 */
final class PlatformWebhookFailures
{
    /** What a courier's event is closed with when nothing came of it and nothing will. */
    private const COURIER_FAILED = [EventOutcome::FAILED, EventOutcome::REJECTED_UNVERIFIED];

    /** What it is left at while it is tried again ({@see WebhookEventProcessor::retryUnmatched()}); after that nothing takes it up any more. */
    private const COURIER_TRIED_AGAIN = [EventOutcome::IGNORED_UNMATCHED, EventOutcome::RECEIVED];

    /** What MyFatoorah's event is closed with when the money is real and the order did not get it ({@see WebhookProcessor}). */
    private const PAYMENT_FAILED = ['mismatch', 'settle_failed'];

    private const COURIER_EVENTS = 'provider_fulfillment_events';

    private const PAYMENT_EVENTS = 'myfatoorah_webhook_events';

    public function __construct(
        private readonly PlatformMarkets $markets,
        private readonly PlatformPaymentOrigins $origins,
        private readonly ProviderStorefrontCountry $connections,
        private readonly WebhookProcessor $paymentEvents,
        private readonly ShopIssueCounts $shops,
    ) {
    }

    /**
     * @return array<string, array{carriers: int, payments: int, shops: int, of_an_order: int}> by market code, with the empty string for events of
     *                                                                                          no market; `of_an_order` is how many of the first two name an order
     */
    public function byMarket(PlatformWindow $window): array
    {
        $counts = [];

        foreach (['carriers' => $this->courierEvents(window: $window), 'payments' => $this->paymentEvents(window: $window)] as $kind => $failures) {
            foreach ($failures as $failure) {
                $market = (string) $failure['market'];
                $counts[$market] ??= self::none();
                $counts[$market][$kind] += $failure['events'];
                $counts[$market]['of_an_order'] += $failure['order_id'] === null ? 0 : $failure['events'];
            }
        }

        foreach ($this->shops->failedDeliveriesByMarket(from: $window->startsAt(), before: $window->endsBefore()) as $market => $deliveries) {
            $market = (string) $this->markets->normalise($market);
            $counts[$market] ??= self::none();
            $counts[$market]['shops'] += $deliveries;
        }

        return $counts;
    }

    /** @return array{carriers: int, payments: int, shops: int, of_an_order: int} */
    public static function none(): array
    {
        return ['carriers' => 0, 'payments' => 0, 'shops' => 0, 'of_an_order' => 0];
    }

    /** @return list<int> the orders of ONE market that a failed event names */
    public function ordersOf(string $market, PlatformWindow $window): array
    {
        return $this->courierEvents(window: $window)
            ->concat($this->paymentEvents(window: $window))
            ->where('market', $market)
            ->pluck('order_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** @return Collection<int, array{market: ?string, order_id: ?int, events: int}> one row per courier and order */
    private function courierEvents(PlatformWindow $window): Collection
    {
        if (!Schema::hasTable(self::COURIER_EVENTS)) {
            return collect();
        }

        $orderMarket = Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN) ? 'orders.' . OrderStorefrontSnapshot::COLUMN : 'NULL';
        $account = Schema::hasColumn(self::COURIER_EVENTS, 'fulfillment_account_country') ? 'events.fulfillment_account_country' : "''";
        $stillTried = now()->subHours(WebhookEventProcessor::UNMATCHED_RETRY_HOURS);

        return DB::table(self::COURIER_EVENTS . ' as events')
            ->leftJoin('provider_fulfillments as shipments', 'shipments.id', '=', 'events.provider_fulfillment_id')
            ->leftJoin('orders', 'orders.id', '=', 'shipments.order_id')
            ->where('events.source', 'webhook')
            ->where('events.received_at', '>=', $window->startsAt())
            ->where('events.received_at', '<', $window->endsBefore())
            ->where(static fn (Builder $failed): Builder => $failed
                ->whereIn('events.outcome', self::COURIER_FAILED)
                ->orWhere(static fn (Builder $givenUp): Builder => $givenUp
                    ->whereIn('events.outcome', self::COURIER_TRIED_AGAIN)
                    ->where('events.received_at', '<', $stillTried)))
            ->selectRaw("events.provider AS courier, {$account} AS account, orders.id AS order_ref, {$orderMarket} AS market, COUNT(*) AS failures")
            ->groupBy('courier', 'account', 'order_ref', 'market')
            ->get()
            ->map(fn (object $row): array => [
                'market' => $this->markets->normalise($row->order_ref === null ? $this->marketOfTheAccount(event: $row) : $row->market),
                'order_id' => $row->order_ref === null ? null : (int) $row->order_ref,
                'events' => (int) $row->failures,
            ]);
    }

    /** The country whose own account the event came in under, and for the platform-wide account the one its settings name. */
    private function marketOfTheAccount(object $event): ?string
    {
        return $event->account ?: $this->connections->namedBy(provider: $event->courier);
    }

    /** @return Collection<int, array{market: ?string, order_id: ?int, events: int}> one row per payment */
    private function paymentEvents(PlatformWindow $window): Collection
    {
        if (!Schema::hasTable(self::PAYMENT_EVENTS)) {
            return collect();
        }

        $failures = DB::table(self::PAYMENT_EVENTS)
            ->whereIn('process_result', self::PAYMENT_FAILED)
            ->where('received_at', '>=', $window->startsAt())
            ->where('received_at', '<', $window->endsBefore())
            ->groupBy('external_identifier', 'payment_id', 'invoice_id')
            ->selectRaw('external_identifier, payment_id, invoice_id, COUNT(*) AS failures')
            ->get();

        $paymentIds = $failures->map(fn (object $event): ?string => $this->paymentOf(event: $event));
        $payments = DB::table('payment_requests')->whereIn('id', $paymentIds->filter()->unique())->get(['id', 'attribute', 'additional_data'])->keyBy('id');
        $origins = $this->origins->of(payments: $payments);

        return $failures->map(static fn (object $event, int $key): array => [
            'market' => $origins[$paymentIds[$key]]['market'] ?? null,
            'order_id' => $origins[$paymentIds[$key]]['order_id'] ?? null,
            'events' => (int) $event->failures,
        ]);
    }

    /** The started payment an event is about, by the reader the event itself was matched with. */
    private function paymentOf(object $event): ?string
    {
        return $this->paymentEvents->attemptFor(payload: ['Data' => [
            'Invoice' => ['ExternalIdentifier' => $event->external_identifier, 'Id' => $event->invoice_id],
            'Transaction' => ['PaymentId' => $event->payment_id],
        ]])?->payment_request_id;
    }
}
